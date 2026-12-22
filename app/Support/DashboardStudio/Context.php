<?php

namespace App\Support\DashboardStudio;

use App\Models\User;
use App\Support\TripTime;
use Illuminate\Support\Carbon;

/**
 * One widget's evaluation window: the period (Toronto time), the comparison period, and the filters that apply
 * (dashboard-wide category / departure location plus the widget's own). Timestamps (created_at…) are compared in
 * UTC; date columns (paid_on, spent_on, due dates) by Toronto date; departs_at as Toronto wall-clock text, never
 * converted (it is wall-clock time stored in a UTC column — see TripTime).
 */
class Context
{
    public const RANGES = [
        'today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'last_7_days' => 'Last 7 days',
        'this_month' => 'This month', 'last_month' => 'Last month', 'last_30_days' => 'Last 30 days', 'this_quarter' => 'This quarter',
        'this_year' => 'This year', 'next_7_days' => 'Next 7 days', 'next_30_days' => 'Next 30 days',
        'all_time' => 'All time', 'custom' => 'Custom range',
    ];

    public const COMPARE = ['off' => 'Off', 'previous_day' => 'Previous day', 'previous_week' => 'Previous week', 'previous_month' => 'Previous period', 'previous_year' => 'Same period last year'];

    public Carbon $from;
    public Carbon $to;
    public ?Context $previous = null;
    public string $rangeKey;

    /** @param array{category?: int|null, location?: int|null, tours?: list<int>, categories?: list<int>} $filters */
    public function __construct(public User $user, string $range, ?string $customFrom = null, ?string $customTo = null, public array $filters = [], public array $options = [])
    {
        [$this->from, $this->to] = self::window($range, $customFrom, $customTo);
        $this->rangeKey = $range;
    }

    /** @return array{0: Carbon, 1: Carbon} start and end in Toronto time */
    public static function window(string $range, ?string $from = null, ?string $to = null): array
    {
        $now = now(TripTime::tz());

        return match ($range) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'this_week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'this_quarter' => [$now->copy()->firstOfQuarter()->startOfDay(), $now->copy()->lastOfQuarter()->endOfDay()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'next_7_days' => [$now->copy()->startOfDay(), $now->copy()->addDays(6)->endOfDay()],
            'next_30_days' => [$now->copy()->startOfDay(), $now->copy()->addDays(29)->endOfDay()],
            'all_time' => [Carbon::create(2000, 1, 1, 0, 0, 0, TripTime::tz()), $now->copy()->addYears(5)->endOfDay()],
            'custom' => [
                $from ? Carbon::parse($from, TripTime::tz())->startOfDay() : $now->copy()->startOfMonth(),
                $to ? Carbon::parse($to, TripTime::tz())->endOfDay() : $now->copy()->endOfDay(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
    }

    /** The same-length period before this one (by the dashboard's compare setting), or null when comparing is off. */
    public function withComparison(string $compare): self
    {
        if ($compare === 'off' || $this->rangeKey === 'all_time') {
            return $this;
        }
        $prev = clone $this;
        $shift = fn (Carbon $c) => match ($compare) {
            'previous_day' => $c->copy()->subDay(),
            'previous_week' => $c->copy()->subWeek(),
            'previous_year' => $c->copy()->subYear(),
            default => $c->copy()->subMonthNoOverflow(),
        };
        $wholeMonths = $this->from->isSameDay($this->from->copy()->startOfMonth()) && $this->to->isSameDay($this->to->copy()->endOfMonth());
        $step = ['previous_day' => 1, 'previous_week' => 7, 'previous_month' => 31][$compare] ?? null;
        if ($step !== null && $wholeMonths && ($compare === 'previous_month' || $this->from->diffInDays($this->to) >= $step)) {
            // Whole months (a month, a quarter, a year) compare with the same number of months just before:
            // This month → last month, This quarter → last quarter, This year → last year.
            $months = (int) round($this->from->diffInMonths($this->to->copy()->addSecond()));
            $months = max(1, $months);
            $prev->from = $this->from->copy()->subMonthsNoOverflow($months)->startOfMonth();
            $prev->to = $this->from->copy()->subMonthNoOverflow()->endOfMonth();
        } elseif ($step !== null && $this->from->diffInDays($this->to) >= $step) {
            // A period longer than the step compares with the period of the same length just before it.
            $len = (int) ceil($this->from->diffInSeconds($this->to));
            $prev->to = $this->from->copy()->subSecond();
            $prev->from = $prev->to->copy()->subSeconds($len);
        } else {
            $prev->from = $shift($this->from);
            $prev->to = $shift($this->to);
        }
        $prev->previous = null;
        $this->previous = $prev;

        return $this;
    }

    public function fromUtc(): string { return $this->from->copy()->utc()->format('Y-m-d H:i:s'); }
    public function toUtc(): string { return $this->to->copy()->utc()->format('Y-m-d H:i:s'); }
    public function fromDate(): string { return $this->from->toDateString(); }
    public function toDate(): string { return $this->to->toDateString(); }
    /** departs_at bounds: Toronto wall-clock text, compared as stored. */
    public function fromWall(): string { return $this->from->format('Y-m-d H:i:s'); }
    public function toWall(): string { return $this->to->format('Y-m-d H:i:s'); }

    public function option(string $key, mixed $default = null): mixed
    {
        $value = $this->filters[$key] ?? $this->options[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }
}
