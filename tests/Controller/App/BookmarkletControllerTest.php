<?php

namespace Tests\Controller\App;

use App\Actions\Fortify\ResetUserPassword;
use App\Enums\ModelAttribute;
use App\Models\Link;
use App\Models\LinkList;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookmarkletControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_bookmarklet_response(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('bookmarklet/add?u=https://example.com&t=Example%20Title');

        $response->assertOk()
            ->assertSee('https://example.com')
            ->assertSee('Example Title');
    }

    public function test_bookmarklet_with_existing_link(): void
    {
        Link::factory()->create([
            'url' => 'https://example.com/test',
        ]);

        $this->actingAs(User::notSystem()->first());

        $response = $this->get('bookmarklet/add?u=https://example.com/test&t=Example%20Title');

        $response->assertOk()->assertSee('A Link with that URL already exists.');
    }

    public function test_login_redirect_for_bookmarklet(): void
    {
        $response = $this->get('bookmarklet/add?u=https://example.com&t=Example%20Title');

        $response->assertRedirect('bookmarklet/login')
            ->assertSessionHas('bookmarklet.new_url', 'https://example.com')
            ->assertSessionHas('bookmarklet.new_title', 'Example Title');
    }

    public function test_valid_bookmarklet_with_tags_and_lists(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('bookmarklet/add?u=https://example.com&t=Example%20Title&tags=some%20%26%20tag&lists=a%20new%20list');

        $response->assertOk()
            ->assertSee('https://example.com')
            ->assertSee('Example Title')
            ->assertSee('some & tag')
            ->assertSee('a new list')
        ;
    }

    public function test_bookmarklet_does_not_show_private_link_of_another_user(): void
    {
        $otherUser = User::factory()->create();

        Link::factory()->create([
            'user_id' => $otherUser->id,
            'url' => 'https://example.com/private',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        $currentUser = User::factory()->create();
        $this->actingAs($currentUser);

        $response = $this->get('bookmarklet/add?u=https://example.com/private&t=Title');

        $response->assertOk()
            ->assertSee('/links/0/edit');
    }

    public function test_bookmarklet_does_not_show_deleted_public_link_of_another_user(): void
    {
        $otherUser = User::factory()->create();

        $deletedLink = Link::factory()->create([
            'user_id' => $otherUser->id,
            'url' => 'https://example.com/deleted',
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ]);
        $deletedLink->delete();

        $currentUser = User::factory()->create();
        $this->actingAs($currentUser);

        $response = $this->get('bookmarklet/add?u=https://example.com/deleted&t=Title');

        $response->assertOk()
            ->assertSee('/links/0/edit')
            ->assertDontSee('/links/' . $deletedLink->id . '/edit')
            ->assertDontSee('name="id" class="link-exists-restore-id" value="' . $deletedLink->id . '"', false);
    }

    public function test_bookmarklet_rejects_session_after_password_reset(): void
    {
        $user = User::factory()->create();
        $privateTag = Tag::factory()->for($user)->create([
            'name' => 'my-private-tag',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);

        $this->actingAs($user)->get('bookmarklet/add?u=https://example.com')->assertOk()->assertSee($privateTag->name);

        // The password is reset from another session
        (new ResetUserPassword())->reset($user, [
            'password' => 'newPassword',
            'password_confirmation' => 'newPassword',
        ]);

        $this->get('bookmarklet/add?u=https://example.com')->assertDontSee($privateTag->name);
        $this->assertGuest();
    }

    // GHSA-mrf7-6gj3-3q97
    public function test_bookmarklet_rejects_blocked_user_with_existing_session(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user)->get('bookmarklet/add?u=https://example.com')->assertOk();

        // The user is blocked from another session, and internal items are added afterwards
        $user->blocked_at = now();
        $user->save();

        LinkList::factory()->for($otherUser)->create([
            'name' => 'my-internal-list',
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);
        Tag::factory()->for($otherUser)->create([
            'name' => 'my-internal-tag',
            'visibility' => ModelAttribute::VISIBILITY_INTERNAL,
        ]);

        $this->get('dashboard')->assertForbidden();

        $this->get('bookmarklet/add?u=https://example.com')
            ->assertForbidden()
            ->assertDontSee('my-internal-list')
            ->assertDontSee('my-internal-tag');
    }
}
