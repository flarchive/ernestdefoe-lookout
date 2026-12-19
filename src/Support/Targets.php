<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use ErnestDefoe\Lookout\LookoutConfig;

/**
 * First-line checks on what a member types, for clear messages in the form. Problems come back as
 * locale keys (ernestdefoe-lookout.api.*), which Messages translates. The checker's
 * TargetGuard is the real safety net (it resolves names and refuses private addresses on
 * every hop); this only refuses what we can tell from the text.
 */
class Targets
{
    public const HTTP_PORTS = [80, 443, 8080, 8443];
    public const TCP_PORTS = [21, 22, 110, 143, 465, 587, 993, 995, 3306, 5432, 6379, 80, 443, 8080, 8443];

    public function __construct(private readonly LookoutConfig $config)
    {
    }

    /** @return string|null an error message, or null when acceptable */
    public function urlProblem(string $url, bool $staff): ?string
    {
        $p = parse_url(trim($url));
        if ($p === false || ! isset($p['scheme'], $p['host'])) {
            return 'ernestdefoe-lookout.api.url_full';
        }
        if (! in_array(strtolower($p['scheme']), ['http', 'https'], true)) {
            return 'ernestdefoe-lookout.api.url_scheme';
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return 'ernestdefoe-lookout.api.url_credentials';
        }
        if (isset($p['port']) && ! in_array($p['port'], self::HTTP_PORTS, true)) {
            return 'ernestdefoe-lookout.api.url_port';
        }

        return $this->hostProblem((string) $p['host'], $staff, true);
    }

    public function tcpProblem(string $host, int $port): ?string
    {
        if ($port === 25) {
            return 'ernestdefoe-lookout.api.tcp_port25';
        }
        if (! in_array($port, self::TCP_PORTS, true)) {
            return 'ernestdefoe-lookout.api.tcp_port_list';
        }

        return $this->hostProblem($host, false, false);
    }

    public function hostProblem(string $host, bool $staff, bool $web): ?string
    {
        $host = strtolower(rtrim(trim($host, '[]'), '.'));
        if ($host === '' || ! str_contains($host, '.')) {
            return 'ernestdefoe-lookout.api.host_domain';
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return 'ernestdefoe-lookout.api.host_ip';
        }
        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return 'ernestdefoe-lookout.api.host_domain';
        }
        if (preg_match('/(^|\.)(localhost|local|internal|lan|home|test|invalid|example)$/', $host) === 1) {
            return 'ernestdefoe-lookout.api.host_public';
        }
        if ($this->isOwnDomain($host)) {
            // only Lookout staff, only exact listed names, only websites
            if ($staff && $web && in_array($host, $this->config->selfHosts(), true)) {
                return null;
            }

            return 'ernestdefoe-lookout.api.host_own';
        }

        return null;
    }

    public function isOwnDomain(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));
        foreach ($this->config->ownDomains() as $d) {
            if ($host === $d || str_ends_with($host, '.'.$d)) {
                return true;
            }
        }

        return false;
    }

    public function isSelfHost(string $host): bool
    {
        return in_array(strtolower($host), $this->config->selfHosts(), true);
    }
}
