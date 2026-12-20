<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout;

use Flarum\Foundation\AbstractServiceProvider;
use Illuminate\Database\Capsule\Manager;

/**
 * Registers the `lookout` database connection that every Lookout model uses: Lookout's own
 * database (the checker's) when config.php has a "lookout" block, or config-lookout.php beside it
 * returns one (every key: config-lookout.example.php).
 *
 * Without it (tests, a plain install) `lookout` is the forum's own connection under another name,
 * and the migration creates the tables there. Laravel connects lazily: nothing is opened until a
 * Lookout page asks, so normal forum pages pay nothing.
 */
class LookoutServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(LookoutConfig::class);
        $this->container->bind(Support\Stats::class);

        $this->container->extend(Manager::class, function (Manager $manager): Manager {
            $db = $this->container->make(LookoutConfig::class)->db();
            if ($db !== null) {
                $manager->addConnection($db, 'lookout');
            } else {
                // same database and the very same connection object as the forum (one PDO, one transaction)
                $config = $this->container->make('config');
                $flarum = $config instanceof \Illuminate\Contracts\Config\Repository ? $config->get('database.connections.flarum') : null;
                $manager->addConnection(is_array($flarum) ? $flarum : [], 'lookout');
                $databases = $manager->getDatabaseManager();
                $databases->extend('lookout', fn () => $databases->connection('flarum'));
            }

            return $manager;
        });
    }
}
