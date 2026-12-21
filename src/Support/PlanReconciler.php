<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use ErnestDefoe\Lookout\Model\Monitor;

/**
 * Brings members' monitors in line with their plan, both ways, and never deletes anything.
 * Over the plan's monitor limit: the newest running monitors are plan-paused (the oldest keep
 * running). Faster than the plan allows: the interval is raised to the plan's floor and the
 * member's own choice kept in chosen_interval_s. Back on a bigger plan: plan-paused monitors
 * resume and chosen intervals return. A monitor the member paused themselves is left alone.
 * Queries: three for the tiers plus one read, then one UPDATE per kind of change and interval.
 */
class PlanReconciler
{
    public function __construct(private readonly Plan $plan, private readonly CustomDomains $domains)
    {
    }

    /**
     * @param list<int>|null $userIds only these members (null = every member with a monitor)
     * Custom status domains follow the plan too (CustomDomains::applyPlans): one more read, and the
     * tiers of members who have a domain but no monitor.
     *
     * @return array{paused: int, resumed: int, slowed: int, restored: int, domains_lapsed: int, domains_restored: int}
     */
    public function run(?array $userIds = null): array
    {
        $q = Monitor::query()->orderBy('id');
        if ($userIds !== null) {
            $q->whereIn('user_id', $userIds);
        }
        $monitors = $q->get(['id', 'user_id', 'paused', 'plan_paused', 'interval_s', 'chosen_interval_s']);
        $tiers = $this->plan->tiersFor(array_values(array_unique($monitors->pluck('user_id')->map(fn (mixed $v): int => Val::int($v))->all())));

        $pause = $resume = [];
        $slow = []; // interval => ids
        $save = []; // chosen interval => ids
        $restore = []; // interval => ids
        foreach ($monitors->groupBy('user_id') as $userId => $own) {
            $tier = $tiers[Val::int($userId)] ?? Plan::FREE;
            $budget = $this->plan->monitorsFor($tier);
            $floor = $this->plan->intervalFor($tier);
            foreach ($own as $m) {
                /** @var Monitor $m */
                if (! $m->paused || $m->plan_paused) {
                    $budget--;
                    if ($budget < 0 && ! $m->paused) {
                        $pause[] = $m->id;
                    } elseif ($budget >= 0 && $m->plan_paused) {
                        $resume[] = $m->id;
                    }
                }
                if ($m->interval_s < $floor) {
                    $slow[$floor][] = $m->id;
                    if ($m->chosen_interval_s === null) {
                        $save[$m->interval_s][] = $m->id; // the member's own choice, kept for later
                    }
                } elseif ($m->chosen_interval_s !== null && $m->chosen_interval_s >= $floor && $m->chosen_interval_s < $m->interval_s) {
                    $restore[$m->chosen_interval_s][] = $m->id;
                }
            }
        }

        $n = ['paused' => count($pause), 'resumed' => count($resume), 'slowed' => 0, 'restored' => 0, 'domains_lapsed' => 0, 'domains_restored' => 0];
        if ($pause !== []) {
            Monitor::query()->whereIn('id', $pause)->update(['paused' => true, 'plan_paused' => true]);
        }
        if ($resume !== []) {
            Monitor::query()->whereIn('id', $resume)->update(['paused' => false, 'plan_paused' => false]);
        }
        foreach ($save as $interval => $ids) {
            Monitor::query()->whereIn('id', $ids)->update(['chosen_interval_s' => $interval]);
        }
        foreach ($slow as $floor => $ids) {
            $n['slowed'] += Monitor::query()->whereIn('id', $ids)->update(['interval_s' => $floor]);
        }
        foreach ($restore as $interval => $ids) {
            $n['restored'] += Monitor::query()->whereIn('id', $ids)->update(['interval_s' => $interval, 'chosen_interval_s' => null]);
        }

        $dq = \ErnestDefoe\Lookout\Model\CustomDomain::query();
        if ($userIds !== null) {
            $dq->whereIn('user_id', $userIds);
        }
        $owners = array_values(array_diff(array_map(fn (mixed $v): int => Val::int($v), $dq->distinct()->pluck('user_id')->all()), array_keys($tiers)));
        if ($owners !== [] || $tiers !== []) {
            $d = $this->domains->applyPlans($tiers + $this->plan->tiersFor($owners), $userIds);
            $n['domains_lapsed'] = $d['lapsed'];
            $n['domains_restored'] = $d['restored'];
        }

        return $n;
    }
}
