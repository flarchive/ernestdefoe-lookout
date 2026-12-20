<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Flarum\Database\ScopeVisibilityTrait;

/**
 * A member's forum that helps confirm outages (it runs ernestdefoe/lookout-relay). The checker
 * greets it (status pending → active, with its country), then asks it only while a site looks
 * down. The relay secret is stored sealed; the member sees the full key once, when adding it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $url
 * @property string $key_id
 * @property string $secret_sealed
 * @property string|null $country
 * @property string $status  pending | active | failing | dropped | off | revoked
 * @property bool $test  a staff relay on one of our own forums: greeted and asked, never counted
 * @property int $votes
 * @property int $disagreements
 * @property \Carbon\CarbonInterface|null $last_hello_at
 * @property string|null $last_error
 * @property \Carbon\CarbonInterface|null $created_at
 */
class Relay extends LookoutModel
{
    use ScopeVisibilityTrait;

    protected $table = 'lookout_relays';

    protected $casts = [
        'user_id' => 'integer',
        'votes' => 'integer',
        'disagreements' => 'integer',
        'test' => 'boolean',
        'last_hello_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
