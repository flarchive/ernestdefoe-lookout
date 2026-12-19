<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Access;

use ErnestDefoe\Lookout\Model\LookoutModel;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

/**
 * Lookout records belong to the member who made them: only they may change or delete them, and
 * only while they may still use Lookout (a member who loses the permission can't re-arm monitors).
 * Everyone else is refused; the visibility scope already hides the records from them.
 */
class OwnerPolicy extends AbstractPolicy
{
    public function edit(User $actor, LookoutModel $model): string
    {
        return $this->ownerMayUse($actor, $model) ? $this->allow() : $this->deny();
    }

    public function delete(User $actor, LookoutModel $model): string
    {
        // deleting your own data never needs the use permission
        return ! $actor->isGuest() && $model->getAttribute('user_id') === $actor->id ? $this->allow() : $this->deny();
    }

    private function ownerMayUse(User $actor, LookoutModel $model): bool
    {
        return ! $actor->isGuest() && $model->getAttribute('user_id') === $actor->id && $actor->hasPermission('ernestdefoe-lookout.use');
    }
}
