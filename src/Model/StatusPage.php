<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Flarum\Database\ScopeVisibilityTrait;

/**
 * A member's public (or private) status page at uptime.ernestdefoe.online/<slug>.
 * The page itself is served by Lookout's own web container, not the forum.
 *
 * @property int $id
 * @property int $user_id
 * @property string $slug
 * @property string $title
 * @property string|null $description
 * @property bool $is_public
 * @property bool $show_icons
 * @property string $monitor_ids  comma-separated, in display order
 * @property \Carbon\CarbonInterface|null $created_at
 * @property CustomDomain|null $customDomain
 */
class StatusPage extends LookoutModel
{
    use ScopeVisibilityTrait;

    protected $table = 'lookout_status_pages';

    protected $casts = [
        'user_id' => 'integer',
        'is_public' => 'boolean',
        'show_icons' => 'boolean',
    ];

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<CustomDomain, $this> */
    public function customDomain(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CustomDomain::class, 'status_page_id');
    }

    /** @return list<int> */
    public function monitorIds(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $this->monitor_ids)), fn (int $id): bool => $id > 0));
    }
}
