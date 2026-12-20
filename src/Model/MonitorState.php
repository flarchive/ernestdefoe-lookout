<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

/**
 * The checker's view of one monitor (written by the checker only).
 *
 * @property int $monitor_id
 * @property string $state  new | up | suspect | confirming | down | blocked
 * @property float|null $since
 * @property float|null $last_check_at
 * @property string|null $last_error
 * @property string|null $last_detail
 * @property int|null $last_status
 * @property int|null $last_ms
 * @property int|null $cert_expires
 * @property bool $degraded
 */
class MonitorState extends LookoutModel
{
    protected $table = 'lookout_state';

    protected $primaryKey = 'monitor_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'monitor_id' => 'integer',
        'since' => 'float',
        'last_check_at' => 'float',
        'last_status' => 'integer',
        'last_ms' => 'integer',
        'cert_expires' => 'integer',
        'degraded' => 'boolean',
    ];
}
