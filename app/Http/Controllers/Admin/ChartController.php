<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tour;
use App\Support\Charts;
use App\Support\TripTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Admin › Charts (sprint note 28): pick a figure, a period and a grouping; see it as a chart and a table, or export it. */
class ChartController extends Controller
{
    public function index(Request $request)
    {
        $allowed = Charts::allowed($request->user());
        abort_if($allowed === [], 403);
        $tz = TripTime::tz();
        $f = $request->validate([
            'metric' => ['nullable', Rule::in(array_keys($allowed))],
            'group' => ['nullable', Rule::in(array_keys(Charts::GROUPS))],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'tour' => ['nullable', 'integer'],
        ]) + ['metric' => null, 'group' => null, 'from' => null, 'to' => null, 'tour' => null];
        $f['metric'] ??= array_key_first($allowed);
        $f['group'] ??= 'week';
        $from = Carbon::parse($f['from'] ?? now($tz)->subWeeks(11)->startOfWeek()->toDateString(), $tz);
        $to = Carbon::parse($f['to'] ?? now($tz)->toDateString(), $tz);
        if ($f['group'] === 'day' && $from->diffInDays($to) > 370) {
            $f['group'] = 'week'; // keep it readable
        }
        $data = Charts::series($f['metric'], $from, $to, $f['group'], $f['tour'] ? (int) $f['tour'] : null);
        [$label, $unit, , $hint] = $allowed[$f['metric']];

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($data, $label) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Period', $label]);
                foreach ($data as $row) {
                    fputcsv($out, [$row['label'], $row['value']]);
                }
                fclose($out);
            }, str($label)->slug().'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
        }

        return view('admin.charts.index', [
            'f' => $f, 'from' => $from, 'to' => $to, 'allowed' => $allowed, 'data' => $data, 'label' => $label, 'unit' => $unit, 'hint' => $hint,
            'total' => array_sum(array_column($data, 'value')),
            'tours' => in_array($f['metric'], ['customers'], true) ? collect() : Tour::with('translations')->get()->sortBy('name'),
        ]);
    }
}
