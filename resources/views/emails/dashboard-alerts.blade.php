@extends('emails.layout')

@section('tone', 'alert')
@section('status', 'Needs attention')
@section('title', $total.' '.str('item')->plural($total).' need attention')
@section('preheader', collect($groups)->pluck('rule')->implode(', '))
@section('intro')
  Hi {{ strtok($user->name, ' ') }}, these alerts from the CRM dashboard are open. They close by themselves once the work is done in the CRM.
@endsection

@section('body')
  @foreach($groups as $g)
    <h2 style="margin:22px 0 6px;font-size:16px;color:#0b1120;">{{ $g['rule'] }} <span style="font-size:12px;font-weight:700;color:#a11a1a;text-transform:uppercase;letter-spacing:.5px;">· {{ $g['priority'] }}</span></h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6fb;border-radius:14px;border-collapse:separate;">
      @foreach($g['items'] as $item)
        <tr><td style="padding:10px 18px;font-size:14px;color:#0b1120;{{ $loop->first ? '' : 'border-top:1px solid #e6eaf3;' }}">
          @if($item['url'])<a href="{{ $item['url'] }}" style="color:#0b1120;font-weight:700;">{{ $item['label'] }}</a>@else<strong>{{ $item['label'] }}</strong>@endif
          <div style="font-size:13px;color:#6b7aa3;margin-top:2px;">{{ $item['message'] }}</div>
        </td></tr>
      @endforeach
      @if($g['more'])<tr><td style="padding:10px 18px;font-size:13px;color:#6b7aa3;border-top:1px solid #e6eaf3;">and {{ $g['more'] }} more on the dashboard</td></tr>@endif
    </table>
  @endforeach
  @include('emails.partials.button', ['url' => route('home'), 'label' => 'Open the dashboard'])
@endsection

@section('footer_note', 'You get this because you are a recipient of these alert rules in Dashboard Settings › Alerts.')
