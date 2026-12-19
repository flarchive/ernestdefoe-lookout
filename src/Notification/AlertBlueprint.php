<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Notification;

use ErnestDefoe\Lookout\Model\Monitor;
use Flarum\Database\AbstractModel;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Notification\MailableInterface;
use Flarum\User\User;

/**
 * "Your site is down / back up …". A forum alert and an email, both following the member's
 * own notification settings.
 *
 * Its subject is the RECIPIENT (a forum-database model), not the monitor: core checks every
 * notification subject's visibility inside the unread-count query on every page, and the
 * monitors live in Lookout's own database, which that SQL can't reach. The monitor travels
 * in the data instead.
 */
class AlertBlueprint implements BlueprintInterface, AlertableInterface, MailableInterface
{
    public const EVENTS = ['down', 'down_one_location', 'recovered', 'degraded', 'blocked', 'unblocked', 'heartbeat_missed', 'ssl_expiring'];

    /** @param array<string, mixed> $payload */
    public function __construct(
        public readonly User $recipient,
        public readonly Monitor $monitor,
        public readonly string $event,
        public readonly array $payload,
        public readonly float $at,
    ) {
    }

    public function getSubject(): ?AbstractModel
    {
        return $this->recipient;
    }

    public function getFromUser(): ?User
    {
        return null;
    }

    public function getData(): mixed
    {
        return [
            'monitorId' => $this->monitor->id,
            'name' => mb_substr($this->monitor->name, 0, 100),
            'event' => $this->event,
            'detail' => mb_substr(\ErnestDefoe\Lookout\Support\Val::str($this->payload['detail'] ?? ''), 0, 200),
            'at' => (int) $this->at,
        ];
    }

    public static function getType(): string
    {
        return 'lookoutAlert';
    }

    public static function getSubjectModel(): string
    {
        return User::class;
    }

    public function getEmailViews(): array
    {
        return [
            'text' => 'ernestdefoe-lookout::emails.plain.alert',
            'html' => 'ernestdefoe-lookout::emails.html.alert',
        ];
    }

    public function getEmailSubject(TranslatorInterface $translator): string
    {
        return $translator->trans(self::SUBJECTS[self::eventKey($this->event)], ['name' => $this->monitor->name]);
    }

    public static function eventKey(string $event): string
    {
        return in_array($event, self::EVENTS, true) ? $event : 'down';
    }

    private const SUBJECTS = [
        'down' => 'ernestdefoe-lookout.email.subject.down',
        'down_one_location' => 'ernestdefoe-lookout.email.subject.down_one_location',
        'recovered' => 'ernestdefoe-lookout.email.subject.recovered',
        'degraded' => 'ernestdefoe-lookout.email.subject.degraded',
        'blocked' => 'ernestdefoe-lookout.email.subject.blocked',
        'unblocked' => 'ernestdefoe-lookout.email.subject.unblocked',
        'heartbeat_missed' => 'ernestdefoe-lookout.email.subject.heartbeat_missed',
        'ssl_expiring' => 'ernestdefoe-lookout.email.subject.ssl_expiring',
    ];

    private const LEADS = [
        'down' => 'ernestdefoe-lookout.email.lead.down',
        'down_one_location' => 'ernestdefoe-lookout.email.lead.down_one_location',
        'recovered' => 'ernestdefoe-lookout.email.lead.recovered',
        'degraded' => 'ernestdefoe-lookout.email.lead.degraded',
        'blocked' => 'ernestdefoe-lookout.email.lead.blocked',
        'unblocked' => 'ernestdefoe-lookout.email.lead.unblocked',
        'heartbeat_missed' => 'ernestdefoe-lookout.email.lead.heartbeat_missed',
        'ssl_expiring' => 'ernestdefoe-lookout.email.lead.ssl_expiring',
    ];

    /**
     * Everything the email views print, already translated (the views only lay it out).
     *
     * @return array{title: string, lead: string, saw: ?string, when: string, open: string, link: string, note: string}
     */
    public function email(TranslatorInterface $t, string $forumUrl): array
    {
        $key = self::eventKey($this->event);
        $m = $this->monitor;
        $where = $m->type === 'tcp' ? $m->tcp_host.':'.$m->tcp_port : $m->url;
        $detail = \ErnestDefoe\Lookout\Support\Val::str($this->payload['detail'] ?? '');

        return [
            'title' => $t->trans(self::SUBJECTS[$key], ['name' => $m->name]),
            'lead' => $t->trans(self::LEADS[$key], ['name' => $m->name, 'where' => $where]),
            'saw' => $detail === '' ? null : $t->trans('ernestdefoe-lookout.email.what_we_saw').' '.$detail,
            'when' => $t->trans('ernestdefoe-lookout.email.when', ['time' => gmdate('Y-m-d H:i', (int) $this->at).' UTC']),
            'open' => $t->trans('ernestdefoe-lookout.email.open'),
            'link' => rtrim($forumUrl, '/').'/lookout/m/'.$m->id,
            'note' => $t->trans('ernestdefoe-lookout.email.alerts_only'),
        ];
    }
}
