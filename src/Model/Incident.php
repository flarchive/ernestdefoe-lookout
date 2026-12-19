<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

/**
 * One outage (written by the checker).
 *
 * @property int $id
 * @property int $monitor_id
 * @property float $started_at
 * @property float|null $ended_at
 * @property string|null $error
 * @property string|null $detail
 * @property bool $confirmed
 */
class Incident extends LookoutModel
{
    protected $table = 'lookout_incidents';

    public $timestamps = false;

    protected $casts = [
        'monitor_id' => 'integer',
        'started_at' => 'float',
        'ended_at' => 'float',
        'confirmed' => 'boolean',
    ];
}
