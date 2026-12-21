<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Access;

use ErnestDefoe\Lookout\Support\Plan;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Relays are their owner's, like every Lookout record, except that Lookout staff see them all:
 * staff must be able to revoke any relay at once (a key that leaked, a forum misbehaving).
 */
class ScopeRelays
{
    /** @param Builder<\Illuminate\Database\Eloquent\Model> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if (Plan::isStaff($actor)) {
            return;
        }
        (new ScopeOwn())($actor, $query);
    }
}
