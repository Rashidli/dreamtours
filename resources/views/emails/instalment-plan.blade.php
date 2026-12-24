{{-- The exact monthly plan accepted at registration (tour settings brief §7). Amounts and dates come from
     bookings.payment_plan, so the email matches what the customer saw; only a price change since then moves the last payments. --}}
@extends('emails.layout')
@php
  $plan = \App\Support\InstalmentPlan::current($booking);
  $currency = $booking->currency ?: ($booking->departure?->currency ?: 'CAD');
  $date = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('D, M j, Y');
  $rows = ['Deposit (paid at registration)' => money($plan['deposit'], $currency)];
  foreach ($plan['items'] as $item) {
    $rows['Payment '.$item['n'].' of '.$plan['count'].' — '.$date($item['due_date'])] = money($item['amount'], $currency);
  }
@endphp
@section('tone', 'confirmed')
@section('status', 'Payment plan')
@section('title', 'Your payment plan')
@section('preheader', $plan['count'].' monthly '.str('payment')->plural($plan['count']).' for '.$booking->tour?->name.', paid in full by '.$date($plan['final_due_date']).'.')
@section('intro')
  Hi {{ $booking->first_name }}, your booking <strong>{{ $booking->reference }}</strong> is confirmed. Here is the payment plan you chose when you booked.
@endsection

@section('body')
  @include('emails.partials.rows', ['title' => 'Your trip', 'rows' => [
    'Tour' => $booking->tour?->name,
    'Departure date' => $booking->departure ? $booking->departure->departs_at->format('D, M j, Y') : null,
    'Booking reference' => $booking->reference,
  ]])
  @include('emails.partials.rows', ['title' => 'Summary', 'rows' => [
    'Total' => money($plan['total'], $currency).($booking->tax_included ? '' : ' '.setting('price_tax_note')),
    'Deposit' => money($plan['deposit'], $currency),
    'Balance' => money($plan['balance'], $currency),
    'Instalments' => $plan['count'].' monthly '.str('payment')->plural($plan['count']),
    'Final payment deadline' => $date($plan['final_due_date']),
  ]])
  @include('emails.partials.rows', ['title' => 'Payment schedule', 'rows' => $rows])

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0 0;background:#fff4e0;border-radius:12px;">
    <tr><td style="padding:16px 18px;font-size:14px;line-height:22px;color:#5c3b00;">
      <strong style="color:#3d2700;">How to pay</strong><br>
      {!! setting('payment_instructions') ? nl2br(e(setting('payment_instructions'))).'<br>' : '' !!}Please include your booking reference <strong>{{ $booking->reference }}</strong> with every payment. All payments must be received by {{ $date($plan['final_due_date']) }}.
    </td></tr>
  </table>
@endsection
