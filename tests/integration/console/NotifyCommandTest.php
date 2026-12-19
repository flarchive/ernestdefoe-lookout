<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\console;

use Carbon\Carbon;
use Flarum\Testing\integration\ConsoleTestCase;
use PHPUnit\Framework\Attributes\Test;

class NotifyCommandTest extends ConsoleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->prepareDatabase([
            'users' => [['id' => 2, 'username' => 'normal', 'email' => 'normal@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()]],
        ]);
    }

    #[Test]
    public function queued_alerts_become_notifications_once(): void
    {
        $db = $this->database();
        $id = $db->table('lookout_monitors')->insertGetId(['user_id' => 2, 'type' => 'http', 'name' => 'My forum', 'url' => 'https://forum.customer.example.com/',
            'interval_s' => 300, 'verified_at' => Carbon::now(), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]);
        $now = microtime(true);
        $db->table('lookout_outbox')->insert([
            ['monitor_id' => $id, 'user_id' => 2, 'event' => 'down', 'payload' => '{"detail":"answered 503"}', 'created_at' => $now, 'next_attempt_at' => $now],
            ['monitor_id' => $id, 'user_id' => 2, 'event' => 'recovered', 'payload' => '{}', 'created_at' => $now, 'next_attempt_at' => $now],
            ['monitor_id' => $id, 'user_id' => 2, 'event' => 'down', 'payload' => '{}', 'created_at' => $now - 7 * 3600, 'next_attempt_at' => $now],
        ]);

        $this->runCommand(['command' => 'lookout:notify']);

        $notes = $db->table('notifications')->where('user_id', 2)->where('type', 'lookoutAlert')->get();
        $this->assertCount(2, $notes, 'the stale one is skipped');
        $data = json_decode((string) $notes[0]->data, true);
        $this->assertSame($id, $data['monitorId']);
        $this->assertSame('My forum', $data['name']);
        $this->assertSame(0, $db->table('lookout_outbox')->whereNull('mail_at')->count(), 'every row marked');

        $this->runCommand(['command' => 'lookout:notify']);
        $this->assertSame(2, $db->table('notifications')->where('user_id', 2)->where('type', 'lookoutAlert')->count(), 'never sent twice');
    }
}
