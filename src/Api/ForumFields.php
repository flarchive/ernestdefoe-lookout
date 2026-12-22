<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Api;

use ErnestDefoe\Lookout\LookoutConfig;
use ErnestDefoe\Lookout\Support\Plan;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;

/** What the forum payload carries for Lookout. Permissions only: no Lookout query on any page. */
class ForumFields
{
    public function __construct(
        private readonly LookoutConfig $config,
        private readonly Plan $plan,
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    /** @return list<Schema\Attribute> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('lookoutCanUse')
                ->get(fn (object $f, Context $c): bool => $c->getActor()->can('ernestdefoe-lookout.use')),
            // off until launch: only those with the use permission see anything of Lookout
            Schema\Boolean::make('lookoutOpen')
                ->get(fn (): bool => (bool) $this->settings->get('ernestdefoe-lookout.open')),
            Schema\Boolean::make('lookoutPro')
                ->get(fn (object $f, Context $c): bool => in_array($this->plan->tier($c->getActor()), [Plan::PRO, Plan::STAFF], true)),
            Schema\Boolean::make('lookoutStaff')
                ->get(fn (object $f, Context $c): bool => Plan::isStaff($c->getActor())),
            Schema\Integer::make('lookoutMaxMonitors')
                ->get(fn (object $f, Context $c): int => $this->plan->maxMonitors($c->getActor())),
            Schema\Integer::make('lookoutMinInterval')
                ->get(fn (object $f, Context $c): int => $this->plan->minInterval($c->getActor())),
            Schema\Str::make('lookoutStatusUrl')
                ->get(fn (): string => $this->config->statusUrl()),
        ];
    }
}
