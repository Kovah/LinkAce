<?php

namespace Tests\Models;

use App\Enums\ModelAttribute;
use App\Models\Link;
use App\Models\LinkList;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for GHSA-567m-2hxr-xxxm: the detail pages of links, lists
 * and tags show the complete audit history to everyone who can view the item.
 * Values from the time when the item was private must not be visible to other
 * users after the item was shared.
 */
class PrivateHistoryLeakTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->viewer = User::factory()->create();

        $this->actingAs($this->owner);
    }

    public function test_link_history_does_not_leak_former_private_values(): void
    {
        $link = $this->createSharedLink();

        $this->actingAs($this->viewer)
            ->get('links/' . $link->id)
            ->assertOk()
            ->assertSee('https://shared-link.com')
            ->assertDontSee('former-private-url')
            ->assertDontSee('former-private-title')
            ->assertDontSee('former-private-description');
    }

    public function test_link_history_does_not_leak_values_changed_before_sharing(): void
    {
        // The value is replaced while the link is still private, and the link is shared in a second step
        $link = Link::factory()->for($this->owner)->create([
            'title' => 'former-private-title',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        $link->update(['title' => 'Shared title']);
        $link->update(['visibility' => ModelAttribute::VISIBILITY_INTERNAL]);

        $this->actingAs($this->viewer)
            ->get('links/' . $link->id)
            ->assertOk()
            ->assertSee('Shared title')
            ->assertDontSee('former-private-title');
    }

    public function test_list_history_does_not_leak_former_private_values(): void
    {
        $list = $this->createSharedList();

        $this->actingAs($this->viewer)
            ->get('lists/' . $list->id)
            ->assertOk()
            ->assertSee('Shared list')
            ->assertDontSee('former-private-name')
            ->assertDontSee('former-private-description');
    }

    public function test_tag_history_does_not_leak_former_private_values(): void
    {
        $tag = $this->createSharedTag();

        $this->actingAs($this->viewer)
            ->get('tags/' . $tag->id)
            ->assertOk()
            ->assertSee('shared-tag')
            ->assertDontSee('former-private-name');
    }

    public function test_owner_still_sees_the_complete_history(): void
    {
        $link = $this->createSharedLink();
        $list = $this->createSharedList();
        $tag = $this->createSharedTag();

        $this->get('links/' . $link->id)->assertOk()->assertSee('former-private-title');
        $this->get('lists/' . $list->id)->assertOk()->assertSee('former-private-name');
        $this->get('tags/' . $tag->id)->assertOk()->assertSee('former-private-name');
    }

    private function createSharedLink(): Link
    {
        $link = Link::factory()->for($this->owner)->create([
            'url' => 'https://example.com/former-private-url',
            'title' => 'former-private-title',
            'description' => 'former-private-description',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        $link->update([
            'url' => 'https://shared-link.com',
            'title' => 'Shared title',
            'description' => 'Shared description',
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        return $link;
    }

    private function createSharedList(): LinkList
    {
        $list = LinkList::factory()->for($this->owner)->create([
            'name' => 'former-private-name',
            'description' => 'former-private-description',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        $list->update([
            'name' => 'Shared list',
            'description' => 'Shared description',
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        return $list;
    }

    private function createSharedTag(): Tag
    {
        $tag = Tag::factory()->for($this->owner)->create([
            'name' => 'former-private-name',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        $tag->update([
            'name' => 'shared-tag',
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        return $tag;
    }
}
