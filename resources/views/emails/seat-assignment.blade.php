@extends('emails.layout')

@php($departure = $booking->departure)
@php($mixed = $booking->hasMixedPickups())

@section('tone', 'confirmed')
@section('status', 'Your seats are ready')
@section('title', 'Your trip is almost here!')
@section('preheader', 'Seat numbers and boarding details for '.$booking->tour?->name.'.')
@section('intro')
  Hi {{ $booking->first_name }}, here are your seat numbers and boarding details.
@endsection

@section('body')
  @include('emails.partials.rows', ['title' => 'Boarding', 'rows' => [
    'Tour' => $booking->tour?->name,
    'Departure' => $departure?->departs_at?->format('l, F j, Y · g:i A'),
    'Pick-up point' => $mixed ? null : collect([$booking->pickupPoint?->name, $booking->pickupPoint?->address])->filter()->implode("\n"),
    'Reference' => $booking->reference,
  ]])
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0 0;background:#f4f6fb;border-radius:14px;border-collapse:separate;">
    <tr>
      <td style="padding:12px 18px;font-size:12px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6b7aa3;">Passenger</td>
      @if($mixed)<td style="padding:12px 18px;font-size:12px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6b7aa3;">Pick-up</td>@endif
      <td align="right" style="padding:12px 18px;font-size:12px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6b7aa3;">Seat</td>
    </tr>
    @foreach($booking->passengers as $passenger)
      <tr>
        <td style="padding:10px 18px;font-size:14px;color:#0b1120;border-top:1px solid #e6eaf3;">{{ $passenger->first_name }} {{ $passenger->last_name }}</td>
        @if($mixed)<td style="padding:10px 18px;font-size:14px;color:#363f60;border-top:1px solid #e6eaf3;">{{ $passenger->pickupPoint?->name }}<br><span style="font-size:12px;color:#6b7aa3;">{{ $passenger->pickupPoint?->address }}</span></td>@endif
        <td align="right" style="padding:10px 18px;border-top:1px solid #e6eaf3;"><span style="display:inline-block;min-width:34px;text-align:center;background:#0b1120;color:#ffffff;font-size:15px;font-weight:800;border-radius:8px;padding:6px 8px;">{{ $passenger->seat_number ?: '—' }}</span>@if(($booking->departure?->vehicles?->count() ?? 0) > 1 && $passenger->departureVehicle)<br><span style="font-size:12px;color:#363f60;">{{ $passenger->departureVehicle->label }}</span>@endif</td>
      </tr>
    @endforeach
  </table>
  <p style="margin:22px 0 0;color:#363f60;">Please arrive at your pick-up point 15 minutes early and bring a photo ID{{ $booking->tour?->contentItems?->contains('title', 'Valid passport') ? ' and your passport' : '' }}.</p>
  @if($booking->departure && !\App\Support\GuestTrip::problem($booking, (int) ($booking->trip_link_version ?? 1)))
    @include('emails.partials.button', ['url' => \App\Support\GuestTrip::url($booking), 'label' => 'Open your trip page'])
    <p style="margin:2px 0 0;font-size:13px;color:#6b7aa3;">Times, pickup and seats — always up to date.</p>
  @endif
  <p style="margin:12px 0 0;"><strong>Have a wonderful trip!</strong></p>
@endsection
