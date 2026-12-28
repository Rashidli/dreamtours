{{-- An issued invoice, printed only from its frozen snapshot ($s). dompdf renders the same file. --}}
@php
  $fmt = fn ($v) => money($v, $invoice->currency);
  $pos = fn ($v) => \App\Support\Money::cmp($v, 0) > 0;
  $m = $s['money'];
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice {{ $invoice->number }}</title>
@include('admin.receipts._styles')
</head>
<body>
<div class="page">
  @unless($forPdf)
    <div class="toolbar"><a class="light" href="{{ route('bookings.show', $invoice->booking_id) }}">← Back to booking</a><button onclick="window.print()">Print</button><a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">Download PDF</a></div>
  @endunless
  <div class="brand"><div class="doc">{{ $s['title'] }}<br><b>{{ $invoice->number }}</b><br>{{ $invoice->issued_on->format('M j, Y') }}</div><div class="name">DREAM<span>TOUR</span></div></div>
  @if($invoice->isVoided())<p><span class="stamp refund">VOID</span> {{ $invoice->void_reason }}</p>@endif

  <table class="grid" style="margin-top:18px"><tr>
    <td style="width:50%;padding-right:16px">
      <div class="cap">From</div>
      <b>{{ $s['business']['name'] }}</b><br>
      @if($s['business']['address']){!! nl2br(e($s['business']['address'])) !!}<br>@endif
      {{ collect([$s['business']['phone'], $s['business']['email']])->filter()->implode(' · ') }}
      @if($s['business']['tax_number'])<br>GST/HST No. {{ $s['business']['tax_number'] }}@endif
    </td>
    <td style="width:50%">
      <div class="cap">Bill to</div>
      <b>{{ $s['customer']['name'] }}</b><br>
      @if($s['customer']['address']){!! nl2br(e($s['customer']['address'])) !!}<br>@endif
      {{ $s['customer']['email'] }}<br>{{ $s['customer']['phone'] }}
    </td>
  </tr></table>

  <table class="grid" style="margin-top:16px">
    <tr><td class="label">Trip</td><td><b>{{ $s['trip']['name'] }}</b></td></tr>
    @if($s['trip']['dates'])<tr><td class="label">Date</td><td>{{ $s['trip']['dates'] }}</td></tr>@endif
    <tr><td class="label">Booking reference</td><td>{{ $s['trip']['reference'] }} · {{ $s['trip']['guests'] }} {{ str('guest')->plural($s['trip']['guests']) }}</td></tr>
    @if($s['passengers'])<tr><td class="label">Passengers</td><td>{{ implode(', ', $s['passengers']) }}</td></tr>@endif
    @if($invoice->due_on)<tr><td class="label">Payment due</td><td><b>{{ $invoice->due_on->format('M j, Y') }}</b></td></tr>@endif
  </table>

  @if($s['intro'])<p>{!! nl2br(e($s['intro'])) !!}</p>@endif

  <h2>Charges</h2>
  <table class="lines">
    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach($s['lines'] as $line)
      <tr><td>{{ $line['label'] }}</td><td class="num">{{ $line['qty'] }}</td><td class="num">{{ $fmt($line['price']) }}</td><td class="num">{{ $fmt($line['amount']) }}</td></tr>
    @endforeach
    </tbody>
  </table>

  <table class="totals">
    @if($pos($m['discounts']))
      <tr><td>Subtotal</td><td class="num">{{ $fmt($m['price']) }}</td></tr>
      <tr><td>Discounts</td><td class="num">− {{ $fmt($m['discounts']) }}</td></tr>
    @endif
    <tr><td><b>Total</b></td><td class="num"><b>{{ $fmt($m['due']) }}</b></td></tr>
    <tr><td>Paid</td><td class="num">{{ $fmt($m['paid']) }}</td></tr>
    @if($pos($m['refunds']))<tr><td>Refunded</td><td class="num">− {{ $fmt($m['refunds']) }}</td></tr>@endif
    <tr class="strong"><td>{{ $pos($m['credit']) ? 'Credit' : 'Balance to pay' }}</td><td class="num">{{ $fmt($pos($m['credit']) ? $m['credit'] : $m['outstanding']) }}</td></tr>
    @if($pos($m['pending']))<tr><td colspan="2" class="muted num">{{ $fmt($m['pending']) }} received, being verified (not counted yet)</td></tr>@endif
  </table>

  @if($s['payments'])
    <h2>Payments received</h2>
    <table class="lines"><tbody>
    @foreach($s['payments'] as $p)
      <tr><td>{{ $p['date'] }}</td><td>{{ $p['number'] }}</td><td>{{ $p['refund'] ? 'Refund · ' : '' }}{{ $p['method'] }}</td><td class="num">{{ $p['refund'] ? '− ' : '' }}{{ $fmt($p['amount']) }}</td></tr>
    @endforeach
    </tbody></table>
  @endif

  @if($s['note'])<h2>Note</h2><p>{!! nl2br(e($s['note'])) !!}</p>@endif

  @if($s['instructions'] && $pos($m['outstanding']))
    <h2>How to pay</h2>
    <p>{!! nl2br(e($s['instructions'])) !!}</p>
  @endif

  <div class="footer">
    @if($s['footer']){!! nl2br(e($s['footer'])) !!}<br>@endif
    Amounts in {{ $invoice->currency }}{{ $s['tax_included'] ? ', taxes included' : '' }}.
  </div>
</div>
</body>
</html>
