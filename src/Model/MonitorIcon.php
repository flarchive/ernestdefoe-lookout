<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

/**
 * A monitored site's own icon, fetched, checked and re-encoded by the checker (lookout-checker
 * src/Icons) and served by it at <status url>/icon/<token>: the browser never asks the monitored
 * site. The forum only reads which token to show (never the image bytes).
 *
 * @property int $monitor_id
 * @property string|null $token
 * @property string|null $tone  light | dark | opaque
 * @property int|null $width
 * @property int|null $height
 */
class MonitorIcon extends LookoutModel
{
    protected $table = 'lookout_icons';

    protected $primaryKey = 'monitor_id';

    public $incrementing = false;

    protected $casts = ['width' => 'integer', 'height' => 'integer'];
}
