<?php

namespace App\Models\Api;

use App\Enums\ApiToken;
use App\Models\Link;
use App\Models\User;

class ApiLink extends Link
{
    public $table = 'links';

    /**
     * Load the lists and tags the given user may see in an API response.
     * System tokens without the corresponding read ability do not get the relation at all,
     * as an empty value would suggest that the link has no lists or tags.
     */
    public function loadVisibleTaxonomies(User $user): static
    {
        $privateSystemAccess = $user->tokenCan(ApiToken::ABILITY_SYSTEM_ACCESS_PRIVATE);

        $readAbilities = [
            'lists' => ApiToken::ABILITY_LISTS_READ,
            'tags' => ApiToken::ABILITY_TAGS_READ,
        ];

        foreach ($readAbilities as $relation => $ability) {
            if ($user->isSystemUser() && !$user->tokenCan($ability)) {
                $this->unsetRelation($relation);
                continue;
            }

            $this->load([
                $relation => fn ($query) => $query->visibleForUser(privateSystemAccess: $privateSystemAccess),
            ]);
        }

        return $this;
    }
}
