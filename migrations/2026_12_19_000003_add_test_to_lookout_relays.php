<?php

declare(strict_types=1);

use ErnestDefoe\Lookout\LookoutConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// A staff relay on one of our own forums is a test relay (never counted). In production the
// checker's schema adds the column to Lookout's own database instead.
return [
    'up' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate() || $schema->hasColumn('lookout_relays', 'test')) {
            return;
        }
        $schema->table('lookout_relays', function (Blueprint $t): void {
            $t->boolean('test')->default(false);
        });
    },
    'down' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate() || ! $schema->hasColumn('lookout_relays', 'test')) {
            return;
        }
        $schema->table('lookout_relays', function (Blueprint $t): void {
            $t->dropColumn('test');
        });
    },
];
