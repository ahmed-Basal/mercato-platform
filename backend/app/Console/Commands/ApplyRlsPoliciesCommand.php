<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ApplyRlsPoliciesCommand extends Command
{
    protected $signature = 'db:rls';

    protected $description = 'Apply idempotent PostgreSQL ENABLE & FORCE ROW LEVEL SECURITY policies across all 21 tenant-scoped tables';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->warn('Skipping PostgreSQL RLS policies: active database driver is not pgsql.');

            return self::SUCCESS;
        }

        $sqlPath = database_path('sql/rls.sql');
        if (! file_exists($sqlPath)) {
            $this->error("RLS SQL script not found at {$sqlPath}");

            return self::FAILURE;
        }

        $sql = (string) file_get_contents($sqlPath);
        DB::unprepared($sql);

        // Ensure non-superuser app role has privileges on existing tables if role exists
        $appUser = (string) config('mercato.rls_app_user', 'mercato_app');
        $roleExists = DB::selectOne('SELECT 1 AS ok FROM pg_roles WHERE rolname = ?', [$appUser]);
        if ($roleExists !== null) {
            DB::unprepared("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO \"{$appUser}\";");
            DB::unprepared("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO \"{$appUser}\";");
        }

        $this->info('PostgreSQL FORCE ROW LEVEL SECURITY policies applied across all 21 tenant-scoped tables.');

        return self::SUCCESS;
    }
}
