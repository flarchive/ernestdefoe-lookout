<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Flarum\Database\ScopeVisibilityTrait;

/**
 * Where a member's alerts go besides email and the forum: a Discord webhook or their own
 * signed webhook. The URL is a secret: stored encrypted, never sent back to the browser.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type   discord | webhook
 * @property string $target_enc
 * @property string|null $signing_secret_enc
 * @property string $label
 * @property bool $enabled
 * @property \Carbon\CarbonInterface|null $created_at
 */
class Channel extends LookoutModel
{
    use ScopeVisibilityTrait;

    protected $table = 'lookout_channels';

    protected $casts = [
        'user_id' => 'integer',
        'enabled' => 'boolean',
    ];
}
