<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Carbon\CarbonInterface;

/**
 * A status page's own address (status.myforum.com, Lookout Pro). The member chooses the host; the
 * checker's box side moves the state (lookout-checker src/Domains/CustomDomains.php) and issues the
 * certificate. Deleting the row is enough: the box removes the certificate and nginx block itself.
 *
 * @property int $id
 * @property int $user_id
 * @property int $status_page_id
 * @property string $host
 * @property string $state  waiting_dns | issuing | live | failed | lapsed | expired | detached
 * @property string|null $detail  dns_missing | dns_elsewhere | dns_proxied | caa | acme_failed | acme_rate_limited | nginx_failed | gone
 * @property int $tries
 * @property CarbonInterface|null $next_try_at
 * @property CarbonInterface|null $first_try_at
 * @property CarbonInterface|null $cert_expires
 * @property CarbonInterface|null $lapsed_at
 */
class CustomDomain extends LookoutModel
{
    protected $table = 'lookout_custom_domains';

    public $timestamps = true;

    protected $casts = [
        'user_id' => 'integer',
        'status_page_id' => 'integer',
        'tries' => 'integer',
        'next_try_at' => 'datetime',
        'first_try_at' => 'datetime',
        'cert_expires' => 'datetime',
        'lapsed_at' => 'datetime',
    ];

    /** States the member may restart with "Try again" (or by saving the same host). */
    public const RESTARTABLE = ['failed', 'detached', 'expired'];
}
