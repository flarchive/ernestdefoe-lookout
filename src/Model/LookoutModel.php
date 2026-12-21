<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Model;

use Flarum\Database\AbstractModel;

/**
 * Base for Lookout's tables, all on the `lookout` connection (LookoutServiceProvider): Lookout's
 * own database in production, the forum's in tests. Never joined to forum tables in SQL (they may
 * be in another database): users are loaded separately, by id.
 */
abstract class LookoutModel extends AbstractModel
{
    protected $connection = 'lookout';
}
