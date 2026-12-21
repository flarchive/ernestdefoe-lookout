<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Carbon\CarbonInterface;
use Flarum\Database\ScopeVisibilityTrait;

/**
 * A domain one member is proving they own. The checker does the proving (status pending →
 * verified | failed); every monitor whose host is this domain or under it then runs.
 *
 * @property int $id
 * @property int $user_id
 * @property string $domain
 * @property string $method  dns | file | meta
 * @property string $token
 * @property string $status  pending | verified | failed
 * @property string|null $detail
 * @property CarbonInterface|null $verified_at
 * @property CarbonInterface|null $checked_at
 * @property CarbonInterface $created_at
 */
class Domain extends LookoutModel
{
    use ScopeVisibilityTrait;

    protected $table = 'lookout_domains';

    protected $casts = [
        'user_id' => 'integer',
        'verified_at' => 'datetime',
        'checked_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function covers(string $host): bool
    {
        $host = strtolower($host);

        return $host === $this->domain || str_ends_with($host, '.'.$this->domain);
    }
}
