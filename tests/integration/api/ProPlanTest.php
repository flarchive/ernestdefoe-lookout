<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Lookout\Support\PlanReconciler;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Lookout Pro: the permission raises the limits; losing it plan-pauses the newest monitors
 * and slows fast ones (never deleting), and getting it back restores both.
 */
class ProPlanTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->prepareDatabase([
            'users' => [
                ['id' => 2, 'username' => 'pro', 'email' => 'pro@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
            ],
            'groups' => [['id' => 11, 'name_singular' => 'Lookout Pro', 'name_plural' => 'Lookout Pro', 'is_hidden' => 0]],
            'group_user' => [['user_id' => 2, 'group_id' => 11]],
            'group_permission' => [
                ['permission' => 'ernestdefoe-lookout.use', 'group_id' => Group::MEMBER_ID],
                ['permission' => 'ernestdefoe-lookout.pro', 'group_id' => 11],
            ],
        ]);
    }

    private function seedMonitors(int $count, int $interval): void
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'user_id' => 2, 'type' => 'http', 'name' => "Site $i", 'url' => "https://s$i.customer.example.com/",
                'interval_s' => $interval, 'verified_at' => Carbon::now(), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
            ];
        }
        $this->database()->table('lookout_monitors')->insert($rows);
    }

    private function reconcile(): array
    {
        return $this->app()->getContainer()->make(PlanReconciler::class)->run();
    }

    #[Test]
    public function pro_gets_one_minute_checks(): void
    {
        $r = $this->send($this->request('POST', '/api/lookout-monitors', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-monitors', 'attributes' => ['type' => 'http', 'name' => 'Fast', 'url' => 'https://fast.customer.example.com/', 'interval' => 60]]],
        ]));
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $this->assertSame(60, json_decode((string) $r->getBody(), true)['data']['attributes']['interval']);
    }

    #[Test]
    public function losing_pro_pauses_the_newest_and_slows_the_rest_then_getting_it_back_restores_both(): void
    {
        $this->seedMonitors(8, 60);
        $this->assertSame(['paused' => 0, 'resumed' => 0, 'slowed' => 0, 'restored' => 0, 'domains_lapsed' => 0, 'domains_restored' => 0], $this->reconcile());

        $this->database()->table('group_user')->where('user_id', 2)->where('group_id', 11)->delete();
        $n = $this->reconcile();
        $this->assertSame(3, $n['paused'], 'free keeps 5 of 8 running');
        $this->assertSame(8, $n['slowed']);
        $rows = $this->database()->table('lookout_monitors')->orderBy('id')->get();
        $this->assertCount(8, $rows, 'nothing is deleted');
        $this->assertSame([0, 0, 0, 0, 0, 1, 1, 1], $rows->pluck('plan_paused')->map(fn ($v) => (int) $v)->all(), 'the oldest five keep running');
        $this->assertSame([300], $rows->pluck('interval_s')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([60], $rows->pluck('chosen_interval_s')->map(fn ($v) => (int) $v)->unique()->values()->all());

        // a member's own pause is never undone by the plan, and resuming past the limit is refused
        $last = (int) $rows->last()->id;
        $r = $this->send($this->request('PATCH', "/api/lookout-monitors/$last", [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-monitors', 'id' => (string) $last, 'attributes' => ['paused' => false]]],
        ]));
        $this->assertSame(422, $r->getStatusCode(), (string) $r->getBody());

        $this->database()->table('group_user')->insert(['user_id' => 2, 'group_id' => 11]);
        $n = $this->reconcile();
        $this->assertSame(3, $n['resumed']);
        $this->assertSame(8, $n['restored']);
        $rows = $this->database()->table('lookout_monitors')->get();
        $this->assertSame(0, $rows->where('paused', 1)->count());
        $this->assertSame([60], $rows->pluck('interval_s')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([null], $rows->pluck('chosen_interval_s')->unique()->values()->all());
    }

    #[Test]
    public function the_plan_job_never_resumes_what_the_member_paused(): void
    {
        $this->seedMonitors(2, 300);
        $this->database()->table('lookout_monitors')->where('name', 'Site 2')->update(['paused' => true]);
        $this->assertSame(0, $this->reconcile()['resumed']);
        $this->assertSame(1, $this->database()->table('lookout_monitors')->where('paused', 1)->count());
    }
}
