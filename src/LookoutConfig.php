<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout;

use ErnestDefoe\Lookout\Support\Val;
use Flarum\Foundation\Config;
use Flarum\Foundation\Paths;

/**
 * Lookout's server settings: config.php's "lookout" block, or else config-lookout.php beside it
 * (returning the same array). Never the settings table: these are server facts, not something an
 * admin form should change. The separate file exists because some Docker entrypoints rewrite every
 * 'host' / 'password' line in config.php on boot. Bound as a singleton (LookoutServiceProvider).
 */
class LookoutConfig
{
    /** @var array<string, mixed>|null */
    private ?array $block = null;

    public function __construct(private readonly Config $config, private readonly Paths $paths)
    {
    }

    /** @return array<string, mixed>|null the `lookout` connection, or null when not configured */
    public function db(): ?array
    {
        $c = $this->block();
        if (! isset($c['host'], $c['database'], $c['username'])) {
            return null;
        }

        return [
            'driver' => Val::str($c['driver'] ?? null, 'mariadb'),
            'host' => Val::str($c['host']),
            'port' => Val::int($c['port'] ?? null, 3306),
            'database' => Val::str($c['database']),
            'username' => Val::str($c['username']),
            'password' => Val::str($c['password'] ?? null),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'engine' => 'InnoDB',
            // fail fast: an unreachable Lookout database must never hold a forum request for long
            'options' => [\PDO::ATTR_TIMEOUT => 3],
        ];
    }

    /** True when Lookout's tables live in their own database (production). */
    public function separate(): bool
    {
        return $this->db() !== null;
    }

    /** @return list<string> exact names of our own sites that STAFF monitors may check */
    public function selfHosts(): array
    {
        return $this->list('self_hosts');
    }

    /** @return list<string> our own domains: no member may add or verify them, or any subdomain */
    public function ownDomains(): array
    {
        return $this->list('own_domains');
    }

    public function channelKey(): ?string
    {
        $k = Val::str($this->block()['channel_key'] ?? null);

        return $k === '' ? null : $k;
    }

    /** Where status pages and heartbeat pings live (Lookout's own web container). */
    public function statusUrl(): string
    {
        $fallback = rtrim(Val::str($this->config['url'] ?? null), '/').'/lookout/status';

        return rtrim(Val::str($this->block()['status_url'] ?? null, $fallback), '/');
    }

    /**
     * Plan and abuse limits, overridable in the config block's "limits" (soft limits: they are
     * checked before the insert, so two requests at the same instant can pass one over).
     */
    public function limit(string $key): int
    {
        $defaults = [
            'free_monitors' => 5, 'new_account_monitors' => 2, 'new_account_days' => 7, 'free_interval' => 300,
            'staff_monitors' => 500, 'staff_interval' => 60, 'status_pages' => 1, 'staff_status_pages' => 20,
            'pro_monitors' => 50, 'pro_interval' => 60, 'pro_status_pages' => 5,
            'channels' => 10, 'domains' => 25,
        ];
        $limits = Val::map($this->block()['limits'] ?? null);

        return Val::int($limits[$key] ?? null, $defaults[$key] ?? 0);
    }

    /** @return list<string> */
    private function list(string $key): array
    {
        $v = $this->block()[$key] ?? [];

        return is_array($v) ? array_values(array_map(fn (mixed $h): string => strtolower(Val::str($h)), $v)) : [];
    }

    /** @return array<string, mixed> */
    private function block(): array
    {
        if ($this->block === null) {
            $c = $this->config['lookout'] ?? null;
            if (! is_array($c)) {
                $path = $this->paths->base.'/config-lookout.php';
                $c = is_file($path) ? include $path : [];
            }
            $this->block = Val::map($c);
        }

        return $this->block;
    }
}
