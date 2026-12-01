<?php

namespace GoldenCorpus;

use Illuminate\Support\ServiceProvider;

/**
 * Registers before the package's own provider so its database config
 * already points at an ephemeral in-memory SQLite when it boots.
 */
final class InMemoryDatabaseProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['codicefiscale.database.path' => ':memory:']);
    }
}
