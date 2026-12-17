#!/bin/sh
set -e

# Ensure isolated PostgreSQL database exists (safe when sharing a Postgres server)
if [ -n "$DB_HOST" ] && [ -n "$DB_DATABASE" ]; then
  php -r '
    $host = getenv("DB_HOST");
    $port = getenv("DB_PORT") ?: "5432";
    $user = getenv("DB_USERNAME") ?: "postgres";
    $pass = getenv("DB_PASSWORD") ?: "";
    $db   = getenv("DB_DATABASE") ?: "mercato";
    $pdo  = new PDO("pgsql:host={$host};port={$port};dbname=postgres", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $stmt = $pdo->prepare("SELECT 1 FROM pg_database WHERE datname = ?");
    $stmt->execute([$db]);
    if (!$stmt->fetchColumn()) {
      $safeDb = preg_replace("/[^a-zA-Z0-9_]/", "", $db);
      $pdo->exec("CREATE DATABASE \"{$safeDb}\"");
      fwrite(STDOUT, "[Mercato] Created isolated PostgreSQL database: {$safeDb}\n");
    }
  '
fi

php artisan migrate --force
php artisan db:rls

# Idempotent initial seed: only seed when tenants table is empty
if php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); exit(Illuminate\Support\Facades\DB::table("tenants")->count() === 0 ? 0 : 1);'; then
  php artisan db:seed --force
fi

PORT_VAL="${PORT:-8000}"
exec php -S "0.0.0.0:${PORT_VAL}" -t public router.php
