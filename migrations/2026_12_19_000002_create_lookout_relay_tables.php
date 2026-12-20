<?php

declare(strict_types=1);

use ErnestDefoe\Lookout\LookoutConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// Community checks: forums that help confirm outages (ernestdefoe/lookout-relay) and their votes,
// and each monitor's opt-out. In production the checker's schema creates these in Lookout's own
// database instead. Laravel names every index (with the table prefix): never name one by hand.
return [
    'up' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        if (! $schema->hasTable('lookout_relays')) {
            $schema->create('lookout_relays', function (Blueprint $t): void {
                $t->increments('id');
                $t->unsignedInteger('user_id')->index();
                $t->string('url', 255);
                $t->string('key_id', 32)->unique();
                $t->string('secret_sealed', 255);
                $t->char('country', 2)->nullable();
                $t->string('status', 12)->default('pending')->index();
                $t->unsignedInteger('votes')->default(0);
                $t->unsignedInteger('disagreements')->default(0);
                $t->dateTime('last_hello_at')->nullable();
                $t->string('last_error', 255)->nullable();
                $t->timestamps();
            });
        }
        if (! $schema->hasTable('lookout_relay_votes')) {
            $schema->create('lookout_relay_votes', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('relay_id');
                $t->unsignedInteger('monitor_id');
                $t->double('at');
                $t->boolean('down')->nullable();
                $t->boolean('consensus')->nullable();
                $t->char('country', 2)->nullable();
                $t->unsignedInteger('ms')->nullable();
                $t->index(['monitor_id', 'at']);
                $t->index(['relay_id', 'at']);
            });
        }
        if (! $schema->hasColumn('lookout_monitors', 'community')) {
            $schema->table('lookout_monitors', function (Blueprint $t): void {
                $t->boolean('community')->default(true);
            });
        }
    },
    'down' => function (Builder $schema): void {
        if (resolve(LookoutConfig::class)->separate()) {
            return;
        }
        $schema->dropIfExists('lookout_relay_votes');
        $schema->dropIfExists('lookout_relays');
        if ($schema->hasColumn('lookout_monitors', 'community')) {
            $schema->table('lookout_monitors', function (Blueprint $t): void {
                $t->dropColumn('community');
            });
        }
    },
];
