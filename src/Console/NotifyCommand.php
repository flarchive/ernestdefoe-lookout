<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Console;

use ErnestDefoe\Lookout\Model\Monitor;
use ErnestDefoe\Lookout\Notification\AlertBlueprint;
use ErnestDefoe\Lookout\Support\Val;
use Flarum\Notification\NotificationSyncer;
use Flarum\User\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Psr\Log\LoggerInterface;

/**
 * Turns the checker's queued alerts (lookout_outbox, mail_at null) into forum notifications
 * and emails. Scheduled every minute. Discord and webhooks are sent by the checker itself.
 *
 * Storm control: at most 10 alerts per member per run; older rows (> 6 h) are marked and
 * skipped, so an outage of the forum doesn't end in a flood of stale mail.
 */
class NotifyCommand extends Command
{
    protected $signature = 'lookout:notify';

    protected $description = 'Send Lookout alerts as forum notifications and emails.';

    public function handle(NotificationSyncer $notifications, Cache $cache, LoggerInterface $log): int
    {
        $store = $cache->getStore();
        $lock = $store instanceof \Illuminate\Contracts\Cache\LockProvider ? $store->lock('lookout:notify', 120) : null;
        if ($lock !== null && $lock->get() === false) {
            return self::SUCCESS;
        }

        try {
            return $this->send($notifications, $log);
        } finally {
            $lock?->release();
        }
    }

    private function send(NotificationSyncer $notifications, LoggerInterface $log): int
    {
        $db = (new Monitor())->getConnection();
        $now = microtime(true);
        $db->table('lookout_outbox')->whereNull('mail_at')->where('created_at', '<', $now - 6 * 3600)->update(['mail_at' => $now]);

        $rows = $db->table('lookout_outbox')->whereNull('mail_at')->where('user_id', '>', 0)
            ->orderBy('id')->limit(500)->get(['id', 'monitor_id', 'user_id', 'event', 'payload', 'created_at']);
        if ($rows->isEmpty()) {
            return self::SUCCESS;
        }
        $monitors = Monitor::query()->whereIn('id', $rows->pluck('monitor_id')->filter()->unique()->all())->get()->keyBy('id');
        $users = User::query()->whereIn('id', $rows->pluck('user_id')->unique()->all())->get()->keyBy('id');

        $perUser = [];
        $sent = 0;
        $done = [];
        foreach ($rows as $r) {
            $done[] = Val::int($r->id);
            $monitorId = Val::int($r->monitor_id);
            $userId = Val::int($r->user_id);
            $event = Val::str($r->event);
            $monitor = $monitors->get($monitorId);
            $user = $users->get($userId);
            $perUser[$userId] = ($perUser[$userId] ?? 0) + 1;
            // the monitor must still be this member's: an alert never reaches anyone else
            if (! $monitor instanceof Monitor || ! $user instanceof User || $monitor->user_id !== $userId
                || $perUser[$userId] > 10 || ! in_array($event, AlertBlueprint::EVENTS, true)) {
                continue;
            }

            try {
                $payload = Val::map(json_decode(Val::str($r->payload), true));
                $notifications->sync(new AlertBlueprint($user, $monitor, $event, $payload, Val::float($r->created_at)), [$user]);
                $sent++;
            } catch (\Throwable $e) {
                // one bad row must not block every alert after it: log it and move on (it is marked below)
                $log->error('lookout: alert '.Val::int($r->id).' failed', ['exception' => $e]);
                $this->error('lookout: alert '.Val::int($r->id).' failed: '.$e->getMessage());
            }
        }
        foreach (array_chunk($done, 200) as $ids) {
            $db->table('lookout_outbox')->whereIn('id', $ids)->update(['mail_at' => microtime(true)]);
        }
        $this->info("lookout: $sent alert(s) sent");

        return self::SUCCESS;
    }
}
