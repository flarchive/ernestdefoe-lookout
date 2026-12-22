<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Api;

use Carbon\Carbon;
use ErnestDefoe\Lookout\LookoutConfig;
use ErnestDefoe\Lookout\Model\Domain;
use ErnestDefoe\Lookout\Model\Monitor;
use ErnestDefoe\Lookout\Support\MemberData;
use ErnestDefoe\Lookout\Support\Messages;
use ErnestDefoe\Lookout\Support\Plan;
use ErnestDefoe\Lookout\Support\Stats;
use ErnestDefoe\Lookout\Support\Targets;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * `lookout-monitors`: a member's own monitors (never anyone else's).
 *
 * GET /api/lookout-monitors, GET/PATCH/DELETE /api/lookout-monitors/{id}, POST /api/lookout-monitors
 *
 * A new monitor runs only once its domain is verified (see DomainResource); Lookout staff
 * adding one of our exact own-site names are marked verified and "staff" straight away.
 *
 * @extends AbstractDatabaseResource<Monitor>
 */
class MonitorResource extends AbstractDatabaseResource
{
    public function __construct(
        private readonly Stats $stats,
        private readonly Targets $targets,
        private readonly LookoutConfig $config,
        private readonly Plan $plan,
        private readonly Messages $messages,
        private readonly MemberData $memberData,
    ) {
    }

    public function type(): string
    {
        return 'lookout-monitors';
    }

    public function model(): string
    {
        return Monitor::class;
    }

    /** @param Builder<Monitor> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->authenticated()
                ->eagerLoad(['state', 'icon'])
                ->defaultSort('name')
                ->paginate(50, 500),
            Endpoint\Show::make()
                ->authenticated()
                ->eagerLoad(['state', 'icon']),
            Endpoint\Create::make()
                ->authenticated()
                ->can('ernestdefoe-lookout.use'),
            Endpoint\Update::make()
                ->authenticated()
                ->can('edit'),
            Endpoint\Delete::make()
                ->authenticated()
                ->can('delete'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('type')->requiredOnCreate()->writableOnCreate()->in(['http', 'flarum', 'tcp', 'heartbeat']),
            Schema\Str::make('name')->requiredOnCreate()->writable()->minLength(1)->maxLength(100),
            Schema\Str::make('url')->writable()->maxLength(2000)->nullable(),
            // the site's own icon, served by Lookout (never the site): websites only, once fetched
            Schema\Str::make('iconUrl')->get(fn (Monitor $m): ?string => in_array($m->type, ['http', 'flarum'], true) && $m->icon?->token !== null
                ? $this->config->statusUrl().'/icon/'.$m->icon->token : null),
            Schema\Str::make('iconTone')->get(fn (Monitor $m): ?string => $m->icon?->token !== null ? $m->icon->tone : null),
            Schema\Integer::make('iconWidth')->get(fn (Monitor $m): ?int => $m->icon?->token !== null ? $m->icon->width : null),
            Schema\Integer::make('iconHeight')->get(fn (Monitor $m): ?int => $m->icon?->token !== null ? $m->icon->height : null),
            Schema\Str::make('tcpHost')->property('tcp_host')->writable()->maxLength(255)->nullable(),
            Schema\Integer::make('tcpPort')->property('tcp_port')->writable()->nullable(),
            Schema\Integer::make('interval')->property('interval_s')->writable()->min(60)->max(86400),
            Schema\Str::make('keyword')->writable()->maxLength(200)->nullable(),
            Schema\Boolean::make('keywordAbsent')->property('keyword_absent')->writable(),
            Schema\Integer::make('slowMs')->property('slow_ms')->writable()->min(100)->max(60000)->nullable(),
            Schema\Boolean::make('paused')->writable(),
            Schema\Boolean::make('community')->writable(),
            Schema\Boolean::make('verified')->get(fn (Monitor $m): bool => $m->verified_at !== null),
            Schema\Str::make('host')->get(fn (Monitor $m): string => $m->host()),
            Schema\Boolean::make('staff'),
            Schema\Str::make('state')->get(fn (Monitor $m): string => $m->paused ? ($m->plan_paused ? 'plan_paused' : 'paused') : ($m->verified_at === null ? 'unverified' : ($m->state->state ?? 'new'))),
            Schema\Number::make('since')->get(fn (Monitor $m): ?float => $m->state?->since),
            Schema\Number::make('lastCheckAt')->get(fn (Monitor $m): ?float => $m->state?->last_check_at),
            Schema\Str::make('lastError')->get(fn (Monitor $m): ?string => $m->state?->last_error),
            Schema\Str::make('lastDetail')->get(fn (Monitor $m): ?string => $m->state?->last_detail),
            Schema\Integer::make('lastStatus')->get(fn (Monitor $m): ?int => $m->state?->last_status),
            Schema\Integer::make('lastMs')->get(fn (Monitor $m): ?int => $m->state?->last_ms),
            Schema\Integer::make('certExpires')->get(fn (Monitor $m): ?int => $m->state?->cert_expires),
            Schema\Boolean::make('degraded')->get(fn (Monitor $m): bool => (bool) $m->state?->degraded),
            Schema\Number::make('uptime24h')->get(fn (Monitor $m): ?float => $this->stats->uptime24h($m)),
            Schema\Arr::make('bars')->get(fn (Monitor $m): array => $this->stats->bars($m)),
            Schema\Arr::make('series')
                ->visible(fn (Monitor $m, Context $context): bool => $context->showing(self::class))
                ->get(fn (Monitor $m): array => $this->stats->series($m)),
            Schema\Str::make('heartbeatUrl')->get(fn (Monitor $m): ?string => $m->type === 'heartbeat'
                ? $this->config->statusUrl().'/hb/'.\ErnestDefoe\Lookout\Support\Val::str($m->getConnection()->table('lookout_heartbeats')->where('monitor_id', $m->id)->value('token'))
                : null)->visible(fn (Monitor $m, Context $context): bool => $m->type === 'heartbeat' && $context->showing(self::class)),
            Schema\Arr::make('incidents')
                ->visible(fn (Monitor $m, Context $context): bool => $context->showing(self::class))
                ->get(fn (Monitor $m): array => $m->incidents()->orderByDesc('started_at')->limit(20)
                    ->get(['started_at', 'ended_at', 'error', 'detail', 'confirmed'])
                    ->map(fn (\ErnestDefoe\Lookout\Model\Incident $i): array => [
                        'startedAt' => $i->started_at, 'endedAt' => $i->ended_at, 'error' => $i->error,
                        'detail' => $i->detail, 'confirmed' => $i->confirmed,
                    ])->all()),
            Schema\DateTime::make('createdAt')->property('created_at'),
        ];
    }

    /** @return list<\Flarum\Api\Sort\SortColumn> */
    public function sorts(): array
    {
        return [
            \Flarum\Api\Sort\SortColumn::make('name'),
            \Flarum\Api\Sort\SortColumn::make('createdAt'),
        ];
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $actor = $context->getActor();
        // a soft limit: counted before the insert
        $max = $this->plan->maxMonitors($actor);
        if (Monitor::query()->where('user_id', $actor->id)->count() >= $max) {
            $this->messages->fail('name', 'ernestdefoe-lookout.api.plan_full', ['max' => $max]);
        }
        $model->user_id = $actor->id;
        $model->created_at = Carbon::now();

        return $this->prepare($model, $context);
    }

    /** @param Context $context */
    public function updating(object $model, BaseContext $context): ?object
    {
        $actor = $context->getActor();
        if ($model->isDirty('paused')) {
            $model->plan_paused = false; // the member's own pause or resume wins over the plan's
            if (! $model->paused) {
                $max = $this->plan->maxMonitors($actor);
                $running = Monitor::query()->where('user_id', $actor->id)->where('paused', false)->where('id', '!=', $model->id)->count();
                if ($running >= $max) {
                    $this->messages->fail('paused', 'ernestdefoe-lookout.api.plan_full_resume', ['max' => $max]);
                }
            }
        }
        if ($model->isDirty('interval_s')) {
            $model->chosen_interval_s = null;
        }

        return $this->prepare($model, $context);
    }

    /** @param Context $context */
    public function deleting(object $model, BaseContext $context): void
    {
        $this->memberData->forgetMonitors([(int) $model->id]);
    }

    /** @param Context $context */
    public function created(object $model, BaseContext $context): ?object
    {
        if ($model->type === 'heartbeat') {
            $model->getConnection()->table('lookout_heartbeats')->insert([
                'monitor_id' => $model->id, 'token' => bin2hex(random_bytes(16)), 'grace_s' => 300,
            ]);
        }

        return $model;
    }

    /**
     * Validate the target for this member, apply their plan's interval floor, and work out
     * whether the monitor may run (verified domain, or staff on an exact own-site name).
     */
    private function prepare(Monitor $m, Context $context): Monitor
    {
        $actor = $context->getActor();
        $staff = Plan::isStaff($actor);
        $m->interval_s = max($this->plan->minInterval($actor), $m->interval_s > 0 ? $m->interval_s : $this->plan->minInterval($actor));
        $m->timeout_s = $m->timeout_s > 0 ? $m->timeout_s : 15;

        if ($m->type === 'heartbeat') {
            $m->url = '';
            $m->staff = false;
            $m->verified_at = $m->verified_at ?? Carbon::now(); // pings come to us: nothing to prove

            return $m;
        }
        if ($m->type === 'tcp') {
            $problem = $this->targets->tcpProblem((string) $m->tcp_host, (int) $m->tcp_port);
            if ($problem !== null) {
                $this->messages->fail('tcpHost', $problem);
            }
            $m->url = '';
        } else {
            $m->url = trim((string) $m->url);
            $problem = $this->targets->urlProblem($m->url, $staff);
            if ($problem !== null) {
                $this->messages->fail('url', $problem);
            }
            if ($m->type === 'flarum') {
                $m->keyword = null; // the Flarum check reads the API, not a keyword
            }
        }

        $host = $m->host();
        if ($staff && $m->type !== 'tcp' && $this->targets->isSelfHost($host)) {
            $m->staff = true;
            $m->verify_domain = $host;
            $m->verified_at = $m->verified_at ?? Carbon::now();

            return $m;
        }
        $m->staff = false;
        $domain = Domain::query()->where('user_id', $actor->id)->where('status', 'verified')->get()
            ->first(fn (Domain $d): bool => $d->covers($host));
        $m->verify_domain = $domain?->domain;
        $m->verified_at = $domain?->verified_at;

        return $m;
    }
}
