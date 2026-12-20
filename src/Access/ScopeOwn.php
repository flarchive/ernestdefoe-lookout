<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Access;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lookout rows are private to their owner: no one else, admins included, sees a member's
 * monitors, domains, channels or pages through the API. (Admins have the database.).
 */
class ScopeOwn
{
    /** @param Builder<\Illuminate\Database\Eloquent\Model> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if ($actor->isGuest()) {
            $query->whereIn($query->getModel()->getQualifiedKeyName(), []); // guests see nothing

            return;
        }
        $query->where($query->getModel()->getTable().'.user_id', $actor->id);
    }
}
