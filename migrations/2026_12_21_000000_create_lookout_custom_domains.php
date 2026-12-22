<?php

declare(strict_types=1);

use ErnestDefoe\Lookout\LookoutConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// A status page's own address (status.myforum.com, Lookout Pro), and lookout_meta (the checker's
// key/value table: the box reports the names it already serves there). In production the checker's
// schema (lookout-checker schema/mariadb.sql) creates both in Lookout's own database: keep them in step.
return [
    'up' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        if (! $schema->hasTable('lookout_meta')) {
            $schema->create('lookout_meta', function (Blueprint $t): void {
                $t->string('k', 64)->primary();
                $t->text('v');
            });
        }
        if ($schema->hasTable('lookout_custom_domains')) {
            return;
        }
        $schema->create('lookout_custom_domains', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->unsignedInteger('status_page_id')->unique();
            $t->string('host', 253)->unique();
            $t->string('state', 12)->default('waiting_dns');
            $t->string('detail', 255)->nullable();
            $t->unsignedSmallInteger('tries')->default(0);
            $t->dateTime('next_try_at')->nullable();
            $t->dateTime('first_try_at')->nullable();
            $t->dateTime('cert_expires')->nullable();
            $t->dateTime('lapsed_at')->nullable();
            $t->dateTime('dns_gone_since')->nullable();
            $t->dateTime('checked_at')->nullable();
            $t->timestamps();
        });
    },
    'down' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        $schema->dropIfExists('lookout_custom_domains');
        $schema->dropIfExists('lookout_meta');
    },
];
