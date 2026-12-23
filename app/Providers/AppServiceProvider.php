<?php

namespace App\Providers;

use App\Database\AuditedPostgresConnection;
use App\Database\AuditedSQLiteConnection;
use App\Models\Util;
use Illuminate\Database\Connection;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Every write to the audited tables records who made it (created_by / updated_by, application history).
        Connection::resolverFor('pgsql', fn ($pdo, $database, $prefix, $config) => new AuditedPostgresConnection($pdo, $database, $prefix, $config));
        Connection::resolverFor('sqlite', fn ($pdo, $database, $prefix, $config) => new AuditedSQLiteConnection($pdo, $database, $prefix, $config));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin-maintained settings (Maintenance > Utils) override the config/.env defaults.
        Util::applyToConfig();
    }
}
