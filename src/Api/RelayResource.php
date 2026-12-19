<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Api;

use ErnestDefoe\Lookout\Model\Domain;
use ErnestDefoe\Lookout\Model\Relay;
use ErnestDefoe\Lookout\Support\Messages;
use ErnestDefoe\Lookout\Support\Plan;
use ErnestDefoe\Lookout\Support\SecretBox;
use ErnestDefoe\Lookout\Support\Targets;
use ErnestDefoe\Lookout\Support\Val;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * `lookout-relays`: forums a member offers for community checks. The URL must be https and on a
 * domain the member verified (staff: one of our exact own sites), so nobody can sign up someone
 * else's forum. The relay key (lr1_<id>_<secret>) is in the create response only, never again.
 * Members may switch a relay off, rotate its key or remove it; Lookout staff see every relay and
 * may revoke any of them. Status, country and votes come from the checker.
 *
 * @extends AbstractDatabaseResource<Relay>
 */
class RelayResource extends AbstractDatabaseResource
{
    private const PER_MEMBER = 3;

    /** @var array<int, string> new relay keys, by model object id, for this response only */
    private array $keys = [];

    public function __construct(
        private readonly SecretBox $box,
        private readonly Targets $targets,
        private readonly Messages $messages,
    ) {
    }

    public function type(): string
    {
        return 'lookout-relays';
    }

    public function model(): string
    {
        return Relay::class;
    }

    /** @param Builder<Relay> $query */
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
            Schema\Str::make('url')->requiredOnCreate()->writableOnCreate()->maxLength(255),
            // owner: off / on (pending until the next hello); staff: revoked, which the owner can't undo
            Schema\Str::make('status')->writable()->in(['off', 'pending', 'revoked'])
                ->set(fn (Relay $r, string $value, Context $context) => $r->status = $this->nextStatus($r, $value, $context)),
            // a new key at once: the old one stops working on the checker's next reload (seconds)
            Schema\Boolean::make('rotate')->writable()->get(fn (): bool => false)
                ->set(fn (Relay $r, bool $value) => $value ? $this->newKey($r) : null),
            Schema\Boolean::make('test'),
            Schema\Boolean::make('mine')->get(fn (Relay $r, Context $context): bool => $r->user_id === $context->getActor()->id),
            Schema\Str::make('country')->nullable(),
            Schema\Integer::make('votes'),
            Schema\Str::make('lastError')->property('last_error')->nullable(),
            Schema\DateTime::make('lastHelloAt')->property('last_hello_at')->nullable(),
            Schema\Str::make('relayKey')
                ->visible(fn (Relay $r): bool => isset($this->keys[spl_object_id($r)]))
                ->get(fn (Relay $r): ?string => $this->keys[spl_object_id($r)] ?? null),
        ];
    }

    /** @return list<\Flarum\Api\Sort\SortColumn> */
    public function sorts(): array
    {
        return [\Flarum\Api\Sort\SortColumn::make('createdAt')];
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $actor = $context->getActor();
        if (Relay::query()->where('user_id', $actor->id)->count() >= self::PER_MEMBER) {
            $this->messages->fail('url', 'ernestdefoe-lookout.api.relay_cap', ['max' => self::PER_MEMBER]);
        }
        $url = rtrim(trim($model->url), '/');
        $staff = Plan::isStaff($actor);
        if (! str_starts_with($url, 'https://')) {
            $this->messages->fail('url', 'ernestdefoe-lookout.api.relay_https');
        }
        $problem = $this->targets->urlProblem($url, $staff);
        if ($problem !== null) {
            $this->messages->fail('url', $problem);
        }
        $host = strtolower(Val::str(parse_url($url, PHP_URL_HOST)));
        $owned = ($staff && $this->targets->isSelfHost($host))
            || Domain::query()->where('user_id', $actor->id)->where('status', 'verified')->get()->contains(fn (Domain $d): bool => $d->covers($host));
        if (! $owned) {
            $this->messages->fail('url', 'ernestdefoe-lookout.api.relay_not_yours');
        }

        $model->url = $url;
        $model->user_id = $actor->id;
        // one of our own forums (dev, showcase) offered by staff: a test relay. The checker greets it
        // and sends it jobs so its admin page can be tried, but never counts its votes.
        $model->test = $staff && $this->targets->isSelfHost($host);
        $this->newKey($model);

        return $model;
    }

    /** A fresh key id + secret; the full key is in this response only, never a column. */
    private function newKey(Relay $relay): void
    {
        $keyId = bin2hex(random_bytes(6));
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $relay->key_id = $keyId;
        $relay->secret_sealed = $this->box->seal($secret);
        $relay->status = $relay->status === 'revoked' ? 'revoked' : 'pending';
        $relay->last_hello_at = null; // the checker greets it within a minute, not at the next hourly round
        $this->keys[spl_object_id($relay)] = "lr1_{$keyId}_{$secret}";
    }

    private function nextStatus(Relay $relay, string $wanted, Context $context): string
    {
        if ($relay->status === 'revoked' || $wanted === 'revoked') {
            // only staff revoke, and a revoked relay stays revoked (the owner may delete it)
            return Plan::isStaff($context->getActor()) || $relay->status === 'revoked' ? 'revoked' : $relay->status;
        }

        if ($wanted !== 'off' && $relay->status === 'off') {
            $relay->last_hello_at = null; // switched back on: greeted within a minute
        }

        return $wanted === 'off' ? 'off' : ($relay->status === 'off' ? 'pending' : $relay->status);
    }

    /** @param Context $context */
    public function deleting(object $model, BaseContext $context): void
    {
        $model->getConnection()->table('lookout_relay_votes')->where('relay_id', $model->id)->delete();
    }
}
