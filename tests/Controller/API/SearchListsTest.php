<?php

namespace Tests\Controller\API;

use App\Enums\ApiToken;
use App\Enums\ModelAttribute;
use App\Models\LinkList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class SearchListsTest extends ApiTestCase
{
    use RefreshDatabase;

    public function test_unauthorized_request(): void
    {
        $this->getJson('api/v2/search/lists')->assertUnauthorized();
    }

    public function test_without_query(): void
    {
        $this->getJsonAuthorized('api/v2/search/lists')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_with_empty_query(): void
    {
        // This list must not be present in the results
        LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Scientific Articles',
        ]);

        $this->getJsonAuthorized('api/v2/search/lists?query=')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_with_multiple_results(): void
    {
        $list = LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Scientific Articles',
        ]);

        $list2 = LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Articles about Web Development',
        ]);

        // This list must not be present in the results
        LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Learning Theory Resources',
        ]);

        $url = sprintf('api/v2/search/lists?query=%s', 'articles');
        $this->getJsonAuthorized($url)
            ->assertOk()
            ->assertExactJson([
                $list->id => $list->name,
                $list2->id => $list2->name,
            ]);
    }

    public function test_with_short_query(): void
    {
        $list = LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Scientific Articles',
        ]);

        $list2 = LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Articles about Web Development',
        ]);

        // This list must not be present in the results
        LinkList::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Quantum Theories',
        ]);

        $url = sprintf('api/v2/search/lists?query=%s', 'ar');
        $this->getJsonAuthorized($url)
            ->assertOk()
            ->assertExactJson([
                $list->id => $list->name,
                $list2->id => $list2->name,
            ]);
    }

    /*
     * Tests for system tokens
     */

    public function test_search_by_system_without_permission(): void
    {
        LinkList::factory()->for(User::getSystemUser())->create(['name' => 'system-public-entry']);
        $this->createSystemToken();

        $this->getJsonAuthorized('api/v2/search/lists?query=system', useSystemToken: true)
            ->assertJsonMissing(['system-public-entry']);
    }

    public function test_search_by_system_without_private_access(): void
    {
        $public = LinkList::factory()->for(User::getSystemUser())->create(['name' => 'system-public-entry']);
        LinkList::factory()->for(User::getSystemUser())->create([
            'name' => 'system-private-entry',
            'visibility' => ModelAttribute::VISIBILITY_PRIVATE,
        ]);
        $this->createSystemToken([ApiToken::ABILITY_LISTS_READ]);

        $this->getJsonAuthorized('api/v2/search/lists?query=system', useSystemToken: true)
            ->assertOk()
            ->assertExactJson([$public->id => $public->name]);
    }
}
