<?php

namespace App\Console\Commands;

use App\Support\SystemHealth;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Daily database dump on the server (CRM §25), in addition to Hostinger's whole-server backup:
 * storage/app/backups/db-YYYY-MM-DD-HHMM.sql.gz, the newest --keep (default 14) are kept.
 * Only files this command made (db-*.sql.gz in that folder) are ever removed.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database {--keep=14}';

    protected $description = 'Dump the database to storage/app/backups (gzip) and keep the newest copies';

    public function handle(): int
    {
        $c = config('database.connections.'.config('database.default'));
        $dir = storage_path('app/backups');
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $file = $dir.'/db-'.now()->format('Y-m-d-Hi').'.sql.gz';
        $cnf = tempnam(sys_get_temp_dir(), 'dbc');
        file_put_contents($cnf, "[client]\nuser=\"{$c['username']}\"\npassword=\"{$c['password']}\"\nhost=\"{$c['host']}\"\nport=\"{$c['port']}\"\n");
        chmod($cnf, 0600);
        try {
            $cmd = 'set -o pipefail; mysqldump --defaults-extra-file='.escapeshellarg($cnf).' --single-transaction --quick --no-tablespaces --routines --default-character-set=utf8mb4 '.escapeshellarg($c['database']).' | gzip -9 > '.escapeshellarg($file.'.part');
            $p = Process::fromShellCommandline('bash -c '.escapeshellarg($cmd))->setTimeout(900);
            $p->run();
            if (!$p->isSuccessful() || !is_file($file.'.part') || filesize($file.'.part') < 1024) {
                @unlink($file.'.part');
                throw new \RuntimeException('mysqldump failed: '.(trim($p->getErrorOutput()) ?: 'empty dump'));
            }
            rename($file.'.part', $file);
            chmod($file, 0600);
        } catch (\Throwable $e) {
            SystemHealth::beat('backup', false, $e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            @unlink($cnf);
        }

        $all = glob($dir.'/db-*.sql.gz') ?: [];
        rsort($all);
        foreach (array_slice($all, max(1, (int) $this->option('keep'))) as $old) {
            @unlink($old);
        }
        SystemHealth::beat('backup', true, null, ['file' => basename($file), 'size' => filesize($file), 'kept' => min(count($all), max(1, (int) $this->option('keep')))]);
        $this->info('Backup written: '.basename($file).' ('.number_format(filesize($file) / 1024).' KB)');

        return self::SUCCESS;
    }
}
