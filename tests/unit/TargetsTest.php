<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Tests\unit;

use ErnestDefoe\Lookout\LookoutConfig;
use ErnestDefoe\Lookout\Support\Targets;
use Flarum\Foundation\Config;
use Flarum\Foundation\Paths;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The first-line rules on what members type (the checker's TargetGuard enforces them again). */
class TargetsTest extends TestCase
{
    private function targets(): Targets
    {
        $config = new Config(['url' => 'https://example.invalid', 'lookout' => [
            'own_domains' => ['ernestdefoe.online', 'fbsfb.com'],
            'self_hosts' => ['ernestdefoe.online', 'showcase.ernestdefoe.online'],
        ]]);

        return new Targets(new LookoutConfig($config, new Paths(['base' => sys_get_temp_dir(), 'public' => sys_get_temp_dir(), 'storage' => sys_get_temp_dir()])));
    }

    #[Test]
    public function customer_sites_pass(): void
    {
        $t = $this->targets();
        $this->assertNull($t->urlProblem('https://forum.customer.example.com/', false));
        $this->assertNull($t->urlProblem('http://customer.example.org:8080/status', false));
        $this->assertNull($t->tcpProblem('mail.customer.example.net', 587));
    }

    #[Test]
    public function our_own_domains_are_refused_for_members_and_unlisted_for_staff(): void
    {
        $t = $this->targets();
        foreach (['https://ernestdefoe.online/', 'https://showcase.ernestdefoe.online/', 'https://git.ernestdefoe.online/', 'https://FBSFB.com/'] as $url) {
            $this->assertNotNull($t->urlProblem($url, false), $url);
        }
        $this->assertNull($t->urlProblem('https://ernestdefoe.online/', true));
        $this->assertNull($t->urlProblem('https://showcase.ernestdefoe.online/', true));
        $this->assertNotNull($t->urlProblem('https://git.ernestdefoe.online/', true), 'staff: subdomain not on the list');
        $this->assertNotNull($t->urlProblem('https://fbsfb.com/', true), 'staff: own domain, not a listed self host');
        $this->assertNotNull($t->tcpProblem('ernestdefoe.online', 22), 'no TCP to our own sites');
    }

    #[Test]
    public function private_odd_and_unsafe_targets_are_refused(): void
    {
        $t = $this->targets();
        foreach (['http://127.0.0.1/', 'http://[::1]/', 'http://10.0.0.1/', 'http://localhost/', 'http://router.lan/', 'http://x.internal/',
            'ftp://customer.example.org/', 'http://u:p@customer.example.org/', 'http://customer.example.org:6379/', 'not a url'] as $url) {
            $this->assertNotNull($t->urlProblem($url, false), $url);
        }
        $this->assertNotNull($t->tcpProblem('mail.customer.example.net', 25));
        $this->assertNotNull($t->tcpProblem('mail.customer.example.net', 11211));
    }
}
