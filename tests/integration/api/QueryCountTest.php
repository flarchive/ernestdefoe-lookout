<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use Flarum\Group\Group;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 1. A member's dashboard costs the same queries for 1 monitor or 20 (states eager-loaded,
 *    uptime bars in two queries for all monitors).
 * 2. Normal forum pages make NO Lookout query at all: the extension adds nothing to them.
 */
class QueryCountTest extends TestCase
{
    use AssertsQueryCount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout');
        $this->prepareDatabase([
            'users' => [['id' => 2, 'username' => 'normal', 'email' => 'normal@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()->subYear()]],
            'group_permission' => [['permission' => 'ernestdefoe-lookout.use', 'group_id' => Group::MEMBER_ID]],
            'discussions' => [['id' => 1, 'title' => 'Hello', 'slug' => 'hello', 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now(), 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 1]],
            'posts' => [['id' => 1, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Hi</p></t>']],
        ]);
    }

    #[Test]
    public function the_dashboard_does_not_query_per_monitor(): void
    {
        $this->assertQueryCountStable(
            seed: function (int $count, int $existing): void {
                for ($i = $existing + 1; $i <= $count; $i++) {
                    $id = $this->database()->table('lookout_monitors')->insertGetId([
                        'user_id' => 2, 'type' => 'http', 'name' => "Site $i", 'url' => "https://s$i.customer.example.com/",
                        'interval_s' => 300, 'verified_at' => Carbon::now(), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
                    ]);
                    $this->database()->table('lookout_state')->insert(['monitor_id' => $id, 'state' => 'up', 'last_ms' => 120]);
                    $this->database()->table('lookout_hourly')->insert(['monitor_id' => $id, 'hour' => Carbon::now('UTC')->subHours(2)->startOfHour(), 'checks' => 12, 'fails' => 0]);
                    $this->database()->table('lookout_icons')->insert(['monitor_id' => $id, 'url' => "https://s$i.customer.example.com/", 'status' => 'ok', 'token' => str_pad((string) $id, 24, '0', STR_PAD_LEFT), 'tone' => 'dark', 'width' => 64, 'height' => 64, 'data' => 'x']);
                }
            },
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/lookout-monitors', ['authenticatedAs' => $actor]),
            actors: [2],
        );
    }

    #[Test]
    public function status_pages_load_their_custom_domains_in_one_query(): void
    {
        $this->assertQueryCountStable(
            seed: function (int $count, int $existing): void {
                for ($i = $existing + 1; $i <= $count; $i++) {
                    $id = $this->database()->table('lookout_status_pages')->insertGetId([
                        'user_id' => 2, 'slug' => "page-$i", 'title' => "Page $i", 'is_public' => 1, 'monitor_ids' => '',
                        'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
                    ]);
                    $this->database()->table('lookout_custom_domains')->insert([
                        'user_id' => 2, 'status_page_id' => $id, 'host' => "s$i.customer.example.com", 'state' => 'live',
                        'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
                    ]);
                }
            },
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/lookout-status-pages', ['authenticatedAs' => $actor]),
            actors: [2],
        );
    }

    #[Test]
    public function normal_forum_pages_make_no_lookout_queries(): void
    {
        foreach ([null, 2] as $actor) {
            foreach (['/api', '/api/discussions', '/api/discussions/1', '/'] as $path) {
                [, $queries] = $this->sendCountingQueries($this->request('GET', $path, ['authenticatedAs' => $actor]));
                foreach ($queries as $q) {
                    $this->assertStringNotContainsString('lookout_', (string) $q['query'], "$path made a Lookout query");
                }
            }
        }
    }
}
