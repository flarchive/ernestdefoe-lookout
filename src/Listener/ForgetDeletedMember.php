<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Listener;

use ErnestDefoe\Lookout\Support\MemberData;
use Flarum\User\Event\Deleted;
use Psr\Log\LoggerInterface;

/**
 * A deleted account takes all its Lookout data with it: monitors (the checker stops checking them
 * at its next reload, within 30 seconds), alert places, status pages, domains and relays.
 *
 * Never blocks the deletion itself: if Lookout's database is unreachable, the daily `lookout:prune`
 * finds the member gone and erases them then.
 */
class ForgetDeletedMember
{
    public function __construct(private readonly MemberData $data, private readonly LoggerInterface $log)
    {
    }

    public function handle(Deleted $event): void
    {
        try {
            $this->data->erase((int) $event->user->id);
        } catch (\Throwable $e) {
            $this->log->warning('Lookout: data of a deleted member not erased yet (database unreachable), the daily prune will', ['user' => $event->user->id, 'error' => $e->getMessage()]);
        }
    }
}
