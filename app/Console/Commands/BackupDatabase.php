<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Full MySQL backup as a gzipped .sql file, written with PHP only (shared
 * hosting often has no mysqldump). Restore: phpMyAdmin → Import the file.
 *
 *   php artisan cpi:backup            (cPanel cron: once a day)
 */
class BackupDatabase extends Command
{
    protected $signature = 'cpi:backup {--keep= : How many backup files to keep (default CRM_BACKUP_KEEP)}';

    protected $description = 'Back up the whole database to storage/app/backups (gzipped SQL)';

    /** Short-lived data that is not worth backing up. */
    private const SKIP_DATA = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    public function handle(): int
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->error("Backups need MySQL/MariaDB (current driver: $driver).");

            return self::FAILURE;
        }

        $dir = storage_path('app/backups');
        if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create $dir");
        }
        $file = $dir.'/cpi-crm-'.now()->format('Y-m-d_His').'.sql.gz';
        $tmp = $file.'.part';
        $gz = gzopen($tmp, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("Cannot write $tmp");
        }

        $pdo = DB::connection()->getPdo();
        $database = DB::connection()->getDatabaseName();
        $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));

        gzwrite($gz, "-- CPI Management & Technology — database backup\n-- Database: $database\n-- Created: ".now()->toDateTimeString()."\n\n"
            ."SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $rows = 0;
        foreach ($tables as $table) {
            $create = array_values((array) DB::selectOne("SHOW CREATE TABLE `$table`"))[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `$table`;\n$create;\n\n");
            if (in_array($table, self::SKIP_DATA, true)) {
                continue;
            }

            $batch = [];
            $columns = null;
            foreach (DB::table($table)->cursor() as $row) {
                $row = (array) $row;
                $columns ??= '`'.implode('`,`', array_keys($row)).'`';
                $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                $rows++;
                if (count($batch) >= 200) {
                    gzwrite($gz, "INSERT INTO `$table` ($columns) VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, "INSERT INTO `$table` ($columns) VALUES\n".implode(",\n", $batch).";\n");
            }
            gzwrite($gz, "\n");
        }

        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- end of backup\n");
        gzclose($gz);
        rename($tmp, $file);

        $keep = max(1, (int) ($this->option('keep') ?? config('crm.backup_keep', 14)));
        $all = glob($dir.'/cpi-crm-*.sql.gz') ?: [];
        rsort($all);
        foreach (array_slice($all, $keep) as $old) {
            @unlink($old);
        }

        $this->info(sprintf('Backup saved: %s (%d tables, %d rows, %.1f KB). Keeping the latest %d.',
            basename($file), count($tables), $rows, filesize($file) / 1024, $keep));

        return self::SUCCESS;
    }
}
