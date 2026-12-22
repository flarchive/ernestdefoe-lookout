<?php

declare(strict_types=1);

use ErnestDefoe\Lookout\LookoutConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// Lookout Pro: monitors the plan paused, and the member's own interval while the plan holds a
// slower one. In production the checker's schema adds them to Lookout's own database instead.
return [
    'up' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate() || $schema->hasColumn('lookout_monitors', 'plan_paused')) {
            return;
        }
        $schema->table('lookout_monitors', function (Blueprint $t): void {
            $t->boolean('plan_paused')->default(false);
            $t->unsignedInteger('chosen_interval_s')->nullable();
        });
    },
    'down' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate() || ! $schema->hasColumn('lookout_monitors', 'plan_paused')) {
            return;
        }
        $schema->table('lookout_monitors', function (Blueprint $t): void {
            $t->dropColumn(['plan_paused', 'chosen_interval_s']);
        });
    },
];
