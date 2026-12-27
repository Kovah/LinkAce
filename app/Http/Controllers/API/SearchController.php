<?php

namespace App\Http\Controllers\API;

use App\Enums\ApiToken;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\SearchesLinks;
use App\Http\Requests\SearchRequest;
use App\Models\Api\ApiLink;
use App\Models\Api\ApiLinkList;
use App\Models\Api\ApiTag;
use App\Models\Link;
use App\Search\SearchBackendManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    use SearchesLinks;

    /**
     * Search links with the help of the SearchesLinks trait, which offers the
     * same search features like in the web app:
     * - toggle searching by title
     * - toggle searching by description
     * - toggle searching private links only
     * - toggle searching broken links only
     * - search by lists
     * - search by tags
     * - order the results by various parameters
     *
     * @param SearchRequest $request
     * @return JsonResponse
     */
    public function searchLinks(SearchRequest $request): JsonResponse
    {
        $this->authorize('viewAny', ApiLink::class);

        $links = $this->searchLinkResults($request);

        // The search always loads the tags, but system tokens may only see them with the matching ability
        if ($request->user()->isSystemUser() && !$request->user()->tokenCan(ApiToken::ABILITY_TAGS_READ)) {
            $links->each(fn (Link $link) => $link->unsetRelation('tags'));
        }

        return response()->json($links);
    }

    /**
     * Search tags by query for usage in link editing. To catch as many as
     * possible tags for a query, a LIKE operation with `%[query]%` is run.
     * Tags are returned as a simple array with tag id => tag name pairs.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function searchByTags(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ApiTag::class);

        $tags = app(SearchBackendManager::class)->backend()->searchTags($request);

        return response()->json($tags);
    }

    /**
     * Search lists by query for usage in link editing. To catch as many as
     * possible lists for a query, a LIKE operation with `%[query]%` is run.
     * Tags are returned as a simple array with list id => list name pairs.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function searchByLists(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ApiLinkList::class);

        $tags = app(SearchBackendManager::class)->backend()->searchLists($request);

        return response()->json($tags);
    }
}
