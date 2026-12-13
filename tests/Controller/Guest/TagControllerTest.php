<?php

namespace Tests\Controller\Guest;

use App\Models\Tag;
use App\Models\Link;
use App\Models\User;
use App\Settings\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Controller\Traits\PreparesTestData;
use Tests\TestCase;

class TagControllerTest extends TestCase
{
    use PreparesTestData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSettings::fake([
            'guest_access_enabled' => true,
            'setup_completed' => true,
        ]);
    }

    public function test_valid_tag_overview_response(): void
    {
        User::factory()->create();

        Tag::factory()->create([
            'name' => 'public tag',
            'visibility' => 1,
        ]);

        Tag::factory()->create([
            'name' => 'private tag',
            'visibility' => 3,
        ]);

        $response = $this->get('guest/tags');

        $response->assertOk()
            ->assertSee('public tag')
            ->assertDontSee('private tag');
    }

    public function test_valid_tag_detail_response(): void
    {
        User::factory()->create();

        Tag::factory()->create([
            'name' => 'testTag',
            'visibility' => 1,
        ]);

        $response = $this->get('guest/tags/1');

        $response->assertOk()
            ->assertSee('testTag');
    }

    public function test_invalid_tag_detail_response(): void
    {
        User::factory()->create();

        Tag::factory()->create(['visibility' => 3]);

        $this->get('guest/tags/1')->assertNotFound();
        $this->get('guest/tags/myTag')->assertNotFound();
    }

    public function test_tag_search(): void
    {
        User::factory()->create();
        Tag::factory()->create([
            'name' => 'testTag1',
            'visibility' => 1,
        ]);
        Tag::factory()->create([
            'name' => 'testTag2',
            'visibility' => 1,
        ]);
        $this->get('guest/tags?filter=testTag1')->assertSee('testTag1')
            ->assertDontSee('testTag2');

        $this->get('guest/tags?filter=testTag2')->assertSee('testTag2')
            ->assertDontSee('testTag1');
    }

    public function test_detail_view_hides_non_public_tags_of_links(): void
    {
        [, $publicTag] = $this->createPublicLinkWithTagsOfAllVisibilities();

        foreach ([Link::DISPLAY_CARDS, Link::DISPLAY_LIST_SIMPLE, Link::DISPLAY_LIST_DETAILED] as $displayMode) {
            $this->get('guest/tags/' . $publicTag->id . '?link-display=' . $displayMode)
                ->assertOk()
                ->assertSee('owner-public-link')
                ->assertDontSee('owner-internal-tag')
                ->assertDontSee('owner-private-tag');
        }
    }
}
