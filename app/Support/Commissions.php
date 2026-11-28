<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerCommissionRule;
use App\Models\PartnerPayout;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Partner commissions (CRM §17).
 *
 * Earned when the booking is confirmed (or completed) AND paid in full. Amount = flat rate per passenger;
 * complimentary passengers do not count, discounted ones do. The rate is chosen once, when the booking first
 * gets a commission row, and stored with the rule as it was (rule_snapshot) — later rule edits never change it.
 *
 * How the ledger follows the booking (sync): the booking "should" carry target = rate × eligible passengers
 * (0 when cancelled). Rows not yet paid are adjusted to that target (or reversed when it is 0). Paid rows are
 * never touched: if the target falls below what was paid (cancellation, refund, fewer passengers) a negative
 * adjustment row is added and deducted from the next payout; if it rises, a positive one. (AT-13)
 *
 * Rule priority: partner + tour → partner + price band → partner default → all partners + tour → band → default.
 * Price bands use the date's base fare per person.
 */
class Commissions
{
    public static function rule(Booking $booking): ?PartnerCommissionRule
    {
        $booking->loadMissing('departure');
        $fare = $booking->departure?->price;
        $rules = PartnerCommissionRule::where('is_active', true)
            ->where(fn ($q) => $q->where('partner_id', $booking->partner_id)->orWhereNull('partner_id'))
            ->where(fn ($q) => $q->where('tour_id', $booking->tour_id)->orWhereNull('tour_id'))
            ->get()
            ->filter(fn ($r) => $r->tour_id || $r->min_price === null && $r->max_price === null || ($fare !== null
                && ($r->min_price === null || Money::cmp($fare, $r->min_price) >= 0)
                && ($r->max_price === null || Money::cmp($fare, $r->max_price) <= 0)));

        return $rules->sortBy(fn ($r) => [
            $r->partner_id ? 0 : 1,
            $r->tour_id ? 0 : (($r->min_price !== null || $r->max_price !== null) ? 1 : 2),
            -$r->id,
        ])->first();
    }

    /** Passengers that earn commission: everyone except complimentary seats. */
    public static function quantity(Booking $booking): int
    {
        if ($booking->payment_status === 'complimentary') {
            return 0;
        }
        $booking->loadMissing('passengers');
        $count = max($booking->passengers->count(), (int) $booking->participant_count);
        $free = DB::table('booking_adjustments')->where(['booking_id' => $booking->id, 'kind' => 'complimentary', 'status' => 'active'])->whereNotNull('booking_passenger_id')->distinct()->count('booking_passenger_id');

        return max(0, $count - $free);
    }

    public static function earned(Booking $booking): bool
    {
        return in_array($booking->status, ['confirmed', 'completed'], true)
            && Money::cmp($booking->outstanding_amount ?? '0', 0) <= 0
            && Money::cmp($booking->amount_paid ?? '0', 0) > 0;
    }

    /** Bring the ledger in line with the booking. Safe to call after any change, any number of times. */
    public static function sync(Booking $booking): void
    {
        if (!$booking->partner_id && !PartnerCommission::where('booking_id', $booking->id)->exists()) {
            return;
        }
        DB::transaction(function () use ($booking) {
            $booking = Booking::with(['passengers', 'departure'])->lockForUpdate()->find($booking->id);
            if (!$booking) {
                return;
            }
            $rows = PartnerCommission::where('booking_id', $booking->id)->where('status', '!=', 'reversed')->lockForUpdate()->get();

            // Partner changed (reassigned by an admin): the old partner's unpaid rows are reversed, paid ones clawed back.
            foreach ($rows->where('partner_id', '!=', $booking->partner_id) as $row) {
                self::retire($row, 'Booking reassigned to another partner');
            }
            $rows = $rows->where('partner_id', $booking->partner_id);
            if (!$booking->partner_id) {
                return;
            }

            $first = PartnerCommission::where(['booking_id' => $booking->id, 'partner_id' => $booking->partner_id, 'kind' => 'commission'])->oldest('id')->first();
            if ($first) {
                [$ruleId, $rate, $snapshot] = [$first->rule_id, $first->rate, $first->rule_snapshot];
            } else {
                $rule = self::rule($booking);
                if (!$rule) {
                    return; // no rule for this partner: nothing to earn
                }
                [$ruleId, $rate, $snapshot] = [$rule->id, Money::of($rule->amount_per_passenger), ['rule_id' => $rule->id, 'scope' => $rule->scopeLabel(), 'partner' => $rule->partner_id ? 'this partner' : 'all partners', 'amount_per_passenger' => Money::of($rule->amount_per_passenger), 'at' => now()->toIso8601String()]];
            }
            $qty = $booking->status === 'cancelled' ? 0 : self::quantity($booking);
            $target = Money::mul($rate, $qty);
            $status = self::earned($booking) ? 'eligible' : 'pending';
            $currency = $booking->currency ?: 'CAD';

            $paid = Money::add('0', ...$rows->where('status', 'paid')->pluck('amount')->all());
            $open = $rows->whereIn('status', ['pending', 'eligible', 'approved'])->whereNull('payout_id');
            $wantOpen = Money::sub($target, $paid); // what the unpaid rows should add up to (negative = claw back)

            if (Money::isZero($wantOpen)) {
                foreach ($open as $row) {
                    self::retire($row, $qty ? 'Already paid in full' : ($booking->status === 'cancelled' ? 'Booking cancelled' : 'No passengers earn commission'));
                }

                return;
            }
            $keep = $open->sortBy('id')->first();
            foreach ($open->where('id', '!=', $keep?->id) as $row) {
                self::retire($row, 'Merged into one row');
            }
            $kind = Money::cmp($paid, 0) > 0 ? 'adjustment' : 'commission';
            // A clawback (negative) is deducted from the next payout, so it counts as approved straight away.
            $rowStatus = Money::cmp($wantOpen, 0) < 0 ? 'approved' : ($keep && $keep->status === 'approved' && $status === 'eligible' && Money::cmp($keep->amount, $wantOpen) === 0 ? 'approved' : $status);
            $attrs = ['partner_id' => $booking->partner_id, 'booking_id' => $booking->id, 'kind' => $kind, 'rule_id' => $ruleId, 'rule_snapshot' => $snapshot, 'rate' => $rate, 'quantity' => $qty - (int) $rows->where('status', 'paid')->sum('quantity'), 'amount' => $wantOpen, 'currency' => $currency, 'status' => $rowStatus,
                'note' => $kind === 'adjustment' ? (Money::cmp($wantOpen, 0) < 0 ? 'Claw back: the booking now earns less than was paid' : 'Top-up: the booking now earns more than was paid') : null];
            if ($rowStatus === 'eligible' && (!$keep || $keep->status !== 'eligible')) {
                $attrs['eligible_at'] = now();
            }
            if ($rowStatus === 'approved' && Money::cmp($wantOpen, 0) < 0) {
                $attrs['approved_at'] = now();
            }
            if ($rowStatus === 'pending') {
                $attrs += ['eligible_at' => null, 'approved_at' => null, 'approved_by' => null];
            }
            if ($keep) {
                $before = [$keep->amount, $keep->status];
                $keep->fill($attrs)->save();
                if ($before !== [$keep->amount, $keep->status]) {
                    Activity::record('commission_changed', $booking, ['amount' => [$before[0], $keep->amount], 'status' => [$before[1], $keep->status]]);
                }
            } else {
                PartnerCommission::create($attrs);
                Activity::record('commission_added', $booking, ['amount' => $wantOpen, 'partner' => $booking->partner?->name]);
            }
        });
    }

    /** Take a row out of play: unpaid → reversed; paid → a negative adjustment for the same amount. */
    private static function retire(PartnerCommission $row, string $reason): void
    {
        if ($row->status === 'paid') {
            PartnerCommission::create(['partner_id' => $row->partner_id, 'booking_id' => $row->booking_id, 'kind' => 'adjustment', 'rule_id' => $row->rule_id, 'rule_snapshot' => $row->rule_snapshot, 'rate' => $row->rate, 'quantity' => -$row->quantity, 'amount' => Money::sub('0', $row->amount), 'currency' => $row->currency, 'status' => 'approved', 'approved_at' => now(), 'note' => 'Claw back: '.$reason]);

            return;
        }
        $row->forceFill(['status' => 'reversed', 'reversed_at' => now(), 'reversed_reason' => $reason])->save();
    }

    /** @param Collection<int, PartnerCommission> $rows */
    public static function approve(Collection $rows, User $by): int
    {
        $n = 0;
        foreach ($rows->where('status', 'eligible') as $row) {
            $row->forceFill(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $by->id])->save();
            $n++;
        }

        return $n;
    }

    /**
     * Pay a partner the approved rows (clawbacks included). Rows are locked and must still be approved and
     * unpaid, so the same commission can never be paid twice (two people clicking at once included).
     *
     * @param  list<int>  $ids
     */
    public static function pay(Partner $partner, array $ids, array $data, User $by): PartnerPayout
    {
        return DB::transaction(function () use ($partner, $ids, $data, $by) {
            $rows = PartnerCommission::whereIn('id', $ids)->where('partner_id', $partner->id)->lockForUpdate()->get();
            if ($rows->count() !== count(array_unique($ids)) || $rows->contains(fn ($r) => $r->status !== 'approved' || $r->payout_id)) {
                throw ValidationException::withMessages(['commissions' => 'Some of these commissions were paid or changed meanwhile. Reload the page and try again.']);
            }
            $total = Money::add('0', ...$rows->pluck('amount')->all());
            if (Money::cmp($total, 0) <= 0) {
                throw ValidationException::withMessages(['commissions' => 'The selected rows add up to '.money($total).'. Choose commissions worth more than the claw backs.']);
            }
            $payout = PartnerPayout::create(['partner_id' => $partner->id, 'amount' => $total, 'currency' => $rows->first()->currency, 'paid_on' => $data['paid_on'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'evidence_path' => $data['evidence_path'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $by->id]);
            PartnerCommission::whereIn('id', $rows->pluck('id'))->update(['status' => 'paid', 'payout_id' => $payout->id, 'paid_at' => now()]);
            Activity::record('partner_paid', $partner, ['amount' => $total, 'commissions' => $rows->count(), 'method' => $data['method']]);

            return $payout;
        });
    }

    /** Admin reassigns who brought this booking (audited); the ledger follows. */
    public static function assign(Booking $booking, ?Partner $partner, User $by, string $reason): void
    {
        $from = $booking->partner;
        $booking->forceFill(['partner_id' => $partner?->id])->saveQuietly();
        Activity::record('partner_assigned', $booking, ['partner' => [$from?->name, $partner?->name], 'reason' => $reason]);
        if ($partner && $booking->customer && !$booking->customer->partner_id) {
            $booking->customer->forceFill(['partner_id' => $partner->id])->saveQuietly();
        }
        self::sync($booking->fresh());
    }

    /** Totals for a partner (portal and admin): by status, plus what is owed now. */
    public static function totals(Partner $partner): array
    {
        $by = PartnerCommission::where('partner_id', $partner->id)->selectRaw('status, sum(amount) total')->groupBy('status')->pluck('total', 'status');

        return [
            'pending' => Money::of($by['pending'] ?? 0),
            'eligible' => Money::of($by['eligible'] ?? 0),
            'approved' => Money::of($by['approved'] ?? 0),
            'paid' => Money::of($by['paid'] ?? 0),
            'earned' => Money::add($by['eligible'] ?? 0, $by['approved'] ?? 0, $by['paid'] ?? 0),
        ];
    }
}
