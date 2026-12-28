{{-- Printable / PDF document layout. Plain tables and simple CSS: dompdf renders the same file. --}}
@php
  $cur = $booking->currency ?: 'CAD';
  $fmt = fn ($v) => money($v, $cur);
  $site = setting('site_name', 'DreamTour');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
@include('admin.receipts._styles')
</head>
<body>
<div class="page">
  @unless($forPdf)
    <div class="toolbar"><a class="light" href="{{ route('bookings.show', $booking) }}">← Back to booking</a><button onclick="window.print()">Print</button><a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">Download PDF</a></div>
  @endunless
  <div class="brand"><div class="doc">{!! $docHeading !!}</div><div class="name">DREAM<span>TOUR</span></div></div>

  <table class="grid" style="margin-top:18px"><tr>
    <td style="width:50%;padding-right:16px">
      <div class="muted" style="font-size:10px;text-transform:uppercase;letter-spacing:.5px">Customer</div>
      <b>{{ trim($booking->first_name.' '.$booking->last_name) }}</b><br>{{ $booking->email }}<br>{{ $booking->phone }}
    </td>
    <td style="width:50%">
      <div class="muted" style="font-size:10px;text-transform:uppercase;letter-spacing:.5px">Trip</div>
      <b>{{ $booking->tour?->name }}</b><br>
      @if($booking->departure){{ \App\Support\DepartureCalendar::range($booking->departure) }} · {{ $booking->departure->departs_at->format('g:i A') }}<br>@endif
      Booking {{ $booking->reference }} · {{ $booking->participant_count }} {{ str('guest')->plural($booking->participant_count) }}
    </td>
  </tr></table>

  @yield('content')

  <div class="footer">
    {{ $site }} · {{ setting('phone') }} · {{ setting('email') }} · {{ parse_url(config('app.url'), PHP_URL_HOST) }}<br>
    Issued {{ now(\App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE)->format('M j, Y g:i A') }}. Amounts in {{ $cur }}{{ $booking->tax_included ? ', taxes included' : '' }}.
  </div>
</div>
</body>
</html>
