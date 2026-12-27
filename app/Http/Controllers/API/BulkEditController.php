<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Models\Api\BulkDeleteRequest;
use App\Http\Requests\Models\Api\BulkEditLinksRequest;
use App\Http\Requests\Models\Api\BulkEditListsRequest;
use App\Http\Requests\Models\Api\BulkEditTagsRequest;
use App\Models\Api\ApiLink;
use App\Models\Api\ApiLinkList;
use App\Models\Api\ApiTag;
use App\Repositories\LinkRepository;
use App\Repositories\ListRepository;
use App\Repositories\TagRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class BulkEditController extends Controller
{
    public function updateLinks(BulkEditLinksRequest $request): JsonResponse
    {
        $models = $request->input('models');

        $results = LinkRepository::bulkUpdate($models, $request->input(), ApiLink::class);
        // Links that could not be updated are null
        $results->each(fn (?ApiLink $link) => $link?->loadVisibleTaxonomies($request->user()));

        return response()->json($results);
    }

    public function updateLists(BulkEditListsRequest $request): JsonResponse
    {
        $models = $request->input('models');

        $results = ListRepository::bulkUpdate($models, $request->input(), ApiLinkList::class);

        return response()->json($results);
    }

    public function updateTags(BulkEditTagsRequest $request): JsonResponse
    {
        $models = $request->input('models');

        $results = TagRepository::bulkUpdate($models, $request->input(), ApiTag::class);

        return response()->json($results);
    }

    public function delete(BulkDeleteRequest $request): JsonResponse
    {
        $type = $request->input('type');
        $formModels = $request->input('models');
        // API models are used so that the API policies check the abilities of system tokens
        $models = match ($type) {
            'links' => ApiLink::whereIn('id', $formModels)->get(),
            'lists' => ApiLinkList::whereIn('id', $formModels)->get(),
            'tags' => ApiTag::whereIn('id', $formModels)->get(),
        };

        $results = $models->mapWithKeys(function ($model) use ($type) {
            if (!auth()->user()->can('delete', $model)) {
                Log::warning('Could not delete ' . $type . ' ' . $model->id . ' during bulk deletion: Permission denied!');
                return [$model->id => false];
            }
            return match ($type) {
                'links' => [$model->id => LinkRepository::delete($model) === true],
                'lists' => [$model->id => ListRepository::delete($model) === true],
                'tags' => [$model->id => TagRepository::delete($model) === true],
            };
        });

        return response()->json($results);
    }
}
