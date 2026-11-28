<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Admin › System health (CRM §25): scheduler, jobs, queue, backups, disk and the error list. */
class SystemHealthController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view-system-health');
    }

    public function index(Request $request): View
    {
        $resolved = $request->query('show') === 'resolved';

        return view('admin.system-health.index', [
            'checks' => SystemHealth::checks(),
            'systemErrors' => DB::table('system_errors')->when($resolved, fn ($q) => $q->whereNotNull('resolved_at'), fn ($q) => $q->whereNull('resolved_at'))->orderByDesc('last_seen_at')->limit(100)->get(),
            'resolved' => $resolved,
        ]);
    }

    public function resolve(Request $request, int $error): RedirectResponse
    {
        DB::table('system_errors')->where('id', $error)->update(['resolved_at' => now(), 'resolved_by' => $request->user()->id]);

        return back()->with('message', 'Marked as fixed. If it happens again it comes back here and you get an alert.');
    }
}
