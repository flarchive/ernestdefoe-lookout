<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

class MonitorsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->config('lookout', [
            'own_domains' => ['ernestdefoe.online', 'fbsfb.com'],
            'self_hosts' => ['ernestdefoe.online', 'showcase.ernestdefoe.online', 'fbsfb.com'],
            'status_url' => 'https://uptime.ernestdefoe.online',
        ]);
        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
                ['id' => 4, 'username' => 'staffer', 'email' => 'staffer@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
            ],
            'groups' => [['id' => 10, 'name_singular' => 'Lookout staff', 'name_plural' => 'Lookout staff', 'is_hidden' => 0]],
            'group_user' => [['user_id' => 4, 'group_id' => 10]],
            'group_permission' => [
                ['permission' => 'ernestdefoe-lookout.use', 'group_id' => Group::MEMBER_ID],
                ['permission' => 'ernestdefoe-lookout.staff', 'group_id' => 10],
            ],
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function create(int $actor, array $attributes): \Psr\Http\Message\ResponseInterface
    {
        return $this->send($this->request('POST', '/api/lookout-monitors', [
            'authenticatedAs' => $actor,
            'json' => ['data' => ['type' => 'lookout-monitors', 'attributes' => $attributes]],
        ]));
    }

    /** @return array<string, mixed> */
    private function json(\Psr\Http\Message\ResponseInterface $r): array
    {
        return json_decode((string) $r->getBody(), true) ?? [];
    }

    #[Test]
    public function guests_get_nothing(): void
    {
        $r = $this->send($this->request('GET', '/api/lookout-monitors'));
        $this->assertSame(401, $r->getStatusCode());
    }

    #[Test]
    public function a_member_adds_a_site_that_waits_for_verification(): void
    {
        $r = $this->create(2, ['type' => 'flarum', 'name' => 'My forum', 'url' => 'https://forum.customer.example.com/', 'interval' => 60]);
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $a = $this->json($r)['data']['attributes'];
        $this->assertSame('unverified', $a['state']);
        $this->assertFalse($a['verified']);
        $this->assertSame(300, $a['interval'], 'free plan floor is 5 minutes');
        $this->assertFalse($a['staff']);
    }

    #[Test]
    public function a_verified_domain_lets_its_monitors_run(): void
    {
        $this->database()->table('lookout_domains')->insert([
            'user_id' => 2, 'domain' => 'customer.example.com', 'method' => 'dns', 'token' => 'abcdef0123456789',
            'status' => 'verified', 'verified_at' => Carbon::now(), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
        $a = $this->json($this->create(2, ['type' => 'http', 'name' => 'Shop', 'url' => 'https://shop.customer.example.com/']))['data']['attributes'];
        $this->assertTrue($a['verified']);
        $this->assertSame('new', $a['state']);
    }

    #[Test]
    public function an_ordinary_member_can_never_add_our_own_sites(): void
    {
        foreach (['https://ernestdefoe.online/', 'https://showcase.ernestdefoe.online/', 'https://git.ernestdefoe.online/', 'https://fbsfb.com/'] as $url) {
            $r = $this->create(2, ['type' => 'http', 'name' => 'x', 'url' => $url]);
            $this->assertSame(422, $r->getStatusCode(), $url);
        }
    }

    #[Test]
    public function staff_add_exact_listed_own_sites_only(): void
    {
        $a = $this->json($this->create(4, ['type' => 'flarum', 'name' => 'edonline', 'url' => 'https://ernestdefoe.online/', 'interval' => 60]))['data']['attributes'];
        $this->assertTrue($a['staff']);
        $this->assertTrue($a['verified']);
        $this->assertSame(60, $a['interval'], 'staff may check every minute');
        $this->assertSame(422, $this->create(4, ['type' => 'http', 'name' => 'git', 'url' => 'https://git.ernestdefoe.online/'])->getStatusCode(), 'unlisted subdomain');
        $this->assertSame(422, $this->create(4, ['type' => 'tcp', 'name' => 'ssh', 'tcpHost' => 'ernestdefoe.online', 'tcpPort' => 22])->getStatusCode(), 'no TCP to our box');
    }

    #[Test]
    public function private_and_odd_targets_are_refused_with_a_message(): void
    {
        foreach (['http://127.0.0.1/', 'http://10.0.0.1/', 'http://localhost/', 'ftp://x.example.org/', 'http://u:p@customer.example.com/', 'http://customer.example.com:6379/'] as $url) {
            $this->assertSame(422, $this->create(2, ['type' => 'http', 'name' => 'x', 'url' => $url])->getStatusCode(), $url);
        }
        $this->assertSame(422, $this->create(2, ['type' => 'tcp', 'name' => 'mail', 'tcpHost' => 'mail.customer.example.com', 'tcpPort' => 25])->getStatusCode());
    }

    #[Test]
    public function members_see_only_their_own_monitors(): void
    {
        $this->create(2, ['type' => 'http', 'name' => 'Mine', 'url' => 'https://a.customer.example.com/']);
        $this->create(3, ['type' => 'http', 'name' => 'Theirs', 'url' => 'https://b.other.example.net/']);
        $res = $this->send($this->request('GET', '/api/lookout-monitors', ['authenticatedAs' => 2]));
        $data = $this->json($res)['data'] ?? $this->fail((string) $res->getBody());
        $this->assertSame(['Mine'], array_column(array_column($data, 'attributes'), 'name'));
        $theirs = (int) $this->database()->table('lookout_monitors')->where('user_id', 3)->value('id');
        $this->assertSame(404, $this->send($this->request('GET', "/api/lookout-monitors/$theirs", ['authenticatedAs' => 2]))->getStatusCode());
        $this->assertSame(404, $this->send($this->request('DELETE', "/api/lookout-monitors/$theirs", ['authenticatedAs' => 2]))->getStatusCode());
    }

    #[Test]
    public function a_member_who_loses_the_permission_cannot_rearm_monitors_but_can_delete_them(): void
    {
        $id = (string) $this->database()->table('lookout_monitors')->insertGetId([
            'user_id' => 2, 'type' => 'http', 'name' => 'Mine', 'url' => 'https://a.customer.example.com/', 'interval_s' => 300,
            'paused' => 1, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
        $this->database()->table('group_permission')->where('permission', 'ernestdefoe-lookout.use')->delete();
        $patch = $this->send($this->request('PATCH', "/api/lookout-monitors/$id", [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-monitors', 'id' => $id, 'attributes' => ['paused' => false, 'url' => 'https://b.customer.example.com/']]],
        ]));
        $this->assertSame(403, $patch->getStatusCode());
        $this->assertSame(204, $this->send($this->request('DELETE', "/api/lookout-monitors/$id", ['authenticatedAs' => 2]))->getStatusCode());
    }

    #[Test]
    public function the_plan_limit_holds(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(201, $this->create(3, ['type' => 'http', 'name' => "s$i", 'url' => "https://s$i.other.example.net/"])->getStatusCode());
        }
        $this->assertSame(422, $this->create(3, ['type' => 'http', 'name' => 's6', 'url' => 'https://s6.other.example.net/'])->getStatusCode());
    }

    #[Test]
    public function heartbeats_get_a_ping_address(): void
    {
        $id = $this->json($this->create(2, ['type' => 'heartbeat', 'name' => 'Backup', 'interval' => 86400]))['data']['id'];
        $a = $this->json($this->send($this->request('GET', "/api/lookout-monitors/$id", ['authenticatedAs' => 2])))['data']['attributes'];
        $this->assertTrue($a['verified']);
        $this->assertMatchesRegularExpression('#^https://uptime\.ernestdefoe\.online/hb/[a-f0-9]{32}$#', $a['heartbeatUrl']);
    }

    #[Test]
    public function domains_refuse_our_own_and_get_a_code(): void
    {
        $post = fn (string $d) => $this->send($this->request('POST', '/api/lookout-domains', [
            'authenticatedAs' => 4, // even staff can't verify our own domains
            'json' => ['data' => ['type' => 'lookout-domains', 'attributes' => ['domain' => $d, 'method' => 'dns']]],
        ]));
        $this->assertSame(422, $post('ernestdefoe.online')->getStatusCode());
        $this->assertSame(422, $post('uploads.ernestdefoe.online')->getStatusCode());
        $r = $post('https://customer.example.com/forum');
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $a = $this->json($r)['data']['attributes'];
        $this->assertSame('customer.example.com', $a['domain']);
        $this->assertSame('pending', $a['status']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $a['token']);
    }

    #[Test]
    public function check_now_is_rate_limited(): void
    {
        $id = $this->database()->table('lookout_domains')->insertGetId([
            'user_id' => 2, 'domain' => 'customer.example.com', 'method' => 'dns', 'token' => 'abcdef0123456789',
            'status' => 'failed', 'checked_at' => Carbon::now()->subSeconds(5), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
        $patch = fn () => $this->send($this->request('PATCH', "/api/lookout-domains/$id", [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-domains', 'id' => (string) $id, 'attributes' => ['check' => true]]],
        ]));
        $this->assertSame(422, $patch()->getStatusCode(), 'checked 5 s ago');
        $this->database()->table('lookout_domains')->where('id', $id)->update(['checked_at' => Carbon::now()->subMinute()]);
        $this->assertSame(200, $patch()->getStatusCode());
        $this->assertSame('pending', $this->database()->table('lookout_domains')->where('id', $id)->value('status'));
        $other = $this->send($this->request('PATCH', "/api/lookout-domains/$id", [
            'authenticatedAs' => 3,
            'json' => ['data' => ['type' => 'lookout-domains', 'id' => (string) $id, 'attributes' => ['check' => true]]],
        ]));
        $this->assertSame(404, $other->getStatusCode(), 'another member cannot touch it');
    }

    #[Test]
    public function channel_urls_are_write_only(): void
    {
        $r = $this->send($this->request('POST', '/api/lookout-channels', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-channels', 'attributes' => ['type' => 'discord', 'url' => 'https://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz_ABCDEFGHIJ']]],
        ]));
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $body = (string) $r->getBody();
        $this->assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz', $body, 'the secret part never comes back');
        $stored = (string) $this->database()->table('lookout_channels')->value('target_enc');
        $this->assertStringNotContainsString('discord.com', $stored, 'stored encrypted');
        $bad = $this->send($this->request('POST', '/api/lookout-channels', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-channels', 'attributes' => ['type' => 'webhook', 'url' => 'http://10.0.0.1/hook']]],
        ]));
        $this->assertSame(422, $bad->getStatusCode());
    }
}
