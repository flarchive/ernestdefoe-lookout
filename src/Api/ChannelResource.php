<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Api;

use ErnestDefoe\Lookout\LookoutConfig;
use ErnestDefoe\Lookout\Model\Channel;
use ErnestDefoe\Lookout\Support\Messages;
use ErnestDefoe\Lookout\Support\SecretBox;
use ErnestDefoe\Lookout\Support\Targets;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * `lookout-channels`: a member's Discord and webhook alert targets. Email and the forum
 * notification need no channel: they follow the member's own notification settings.
 *
 * The URL is write-only: stored encrypted and shown back only as its host and last 4 characters.
 *
 * @extends AbstractDatabaseResource<Channel>
 */
class ChannelResource extends AbstractDatabaseResource
{
    /** @var array<int, string> new webhook signing secrets, by model object id, for this response */
    private array $secrets = [];

    public function __construct(
        private readonly SecretBox $box,
        private readonly Targets $targets,
        private readonly Messages $messages,
        private readonly LookoutConfig $config,
    ) {
    }

    public function type(): string
    {
        return 'lookout-channels';
    }

    public function model(): string
    {
        return Channel::class;
    }

    /** @param Builder<Channel> $query */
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
            Schema\Str::make('type')->requiredOnCreate()->writableOnCreate()->in(['discord', 'webhook']),
            Schema\Str::make('label')->writable()->maxLength(60),
            Schema\Boolean::make('enabled')->writable(),
            Schema\Str::make('url')->requiredOnCreate()->writableOnCreate()->maxLength(500)
                ->get(fn (Channel $c): string => self::mask($this->box->open($c->target_enc) ?? ''))
                ->set(fn (Channel $c, string $value) => $c->setAttribute('pending_url', trim($value))),
            Schema\Str::make('signingSecret')
                ->visible(fn (Channel $c, Context $context): bool => $context->creating(self::class) && $c->type === 'webhook')
                ->get(fn (Channel $c): ?string => $this->secrets[spl_object_id($c)] ?? null),
        ];
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $actor = $context->getActor();
        // a soft limit: counted before the insert
        if (Channel::query()->where('user_id', $actor->id)->count() >= $this->config->limit('channels')) {
            $this->messages->fail('url', 'ernestdefoe-lookout.api.channel_cap');
        }
        $url = \ErnestDefoe\Lookout\Support\Val::str($model->getAttribute('pending_url'));
        $model->offsetUnset('pending_url');
        if ($model->type === 'discord') {
            if (preg_match('#^https://(?:ptb\.|canary\.)?(?:discord|discordapp)\.com/api/webhooks/\d{15,22}/[\w-]{20,100}$#', $url) !== 1) {
                $this->messages->fail('url', 'ernestdefoe-lookout.api.discord_url');
            }
        } else {
            $problem = str_starts_with($url, 'https://') ? $this->targets->urlProblem($url, false) : 'ernestdefoe-lookout.api.webhook_https';
            if ($problem !== null) {
                $this->messages->fail('url', $problem);
            }
            $secret = bin2hex(random_bytes(24));
            $model->signing_secret_enc = $this->box->seal($secret);
            $this->secrets[spl_object_id($model)] = $secret; // shown once, in this response only (never a column)
        }
        $model->target_enc = $this->box->seal($url);
        $model->user_id = $actor->id;
        $model->label = $model->label !== '' && $model->label !== null ? $model->label : ($model->type === 'discord' ? 'Discord' : (string) parse_url($url, PHP_URL_HOST));
        $model->enabled = true;

        return $model;
    }

    public static function mask(string $url): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host === '' ? '' : $host.' …'.substr($url, -4);
    }
}
