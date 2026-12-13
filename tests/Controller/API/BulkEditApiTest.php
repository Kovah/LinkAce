<?php

namespace Tests\Controller\API;

use App\Enums\ApiToken;
use App\Enums\ModelAttribute;
use App\Models\Link;
use App\Models\LinkList;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Controller\Traits\PreparesTestData;
use Tests\TestCase;

class BulkEditApiTest extends TestCase
{
    use RefreshDatabase;
    use PreparesTestData;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        Queue::fake();
    }

    public function test_links_edit(): void
    {
        Log::shouldReceive('warning')->once();
        $links = $this->prepareLinkTestData();

        $otherUser = User::factory()->create();
        $otherLink = Link::factory()->for($otherUser)->create(['visibility' => ModelAttribute::VISIBILITY_PRIVATE]);

        $this->patchJson('api/v2/bulk/links', [
            'models' => [1, 2, 3, 4],
            'tags' => [3, 'new-tag'],
            'tags_mode' => 'append',
            'lists' => [3, 'new list'],
            'lists_mode' => 'append',
            'visibility' => null,
        ])->assertJsonCount(4);

        array_walk($links, fn ($link) => $link->refresh());

        $this->assertDatabaseCount('tags', 4);
        $this->assertDatabaseHas('tags', [
            'id' => 4,
            'name' => 'new-tag',
        ]);
        $this->assertDatabaseCount('lists', 4);
        $this->assertDatabaseHas('lists', [
            'id' => 4,
            'name' => 'new list',
        ]);

        $this->assertEqualsCanonicalizing([1, 3, 4], $links[0]->lists()->pluck('id')->toArray());
        $this->assertEqualsCanonicalizing([1, 2, 3, 4], $links[1]->lists()->pluck('id')->toArray());
        $this->assertEqualsCanonicalizing([3, 4], $links[2]->lists()->pluck('id')->toArray());

        $this->assertEqualsCanonicalizing([1, 3, 4], $links[0]->tags()->pluck('id')->toArray());
        $this->assertEqualsCanonicalizing([1, 2, 3, 4], $links[1]->tags()->pluck('id')->toArray());
        $this->assertEqualsCanonicalizing([3, 4], $links[2]->tags()->pluck('id')->toArray());

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $links[0]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $links[1]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $links[2]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $otherLink->visibility);
    }

    public function test_alternative_links_edit(): void
    {
        Log::shouldReceive('warning')->once();
        $links = $this->prepareLinkTestData();

        $otherUser = User::factory()->create();
        $otherLink = Link::factory()->for($otherUser)->create(['visibility' => ModelAttribute::VISIBILITY_PRIVATE]);

        $this->patchJson('api/v2/bulk/links', [
            'models' => [1, 2, 3, 4],
            'tags' => [2, 3],
            'tags_mode' => 'replace',
            'lists' => [3],
            'lists_mode' => 'replace',
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ])->assertJsonCount(4);

        array_walk($links, fn ($link) => $link->refresh());

        $this->assertEqualsCanonicalizing([3], $links[0]->lists()->pluck('id')->sort()->toArray());
        $this->assertEqualsCanonicalizing([3], $links[1]->lists()->pluck('id')->sort()->toArray());
        $this->assertEqualsCanonicalizing([3], $links[2]->lists()->pluck('id')->sort()->toArray());

        $this->assertEqualsCanonicalizing([2, 3], $links[0]->tags()->pluck('id')->toArray());
        $this->assertEqualsCanonicalizing([2, 3], $links[1]->tags()->pluck('id')->toArray());
        $this->assertEqualsCanonicalizing([2, 3], $links[2]->tags()->pluck('id')->toArray());

        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $links[0]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $links[1]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $links[2]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $otherLink->visibility);
    }

    public function test_links_edit_skips_visible_links_owned_by_other_users(): void
    {
        Log::shouldReceive('warning')->times(2);
        $otherUser = User::factory()->create();
        $otherPublicLink = Link::factory()->for($otherUser)->create();
        $otherInternalLink = Link::factory()->for($otherUser)->create([
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $this->patchJson('api/v2/bulk/links', [
            'models' => [$otherPublicLink->id, $otherInternalLink->id],
            'tags' => [],
            'tags_mode' => 'append',
            'lists' => [],
            'lists_mode' => 'append',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ])->assertExactJson([null, null]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $otherPublicLink->refresh()->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $otherInternalLink->refresh()->visibility);
    }

    public function test_lists_edit(): void
    {
        Log::shouldReceive('warning')->once();
        $lists = $this->createTestLists($this->user);

        $otherUser = User::factory()->create();
        $otherList = LinkList::factory()->for($otherUser)->create(['visibility' => ModelAttribute::VISIBILITY_PRIVATE]);

        $this->patchJson('api/v2/bulk/lists', [
            'models' => [1, 2, 3, 4],
            'visibility' => null,
        ])->assertJsonCount(4);

        array_walk($lists, fn ($list) => $list->refresh());

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $lists[0]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $lists[1]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $lists[2]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $otherList->visibility);
    }

    public function test_lists_edit_skips_visible_lists_owned_by_other_users(): void
    {
        Log::shouldReceive('warning')->times(2);
        $otherUser = User::factory()->create();
        $otherPublicList = LinkList::factory()->for($otherUser)->create();
        $otherInternalList = LinkList::factory()->for($otherUser)->create([
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $this->patchJson('api/v2/bulk/lists', [
            'models' => [$otherPublicList->id, $otherInternalList->id],
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ])->assertExactJson([null, null]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $otherPublicList->refresh()->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $otherInternalList->refresh()->visibility);
    }

    public function test_alternative_lists_edit(): void
    {
        Log::shouldReceive('warning')->once();
        $lists = $this->createTestLists($this->user);

        $otherUser = User::factory()->create();
        $otherList = LinkList::factory()->for($otherUser)->create(['visibility' => ModelAttribute::VISIBILITY_PRIVATE]);

        $this->patchJson('api/v2/bulk/lists', [
            'models' => [1, 2, 3, 4],
            'visibility' => 2,
        ])->assertJsonCount(4);

        array_walk($lists, fn ($list) => $list->refresh());

        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $lists[0]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $lists[1]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $lists[2]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $otherList->visibility);
    }

    public function test_tags_edit(): void
    {
        Log::shouldReceive('warning')->once();
        $tags = $this->createTestTags($this->user);

        $otherUser = User::factory()->create();
        $otherTag = Tag::factory()->for($otherUser)->create(['visibility' => ModelAttribute::VISIBILITY_PRIVATE]);

        $this->patchJson('api/v2/bulk/tags', [
            'models' => [1, 2, 3, 4],
            'visibility' => null,
        ])->assertJsonCount(4);

        array_walk($tags, fn ($tag) => $tag->refresh());

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $tags[0]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $tags[1]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $tags[2]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $otherTag->visibility);
    }

    public function test_tags_edit_skips_visible_tags_owned_by_other_users(): void
    {
        Log::shouldReceive('warning')->times(2);
        $otherUser = User::factory()->create();
        $otherPublicTag = Tag::factory()->for($otherUser)->create();
        $otherInternalTag = Tag::factory()->for($otherUser)->create([
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $this->patchJson('api/v2/bulk/tags', [
            'models' => [$otherPublicTag->id, $otherInternalTag->id],
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ])->assertExactJson([null, null]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $otherPublicTag->refresh()->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $otherInternalTag->refresh()->visibility);
    }

    public function test_alternative_tags_edit(): void
    {
        Log::shouldReceive('warning')->once();
        $tags = $this->createTestTags($this->user);

        $otherUser = User::factory()->create();
        $otherTag = Tag::factory()->for($otherUser)->create(['visibility' => ModelAttribute::VISIBILITY_PRIVATE]);

        $this->patchJson('api/v2/bulk/tags', [
            'models' => [1, 2, 3, 4],
            'visibility' => 2,
        ])->assertJsonCount(4);

        array_walk($tags, fn ($tag) => $tag->refresh());

        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $tags[0]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $tags[1]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_INTERNAL, $tags[2]->visibility);
        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $otherTag->visibility);
    }

    public function test_deletion()
    {
        Log::shouldReceive('warning')->times(3);
        $otherUser = User::factory()->create();

        $links = $this->createTestLinks($this->user);
        $otherLink = Link::factory()->for($otherUser)->create();
        $lists = $this->createTestLists($this->user);
        $otherList = LinkList::factory()->for($otherUser)->create();
        $tags = $this->createTestTags($this->user);
        $otherTag = Tag::factory()->for($otherUser)->create();

        $this->deleteJson('api/v2/bulk/delete', [
            'models' => [1, 2, 4],
            'type' => 'links',
        ])->assertJsonCount(3)->assertJson([
            1 => true,
            2 => true,
            4 => false,
        ]);

        array_walk($links, fn ($link) => $link->refresh());
        $this->assertNotNull($links[0]->deleted_at);
        $this->assertNotNull($links[1]->deleted_at);
        $this->assertNull($otherLink->deleted_at);

        $this->deleteJson('api/v2/bulk/delete', [
            'models' => [1, 2, 4],
            'type' => 'lists',
        ])->assertJsonCount(3)->assertJson([
            1 => true,
            2 => true,
            4 => false,
        ]);

        array_walk($lists, fn ($list) => $list->refresh());
        $this->assertNotNull($lists[0]->deleted_at);
        $this->assertNotNull($lists[1]->deleted_at);
        $this->assertNull($otherList->deleted_at);

        $this->deleteJson('api/v2/bulk/delete', [
            'models' => [1, 2, 4],
            'type' => 'tags',
        ])->assertJsonCount(3)->assertJson([
            1 => true,
            2 => true,
            4 => false,
        ]);

        array_walk($tags, fn ($tag) => $tag->refresh());
        $this->assertNotNull($tags[0]->deleted_at);
        $this->assertNotNull($tags[1]->deleted_at);
        $this->assertNull($otherTag->deleted_at);
    }

    /*
     * Tests for system tokens
     */

    public function test_links_edit_by_system_without_permission(): void
    {
        $link = Link::factory()->for(User::getSystemUser())->create([
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        Sanctum::actingAs(User::getSystemUser(), [ApiToken::ABILITY_SYSTEM_ACCESS, ApiToken::ABILITY_LINKS_READ]);

        $this->patchJson('api/v2/bulk/links', [
            'models' => [$link->id],
            'tags' => [],
            'tags_mode' => 'replace',
            'lists' => [],
            'lists_mode' => 'replace',
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ])->assertJsonMissing(['url' => $link->url]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $link->refresh()->visibility);
    }

    public function test_links_edit_by_system_without_private_access(): void
    {
        $link = Link::factory()->for(User::getSystemUser())->create([
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        Sanctum::actingAs(User::getSystemUser(), [
            ApiToken::ABILITY_SYSTEM_ACCESS,
            ApiToken::ABILITY_LINKS_READ,
            ApiToken::ABILITY_LINKS_UPDATE,
        ]);

        $this->patchJson('api/v2/bulk/links', [
            'models' => [$link->id],
            'tags' => [],
            'tags_mode' => 'replace',
            'lists' => [],
            'lists_mode' => 'replace',
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ])->assertJsonMissing(['url' => $link->url]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $link->refresh()->visibility);
    }

    public function test_links_edit_by_system_with_permission(): void
    {
        $link = Link::factory()->for(User::getSystemUser())->create([
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        Sanctum::actingAs(User::getSystemUser(), [
            ApiToken::ABILITY_SYSTEM_ACCESS,
            ApiToken::ABILITY_SYSTEM_ACCESS_PRIVATE,
            ApiToken::ABILITY_LINKS_READ,
            ApiToken::ABILITY_LINKS_UPDATE,
        ]);

        $this->patchJson('api/v2/bulk/links', [
            'models' => [$link->id],
            'tags' => [],
            'tags_mode' => 'replace',
            'lists' => [],
            'lists_mode' => 'replace',
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ])->assertOk();

        $this->assertEquals(ModelAttribute::VISIBILITY_PUBLIC, $link->refresh()->visibility);
    }

    public function test_lists_edit_by_system_without_permission(): void
    {
        $list = LinkList::factory()->for(User::getSystemUser())->create([
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        Sanctum::actingAs(User::getSystemUser(), [ApiToken::ABILITY_SYSTEM_ACCESS, ApiToken::ABILITY_LISTS_READ]);

        $this->patchJson('api/v2/bulk/lists', [
            'models' => [$list->id],
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ])->assertJsonMissing(['name' => $list->name]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $list->refresh()->visibility);
    }

    public function test_tags_edit_by_system_without_permission(): void
    {
        $tag = Tag::factory()->for(User::getSystemUser())->create([
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        Sanctum::actingAs(User::getSystemUser(), [ApiToken::ABILITY_SYSTEM_ACCESS, ApiToken::ABILITY_TAGS_READ]);

        $this->patchJson('api/v2/bulk/tags', [
            'models' => [$tag->id],
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ])->assertJsonMissing(['name' => $tag->name]);

        $this->assertEquals(ModelAttribute::VISIBILITY_PRIVATE, $tag->refresh()->visibility);
    }

    public function test_deletion_by_system_without_permission(): void
    {
        $systemUser = User::getSystemUser();
        $link = Link::factory()->for($systemUser)->create();
        $list = LinkList::factory()->for($systemUser)->create();
        $tag = Tag::factory()->for($systemUser)->create();
        Sanctum::actingAs($systemUser, [
            ApiToken::ABILITY_SYSTEM_ACCESS,
            ApiToken::ABILITY_LINKS_READ,
            ApiToken::ABILITY_LISTS_READ,
            ApiToken::ABILITY_TAGS_READ,
        ]);

        $this->deleteJson('api/v2/bulk/delete', ['models' => [$link->id], 'type' => 'links']);
        $this->deleteJson('api/v2/bulk/delete', ['models' => [$list->id], 'type' => 'lists']);
        $this->deleteJson('api/v2/bulk/delete', ['models' => [$tag->id], 'type' => 'tags']);

        $this->assertNull($link->refresh()->deleted_at);
        $this->assertNull($list->refresh()->deleted_at);
        $this->assertNull($tag->refresh()->deleted_at);
    }

    public function test_deletion_by_system_without_private_access(): void
    {
        $link = Link::factory()->for(User::getSystemUser())->create([
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        Sanctum::actingAs(User::getSystemUser(), [
            ApiToken::ABILITY_SYSTEM_ACCESS,
            ApiToken::ABILITY_LINKS_READ,
            ApiToken::ABILITY_LINKS_DELETE,
        ]);

        $this->deleteJson('api/v2/bulk/delete', ['models' => [$link->id], 'type' => 'links']);

        $this->assertNull($link->refresh()->deleted_at);
    }

    public function test_deletion_by_system_with_permission(): void
    {
        $link = Link::factory()->for(User::getSystemUser())->create();
        Sanctum::actingAs(User::getSystemUser(), [
            ApiToken::ABILITY_SYSTEM_ACCESS,
            ApiToken::ABILITY_LINKS_READ,
            ApiToken::ABILITY_LINKS_DELETE,
        ]);

        $this->deleteJson('api/v2/bulk/delete', ['models' => [$link->id], 'type' => 'links'])
            ->assertOk()
            ->assertExactJson([$link->id => true]);

        $this->assertNotNull($link->refresh()->deleted_at);
    }

    protected function prepareLinkTestData(): array
    {
        $links = $this->createTestLinks($this->user);
        $this->createTestTags($this->user);
        $this->createTestLists($this->user);
        $links[0]->lists()->sync([1]);
        $links[0]->tags()->sync([1]);
        $links[1]->lists()->sync([1, 2]);
        $links[1]->tags()->sync([1, 2]);
        return $links;
    }
}
