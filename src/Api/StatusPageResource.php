<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Api;

use Carbon\Carbon;
use ErnestDefoe\Lookout\LookoutConfig;
use ErnestDefoe\Lookout\Model\Monitor;
use ErnestDefoe\Lookout\Model\StatusPage;
use ErnestDefoe\Lookout\Support\Messages;
use ErnestDefoe\Lookout\Support\Plan;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * `lookout-status-pages`: a member's status pages. The public page is served by Lookout's own
 * web container at uptime.ernestdefoe.online/<slug>, so it stays up when the forum doesn't.
 *
 * @extends AbstractDatabaseResource<StatusPage>
 */
class StatusPageResource extends AbstractDatabaseResource
{
    public function __construct(
        private readonly LookoutConfig $config,
        private readonly Plan $plan,
        private readonly Messages $messages,
    ) {
    }

    private const RESERVED = ['hb', 'api', 'admin', 'health', 'lookout', 'status', 'assets', 'static', 'www', 'badge', 'login', 'about', 'help'];

    public function type(): string
    {
        return 'lookout-status-pages';
    }

    public function model(): string
    {
        return StatusPage::class;
    }

    /** @param Builder<StatusPage> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()->authenticated()->paginate(20, 50),
            Endpoint\Create::make()->authenticated()->can('ernestdefoe-lookout.use'),
            Endpoint\Update::make()->authenticated()->can('edit'),
            Endpoint\Delete::make()->authenticated()->can('delete'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('slug')->requiredOnCreate()->writable()->regex('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/')->notIn(self::RESERVED),
            Schema\Str::make('title')->requiredOnCreate()->writable()->minLength(1)->maxLength(80),
            Schema\Str::make('description')->writable()->maxLength(255)->nullable(),
            Schema\Boolean::make('isPublic')->property('is_public')->writable(),
            Schema\Arr::make('monitorIds')->writable()
                ->get(fn (StatusPage $p): array => $p->monitorIds())
                ->set(fn (StatusPage $p, array $ids) => $p->setAttribute('monitor_ids', implode(',', array_slice(array_map('intval', $ids), 0, 50)))),
            Schema\Str::make('url')->get(fn (StatusPage $p): string => $this->config->statusUrl().'/'.$p->slug),
        ];
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $actor = $context->getActor();
        // a soft limit: counted before the insert
        $max = $this->plan->maxStatusPages($actor);
        if (StatusPage::query()->where('user_id', $actor->id)->count() >= $max) {
            $this->messages->fail('slug', 'ernestdefoe-lookout.api.page_cap', ['max' => $max]);
        }
        $model->user_id = $actor->id;
        $model->created_at = Carbon::now();

        return $this->check($model);
    }

    /** @param Context $context */
    public function updating(object $model, BaseContext $context): ?object
    {
        return $this->check($model);
    }

    /** Two pages taking one slug at the same instant: the unique index answers, as a message. */
    public function createAction(object $model, BaseContext $context): object
    {
        try {
            return parent::createAction($model, $context);
        } catch (UniqueConstraintViolationException) {
            $this->messages->fail('slug', 'ernestdefoe-lookout.api.slug_taken');
        }
    }

    public function updateAction(object $model, BaseContext $context): object
    {
        try {
            return parent::updateAction($model, $context);
        } catch (UniqueConstraintViolationException) {
            $this->messages->fail('slug', 'ernestdefoe-lookout.api.slug_taken');
        }
    }

    /** Slug free, and only the member's own monitors on their page. */
    private function check(StatusPage $p): StatusPage
    {
        $taken = StatusPage::query()->where('slug', $p->slug)->where('id', '!=', $p->id ?? 0)->exists();
        if ($taken) {
            $this->messages->fail('slug', 'ernestdefoe-lookout.api.slug_taken');
        }
        $ids = $p->monitorIds();
        if ($ids !== []) {
            $own = Monitor::query()->where('user_id', $p->user_id)->whereIn('id', $ids)->pluck('id')->map(fn (mixed $id): int => \ErnestDefoe\Lookout\Support\Val::int($id))->all();
            $p->monitor_ids = implode(',', array_values(array_filter($ids, fn (int $id) => in_array($id, $own, true))));
        }

        return $p;
    }
}
