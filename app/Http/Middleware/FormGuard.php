<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint notes 43–44 — protection of the public forms, without an outside CAPTCHA service:
 *  - blocked IP addresses are refused;
 *  - a time trap: every page carries an encrypted "page shown at" stamp (meta form-ts) that the browser sends back
 *    with the form. A form sent back in under MIN_SECONDS, or without a valid stamp, was not filled in by a person;
 *  - the same submission from the same address within DUPLICATE_SECONDS is refused as a duplicate;
 *  - honeypot hits (the hidden "website" field) are logged; the controllers still answer them with a fake success.
 * Every refusal is written to abuse_events (Admin › Spam protection), where an address can be blocked.
 */
class FormGuard
{
    public const MIN_SECONDS = 2;
    public const DUPLICATE_SECONDS = 120;

    /** Tests post forms directly; they switch the stamp check on when they test it. */
    public static ?bool $requireStamp = null;

    public static function token(): string
    {
        return Crypt::encryptString((string) time());
    }

    public function handle(Request $request, Closure $next, string $mode = 'all'): Response
    {
        $ip = (string) $request->ip();
        if (in_array($ip, self::blocked(), true)) {
            self::log($request, 'blocked_ip');

            return $this->refuse($request, 'Sorry, we could not accept this request. Please call or email us instead.', 403);
        }
        if (filled($request->input('website'))) {
            self::log($request, 'honeypot'); // the controller answers with a fake success
        }

        $stamp = (string) ($request->input('_ft') ?: $request->header('X-Form-Ts'));
        $require = self::$requireStamp ?? !app()->runningUnitTests();
        if ($stamp === '' && $require) {
            self::log($request, 'no_token');

            return $this->refuse($request, 'This page was open too long or did not load fully. Please reload the page and send the form again.');
        }
        if ($stamp !== '') {
            try {
                $shown = (int) Crypt::decryptString($stamp);
            } catch (\Throwable) {
                $shown = null;
            }
            if ($shown === null) {
                self::log($request, 'no_token');

                return $this->refuse($request, 'This page was open too long or did not load fully. Please reload the page and send the form again.');
            }
            if (time() - $shown < self::MIN_SECONDS) {
                self::log($request, 'too_fast');

                return $this->refuse($request, 'That was very fast — please check the form and send it again.');
            }
        }

        if ($mode !== 'noduplicate') {
            $payload = collect($request->except(['_token', '_ft', 'website', 'submission_token']))->map(fn ($v) => $v instanceof \Illuminate\Http\UploadedFile ? $v->getClientOriginalName().$v->getSize() : $v)->all();
            $key = 'form-dup:'.sha1($ip.'|'.$request->path().'|'.json_encode($payload));
            if (!Cache::add($key, 1, self::DUPLICATE_SECONDS)) {
                self::log($request, 'duplicate');

                return $this->refuse($request, 'We already received this — there is no need to send it again.', 409);
            }
            $errorsBefore = $request->hasSession() ? $request->session()->get('errors') : null;
            $response = $next($request);
            // Only a submission that went through counts: a form refused for a typo can be fixed and sent again.
            $newErrors = $request->hasSession() && $request->session()->get('errors') !== $errorsBefore;
            if ($response->getStatusCode() >= 400 || ($newErrors && $response->isRedirection())) {
                Cache::forget($key);
            }

            return $response;
        }

        return $next($request);
    }

    private function refuse(Request $request, string $message, int $status = 422): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['form' => [$message]]], $status);
        }

        return back()->withInput($request->except(['_token', '_ft', 'payment_proof', 'proof', 'file']))->withErrors(['form' => $message]);
    }

    /** @return list<string> */
    public static function blocked(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) setting('blocked_ips', '')))));
    }

    public static function log(Request $request, string $reason): void
    {
        try {
            DB::table('abuse_events')->insert([
                'ip' => (string) $request->ip(),
                'route' => mb_substr((string) ($request->route()?->getName() ?? $request->path()), 0, 100),
                'reason' => $reason,
                'email' => mb_substr((string) ($request->input('email') ?? $request->input('newsletter_email') ?? ''), 0, 255) ?: null,
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
