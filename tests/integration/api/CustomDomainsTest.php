<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Lookout\Support\MemberData;
use ErnestDefoe\Lookout\Support\PlanReconciler;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Custom status domains (Lookout Pro): who may set one, which hosts are allowed, nothing half
 * saved on a refusal, and what Pro ending or coming back does. The box side (certificates, nginx)
 * is lookout-checker's and has its own tests.
 */
class CustomDomainsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->config('lookout', ['own_domains' => ['ernestdefoe.online'], 'self_hosts' => ['ernestdefoe.online']]);
        $this->prepareDatabase([
            'users' => [
                ['id' => 2, 'username' => 'pro', 'email' => 'pro@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
                ['id' => 3, 'username' => 'free', 'email' => 'free@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
                ['id' => 4, 'username' => 'pro2', 'email' => 'pro2@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
            ],
            'groups' => [['id' => 11, 'name_singular' => 'Lookout Pro', 'name_plural' => 'Lookout Pro', 'is_hidden' => 0]],
            'group_user' => [['user_id' => 2, 'group_id' => 11], ['user_id' => 4, 'group_id' => 11]],
            'group_permission' => [
                ['permission' => 'ernestdefoe-lookout.use', 'group_id' => Group::MEMBER_ID],
                ['permission' => 'ernestdefoe-lookout.pro', 'group_id' => 11],
            ],
        ]);
        $db = $this->database();
        $now = Carbon::now();
        $db->table('lookout_domains')->insert([
            ['user_id' => 2, 'domain' => 'www.myforum.example', 'method' => 'dns', 'token' => str_repeat('a', 16), 'status' => 'verified', 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => 3, 'domain' => 'free.example', 'method' => 'dns', 'token' => str_repeat('b', 16), 'status' => 'verified', 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => 4, 'domain' => 'myforum.example', 'method' => 'dns', 'token' => str_repeat('c', 16), 'status' => 'pending', 'verified_at' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $db->table('lookout_status_pages')->insert([
            ['id' => 1, 'user_id' => 2, 'slug' => 'pro-page', 'title' => 'Pro', 'is_public' => 1, 'monitor_ids' => '', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'user_id' => 3, 'slug' => 'free-page', 'title' => 'Free', 'is_public' => 1, 'monitor_ids' => '', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'user_id' => 4, 'slug' => 'pro2-page', 'title' => 'Pro 2', 'is_public' => 1, 'monitor_ids' => '', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 4, 'user_id' => 2, 'slug' => 'pro-page-b', 'title' => 'Pro B', 'is_public' => 1, 'monitor_ids' => '', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /** @return array{int, array<string, mixed>} */
    private function patch(int $user, int $page, array $attrs): array
    {
        $r = $this->send($this->request('PATCH', "/api/lookout-status-pages/$page", [
            'authenticatedAs' => $user,
            'json' => ['data' => ['type' => 'lookout-status-pages', 'id' => (string) $page, 'attributes' => $attrs]],
        ]));

        return [$r->getStatusCode(), json_decode((string) $r->getBody(), true) ?? []];
    }

    /** The refusal names this message: its key (no translations loaded) or its English text. */
    private function assertRefused(string $key, array $body, string $why = ''): void
    {
        $text = ['custom_domain_pro' => 'Lookout Pro', 'custom_domain_invalid' => 'Enter a subdomain', 'custom_domain_unverified' => 'Verify the domain',
            'custom_domain_ours' => 'belongs to ernestdefoe.online', 'custom_domain_taken' => 'Another status page', 'custom_domain_too_many' => '5 times a day', 'custom_domain_in_use' => 'already in use'][$key];
        $detail = (string) ($body['errors'][0]['detail'] ?? '');
        $this->assertTrue(str_contains($detail, 'ernestdefoe-lookout.api.'.$key) || str_contains($detail, $text), "$why: $detail");
    }

    private function domain(int $page): ?object
    {
        return $this->database()->table('lookout_custom_domains')->where('status_page_id', $page)->first();
    }

    #[Test]
    public function pro_sets_a_subdomain_of_a_verified_domain(): void
    {
        [$code, $body] = $this->patch(2, 1, ['customDomain' => ' Status.MyForum.Example. ']);
        $this->assertSame(200, $code, json_encode($body));
        $this->assertSame('status.myforum.example', $body['data']['attributes']['customDomain'], 'normalised; www. of the verified domain set aside');
        $this->assertSame('waiting_dns', $body['data']['attributes']['customDomainState']);
        $d = $this->domain(1);
        $this->assertSame(2, (int) $d->user_id);
    }

    #[Test]
    public function free_members_get_the_pro_message_and_nothing_is_saved(): void
    {
        [$code, $body] = $this->patch(3, 2, ['customDomain' => 'status.free.example', 'title' => 'Renamed']);
        $this->assertSame(422, $code);
        $this->assertRefused('custom_domain_pro', $body);
        $this->assertNull($this->domain(2));
        $this->assertSame('Free', $this->database()->table('lookout_status_pages')->where('id', 2)->value('title'), 'a refusal saves nothing of the page');
    }

    #[Test]
    public function refused_hosts(): void
    {
        foreach ([
            'myforum.example' => 'custom_domain_invalid',             // bare domain
            'status.other.example' => 'custom_domain_unverified',     // not the member's
            'a.b.example;include x' => 'custom_domain_invalid',       // not a host
            '*.myforum.example' => 'custom_domain_invalid',
            'status.ernestdefoe.online' => 'custom_domain_ours',
        ] as $host => $msg) {
            [$code, $body] = $this->patch(2, 1, ['customDomain' => $host]);
            $this->assertSame(422, $code, $host);
            $this->assertRefused($msg, $body, $host);
        }
        $this->assertNull($this->domain(1));
        // a pending (unverified) domain doesn't count
        [$code] = $this->patch(4, 3, ['customDomain' => 'status.myforum.example']);
        $this->assertSame(422, $code);
    }

    #[Test]
    public function one_host_one_page(): void
    {
        $this->assertSame(200, $this->patch(2, 1, ['customDomain' => 'status.myforum.example'])[0]);
        [$code, $body] = $this->patch(2, 4, ['customDomain' => 'status.myforum.example']);
        $this->assertSame(422, $code);
        $this->assertRefused('custom_domain_taken', $body);
    }

    #[Test]
    public function others_cannot_touch_my_page_or_domain(): void
    {
        $this->assertSame(200, $this->patch(2, 1, ['customDomain' => 'status.myforum.example'])[0]);
        [$code] = $this->patch(4, 1, ['customDomain' => '']);
        $this->assertContains($code, [403, 404]);
        $this->assertNotNull($this->domain(1));
    }

    #[Test]
    public function five_changes_a_day(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $s) {
            $this->assertSame(200, $this->patch(2, 1, ['customDomain' => "$s.myforum.example"])[0], $s);
        }
        [$code, $body] = $this->patch(2, 1, ['customDomain' => 'f.myforum.example']);
        $this->assertSame(422, $code);
        $this->assertRefused('custom_domain_too_many', $body);
        $this->assertSame('e.myforum.example', $this->domain(1)->host);
    }

    #[Test]
    public function retry_restarts_a_failed_domain_and_remove_deletes_it(): void
    {
        $this->patch(2, 1, ['customDomain' => 'status.myforum.example']);
        $this->database()->table('lookout_custom_domains')->update(['state' => 'failed', 'detail' => 'caa', 'tries' => 9]);
        [, $body] = $this->patch(2, 1, ['customDomain' => 'status.myforum.example']);
        $this->assertSame('waiting_dns', $body['data']['attributes']['customDomainState']);
        $this->assertSame(0, (int) $this->domain(1)->tries);

        $this->database()->table('lookout_custom_domains')->update(['state' => 'live']);
        $this->patch(2, 1, ['customDomain' => 'status.myforum.example']); // same host while live: no change
        $this->assertSame('live', $this->domain(1)->state);

        [$code, $body] = $this->patch(2, 1, ['customDomain' => '']);
        $this->assertSame(200, $code);
        $this->assertNull($body['data']['attributes']['customDomain']);
        $this->assertNull($this->domain(1));
    }

    #[Test]
    public function deleting_the_page_or_the_member_removes_the_domain(): void
    {
        $this->patch(2, 1, ['customDomain' => 'status.myforum.example']);
        $r = $this->send($this->request('DELETE', '/api/lookout-status-pages/1', ['authenticatedAs' => 2]));
        $this->assertSame(204, $r->getStatusCode());
        $this->assertNull($this->domain(1));

        $this->patch(2, 4, ['customDomain' => 'b.myforum.example']);
        $this->app()->getContainer()->make(MemberData::class)->erase(2);
        $this->assertNull($this->domain(4));
    }

    #[Test]
    public function pro_ending_lapses_and_pro_returning_restores(): void
    {
        $this->patch(2, 1, ['customDomain' => 'status.myforum.example']);
        $this->patch(2, 4, ['customDomain' => 'b.myforum.example']);
        $db = $this->database();
        $db->table('lookout_custom_domains')->where('status_page_id', 1)->update(['state' => 'live', 'cert_expires' => Carbon::now()->addDays(80)]);

        $db->table('group_user')->where('user_id', 2)->delete();
        $n = $this->app()->getContainer()->make(PlanReconciler::class)->run();
        $this->assertSame(2, $n['domains_lapsed']);
        $this->assertSame('lapsed', $this->domain(1)->state, 'live keeps its certificate for the grace');
        $this->assertNotNull($this->domain(1)->lapsed_at);
        $this->assertSame('expired', $this->domain(4)->state, 'no certificate yet: stopped');

        $db->table('group_user')->insert(['user_id' => 2, 'group_id' => 11]);
        $n = $this->app()->getContainer()->make(PlanReconciler::class)->run();
        $this->assertSame(2, $n['domains_restored']);
        $this->assertSame('live', $this->domain(1)->state);
        $this->assertSame('waiting_dns', $this->domain(4)->state);
    }

    #[Test]
    public function the_list_loads_domains_without_a_query_per_page(): void
    {
        $this->patch(2, 1, ['customDomain' => 'status.myforum.example']);
        $r = $this->send($this->request('GET', '/api/lookout-status-pages', ['authenticatedAs' => 2]));
        $this->assertSame(200, $r->getStatusCode());
        $hosts = array_map(fn ($p) => $p['attributes']['customDomain'], json_decode((string) $r->getBody(), true)['data']);
        $this->assertContains('status.myforum.example', $hosts);
    }

    #[Test]
    public function a_name_another_site_on_the_box_serves_is_refused(): void
    {
        $this->database()->table('lookout_meta')->insert(['k' => 'box_server_names', 'v' => json_encode(['status.myforum.example', '*.wild.myforum.example', '~^api[0-9]+\\.myforum\\.example$'])]);
        foreach (['status.myforum.example', 'x.wild.myforum.example', 'api7.myforum.example'] as $host) {
            [$code, $body] = $this->patch(2, 1, ['customDomain' => $host]);
            $this->assertSame(422, $code, $host);
            $this->assertRefused('custom_domain_in_use', $body, $host);
        }
        $this->assertSame(200, $this->patch(2, 1, ['customDomain' => 'apix.myforum.example'])[0], 'the regex does not match this one');
    }
}
