<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Access;

use ErnestDefoe\Lookout\Model\Relay;
use ErnestDefoe\Lookout\Support\Plan;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

/** The owner manages their relay; Lookout staff may also change (revoke) or delete any relay. */
class RelayPolicy extends AbstractPolicy
{
    public function edit(User $actor, Relay $relay): string
    {
        $owner = ! $actor->isGuest() && $relay->user_id === $actor->id && $actor->hasPermission('ernestdefoe-lookout.use');

        return $owner || Plan::isStaff($actor) ? $this->allow() : $this->deny();
    }

    public function delete(User $actor, Relay $relay): string
    {
        return (! $actor->isGuest() && $relay->user_id === $actor->id) || Plan::isStaff($actor) ? $this->allow() : $this->deny();
    }
}
