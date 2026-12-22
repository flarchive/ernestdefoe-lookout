<?php

declare(strict_types=1);

/*
 * Lookout: uptime monitoring for forum owners, run from ernestdefoe.online.
 * Alerts only: Lookout never changes anything on a member's site.
 *
 * The checker (lookout-checker, its own container and database) does every check; this
 * extension is the member side: monitors, domain verification, alert channels, status pages,
 * and turning the checker's queued alerts into forum notifications + email.
 *
 * String literals only below, never one of our class constants read at load time: it would
 * autoload during boot and fatal every request while a deploy swaps composer's autoload map.
 */

use ErnestDefoe\Lookout\Access\OwnerPolicy;
use ErnestDefoe\Lookout\Access\RelayPolicy;
use ErnestDefoe\Lookout\Access\ScopeOwn;
use ErnestDefoe\Lookout\Access\ScopeRelays;
use ErnestDefoe\Lookout\Api\ChannelResource;
use ErnestDefoe\Lookout\Api\DomainResource;
use ErnestDefoe\Lookout\Api\ForumFields;
use ErnestDefoe\Lookout\Api\MonitorResource;
use ErnestDefoe\Lookout\Api\RelayResource;
use ErnestDefoe\Lookout\Api\StatusPageResource;
use ErnestDefoe\Lookout\Console\NotifyCommand;
use ErnestDefoe\Lookout\Console\PlansCommand;
use ErnestDefoe\Lookout\Console\PruneCommand;
use ErnestDefoe\Lookout\Gdpr\LookoutData;
use ErnestDefoe\Lookout\Http\LookoutUnavailable;
use ErnestDefoe\Lookout\Listener\ApplyPlanOnGroupsChanged;
use ErnestDefoe\Lookout\Listener\ForgetDeletedMember;
use ErnestDefoe\Lookout\LookoutServiceProvider;
use ErnestDefoe\Lookout\Model\Channel;
use ErnestDefoe\Lookout\Model\Domain;
use ErnestDefoe\Lookout\Model\Monitor;
use ErnestDefoe\Lookout\Model\Relay;
use ErnestDefoe\Lookout\Model\StatusPage;
use ErnestDefoe\Lookout\Notification\AlertBlueprint;
use Flarum\Api\Resource\ForumResource;
use Flarum\Extend;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/lookout', 'ernestdefoe-lookout.dashboard')
        ->route('/lookout/add', 'ernestdefoe-lookout.add')
        ->route('/lookout/m/{id:\d+}', 'ernestdefoe-lookout.monitor')
        ->route('/lookout/settings', 'ernestdefoe-lookout.settings'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Middleware('api'))->add(LookoutUnavailable::class),

    (new Extend\View())->namespace('ernestdefoe-lookout', __DIR__.'/views'),

    (new Extend\ServiceProvider())->register(LookoutServiceProvider::class),

    (new Extend\ApiResource(MonitorResource::class)),
    (new Extend\ApiResource(DomainResource::class)),
    (new Extend\ApiResource(ChannelResource::class)),
    (new Extend\ApiResource(StatusPageResource::class)),
    (new Extend\ApiResource(RelayResource::class)),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(ForumFields::class),

    (new Extend\ModelVisibility(Monitor::class))->scope(ScopeOwn::class),
    (new Extend\ModelVisibility(Domain::class))->scope(ScopeOwn::class),
    (new Extend\ModelVisibility(Channel::class))->scope(ScopeOwn::class),
    (new Extend\ModelVisibility(StatusPage::class))->scope(ScopeOwn::class),
    (new Extend\ModelVisibility(Relay::class))->scope(ScopeRelays::class),

    (new Extend\Policy())
        ->modelPolicy(Monitor::class, OwnerPolicy::class)
        ->modelPolicy(Domain::class, OwnerPolicy::class)
        ->modelPolicy(Channel::class, OwnerPolicy::class)
        ->modelPolicy(StatusPage::class, OwnerPolicy::class)
        ->modelPolicy(Relay::class, RelayPolicy::class),

    // The subject is the recipient User (core's UserResource), never a Lookout model: see AlertBlueprint.
    (new Extend\Notification()) // standards-ok: the subject, User, has core's UserResource
        ->type(AlertBlueprint::class, ['alert', 'email']),

    (new Extend\Settings())
        ->default('ernestdefoe-lookout.open', true),

    (new Extend\Console())
        ->command(NotifyCommand::class)
        ->schedule(NotifyCommand::class, function (\Illuminate\Console\Scheduling\Event $event): void {
            $event->everyMinute()->withoutOverlapping();
        }),
    (new Extend\Console())
        ->command(PlansCommand::class)
        ->schedule(PlansCommand::class, function (\Illuminate\Console\Scheduling\Event $event): void {
            $event->hourly()->withoutOverlapping();
        }),

    (new Extend\Console())
        ->command(PruneCommand::class)
        ->schedule(PruneCommand::class, function (\Illuminate\Console\Scheduling\Event $event): void {
            $event->daily()->withoutOverlapping();
        }),

    (new Extend\Event())
        ->listen(\Flarum\User\Event\GroupsChanged::class, ApplyPlanOnGroupsChanged::class)
        ->listen(\Flarum\User\Event\Deleted::class, ForgetDeletedMember::class),

    // A "Lookout" block for Page Builder pages, such as a homepage (optional extension): it costs no query.
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-page-builder', fn () => [
            new \ErnestDefoe\PageBuilder\Extend\PageBuilderBlock(\ErnestDefoe\Lookout\PageBuilder\LookoutBlock::class),
        ]),

    // A member's Lookout data in their flarum/gdpr export, and erased with them (optional extension).
    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-gdpr', fn () => [
            (new \Flarum\Gdpr\Extend\UserData())->addType(LookoutData::class),
        ]),

];
