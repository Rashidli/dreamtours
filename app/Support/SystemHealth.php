<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * System health (CRM §25): error reporting, scheduler / scheduled-job / queue heartbeats, backups, disk.
 * Everything here must fail silently — health monitoring may never break the page or job it watches.
 */
class SystemHealth
{
    /** Scheduled commands and how stale their last success may get before it is a problem (minutes). */
    public const JOBS = [
        'trip:send-reminders' => ['Trip-day reminders', 5],
        'campaigns:dispatch-due' => ['Scheduled campaigns', 5],
        'messages:run-rules' => ['Reminder rules (daily 9:00)', 26 * 60],
        'bookings:send-seat-notices' => ['Seat number notices (daily 9:00)', 26 * 60],
    ];

    private static bool $recording = false;

    public static function beat(string $key, bool $ok = true, ?string $error = null, array $meta = []): void
    {
        try {
            $now = now();
            $row = ['updated_at' => $now] + ($ok ? ['last_ok_at' => $now] : ['last_failed_at' => $now, 'last_error' => mb_substr((string) $error, 0, 2000)]);
            if ($meta) {
                $row['meta'] = json_encode($meta);
            }
            DB::table('system_heartbeats')->updateOrInsert(['key' => $key], $row);
        } catch (Throwable) {
            // never let monitoring break the thing it monitors
        }
    }

    public static function heartbeat(string $key): ?object
    {
        try {
            return DB::table('system_heartbeats')->where('key', $key)->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** Called for every reported exception (bootstrap/app.php). Groups by class + file + line. */
    public static function recordError(Throwable $e): void
    {
        if (self::$recording) {
            return;
        }
        self::$recording = true;
        try {
            $file = str_replace(base_path().'/', '', $e->getFile());
            $fingerprint = sha1(get_class($e).'|'.$file.'|'.$e->getLine());
            $url = app()->runningInConsole() ? 'console: '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3)) : request()->method().' '.request()->path();
            $now = now();
            $existing = DB::table('system_errors')->where('fingerprint', $fingerprint)->first();
            if ($existing) {
                DB::table('system_errors')->where('id', $existing->id)->update(['count' => DB::raw('count + 1'), 'last_seen_at' => $now, 'message' => mb_substr($e->getMessage(), 0, 2000), 'url' => mb_substr($url, 0, 500), 'resolved_at' => null, 'resolved_by' => null]);
                $id = $existing->id;
                $new = $existing->resolved_at !== null; // came back after being marked fixed
                $occurrence = $existing->count + 1;
            } else {
                $id = DB::table('system_errors')->insertGetId(['fingerprint' => $fingerprint, 'class' => mb_substr(get_class($e), 0, 255), 'message' => mb_substr($e->getMessage(), 0, 2000), 'file' => mb_substr($file, 0, 500), 'line' => $e->getLine(), 'url' => mb_substr($url, 0, 500), 'first_seen_at' => $now, 'last_seen_at' => $now]);
                $new = true;
                $occurrence = 1;
            }
            if ($new) {
                Alerts::raise('system_error', 'system-error:'.$id.':'.$occurrence, 'Website error: '.class_basename($e), mb_substr($e->getMessage(), 0, 200), route('system-health.index'));
            }
        } catch (Throwable) {
            // the database may be the thing that is down; the log file still has it
        } finally {
            self::$recording = false;
        }
    }

    /** @return list<array{label: string, state: string, detail: string}>  state: ok | warn | fail */
    public static function checks(): array
    {
        $out = [];
        $age = fn (?string $at) => $at ? Carbon::parse($at)->diffInMinutes(now()) : null;
        $ago = fn (?string $at) => $at ? Carbon::parse($at)->diffForHumans() : 'never';

        $tick = self::heartbeat('scheduler');
        $tickAge = $age($tick?->last_ok_at);
        $out[] = ['label' => 'Scheduler (cron)', 'state' => $tickAge !== null && $tickAge <= 3 ? 'ok' : 'fail',
            'detail' => $tickAge === null ? 'Never ran — the server cron entry “* * * * * php artisan schedule:run” is missing. Reminders, seat notices, campaigns and backups do not run.' : 'Last run '.$ago($tick->last_ok_at).'.'];

        foreach (self::JOBS as $command => [$label, $maxMinutes]) {
            $b = self::heartbeat('task:'.$command);
            $okAge = $age($b?->last_ok_at);
            $failedLast = $b?->last_failed_at && (!$b->last_ok_at || $b->last_failed_at > $b->last_ok_at);
            $state = $failedLast ? 'fail' : ($okAge !== null && $okAge <= $maxMinutes ? 'ok' : ($tickAge !== null && $tickAge <= 3 && $okAge === null ? 'warn' : 'fail'));
            $schedulerOff = $tickAge === null || $tickAge > 3;
            $out[] = ['label' => $label, 'state' => $state, 'detail' => $failedLast ? 'Failed '.$ago($b->last_failed_at).': '.mb_substr((string) $b->last_error, 0, 200) : 'Last success '.$ago($b?->last_ok_at).'.'.($schedulerOff && $state !== 'ok' ? ' Not running because the scheduler is off.' : '')];
        }

        $ping = self::heartbeat('queue');
        $pingAge = $age($ping?->last_ok_at);
        $waiting = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->where('available_at', '<=', now()->timestamp)->whereNull('reserved_at')->min('available_at'); // delayed jobs are not late
        $stuck = $oldest && now()->timestamp - (int) $oldest > 15 * 60;
        $out[] = ['label' => 'Queue worker (emails)', 'state' => $stuck ? 'fail' : ($pingAge !== null && $pingAge <= 15 ? 'ok' : 'warn'),
            'detail' => ($stuck ? 'Jobs have been waiting over 15 minutes — is the worker running? ' : '').$waiting.' waiting. Last check-in '.$ago($ping?->last_ok_at).'.'];

        $failed = DB::table('failed_jobs')->count();
        $out[] = ['label' => 'Failed background jobs', 'state' => $failed ? 'warn' : 'ok', 'detail' => $failed ? $failed.' failed (see server: php artisan queue:failed).' : 'None.'];

        $mailer = (string) config('mail.default');
        $out[] = ['label' => 'Email sending', 'state' => in_array($mailer, ['log', 'array'], true) ? 'warn' : 'ok', 'detail' => in_array($mailer, ['log', 'array'], true) ? 'Mail is only written to the log — no email reaches customers until SMTP is connected.' : 'Sending through '.$mailer.'.'];

        $errors = DB::table('system_errors')->whereNull('resolved_at')->where('last_seen_at', '>=', now()->subDay())->count();
        $out[] = ['label' => 'Errors in the last 24 hours', 'state' => $errors ? 'warn' : 'ok', 'detail' => $errors ? $errors.' different '.str('error')->plural($errors).' — see below.' : 'None.'];

        $backup = self::heartbeat('backup');
        $meta = $backup?->meta ? json_decode($backup->meta, true) : [];
        $backupAge = $age($backup?->last_ok_at);
        $out[] = ['label' => 'Database backup on the server', 'state' => $backupAge !== null && $backupAge <= 26 * 60 && !($backup->last_failed_at && $backup->last_failed_at > $backup->last_ok_at) ? 'ok' : 'fail',
            'detail' => $backup?->last_failed_at && (!$backup->last_ok_at || $backup->last_failed_at > $backup->last_ok_at) ? 'Last backup FAILED '.$ago($backup->last_failed_at).': '.mb_substr((string) $backup->last_error, 0, 200) : ($backup?->last_ok_at ? 'Last '.$ago($backup->last_ok_at).(isset($meta['size']) ? ' · '.number_format($meta['size'] / 1024, 0).' KB' : '').(isset($meta['kept']) ? ' · '.$meta['kept'].' kept' : '').'. Hostinger also backs up the whole server.' : 'No backup made by the app yet (needs the scheduler). Hostinger’s own server backup still runs.')];

        $restore = self::heartbeat('restore_test');
        $restoreMeta = $restore?->meta ? json_decode($restore->meta, true) : [];
        $restoreFailed = $restore?->last_failed_at && (!$restore->last_ok_at || $restore->last_failed_at > $restore->last_ok_at);
        $restoreAge = $age($restore?->last_ok_at);
        $out[] = ['label' => 'Backup restore test (monthly)', 'state' => $restoreFailed ? 'fail' : ($restoreAge !== null && $restoreAge <= 35 * 24 * 60 ? 'ok' : 'warn'),
            'detail' => $restore ? ($restoreFailed ? 'Last test FAILED '.$ago($restore->last_failed_at) : 'Last successful test '.$ago($restore->last_ok_at)).(isset($restoreMeta['notes']) ? ' — '.$restoreMeta['notes'] : '').'.' : 'Not tested yet. On the server: sudo bash scripts/restore-test.sh '.base_path().' (see docs/DISASTER_RECOVERY.md).'];

        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if ($free && $total) {
            $pct = (int) round($free / $total * 100);
            $out[] = ['label' => 'Disk space', 'state' => $pct < 10 ? 'fail' : ($pct < 20 ? 'warn' : 'ok'), 'detail' => number_format($free / 1073741824, 1).' GB free ('.$pct.'%).'];
        }
        $out[] = ['label' => 'Debug mode', 'state' => config('app.debug') ? 'fail' : 'ok', 'detail' => config('app.debug') ? 'APP_DEBUG is on — error pages show internal details. Turn it off.' : 'Off.'];

        return $out;
    }

    public static function summary(): string
    {
        $states = array_column(self::checks(), 'state');

        return in_array('fail', $states, true) ? 'fail' : (in_array('warn', $states, true) ? 'warn' : 'ok');
    }
}
