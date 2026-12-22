<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Console;

use ErnestDefoe\Lookout\Support\PlanReconciler;
use Illuminate\Console\Command;

/**
 * Hourly safety net for plan changes (a lapsed or renewed Pro, an account turning 7 days old).
 * Group changes are applied at once by ApplyPlanOnGroupsChanged; this catches everything else.
 */
class PlansCommand extends Command
{
    protected $signature = 'lookout:plans';

    protected $description = 'Pause or resume Lookout monitors to match each member\'s plan.';

    public function handle(PlanReconciler $reconciler): int
    {
        $n = $reconciler->run();
        $this->info("paused {$n['paused']}, resumed {$n['resumed']}, slowed {$n['slowed']}, restored {$n['restored']}, custom domains lapsed {$n['domains_lapsed']}, restored {$n['domains_restored']}");

        return self::SUCCESS;
    }
}
