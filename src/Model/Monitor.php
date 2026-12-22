<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Carbon\CarbonInterface;
use Flarum\Database\ScopeVisibilityTrait;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A site (or port, or heartbeat) one member watches. The checker reads these rows; it only
 * checks rows with verified_at set and paused = 0.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type   http | flarum | tcp | heartbeat
 * @property string $name
 * @property string $url
 * @property string|null $tcp_host
 * @property int|null $tcp_port
 * @property int $interval_s
 * @property string|null $keyword
 * @property bool $keyword_absent
 * @property int $timeout_s
 * @property int|null $slow_ms
 * @property string|null $verify_domain
 * @property CarbonInterface|null $verified_at
 * @property bool $staff
 * @property bool $paused
 * @property bool $community  volunteer forums may help confirm an outage (lookout-relay)
 * @property bool $plan_paused  paused by the plan job (over the plan's limit), not by the member
 * @property int|null $chosen_interval_s  the member's own interval while the plan holds a slower one
 * @property CarbonInterface $created_at
 * @property-read MonitorState|null $state
 * @property-read MonitorIcon|null $icon
 */
class Monitor extends LookoutModel
{
    use ScopeVisibilityTrait;

    protected $table = 'lookout_monitors';

    protected $casts = [
        'user_id' => 'integer',
        'tcp_port' => 'integer',
        'interval_s' => 'integer',
        'keyword_absent' => 'boolean',
        'timeout_s' => 'integer',
        'slow_ms' => 'integer',
        'verified_at' => 'datetime',
        'staff' => 'boolean',
        'paused' => 'boolean',
        'plan_paused' => 'boolean',
        'community' => 'boolean',
        'chosen_interval_s' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return HasOne<MonitorState, $this> */
    /** The site's icon: only the columns the forum shows, never the image bytes. */
    public function icon(): HasOne
    {
        return $this->hasOne(MonitorIcon::class, 'monitor_id')->select(['monitor_id', 'token', 'tone', 'width', 'height']);
    }

    public function state(): HasOne
    {
        return $this->hasOne(MonitorState::class, 'monitor_id');
    }

    /** @return HasMany<Incident, $this> */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'monitor_id');
    }

    /** The host this monitor checks (URL host, or the TCP host). */
    public function host(): string
    {
        if ($this->type === 'tcp') {
            return strtolower((string) $this->tcp_host);
        }

        return strtolower((string) parse_url($this->url, PHP_URL_HOST));
    }
}
