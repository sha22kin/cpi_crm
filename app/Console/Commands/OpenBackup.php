<?php

namespace App\Console\Commands;

use App\Support\BackupCrypt;
use Illuminate\Console\Command;

/** Turns cpi-crm-….sql.gz.enc back into a .sql.gz that phpMyAdmin can import. */
class OpenBackup extends Command
{
    protected $signature = 'cpi:backup-open {file : The .sql.gz.enc file} {--password= : Default: CRM_BACKUP_PASSWORD}';

    protected $description = 'Decrypt an encrypted backup file';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $file = is_file($file) ? $file : storage_path('app/backups/'.basename($file));
        $password = (string) ($this->option('password') ?: config('crm.backup_password'));
        if (! is_file($file) || ! str_ends_with($file, '.enc') || $password === '') {
            $this->error('Give an existing .enc file and the backup password.');

            return self::FAILURE;
        }
        $out = substr($file, 0, -4);
        if (file_exists($out)) {
            $this->error("$out already exists.");

            return self::FAILURE;
        }
        try {
            BackupCrypt::decrypt($file, $out, $password);
            if (file_get_contents($out, false, null, 0, 2) !== "\x1f\x8b") {
                throw new \RuntimeException('Wrong backup password or damaged file.');
            }
        } catch (\RuntimeException $e) {
            @unlink($out);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Opened: $out");
        $this->warn('This copy is not encrypted: delete it after use.');

        return self::SUCCESS;
    }
}
