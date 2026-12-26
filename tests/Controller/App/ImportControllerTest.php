<?php

namespace Tests\Controller\App;

use App\Enums\ModelAttribute;
use App\Jobs\ImportLinkJob;
use App\Models\Link;
use App\Models\Tag;
use App\Models\User;
use App\Settings\UserSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ImportControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_valid_import_response(): void
    {
        $response = $this->get('import');

        $response->assertOk()->assertSee('Import');
    }

    public function test_valid_import_action_response(): void
    {
        Queue::fake();

        $exampleData = file_get_contents(__DIR__ . '/data/import_example.html');
        $file = UploadedFile::fake()->createWithContent('import_example.html', $exampleData);

        $response = $this->post('import', ['import-file' => $file], ['Accept' => 'application/json']);

        $response->assertOk()->assertJson(['success' => true]);

        Queue::assertPushed(ImportLinkJob::class, 5);
    }

    public function test_import_accepts_html_file_that_is_detected_as_javascript(): void
    {
        // Regression test: libmagic may detect a browser bookmark export that
        // contains a javascript: bookmarklet as "application/javascript". The
        // old `mimes:html,htm` rule mapped that MIME to the "js" extension and
        // rejected the upload. Validation must rely on the .html file name.
        Queue::fake();

        $exampleData = file_get_contents(__DIR__ . '/data/import_javascript_mime.html');
        $file = UploadedFile::fake()
            ->createWithContent('import_javascript_mime.html', $exampleData)
            ->mimeType('application/javascript');

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_import_rejects_files_without_html_extension(): void
    {
        $file = UploadedFile::fake()->create('bookmarks.txt', 1, 'text/plain');

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('import-file');
    }

    public function test_import_rejects_javascript_url_scheme_bypass(): void
    {
        // Regression test for GHSA-7hg3-3jpp-gj7f: filter_var(FILTER_VALIDATE_URL)
        // accepts "javascript://host/%0Apayload", unlike a naive "javascript:payload"
        // URL, so it slips past the plain-scheme check that was previously in place.
        Queue::fake();

        $exampleData = file_get_contents(__DIR__ . '/data/import_xss_bypass.html');
        $file = UploadedFile::fake()->createWithContent('import_xss_bypass.html', $exampleData);

        $response = $this->post('import', ['import-file' => $file], ['Accept' => 'application/json']);

        $response->assertOk()->assertJson(['success' => true]);

        // Only the legitimate link may be queued; the javascript: URL must be skipped.
        Queue::assertPushed(ImportLinkJob::class, 1);
        Queue::assertPushed(ImportLinkJob::class, function (ImportLinkJob $job) {
            return $job->link['url'] === 'https://astralapp.com/';
        });
    }

    public function test_import_decodes_html_entities(): void
    {
        Queue::fake();

        $html = '<DL><p><DT><A HREF="https://example.com/watch?v=1&amp;list=2" ADD_DATE="1700000000" TAGS="r&amp;d">Tom &amp; Jerry</A>'
            . "\n<DD>Cats &amp; mice</DL>";
        $file = UploadedFile::fake()->createWithContent('bookmarks.html', $html);

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['success' => true]);

        Queue::assertPushed(ImportLinkJob::class, function (ImportLinkJob $job) {
            return $job->link['url'] === 'https://example.com/watch?v=1&list=2'
                && $job->link['name'] === 'Tom & Jerry'
                && $job->link['description'] === 'Cats & mice'
                && $job->link['tags'] === ['r&d'];
        });
    }

    public function test_import_skips_existing_link_with_decoded_url(): void
    {
        Queue::fake();
        Link::factory()->create(['user_id' => $this->user->id, 'url' => 'https://example.com/watch?v=1&list=2']);

        $html = '<DL><p><DT><A HREF="https://example.com/watch?v=1&amp;list=2" ADD_DATE="1700000000">Video</A></DL>';
        $file = UploadedFile::fake()->createWithContent('bookmarks.html', $html);

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['success' => true]);

        Queue::assertNothingPushed();
    }

    public function test_import_skips_existing_link_stored_with_entities(): void
    {
        Queue::fake();
        Link::factory()->create(['user_id' => $this->user->id, 'url' => 'https://example.com/watch?v=1&amp;list=2']);

        $html = '<DL><p><DT><A HREF="https://example.com/watch?v=1&amp;list=2" ADD_DATE="1700000000">Video</A></DL>';
        $file = UploadedFile::fake()->createWithContent('bookmarks.html', $html);

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['success' => true]);

        Queue::assertNothingPushed();
    }

    public function test_import_skips_duplicates_within_one_file(): void
    {
        Queue::fake();

        $html = '<DL><p><DT><A HREF="https://example.com/?a=1&amp;b=2" ADD_DATE="1700000000">One</A>'
            . "\n" . '<DT><A HREF="https://example.com/?a=1&b=2" ADD_DATE="1700000000">Two</A></DL>';
        $file = UploadedFile::fake()->createWithContent('bookmarks.html', $html);

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['success' => true]);

        Queue::assertPushed(ImportLinkJob::class, 1);
    }

    public function test_queue_page(): void
    {
        $exampleData = file_get_contents(__DIR__ . '/data/import_example.html');
        $file = UploadedFile::fake()->createWithContent('import_example.html', $exampleData);

        $response = $this->post('import', ['import-file' => $file], ['Accept' => 'application/json']);
        $response->assertOk()->assertJson(['success' => true]);

        $this->get('import/queue')->assertSeeInOrder([
            'https://medium.com/accelerated-intelligence',
            'https://adele.uxpin.com',
            'https://color.adobe.com/create/color-wheel',
            'https://loader.io',
            'https://astralapp.com',
        ]);
    }

    public function test_queue_page_does_not_leak_other_users_imports(): void
    {
        // Regression test for GHSA-wmp4-4f5v-rwh8: /import/queue read the shared
        // jobs/failed_jobs tables without any per-user scoping, exposing every
        // user's in-progress import URLs to any authenticated user.
        $exampleData = file_get_contents(__DIR__ . '/data/import_example.html');
        $file = UploadedFile::fake()->createWithContent('import_example.html', $exampleData);

        $this->post('import', ['import-file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['success' => true]);

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser);

        $response = $this->get('import/queue');

        $response->assertOk();
        $response->assertDontSee('https://medium.com/accelerated-intelligence');
        $response->assertDontSee('https://adele.uxpin.com');
        $response->assertDontSee('https://color.adobe.com/create/color-wheel');
        $response->assertDontSee('https://loader.io');
        $response->assertDontSee('https://astralapp.com');
    }

    /**
     * Regression test for GHSA-pjmw-g3jh-7fqf: the jobs of all users were loaded and unserialized,
     * and every unserialized job loads its import tag from the database.
     */
    public function test_queue_page_does_not_process_jobs_of_other_users(): void
    {
        $otherUser = User::factory()->create();

        // The first request runs additional queries to load the settings
        $this->get('import/queue')->assertOk();

        $this->queueImportJobs($otherUser, 1);
        $queriesWithOneJob = $this->countQueriesOfQueuePage();

        $this->queueImportJobs($otherUser, 30);
        $queriesWithManyJobs = $this->countQueriesOfQueuePage();

        $this->assertSame($queriesWithOneJob, $queriesWithManyJobs);
    }

    public function test_queue_page_does_not_show_jobs_that_imitate_the_owner(): void
    {
        $otherUser = User::factory()->create();

        dispatch(new ImportLinkJob($otherUser->id, [
            'url' => 'https://example.com/imitated',
            'name' => 's:6:"userId";i:' . $this->user->id . ';',
            'description' => null,
            'tags' => [],
        ], Tag::factory()->for($otherUser)->create(), false));

        $this->get('import/queue')->assertOk()->assertDontSee('https://example.com/imitated');
    }

    public function test_queue_page_shows_own_failed_jobs_only(): void
    {
        $this->queueImportJobs($this->user, 1);
        $this->queueImportJobs(User::factory()->create(), 1);

        foreach (DB::table('jobs')->get() as $job) {
            DB::table('failed_jobs')->insert([
                'uuid' => json_decode($job->payload)->uuid,
                'connection' => 'database',
                'queue' => 'import',
                'payload' => $job->payload,
                'exception' => 'Failed import of user ' . json_decode($job->payload)->uuid,
            ]);
        }
        DB::table('jobs')->delete();

        [$ownJob, $otherJob] = DB::table('failed_jobs')->orderBy('id')->pluck('uuid')->all();

        $this->get('import/queue')
            ->assertOk()
            ->assertSee('https://example.com/' . $this->user->id . '/1')
            ->assertSee('Failed import of user ' . $ownJob)
            ->assertDontSee('Failed import of user ' . $otherJob);
    }

    public function test_queue_page_works_if_import_tag_of_other_user_was_deleted(): void
    {
        $tag = $this->queueImportJobs(User::factory()->create(), 1);
        $this->queueImportJobs($this->user, 1);
        $tag->forceDelete();

        $this->get('import/queue')
            ->assertOk()
            ->assertSee('https://example.com/' . $this->user->id . '/1');
    }

    public function test_queue_page_works_if_own_import_tag_was_deleted(): void
    {
        $this->queueImportJobs($this->user, 1)->forceDelete();

        $this->get('import/queue')
            ->assertOk()
            ->assertSee('https://example.com/' . $this->user->id . '/1');
    }

    public function test_queue_page_is_paginated(): void
    {
        $this->queueImportJobs(User::factory()->create(), 5);
        $this->queueImportJobs($this->user, 51);

        $url = 'https://example.com/' . $this->user->id;

        $this->get('import/queue')->assertOk()->assertSee($url . '/50')->assertDontSee($url . '/51');
        $this->get('import/queue?page=2')->assertOk()->assertSee($url . '/51')->assertDontSee($url . '/50');
    }

    private function queueImportJobs(User $user, int $count): Tag
    {
        $tag = Tag::factory()->for($user)->create();

        for ($i = 1; $i <= $count; $i++) {
            dispatch(new ImportLinkJob($user->id, [
                'url' => 'https://example.com/' . $user->id . '/' . $i,
                'name' => 'Example',
                'description' => null,
                'tags' => [],
            ], $tag, false));
        }

        return $tag;
    }

    private function countQueriesOfQueuePage(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('import/queue')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_link_import_job(): void
    {
        UserSettings::fake([
            'links_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
            'tags_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $testHtml = '<!DOCTYPE html><head><title>DuckDuckGo</title></head></html>';
        Http::fake([
            'https://example.com/linkace-import.html' => Http::response($testHtml),
            '*' => Http::response(status: 404),
        ]);

        $linkData = [
            'name' => 'This is just an example',
            'image' => null,
            'url' => 'https://example.com/linkace-import.html',
            'tags' => [
                'article',
                'intelligence',
            ],
            'description' => 'Etiam habebis sem dicantur magna mollis euismod.',
            'dateCreated' => 1556456091,
            'public' => false,
        ];

        $importTag = Tag::create([
            'user_id' => $this->user->id,
            'name' => 'import-' . now()->format('YmdHis'),
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
            'created_at' => '2019-04-28 12:54:51',
        ]);

        (new ImportLinkJob($this->user->id, $linkData, $importTag, false))->handle();

        $this->assertDatabaseHas('links', [
            'user_id' => $this->user->id,
            'url' => 'https://example.com/linkace-import.html',
            'title' => 'This is just an example',
            'description' => 'Etiam habebis sem dicantur magna mollis euismod.',
            'visibility' => 3,
        ]);

        $this->assertDatabaseHas('tags', [
            'id' => 2,
            'name' => 'article',
        ]);

        $this->assertDatabaseHas('tags', [
            'id' => 3,
            'name' => 'intelligence',
        ]);

        $this->assertDatabaseHas('link_tags', [
            'link_id' => 1,
            'tag_id' => 2,
        ]);
        $this->assertDatabaseHas('link_tags', [
            'link_id' => 1,
            'tag_id' => 3,
        ]);
    }

    public function test_link_import_with_meta(): void
    {
        UserSettings::fake([
            'links_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
            'tags_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $testHtml = '<!DOCTYPE html><head><title>DuckDuckGo</title></head></html>';
        Http::fake([
            'https://example.com/linkace-import.html' => Http::response($testHtml),
            '*' => Http::response(status: 404),
        ]);

        $linkData = [
            'name' => '',
            'image' => null,
            'url' => 'https://example.com/linkace-import.html',
            'tags' => [
                'article',
                'intelligence',
            ],
            'description' => '',
            'dateCreated' => 1556456091,
            'public' => false,
        ];

        $importTag = Tag::create([
            'user_id' => $this->user->id,
            'name' => 'import-' . now()->format('YmdHis'),
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        (new ImportLinkJob($this->user->id, $linkData, $importTag, true))->handle();

        $this->assertDatabaseHas('links', [
            'user_id' => $this->user->id,
            'url' => 'https://example.com/linkace-import.html',
            'title' => 'DuckDuckGo',
            'description' => null,
            'visibility' => 3,
        ]);
    }

    public function test_public_link_import(): void
    {
        UserSettings::fake([
            'links_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
            'tags_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $testHtml = '<!DOCTYPE html><head><title>DuckDuckGo</title></head></html>';
        Http::fake([
            'https://example.com/linkace-import.html' => Http::response($testHtml),
            '*' => Http::response(status: 404),
        ]);

        $linkData = [
            'name' => 'This is just an example',
            'image' => null,
            'url' => 'https://example.com/linkace-import.html',
            'tags' => [],
            'description' => 'Etiam habebis sem dicantur magna mollis euismod.',
            'dateCreated' => 1556456091,
            'public' => true,
        ];

        $importTag = Tag::create([
            'user_id' => $this->user->id,
            'name' => 'import-' . now()->format('YmdHis'),
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        (new ImportLinkJob($this->user->id, $linkData, $importTag, true))->handle();

        $this->assertDatabaseHas('links', [
            'user_id' => $this->user->id,
            'url' => 'https://example.com/linkace-import.html',
            'visibility' => 1,
        ]);
    }

    public function test_link_import_without_visibility(): void
    {
        UserSettings::fake([
            'links_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
            'tags_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $testHtml = '<!DOCTYPE html><head><title>DuckDuckGo</title></head></html>';
        Http::fake([
            'https://example.com/linkace-import.html' => Http::response($testHtml),
            '*' => Http::response(status: 404),
        ]);

        $linkData = [
            'name' => 'This is just an example',
            'image' => null,
            'url' => 'https://example.com/linkace-import.html',
            'tags' => [],
            'description' => 'Etiam habebis sem dicantur magna mollis euismod.',
            'dateCreated' => 1556456091,
            'public' => null,
        ];

        $importTag = Tag::create([
            'user_id' => $this->user->id,
            'name' => 'import-' . now()->format('YmdHis'),
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        (new ImportLinkJob($this->user->id, $linkData, $importTag, true))->handle();

        $this->assertDatabaseHas('links', [
            'user_id' => $this->user->id,
            'url' => 'https://example.com/linkace-import.html',
            'visibility' => 2,
        ]);
    }

    public function test_queue_page_shows_timestamps_in_user_timezone(): void
    {
        UserSettings::fake([
            'timezone' => 'Europe/Prague',
            'date_format' => 'Y-m-d',
            'time_format' => 'H:i',
        ]);
        config(['app.timezone' => 'Europe/Prague']);

        $exampleData = file_get_contents(__DIR__ . '/data/import_example.html');
        $file = UploadedFile::fake()->createWithContent('import_example.html', $exampleData);

        $response = $this->post('import', ['import-file' => $file], ['Accept' => 'application/json']);
        $response->assertOk()->assertJson(['success' => true]);

        $job = DB::table('jobs')->first();
        $this->assertNotNull($job);

        $expectedTime = Carbon::createFromTimestamp($job->available_at)
            ->setTimezone('Europe/Prague')
            ->format('Y-m-d H:i');

        $this->get('import/queue')->assertSee($expectedTime);
    }

    public function test_link_import_without_date(): void
    {
        $this->travelTo(Carbon::create(2024, 6, 24, 12, 30));

        UserSettings::fake([
            'links_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
            'tags_default_visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $testHtml = '<!DOCTYPE html><head><title>DuckDuckGo</title></head></html>';
        Http::fake([
            'https://example.com/linkace-import.html' => Http::response($testHtml),
            '*' => Http::response(status: 404),
        ]);

        $linkData = [
            'name' => 'This is just an example',
            'image' => null,
            'url' => 'https://example.com/linkace-import.html',
            'tags' => [],
            'description' => 'Etiam habebis sem dicantur magna mollis euismod.',
            'dateCreated' => null,
            'public' => null,
        ];

        $importTag = Tag::create([
            'user_id' => $this->user->id,
            'name' => 'import-' . now()->format('YmdHis'),
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        (new ImportLinkJob($this->user->id, $linkData, $importTag, true))->handle();

        $this->assertDatabaseHas('links', [
            'user_id' => $this->user->id,
            'url' => 'https://example.com/linkace-import.html',
            'created_at' => '2024-06-24 12:30:00',
        ]);
    }
}
