<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use ErnestDefoe\Lookout\Api\ChannelResource;
use ErnestDefoe\Lookout\Model\Monitor;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Everything Lookout holds about one member, in one place: erased when their account is deleted
 * (Listener\ForgetDeletedMember) or erased through flarum/gdpr (Gdpr\LookoutData), exported through
 * flarum/gdpr, and swept daily (Console\PruneCommand) for anything a deletion missed.
 *
 * Lookout's tables live on the `lookout` connection (its own database in production), so they are
 * never joined to `users` in SQL: forum users are looked up separately, by id.
 */
class MemberData
{
    /** tables keyed by monitor_id, all emptied when a monitor goes */
    public const MONITOR_TABLES = ['lookout_state', 'lookout_heartbeats', 'lookout_icons', 'lookout_incidents', 'lookout_maintenance',
        'lookout_checks', 'lookout_hourly', 'lookout_relay_votes', 'lookout_outbox'];

    /** tables keyed by user_id */
    public const USER_TABLES = ['lookout_monitors', 'lookout_domains', 'lookout_channels', 'lookout_custom_domains', 'lookout_status_pages', 'lookout_relays', 'lookout_outbox'];

    /** hourly totals older than this are purged */
    public const HOURLY_KEEP_DAYS = 400;

    public function __construct(private readonly SecretBox $box)
    {
    }

    public function db(): ConnectionInterface
    {
        return (new Monitor())->getConnection();
    }

    /** Delete every Lookout row of this member. The checker drops their monitors at its next reload (30 s). */
    public function erase(int $userId): void
    {
        $db = $this->db();
        $db->transaction(function () use ($db, $userId): void {
            $this->forgetMonitors(array_values($db->table('lookout_monitors')->where('user_id', $userId)->pluck('id')->map(fn ($id) => Val::int($id))->all()));
            $relays = $db->table('lookout_relays')->where('user_id', $userId)->pluck('id')->all();
            if ($relays !== []) {
                $db->table('lookout_relay_votes')->whereIn('relay_id', $relays)->delete();
            }
            foreach (self::USER_TABLES as $table) {
                $db->table($table)->where('user_id', $userId)->delete();
            }
        });
    }

    /**
     * Delete the history of these monitors (not the monitor rows themselves).
     *
     * @param list<int> $ids
     */
    public function forgetMonitors(array $ids): void
    {
        $db = $this->db();
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (self::MONITOR_TABLES as $table) {
                $db->table($table)->whereIn('monitor_id', $chunk)->delete();
            }
        }
    }

    /**
     * The member's Lookout data for an export: monitors, domains, alert places (masked: a webhook
     * link is a secret), status pages, relays and incidents. Never tokens, keys or secrets.
     *
     * @return array<string, array<int, array<array-key, mixed>>>
     */
    public function export(int $userId): array
    {
        $db = $this->db();
        $monitors = $db->table('lookout_monitors')->where('user_id', $userId)->orderBy('id')
            ->get(['id', 'type', 'name', 'url', 'tcp_host', 'tcp_port', 'interval_s', 'keyword', 'paused', 'community', 'verified_at', 'created_at']);
        $names = $monitors->pluck('name', 'id')->all();

        return [
            'monitors' => $monitors->map(fn ($m) => (array) $m)->values()->all(),
            'domains' => $db->table('lookout_domains')->where('user_id', $userId)->orderBy('id')
                ->get(['domain', 'method', 'status', 'verified_at', 'created_at'])->map(fn ($d) => (array) $d)->values()->all(),
            'alert_places' => $db->table('lookout_channels')->where('user_id', $userId)->orderBy('id')
                ->get(['type', 'label', 'target_enc', 'enabled', 'created_at'])
                ->map(fn ($c) => ['type' => $c->type, 'label' => $c->label, 'address' => ChannelResource::mask($this->box->open(Val::str($c->target_enc)) ?? ''),
                    'enabled' => (bool) $c->enabled, 'created_at' => $c->created_at])->values()->all(),
            'status_pages' => $db->table('lookout_status_pages')->where('user_id', $userId)->orderBy('id')
                ->get(['slug', 'title', 'description', 'is_public', 'monitor_ids', 'created_at'])->map(fn ($p) => (array) $p)->values()->all(),
            // where each monitor's site icon came from (the image itself is a copy of the site's own)
            'site_icons' => $names === [] ? [] : $db->table('lookout_icons')->whereIn('monitor_id', array_keys($names))->whereNotNull('source')->orderBy('monitor_id')
                ->get(['monitor_id', 'source', 'fetched_at'])->map(fn ($i) => ['monitor' => $names[Val::int($i->monitor_id)] ?? '', 'source' => $i->source, 'fetched_at' => $i->fetched_at])->values()->all(),
            'custom_domains' => $db->table('lookout_custom_domains')->where('user_id', $userId)->orderBy('id')
                ->get(['host', 'state', 'cert_expires', 'created_at'])->map(fn ($d) => (array) $d)->values()->all(),
            'relays' => $db->table('lookout_relays')->where('user_id', $userId)->orderBy('id')
                ->get(['url', 'country', 'status', 'last_hello_at', 'created_at'])->map(fn ($r) => (array) $r)->values()->all(),
            'incidents' => $names === [] ? [] : $db->table('lookout_incidents')->whereIn('monitor_id', array_keys($names))->orderBy('id')
                ->get(['monitor_id', 'started_at', 'ended_at', 'error', 'detail', 'confirmed'])
                ->map(fn ($i) => ['monitor' => $names[Val::int($i->monitor_id)] ?? '', 'started_at' => gmdate('c', Val::int($i->started_at)),
                    'ended_at' => $i->ended_at === null ? null : gmdate('c', Val::int($i->ended_at)), 'error' => $i->error,
                    'detail' => $i->detail, 'confirmed' => (bool) $i->confirmed])->values()->all(),
        ];
    }

    /**
     * The daily sweep: hourly totals past HOURLY_KEEP_DAYS, history of monitors that no longer exist
     * (a check in flight while one was deleted), and members who no longer exist (an account deleted
     * while Lookout's database was unreachable).
     *
     * @return array{hourly: int, orphans: int, members: int}
     */
    public function prune(?\DateTimeImmutable $now = null): array
    {
        $db = $this->db();
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $cutoff = $now->modify('-'.self::HOURLY_KEEP_DAYS.' days')->format('Y-m-d H:i:s');
        $hourly = 0;
        // per monitor, so each delete is a range on the (monitor_id, hour) primary key, never a table scan
        $db->table('lookout_monitors')->orderBy('id')->select('id')->chunk(500, function ($rows) use ($db, $cutoff, &$hourly): void {
            $hourly += $db->table('lookout_hourly')->whereIn('monitor_id', $rows->pluck('id')->all())->where('hour', '<', $cutoff)->delete();
        });

        $orphans = 0;
        $live = $db->table('lookout_monitors')->select('id');
        // lookout_checks is left out: its rows age out within 2 days (partitions), and it is the big table
        foreach (array_diff(self::MONITOR_TABLES, ['lookout_checks']) as $table) {
            $orphans += $db->table($table)->whereNotNull('monitor_id')->whereNotIn('monitor_id', $live)->delete();
        }
        $orphans += $db->table('lookout_relay_votes')->whereNotIn('relay_id', $db->table('lookout_relays')->select('id'))->delete();

        $owners = [];
        foreach (self::USER_TABLES as $table) {
            foreach ($db->table($table)->whereNotNull('user_id')->distinct()->pluck('user_id') as $id) {
                $owners[Val::int($id)] = true;
            }
        }
        $gone = [];
        foreach (array_chunk(array_keys($owners), 500) as $chunk) {
            $gone = array_merge($gone, array_diff($chunk, User::query()->whereIn('id', $chunk)->pluck('id')->map(fn ($id) => Val::int($id))->all()));
        }
        // Every owner "gone" at once means the forum lookup is wrong (another database), not a mass deletion.
        if (count($gone) > 5 && count($gone) === count($owners)) {
            throw new \RuntimeException('Lookout prune: none of the '.count($owners).' owners exist on this forum; refusing to erase them');
        }
        foreach ($gone as $id) {
            $this->erase($id);
        }

        return ['hourly' => Val::int($hourly), 'orphans' => $orphans, 'members' => count($gone)];
    }
}
