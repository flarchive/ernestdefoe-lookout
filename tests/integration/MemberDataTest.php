<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration;

use Carbon\Carbon;
use ErnestDefoe\Lookout\Gdpr\LookoutData;
use ErnestDefoe\Lookout\Support\MemberData;
use ErnestDefoe\Lookout\Support\SecretBox;
use Flarum\Gdpr\DataProcessor;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\ConsoleTestCase;
use Flarum\User\User;
use Illuminate\Contracts\Filesystem\Factory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Lookout data leaves with its member: account deletion, flarum/gdpr export + erasure, and the daily prune. */
class MemberDataTest extends ConsoleTestCase
{
    private const WEBHOOK = 'https://hooks.customer.example.com/lookout/secret-path-abcdef123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->config('lookout', ['channel_key' => base64_encode(str_repeat('k', 32))]);
        $this->prepareDatabase([
            'users' => [
                ['id' => 2, 'username' => 'member', 'email' => 'member@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
                ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
            ],
        ]);
    }

    /** One of everything for $userId; returns their monitor id. */
    private function seed(int $userId, string $host): int
    {
        $db = $this->database();
        $now = Carbon::now();
        $monitor = $db->table('lookout_monitors')->insertGetId(['user_id' => $userId, 'type' => 'http', 'name' => "Forum $userId", 'url' => "https://$host/",
            'interval_s' => 300, 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $t = microtime(true);
        $db->table('lookout_state')->insert(['monitor_id' => $monitor, 'state' => 'up']);
        $db->table('lookout_checks')->insert(['at' => $now, 'monitor_id' => $monitor, 'ok' => 1]);
        $db->table('lookout_hourly')->insert(['monitor_id' => $monitor, 'hour' => $now->copy()->startOfHour(), 'checks' => 12, 'fails' => 0]);
        $db->table('lookout_incidents')->insert(['monitor_id' => $monitor, 'started_at' => $t - 600, 'ended_at' => $t - 300, 'error' => 'http_503', 'detail' => 'answered 503']);
        $db->table('lookout_maintenance')->insert(['monitor_id' => $monitor, 'starts_at' => $now, 'ends_at' => $now->copy()->addHour()]);
        $db->table('lookout_outbox')->insert(['monitor_id' => $monitor, 'user_id' => $userId, 'event' => 'down', 'payload' => '{}', 'created_at' => $t, 'next_attempt_at' => $t]);
        $db->table('lookout_domains')->insert(['user_id' => $userId, 'domain' => $host, 'method' => 'dns', 'token' => substr(md5($host), 0, 16), 'status' => 'verified', 'created_at' => $now, 'updated_at' => $now]);
        $db->table('lookout_channels')->insert(['user_id' => $userId, 'type' => 'webhook', 'label' => 'Hook', 'target_enc' => $this->box()->seal(self::WEBHOOK),
            'signing_secret_enc' => $this->box()->seal('s3cret'), 'created_at' => $now, 'updated_at' => $now]);
        $db->table('lookout_status_pages')->insert(['user_id' => $userId, 'slug' => "page-$userId", 'title' => 'Status', 'is_public' => 1, 'monitor_ids' => (string) $monitor, 'created_at' => $now, 'updated_at' => $now]);
        $relay = $db->table('lookout_relays')->insertGetId(['user_id' => $userId, 'url' => "https://$host", 'key_id' => "key$userId", 'secret_sealed' => 'x', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $db->table('lookout_relay_votes')->insert(['relay_id' => $relay, 'monitor_id' => $monitor, 'at' => $t, 'down' => 1]);

        return $monitor;
    }

    private function box(): SecretBox
    {
        return $this->app()->getContainer()->make(SecretBox::class);
    }

    private function data(): MemberData
    {
        return $this->app()->getContainer()->make(MemberData::class);
    }

    /** @return array<string, int> rows left per table for this member's monitor / user id */
    private function left(int $userId, int $monitor): array
    {
        $db = $this->database();
        $n = [];
        foreach (MemberData::MONITOR_TABLES as $table) {
            $n[$table] = $db->table($table)->where('monitor_id', $monitor)->count();
        }
        foreach (MemberData::USER_TABLES as $table) {
            $n[$table] = ($n[$table] ?? 0) + $db->table($table)->where('user_id', $userId)->count();
        }
        $n['lookout_relay_votes'] += $db->table('lookout_relay_votes')->whereIn('relay_id', $db->table('lookout_relays')->where('user_id', $userId)->select('id'))->count();

        return array_filter($n);
    }

    #[Test]
    public function deleting_an_account_erases_all_its_lookout_data_and_nobody_elses(): void
    {
        $mine = $this->seed(2, 'forum.member.example.com');
        $theirs = $this->seed(3, 'forum.other.example.com');

        $response = $this->send($this->request('DELETE', '/api/users/2', ['authenticatedAs' => 1]));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame([], $this->left(2, $mine), 'every Lookout row of the deleted member is gone');
        $this->assertCount(12, $this->left(3, $theirs), 'the other member keeps everything');
    }

    #[Test]
    public function the_gdpr_export_holds_the_members_data_without_secrets(): void
    {
        $this->extension('flarum-gdpr', 'ernestdefoe-lookout');
        $this->seed(2, 'forum.member.example.com');
        $this->seed(3, 'forum.other.example.com');

        $type = $this->gdprType(2);
        $files = array_merge(...($type->export() ?? []));

        $this->assertArrayHasKey(LookoutData::class, $this->app()->getContainer()->make(DataProcessor::class)->types(), 'registered with flarum/gdpr');
        $this->assertSame(['lookout/monitors.json', 'lookout/domains.json', 'lookout/alert_places.json', 'lookout/status_pages.json', 'lookout/relays.json', 'lookout/incidents.json'], array_keys($files));
        $all = implode("\n", $files);
        $this->assertStringContainsString('forum.member.example.com', $all);
        $this->assertStringContainsString('hooks.customer.example.com', $all, 'the alert place is named by its host');
        $this->assertStringNotContainsString('forum.other.example.com', $all, 'nobody else\'s data');
        foreach (['secret-path', 's3cret', 'key2', 'target_enc', 'token', 'secret_sealed'] as $secret) {
            $this->assertStringNotContainsString($secret, $all, "no $secret in the export");
        }
    }

    #[Test]
    public function gdpr_erasure_removes_the_data_in_both_modes(): void
    {
        $this->extension('flarum-gdpr', 'ernestdefoe-lookout');
        $mine = $this->seed(2, 'forum.member.example.com');
        $theirs = $this->seed(3, 'forum.other.example.com');

        $this->gdprType(2)->anonymize();
        $this->assertSame([], $this->left(2, $mine), 'anonymize mode removes Lookout data too');

        $this->gdprType(3)->delete();
        $this->assertSame([], $this->left(3, $theirs));
    }

    #[Test]
    public function the_daily_prune_purges_old_totals_orphans_and_gone_members(): void
    {
        $db = $this->database();
        $kept = $this->seed(3, 'forum.other.example.com');
        $gone = $this->seed(77, 'forum.gone.example.com'); // an account deleted while Lookout's database was down
        $db->table('lookout_hourly')->insert([
            ['monitor_id' => $kept, 'hour' => Carbon::now()->subDays(401)->startOfHour(), 'checks' => 1, 'fails' => 0],
            ['monitor_id' => $kept, 'hour' => Carbon::now()->subDays(399)->startOfHour(), 'checks' => 1, 'fails' => 0],
        ]);
        $db->table('lookout_state')->insert(['monitor_id' => 999, 'state' => 'down']); // a check that landed after its monitor was deleted
        $db->table('lookout_incidents')->insert(['monitor_id' => 999, 'started_at' => microtime(true)]);

        $out = $this->runCommand(['command' => 'lookout:prune']);

        $this->assertSame('hourly 1, orphans 2, members 1', trim($out));
        $this->assertSame(2, $db->table('lookout_hourly')->where('monitor_id', $kept)->count(), 'the 399-day row and this hour stay');
        $this->assertSame(0, $db->table('lookout_state')->where('monitor_id', 999)->count() + $db->table('lookout_incidents')->where('monitor_id', 999)->count());
        $this->assertSame([], $this->left(77, $gone));
        $this->assertCount(12, $this->left(3, $kept), 'a member who exists keeps everything');
    }

    #[Test]
    public function the_prune_refuses_when_no_owner_exists_on_this_forum(): void
    {
        foreach (range(70, 75) as $id) {
            $this->seed($id, "forum$id.example.com");
        }

        try {
            $this->data()->prune();
            $this->fail('the prune went ahead');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('refusing', $e->getMessage());
        }
        $this->assertSame(6, $this->database()->table('lookout_monitors')->count(), 'nothing erased');
    }

    #[Test]
    public function deleting_a_monitor_clears_its_queued_alerts_too(): void
    {
        $monitor = $this->seed(2, 'forum.member.example.com');

        $response = $this->send($this->request('DELETE', "/api/lookout-monitors/$monitor", ['authenticatedAs' => 2]));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame(0, $this->database()->table('lookout_outbox')->where('monitor_id', $monitor)->count());
        $this->assertSame(0, $this->database()->table('lookout_relay_votes')->where('monitor_id', $monitor)->count());
    }

    private function gdprType(int $userId): LookoutData
    {
        $c = $this->app()->getContainer();

        return new LookoutData(User::findOrFail($userId), null, $c->make(Factory::class), $c->make(SettingsRepositoryInterface::class),
            $c->make(UrlGenerator::class), $c->make(TranslatorInterface::class));
    }
}
