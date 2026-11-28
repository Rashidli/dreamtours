<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingPayment;
use App\Models\Destination;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Tour;
use App\Support\Activity;
use App\Support\Finance;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/** Finance dashboard for a period (CRM §21): Super Admin and accounting roles only. */
class FinanceController extends Controller
{
    public const PRESETS = ['this_month' => 'This month', 'last_month' => 'Last month', 'this_year' => 'This year', 'last_12' => 'Last 12 months', 'custom' => 'Custom'];

    public function __construct()
    {
        $this->middleware('permission:view-finance-dashboard');
    }

    public function index(Request $request): Response|\Illuminate\View\View
    {
        $f = $this->filters($request);
        $d = Finance::dashboard($f);
        if ($format = $request->query('export')) {
            abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);
            Activity::record('finance_exported', null, ['format' => strtoupper($format), 'period' => $f['from'].' – '.$f['to']]);

            return $this->export($format, $f, $d);
        }

        return view('admin.finance.index', $d + [
            'f' => $f,
            'tours' => Tour::with('translations')->get()->sortBy('name'),
            'destinations' => Destination::with('translations')->get()->sortBy('name'),
            'categories' => ExpenseCategory::orderBy('sort_order')->get(),
            'payees' => Expense::query()->distinct()->orderBy('payee')->limit(300)->pluck('payee'),
            'methods' => BookingPayment::METHODS,
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'preset' => ['nullable', Rule::in(array_keys(self::PRESETS))],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'tour' => ['nullable', 'integer'], 'destination' => ['nullable', 'integer'], 'category' => ['nullable', 'integer'],
            'payee' => ['nullable', 'string', 'max:150'], 'method' => ['nullable', Rule::in(array_keys(BookingPayment::METHODS))],
        ]);
        $now = now()->timezone(ActivityLogController::DISPLAY_TIMEZONE);
        $preset = $v['preset'] ?? (isset($v['from']) ? 'custom' : 'this_month');
        [$from, $to] = match ($preset) {
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'last_12' => [$now->copy()->subMonths(11)->startOfMonth(), $now->copy()->endOfMonth()],
            'custom' => [Carbon::parse($v['from'] ?? $now->copy()->startOfMonth()), Carbon::parse($v['to'] ?? $now)],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        return array_merge($v, ['preset' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
    }

    private function export(string $format, array $f, array $d): Response
    {
        $tz = $d['tz'];
        $summary = [
            ['Period', $f['from'].' to '.$f['to']],
            ['Trips leaving in the period', (string) $d['departures']->count()],
            ['Gross booking value (booked)', $d['trips']['booked']],
            ['Outstanding receivables (these trips)', $d['trips']['outstanding']],
            ['Cash received in the period', $d['paid']],
            ['Refunds paid in the period', $d['refunded']],
            ['Net collected in the period', $d['net_collected']],
            ['Trip expenses (approved)', $d['trips']['expenses']],
            ['Overhead paid in the period', $d['overhead']],
            ['Partner commissions (these trips)', $d['trips']['commissions']],
            ['Advertising spend in the period', $d['ads']],
            ['Projected margin (these trips)', $d['trips']['projected']],
            ['Realized profit (trips that have left)', $d['realized']],
            ['Net profit (realized − overhead)', $d['net_profit']],
        ];
        $header = ['Date', 'Trip', 'Passengers', 'Booked', 'Collected', 'Outstanding', 'Expenses', 'Commissions', 'Projected margin', 'Cash position'];
        $table = $d['departures']->map(fn ($dep) => array_merge([$dep->departs_at->timezone($tz)->format('Y-m-d'), $dep->tour?->name ?? ''], [
            (string) $d['rows'][$dep->id]['passengers'], $d['rows'][$dep->id]['booked'], $d['rows'][$dep->id]['collected'], $d['rows'][$dep->id]['outstanding'],
            $d['rows'][$dep->id]['expenses'], $d['rows'][$dep->id]['commissions'], $d['rows'][$dep->id]['projected'], $d['rows'][$dep->id]['cash_position'],
        ]))->all();
        $name = 'dreamtour-finance-'.$f['from'].'-to-'.$f['to'];

        return match ($format) {
            'csv' => response()->streamDownload(function () use ($summary, $header, $table) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                foreach ($summary as $line) { fputcsv($out, $line); }
                fputcsv($out, []);
                fputcsv($out, $header);
                foreach ($table as $line) { fputcsv($out, $line); }
                fclose($out);
            }, "$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8']),
            'xlsx' => response()->streamDownload(function () use ($summary, $header, $table) {
                $writer = new Writer();
                $writer->openToFile('php://output');
                foreach ($summary as $line) { $writer->addRow(Row::fromValues($line)); }
                $writer->addRow(Row::fromValues([]));
                $writer->addRow(Row::fromValues($header));
                foreach ($table as $line) { $writer->addRow(Row::fromValues(array_map(fn ($v) => is_numeric($v) && str_contains((string) $v, '.') ? (float) $v : $v, $line))); }
                $writer->close();
            }, "$name.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            default => (function () use ($summary, $header, $table, $name) {
                $options = new Options();
                $options->set('defaultFont', 'DejaVu Sans');
                $options->set('isRemoteEnabled', false);
                $pdf = new Dompdf($options);
                $pdf->loadHtml(view('admin.finance.pdf', compact('summary', 'header', 'table'))->render());
                $pdf->setPaper('letter', 'landscape');
                $pdf->render();

                return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"']);
            })(),
        };
    }
}
