<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\FormGuard;
use App\Models\Setting;
use App\Support\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin › Spam protection (sprint notes 43–44): refused public form submissions, and blocked addresses. */
class AbuseController extends Controller
{
    public const REASONS = [
        'honeypot' => ['Bot trap filled', 'Hidden field only bots fill in'],
        'too_fast' => ['Sent too fast', 'Form sent back in under '.FormGuard::MIN_SECONDS.' seconds'],
        'no_token' => ['No page stamp', 'Posted without opening the page (or a very old page)'],
        'duplicate' => ['Duplicate', 'The same submission again within '.(FormGuard::DUPLICATE_SECONDS / 60).' minutes'],
        'rate_limited' => ['Too many requests', 'Over the per-minute limit for the form'],
        'blocked_ip' => ['Blocked address', 'From an address you blocked'],
    ];

    public function __construct()
    {
        $this->middleware('permission:view-system-health');
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['reason' => ['nullable', Rule::in(array_keys(self::REASONS))], 'ip' => ['nullable', 'ip']]);
        $since = now()->subDays(7);

        return view('admin.abuse.index', [
            'events' => DB::table('abuse_events')->when($f['reason'] ?? null, fn ($q, $r) => $q->where('reason', $r))->when($f['ip'] ?? null, fn ($q, $ip) => $q->where('ip', $ip))
                ->orderByDesc('id')->paginate(50)->withQueryString(),
            'byReason' => DB::table('abuse_events')->where('created_at', '>=', $since)->selectRaw('reason, count(*) n')->groupBy('reason')->pluck('n', 'reason'),
            'topIps' => DB::table('abuse_events')->where('created_at', '>=', $since)->selectRaw('ip, count(*) n, max(created_at) last_at')->groupBy('ip')->orderByDesc('n')->limit(10)->get(),
            'blocked' => FormGuard::blocked(),
            'f' => $f,
            'reasons' => self::REASONS,
        ]);
    }

    public function block(Request $request): RedirectResponse
    {
        $d = $request->validate(['ip' => ['required', 'ip'], 'action' => ['required', Rule::in(['block', 'unblock'])]]);
        abort_if($d['action'] === 'block' && $d['ip'] === $request->ip(), 422, 'That is your own address.');
        $list = collect(FormGuard::blocked());
        $list = $d['action'] === 'block' ? $list->push($d['ip'])->unique() : $list->reject(fn ($ip) => $ip === $d['ip']);
        Setting::set('blocked_ips', $list->values()->implode(','));
        Activity::record($d['action'] === 'block' ? 'ip_blocked' : 'ip_unblocked', null, ['ip' => $d['ip']]);

        return back()->with('message', $d['ip'].($d['action'] === 'block' ? ' is blocked from the public forms.' : ' can use the public forms again.'));
    }
}
