<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/** Community checks: only your own verified forum, the key shown once, three at most, owner-only. */
class RelaysTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->config('lookout', ['own_domains' => ['ernestdefoe.online'], 'self_hosts' => ['ernestdefoe.online']]);
        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
                ['id' => 4, 'username' => 'third', 'email' => 'third@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
            ],
            'groups' => [['id' => 10, 'name_singular' => 'Lookout staff', 'name_plural' => 'Lookout staff', 'is_hidden' => 0]],
            'group_user' => [['user_id' => 3, 'group_id' => 10]],
            'group_permission' => [
                ['permission' => 'ernestdefoe-lookout.use', 'group_id' => Group::MEMBER_ID],
                ['permission' => 'ernestdefoe-lookout.staff', 'group_id' => 10],
            ],
        ]);
        $this->database()->table('lookout_domains')->insert([
            'user_id' => 2, 'domain' => 'customer.example.com', 'method' => 'dns', 'token' => 'abcdef0123456789',
            'status' => 'verified', 'verified_at' => Carbon::now(), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
    }

    private function add(int $as, string $url): ResponseInterface
    {
        return $this->send($this->request('POST', '/api/lookout-relays', [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'lookout-relays', 'attributes' => ['url' => $url]]],
        ]));
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $r): array
    {
        return json_decode((string) $r->getBody(), true) ?? [];
    }

    #[Test]
    public function a_member_adds_their_verified_forum_and_sees_the_key_once(): void
    {
        $r = $this->add(2, 'https://forum.customer.example.com/');
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $a = $this->json($r)['data']['attributes'];
        $this->assertMatchesRegularExpression('/^lr1_[a-f0-9]{12}_[A-Za-z0-9_-]{43}$/', $a['relayKey']);
        $this->assertSame('https://forum.customer.example.com', $a['url']);
        $this->assertSame('pending', $a['status']);

        $row = $this->database()->table('lookout_relays')->first();
        $this->assertNotNull($row);
        // the secret itself may contain "_" (base64url), so cut it by position: lr1_ + 12-hex id + _
        $secret = substr($a['relayKey'], strlen('lr1_') + 12 + 1);
        $this->assertSame(43, strlen($secret));
        $this->assertStringNotContainsString($secret, (string) $row->secret_sealed, 'the secret is stored sealed');

        $list = $this->json($this->send($this->request('GET', '/api/lookout-relays', ['authenticatedAs' => 2])));
        $this->assertArrayNotHasKey('relayKey', $list['data'][0]['attributes'], 'never shown again');
    }

    #[Test]
    public function someone_elses_forum_or_plain_http_is_refused(): void
    {
        $this->assertSame(422, $this->add(2, 'https://forum.stranger.example.org/')->getStatusCode());
        $this->assertSame(422, $this->add(2, 'http://forum.customer.example.com/')->getStatusCode());
        $this->assertSame(422, $this->add(3, 'https://forum.customer.example.com/')->getStatusCode(), 'verified by member 2, not 3 (even staff)');
        $this->assertSame(422, $this->add(2, 'https://ernestdefoe.online/')->getStatusCode(), 'our own site, not staff');
    }

    #[Test]
    public function three_relays_at_most(): void
    {
        foreach (['a', 'b', 'c'] as $sub) {
            $this->assertSame(201, $this->add(2, "https://$sub.customer.example.com")->getStatusCode());
        }
        $this->assertSame(422, $this->add(2, 'https://d.customer.example.com')->getStatusCode());
    }

    private function patch(int $as, string $id, array $attributes): ResponseInterface
    {
        return $this->send($this->request('PATCH', "/api/lookout-relays/$id", [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'lookout-relays', 'id' => $id, 'attributes' => $attributes]],
        ]));
    }

    #[Test]
    public function the_owner_switches_it_off_rotates_the_key_or_removes_it(): void
    {
        $created = $this->json($this->add(2, 'https://forum.customer.example.com'))['data'];
        $id = $created['id'];
        $this->assertSame('off', $this->json($this->patch(2, $id, ['status' => 'off']))['data']['attributes']['status']);

        $before = $this->database()->table('lookout_relays')->first();
        $rotated = $this->json($this->patch(2, $id, ['rotate' => true]))['data']['attributes'];
        $this->assertNotSame($created['attributes']['relayKey'], $rotated['relayKey'], 'a new key, shown once');
        $after = $this->database()->table('lookout_relays')->first();
        $this->assertNotSame($before?->key_id, $after?->key_id, 'the old key id is gone at once');
        $this->assertSame(204, $this->send($this->request('DELETE', "/api/lookout-relays/$id", ['authenticatedAs' => 2]))->getStatusCode());
    }

    #[Test]
    public function staff_see_every_relay_and_revoke_it_and_the_owner_cannot_undo_that(): void
    {
        $id = $this->json($this->add(2, 'https://forum.customer.example.com'))['data']['id'];
        $list = $this->json($this->send($this->request('GET', '/api/lookout-relays', ['authenticatedAs' => 3])))['data'];
        $this->assertCount(1, $list);
        $this->assertFalse($list[0]['attributes']['mine']);
        $this->assertSame('revoked', $this->json($this->patch(3, $id, ['status' => 'revoked']))['data']['attributes']['status']);

        $this->assertSame('revoked', $this->json($this->patch(2, $id, ['status' => 'pending']))['data']['attributes']['status']);
        $this->assertSame('revoked', $this->json($this->patch(2, $id, ['rotate' => true]))['data']['attributes']['status'], 'a new key does not lift a revocation');
    }

    #[Test]
    public function a_member_sees_only_their_own_and_cannot_revoke(): void
    {
        $id = $this->json($this->add(2, 'https://forum.customer.example.com'))['data']['id'];
        $this->assertSame([], $this->json($this->send($this->request('GET', '/api/lookout-relays', ['authenticatedAs' => 4])))['data']);
        $this->assertContains($this->patch(4, $id, ['status' => 'revoked'])->getStatusCode(), [403, 404]);
        $this->assertContains($this->send($this->request('DELETE', "/api/lookout-relays/$id", ['authenticatedAs' => 4]))->getStatusCode(), [403, 404]);
    }

    #[Test]
    public function a_member_cannot_revoke_their_own(): void
    {
        $id = $this->json($this->add(2, 'https://forum.customer.example.com'))['data']['id'];
        $this->assertSame('pending', $this->json($this->patch(2, $id, ['status' => 'revoked']))['data']['attributes']['status']);
    }

    #[Test]
    public function a_monitor_can_opt_out_of_community_checks(): void
    {
        $r = $this->send($this->request('POST', '/api/lookout-monitors', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-monitors', 'attributes' => ['type' => 'http', 'name' => 'Private', 'url' => 'https://www.customer.example.com/', 'community' => false]]],
        ]));
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $this->assertFalse($this->json($r)['data']['attributes']['community']);
    }

    #[Test]
    public function staff_offering_one_of_our_own_forums_get_a_test_relay(): void
    {
        $r = $this->json($this->add(3, 'https://ernestdefoe.online'));
        $this->assertTrue($r['data']['attributes']['test'] ?? null, (string) json_encode($r));
        $this->assertFalse($this->json($this->add(2, 'https://forum.customer.example.com'))['data']['attributes']['test'], 'a member relay never is');
    }
}
