<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use Carbon\Carbon;
use ErnestDefoe\Lookout\LookoutConfig;
use ErnestDefoe\Lookout\Model\CustomDomain;
use ErnestDefoe\Lookout\Model\Domain;
use ErnestDefoe\Lookout\Model\StatusPage;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The forum's half of custom status domains (Lookout Pro): who may set one, which hosts are
 * allowed, and what happens when Pro ends or comes back. Certificates and nginx are the box's job
 * (lookout-checker deploy/lookout-domains.sh); it acts on the rows this class writes.
 *
 * Allowed: a subdomain (3+ labels) of a domain the member verified in Lookout ("www." aside),
 * never one of our own domains, one per status page, 5 changes a day.
 */
class CustomDomains
{
    public const CHANGES_PER_DAY = 5;
    private const HOST = '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.){2,}[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    public function __construct(
        private readonly Plan $plan,
        private readonly LookoutConfig $config,
        private readonly Messages $messages,
        private readonly Cache $cache,
    ) {
    }

    /** Lower case, no trailing dot, IDN as punycode; '' when it can't be a host at all. */
    public static function normalize(string $host): string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if ($host !== '' && preg_match('/[^\x20-\x7e]/', $host) === 1 && function_exists('idn_to_ascii')) {
            $host = (string) idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        }

        return preg_match(self::HOST, $host) === 1 ? $host : '';
    }

    /**
     * Check a page's wanted custom domain BEFORE the page is saved (throws a field message when
     * refused, so nothing is half saved), and return what to do once it is: set, change, restart or
     * remove the domain. Null: nothing to do.
     *
     * @return (callable(StatusPage): void)|null
     */
    public function prepare(StatusPage $page, User $actor, ?string $wanted): ?callable
    {
        $current = $page->exists ? CustomDomain::query()->where('status_page_id', $page->id)->first() : null;
        $wanted = trim((string) $wanted);
        if ($wanted === '') {
            // the box removes its certificate and block at its next run
            return $current === null ? null : function (StatusPage $saved) use ($current): void {
                $current->delete();
            };
        }
        $tier = $this->plan->tier($actor);
        if ($tier !== Plan::PRO && $tier !== Plan::STAFF) {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_pro');
        }
        $host = self::normalize($wanted);
        if ($host === '') {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_invalid');
        }
        if ($current !== null && $current->host === $host && ! in_array($current->state, CustomDomain::RESTARTABLE, true)) {
            return null; // unchanged
        }
        foreach (array_merge($this->config->ownDomains(), $this->config->selfHosts()) as $own) {
            $own = strtolower($own);
            if ($own !== '' && ($host === $own || str_ends_with($host, '.'.$own))) {
                $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_ours');
            }
        }
        if (self::shadows($host, $this->boxNames())) {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_in_use');
        }
        if (! $this->underVerifiedDomain($host, $page->user_id)) {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_unverified');
        }
        if (CustomDomain::query()->where('host', $host)->where('status_page_id', '!=', $page->id)->exists()) {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_taken');
        }
        $key = 'lookout-custom-domain-changes:'.$page->user_id;
        $changes = Val::int($this->cache->get($key, 0));
        if ($changes >= self::CHANGES_PER_DAY && $tier !== Plan::STAFF) {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_too_many', ['max' => self::CHANGES_PER_DAY]);
        }

        return function (StatusPage $saved) use ($current, $host, $key, $changes): void {
            $this->write($saved, $current, $host);
            $this->cache->put($key, $changes + 1, 86400);
        };
    }

    private function write(StatusPage $page, ?CustomDomain $current, string $host): void
    {
        $domain = $current ?? new CustomDomain();
        $domain->user_id = $page->user_id;
        $domain->status_page_id = $page->id;
        $domain->host = $host;
        $domain->state = 'waiting_dns';
        $domain->detail = null;
        $domain->tries = 0;
        $domain->next_try_at = null;
        $domain->first_try_at = null;
        $domain->cert_expires = null;
        $domain->lapsed_at = null;

        try {
            $domain->save();
        } catch (UniqueConstraintViolationException) {
            $this->messages->fail('customDomain', 'ernestdefoe-lookout.api.custom_domain_taken');
        }
    }

    /**
     * The names other sites on the box already serve (the box sends them each run, from `nginx -T`;
     * lookout-checker deploy/lookout-domains.sh). Empty until the box has reported: the box refuses
     * them again itself before installing anything.
     *
     * @return list<string>
     */
    private function boxNames(): array
    {
        $v = (new CustomDomain())->getConnection()->table('lookout_meta')->where('k', 'box_server_names')->value('v');
        $names = is_string($v) ? json_decode($v, true) : null;

        return is_array($names) ? array_values(array_filter($names, 'is_string')) : [];
    }

    /**
     * Would $host answer for a name another site on the box serves? nginx server_name forms: exact,
     * "*.x", ".x", "x.*" and "~regex". The same rules as the box script.
     *
     * @param list<string> $names
     */
    public static function shadows(string $host, array $names): bool
    {
        foreach ($names as $n) {
            $n = trim($n);
            $n = str_starts_with($n, '~') ? $n : strtolower($n); // a regex keeps its case (\D is not \d)
            if ($n === '') {
                continue;
            }
            $hit = match (true) {
                str_starts_with($n, '~') => @preg_match('#'.str_replace('#', '\\#', substr($n, 1)).'#', $host) === 1,
                str_starts_with($n, '*.') => str_ends_with($host, substr($n, 1)),
                str_starts_with($n, '.') => $host === substr($n, 1) || str_ends_with($host, $n),
                str_ends_with($n, '.*') => str_starts_with($host, substr($n, 0, -1)),
                default => $host === $n,
            };
            if ($hit) {
                return true;
            }
        }

        return false;
    }

    /** status.forum.com is fine when forum.com (or www.forum.com) is verified by this member. */
    private function underVerifiedDomain(string $host, int $userId): bool
    {
        foreach (Domain::query()->where('user_id', $userId)->where('status', 'verified')->pluck('domain') as $d) {
            $base = preg_replace('/^www\./', '', strtolower(Val::str($d))) ?? '';
            if ($base !== '' && str_ends_with($host, '.'.$base)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pro ended: live domains keep their certificate 30 days and send visitors to the free address
     * (the box handles the 30 days); domains without a certificate stop. Pro is back: a lapsed domain
     * goes live again at once, a stopped one asks for a new certificate.
     * Queries: one read of the members' domains (the tiers are already known), then one UPDATE per kind.
     *
     * @param array<int, string> $tiers user id => tier
     * @param list<int>|null $userIds only these members (null = all)
     * @return array{lapsed: int, restored: int}
     */
    public function applyPlans(array $tiers, ?array $userIds = null): array
    {
        $q = CustomDomain::query()->orderBy('id');
        if ($userIds !== null) {
            $q->whereIn('user_id', $userIds);
        }
        $lapse = $stop = $relive = $restart = [];
        foreach ($q->get(['id', 'user_id', 'state', 'cert_expires']) as $d) {
            /** @var CustomDomain $d */
            $pro = in_array($tiers[$d->user_id] ?? Plan::FREE, [Plan::PRO, Plan::STAFF], true);
            if (! $pro && $d->state === 'live') {
                $lapse[] = $d->id;
            } elseif (! $pro && in_array($d->state, ['waiting_dns', 'issuing', 'failed'], true)) {
                $stop[] = $d->id;
            } elseif ($pro && $d->state === 'lapsed') {
                if ($d->cert_expires !== null) {
                    $relive[] = $d->id;
                } else {
                    $restart[] = $d->id;
                }
            } elseif ($pro && $d->state === 'expired') {
                $restart[] = $d->id;
            }
        }
        $now = Carbon::now();
        if ($lapse !== []) {
            CustomDomain::query()->whereIn('id', $lapse)->update(['state' => 'lapsed', 'lapsed_at' => $now]);
        }
        if ($stop !== []) {
            CustomDomain::query()->whereIn('id', $stop)->update(['state' => 'expired', 'lapsed_at' => $now, 'cert_expires' => null]);
        }
        if ($relive !== []) {
            CustomDomain::query()->whereIn('id', $relive)->update(['state' => 'live', 'lapsed_at' => null]);
        }
        if ($restart !== []) {
            CustomDomain::query()->whereIn('id', $restart)->update(['state' => 'waiting_dns', 'lapsed_at' => null, 'tries' => 0,
                'next_try_at' => null, 'first_try_at' => null, 'detail' => null]);
        }

        return ['lapsed' => count($lapse) + count($stop), 'restored' => count($relive) + count($restart)];
    }
}
