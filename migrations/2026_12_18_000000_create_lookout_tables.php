<?php

declare(strict_types=1);

use ErnestDefoe\Lookout\LookoutConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/*
 * In production Lookout's tables live in their own database, created by the checker
 * (lookout-checker schema/mariadb.sql), and this migration does nothing. Without a "lookout"
 * block in config.php (tests, a plain install) it creates the same tables in the forum's
 * database, so the extension still works. Keep the two in step.
 * Laravel names every index here (with the table prefix): never name one by hand.
 */
return [
    'up' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate() || $schema->hasTable('lookout_monitors')) {
            return;
        }
        $schema->create('lookout_monitors', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->string('type', 16);
            $t->string('name', 100);
            $t->string('url', 2000)->default('');
            $t->string('tcp_host', 255)->nullable();
            $t->unsignedSmallInteger('tcp_port')->nullable();
            $t->unsignedInteger('interval_s')->default(300);
            $t->string('keyword', 200)->nullable();
            $t->boolean('keyword_absent')->default(false);
            $t->string('expect', 200)->nullable();
            $t->unsignedTinyInteger('timeout_s')->default(15);
            $t->unsignedInteger('slow_ms')->nullable();
            $t->string('verify_domain', 255)->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->boolean('staff')->default(false);
            $t->boolean('paused')->default(false);
            $t->timestamps();
        });
        $schema->create('lookout_state', function (Blueprint $t): void {
            $t->unsignedInteger('monitor_id')->primary();
            $t->string('state', 12)->default('new');
            $t->unsignedSmallInteger('fails')->default(0);
            $t->unsignedSmallInteger('oks')->default(0);
            $t->double('since')->nullable();
            $t->double('first_fail_at')->nullable();
            $t->double('last_check_at')->nullable();
            $t->string('last_error', 20)->nullable();
            $t->string('last_detail', 255)->nullable();
            $t->unsignedSmallInteger('last_status')->nullable();
            $t->unsignedInteger('last_ms')->nullable();
            $t->unsignedInteger('cert_expires')->nullable();
            $t->boolean('degraded')->default(false);
            $t->boolean('held')->default(false);
        });
        $schema->create('lookout_checks', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->dateTime('at', 3);
            $t->unsignedInteger('monitor_id');
            $t->boolean('ok');
            $t->string('error', 20)->nullable();
            $t->unsignedSmallInteger('status')->nullable();
            $t->unsignedInteger('ms')->nullable();
            $t->unsignedTinyInteger('family')->nullable();
            $t->string('location', 8)->default('box');
            $t->string('detail', 255)->nullable();
            $t->index(['monitor_id', 'at']);
        });
        $schema->create('lookout_hourly', function (Blueprint $t): void {
            $t->unsignedInteger('monitor_id');
            $t->dateTime('hour');
            $t->unsignedSmallInteger('checks');
            $t->unsignedSmallInteger('fails');
            $t->unsignedSmallInteger('down_s')->default(0);
            $t->unsignedSmallInteger('no_data_s')->default(0);
            $t->unsignedInteger('ms_p50')->nullable();
            $t->unsignedInteger('ms_p95')->nullable();
            $t->primary(['monitor_id', 'hour']);
        });
        $schema->create('lookout_incidents', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('monitor_id');
            $t->double('started_at');
            $t->double('ended_at')->nullable();
            $t->string('error', 20)->nullable();
            $t->string('detail', 255)->nullable();
            $t->boolean('confirmed')->default(true);
            $t->index(['monitor_id', 'started_at']);
        });
        $schema->create('lookout_outbox', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedInteger('monitor_id')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->string('event', 32);
            $t->text('payload');
            $t->double('created_at');
            $t->double('next_attempt_at');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->double('sent_at')->nullable();
            $t->double('push_at')->nullable()->index();
            $t->double('mail_at')->nullable()->index();
        });
        $schema->create('lookout_heartbeats', function (Blueprint $t): void {
            $t->unsignedInteger('monitor_id')->primary();
            $t->char('token', 32)->unique();
            $t->unsignedInteger('grace_s')->default(300);
            $t->double('last_ping_at')->nullable();
        });
        $schema->create('lookout_domains', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id');
            $t->string('domain', 253);
            $t->string('method', 8);
            $t->char('token', 16);
            $t->string('status', 10)->default('pending')->index();
            $t->string('detail', 255)->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->dateTime('checked_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'domain']);
        });
        $schema->create('lookout_channels', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->string('type', 10);
            $t->string('label', 60)->default('');
            $t->text('target_enc');
            $t->text('signing_secret_enc')->nullable();
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
        $schema->create('lookout_status_pages', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->string('slug', 40)->unique();
            $t->string('title', 80);
            $t->string('description', 255)->nullable();
            $t->boolean('is_public')->default(false);
            $t->string('monitor_ids', 500)->default('');
            $t->timestamps();
        });
        $schema->create('lookout_maintenance', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('monitor_id');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('note', 200)->nullable();
            $t->index(['monitor_id', 'ends_at']);
        });
    },
    'down' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        foreach (['lookout_maintenance', 'lookout_status_pages', 'lookout_channels', 'lookout_domains', 'lookout_heartbeats',
            'lookout_outbox', 'lookout_incidents', 'lookout_hourly', 'lookout_checks', 'lookout_state', 'lookout_monitors'] as $table) {
            $schema->dropIfExists($table);
        }
    },
];
