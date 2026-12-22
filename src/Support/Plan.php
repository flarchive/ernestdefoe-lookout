<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use Carbon\Carbon;
use ErnestDefoe\Lookout\LookoutConfig;
use Flarum\Group\Group;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * What a member may do, by tier. Every number comes from LookoutConfig::limit().
 *   staff: our own sites, no plan limits (permission ernestdefoe-lookout.staff)
 *   pro:   permission ernestdefoe-lookout.pro, given to the group the Client Area grants for
 *          Lookout Pro and the Everything bundle (or added by hand)
 *   new:   a free account under new_account_days old
 *   free:  everyone else.
 */
class Plan
{
    public const STAFF = 'staff';
    public const PRO = 'pro';
    public const FREE = 'free';
    public const NEW = 'new';

    public function __construct(
        private readonly LookoutConfig $config,
        private readonly ConnectionInterface $db,
    ) {
    }

    public static function isStaff(User $actor): bool
    {
        return ! $actor->isGuest() && $actor->hasPermission('ernestdefoe-lookout.staff');
    }

    public function tier(User $actor): string
    {
        if (self::isStaff($actor)) {
            return self::STAFF;
        }
        if (! $actor->isGuest() && $actor->hasPermission('ernestdefoe-lookout.pro')) {
            return self::PRO;
        }

        return $this->isNew($actor->joined_at) ? self::NEW : self::FREE;
    }

    /**
     * The tier of many members at once, in three queries whatever their number (the plan job).
     *
     * @param list<int> $userIds
     * @return array<int, string>
     */
    public function tiersFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $grants = $this->db->table('group_permission')
            ->whereIn('permission', ['ernestdefoe-lookout.staff', 'ernestdefoe-lookout.pro'])
            ->get(['group_id', 'permission']);
        $groupsOf = [self::STAFF => [Group::ADMINISTRATOR_ID], self::PRO => []];
        foreach ($grants as $g) {
            $groupsOf[$g->permission === 'ernestdefoe-lookout.staff' ? self::STAFF : self::PRO][] = Val::int($g->group_id);
        }
        // Member-wide grants (group 3 = every registered account) apply to all
        $memberWide = [self::STAFF => in_array(Group::MEMBER_ID, $groupsOf[self::STAFF], true), self::PRO => in_array(Group::MEMBER_ID, $groupsOf[self::PRO], true)];

        $member = [];
        foreach ($this->db->table('group_user')->whereIn('user_id', $userIds)
            ->whereIn('group_id', array_merge($groupsOf[self::STAFF], $groupsOf[self::PRO]))
            ->get(['user_id', 'group_id']) as $row) {
            $member[Val::int($row->user_id)][] = Val::int($row->group_id);
        }
        $joined = $this->db->table('users')->whereIn('id', $userIds)->pluck('joined_at', 'id');

        $tiers = [];
        foreach ($userIds as $id) {
            $groups = $member[$id] ?? [];
            $tiers[$id] = match (true) {
                $memberWide[self::STAFF] || array_intersect($groups, $groupsOf[self::STAFF]) !== [] => self::STAFF,
                $memberWide[self::PRO] || array_intersect($groups, $groupsOf[self::PRO]) !== [] => self::PRO,
                $this->isNew($joined[$id] ?? null) => self::NEW,
                default => self::FREE,
            };
        }

        return $tiers;
    }

    public function maxMonitors(User $actor): int
    {
        return $this->monitorsFor($this->tier($actor));
    }

    public function minInterval(User $actor): int
    {
        return $this->intervalFor($this->tier($actor));
    }

    public function maxStatusPages(User $actor): int
    {
        return $this->config->limit(match ($this->tier($actor)) {
            self::STAFF => 'staff_status_pages',
            self::PRO => 'pro_status_pages',
            default => 'status_pages',
        });
    }

    public function monitorsFor(string $tier): int
    {
        return $this->config->limit(match ($tier) {
            self::STAFF => 'staff_monitors',
            self::PRO => 'pro_monitors',
            self::NEW => 'new_account_monitors',
            default => 'free_monitors',
        });
    }

    public function intervalFor(string $tier): int
    {
        return $this->config->limit(match ($tier) {
            self::STAFF => 'staff_interval',
            self::PRO => 'pro_interval',
            default => 'free_interval',
        });
    }

    private function isNew(mixed $joined): bool
    {
        if (! $joined instanceof \DateTimeInterface) {
            $joined = Val::str($joined);
            if ($joined === '') {
                return false;
            }
        }

        return Carbon::parse($joined)->gt(Carbon::now()->subDays($this->config->limit('new_account_days')));
    }
}
