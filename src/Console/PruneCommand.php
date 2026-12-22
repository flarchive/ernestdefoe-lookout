<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Console;

use ErnestDefoe\Lookout\Support\MemberData;
use Illuminate\Console\Command;

/**
 * Daily: purge hourly totals older than 400 days, history left by a monitor deleted mid-check, and
 * the data of any member whose account is gone (deleted while Lookout's database was unreachable).
 */
class PruneCommand extends Command
{
    protected $signature = 'lookout:prune';

    protected $description = 'Purge old Lookout hourly totals and data of deleted members and monitors.';

    public function handle(MemberData $data): int
    {
        $n = $data->prune();
        $this->info("hourly {$n['hourly']}, orphans {$n['orphans']}, members {$n['members']}");

        return self::SUCCESS;
    }
}
