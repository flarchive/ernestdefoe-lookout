<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Listener;

use ErnestDefoe\Lookout\Support\PlanReconciler;
use Flarum\User\Event\GroupsChanged;
use Illuminate\Database\QueryException;
use Psr\Log\LoggerInterface;

/**
 * A member gained or lost a group (the Client Area granting or removing Lookout Pro, an admin
 * editing groups): apply their plan now instead of at the next hourly run. Never blocks the
 * group change itself: if Lookout's database is down, the hourly run catches up.
 */
class ApplyPlanOnGroupsChanged
{
    public function __construct(private readonly PlanReconciler $reconciler, private readonly LoggerInterface $log)
    {
    }

    public function handle(GroupsChanged $event): void
    {
        try {
            $this->reconciler->run([(int) $event->user->id]);
        } catch (QueryException|\PDOException $e) {
            $this->log->warning('Lookout: plan not applied on group change (database unreachable), the hourly run will', ['user' => $event->user->id]);
        }
    }
}
