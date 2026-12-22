<?php

declare(strict_types=1);

use ErnestDefoe\Lookout\LookoutConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// Monitored sites' own icons (fetched and served by the checker) and the status page's "Show site icons"
// switch. In production the checker's schema creates both in Lookout's own database: keep them in step.
return [
    'up' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        if (! $schema->hasTable('lookout_icons')) {
            $schema->create('lookout_icons', function (Blueprint $t): void {
                $t->unsignedInteger('monitor_id')->primary();
                $t->string('url', 2000);
                $t->string('status', 8)->default('none');
                $t->char('token', 24)->nullable()->unique();
                $t->string('mime', 16)->nullable();
                $t->string('tone', 8)->nullable();
                $t->unsignedSmallInteger('width')->nullable();
                $t->unsignedSmallInteger('height')->nullable();
                $t->binary('data')->nullable();
                $t->string('source', 2000)->nullable();
                $t->string('detail', 64)->nullable();
                $t->unsignedSmallInteger('fails')->default(0);
                $t->dateTime('fetched_at')->nullable();
                $t->dateTime('next_at')->nullable()->index();
            });
        }
        if (! $schema->hasColumn('lookout_status_pages', 'show_icons')) {
            $schema->table('lookout_status_pages', function (Blueprint $t): void {
                $t->boolean('show_icons')->default(false);
            });
        }
    },
    'down' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        $schema->dropIfExists('lookout_icons');
        if ($schema->hasColumn('lookout_status_pages', 'show_icons')) {
            $schema->table('lookout_status_pages', function (Blueprint $t): void {
                $t->dropColumn('show_icons');
            });
        }
    },
];
