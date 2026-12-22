<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Lookout\Support\MemberData;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Monitors carry their site's icon address (served by the checker, never the site) once one is
 * fetched, websites only; the row goes with the monitor and the member; a status page shows icons
 * only when its owner switches them on.
 */
class IconsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->prepareDatabase([
            'users' => [
                ['id' => 2, 'username' => 'owner', 'email' => 'o@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
                ['id' => 3, 'username' => 'other', 'email' => 'x@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()],
            ],
            'group_permission' => [['permission' => 'ernestdefoe-lookout.use', 'group_id' => Group::MEMBER_ID]],
        ]);
        $db = $this->database();
        $now = Carbon::now();
        foreach ([
            ['id' => 1, 'user_id' => 2, 'type' => 'http', 'name' => 'Forum', 'url' => 'https://forum.example.com/', 'interval_s' => 300, 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'user_id' => 2, 'type' => 'tcp', 'name' => 'DB', 'url' => '', 'tcp_host' => 'db.example.com', 'tcp_port' => 5432, 'interval_s' => 300, 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'user_id' => 2, 'type' => 'http', 'name' => 'No icon yet', 'url' => 'https://new.example.com/', 'interval_s' => 300, 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now],
        ] as $row) {
            $db->table('lookout_monitors')->insert($row); // rows differ in columns (a port monitor)
        }
        $db->table('lookout_icons')->insert([
            ['monitor_id' => 1, 'url' => 'https://forum.example.com/', 'status' => 'ok', 'token' => str_repeat('a', 24), 'mime' => 'image/webp', 'tone' => 'light', 'width' => 128, 'height' => 128, 'data' => 'RIFF....WEBP', 'source' => 'https://forum.example.com/touch.png'],
            ['monitor_id' => 2, 'url' => '', 'status' => 'ok', 'token' => str_repeat('b', 24), 'mime' => 'image/webp', 'tone' => 'dark', 'width' => 16, 'height' => 16, 'data' => 'x', 'source' => null],
            ['monitor_id' => 3, 'url' => 'https://new.example.com/', 'status' => 'none', 'token' => null, 'mime' => null, 'tone' => null, 'width' => null, 'height' => null, 'data' => null, 'source' => null],
        ]);
    }

    /** @return array<string, array<string, mixed>> name => attributes */
    private function monitors(int $as): array
    {
        $r = $this->send($this->request('GET', '/api/lookout-monitors', ['authenticatedAs' => $as]));
        $this->assertSame(200, $r->getStatusCode());
        $out = [];
        foreach (json_decode((string) $r->getBody(), true)['data'] as $m) {
            $out[$m['attributes']['name']] = $m['attributes'];
        }

        return $out;
    }

    #[Test]
    public function websites_carry_their_icon_address_once_fetched(): void
    {
        $m = $this->monitors(2);
        $this->assertStringEndsWith('/icon/'.str_repeat('a', 24), $m['Forum']['iconUrl']);
        $this->assertSame(['light', 128, 128], [$m['Forum']['iconTone'], $m['Forum']['iconWidth'], $m['Forum']['iconHeight']]);
        $this->assertNull($m['DB']['iconUrl'], 'a port monitor keeps its letter tile');
        $this->assertNull($m['No icon yet']['iconUrl']);
        $this->assertArrayNotHasKey('data', $m['Forum'], 'never the image bytes');
        $this->assertSame([], $this->monitors(3), 'another member sees none of it');
    }

    #[Test]
    public function the_icon_goes_with_the_monitor_and_the_member(): void
    {
        $this->send($this->request('DELETE', '/api/lookout-monitors/1', ['authenticatedAs' => 2]));
        $this->assertNull($this->database()->table('lookout_icons')->where('monitor_id', 1)->first());
        $this->assertNotNull($this->database()->table('lookout_icons')->where('monitor_id', 3)->first());

        $export = $this->app()->getContainer()->make(MemberData::class)->export(2);
        $this->assertArrayHasKey('site_icons', $export);
        $this->app()->getContainer()->make(MemberData::class)->erase(2);
        $this->assertSame(0, $this->database()->table('lookout_icons')->count());
    }

    #[Test]
    public function status_page_icons_are_off_until_switched_on(): void
    {
        $r = $this->send($this->request('POST', '/api/lookout-status-pages', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-status-pages', 'attributes' => ['slug' => 'mine', 'title' => 'Mine', 'isPublic' => true, 'monitorIds' => [1]]]],
        ]));
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $page = json_decode((string) $r->getBody(), true)['data'];
        $this->assertFalse($page['attributes']['showIcons']);
        $r = $this->send($this->request('PATCH', '/api/lookout-status-pages/'.$page['id'], [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'lookout-status-pages', 'id' => $page['id'], 'attributes' => ['showIcons' => true]]],
        ]));
        $this->assertTrue(json_decode((string) $r->getBody(), true)['data']['attributes']['showIcons']);
    }
}
