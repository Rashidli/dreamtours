{{-- Designed blocks from App\Support\EmailBody::parse(): $blocks. --}}
@foreach($blocks as $block)
  @switch($block['type'])
    @case('greeting')
      <p style="margin:6px 0 14px;font-size:16px;font-weight:600;color:#0b1120;">{{ $block['text'] }}</p>
      @break
    @case('p')
      <p style="margin:0 0 16px;color:#363f60;">{!! collect($block['lines'])->map(fn ($l) => \App\Support\EmailBody::inline($l))->implode('<br>') !!}</p>
      @break
    @case('list')
      <ul style="margin:0 0 16px;padding-left:20px;color:#363f60;">@foreach($block['items'] as $item)<li style="margin:0 0 6px;">{!! \App\Support\EmailBody::inline($item) !!}</li>@endforeach</ul>
      @break
    @case('rows')
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 20px;background:#f4f6fb;border-radius:14px;border-collapse:separate;">
        @foreach($block['rows'] as [$label, $value])
          <tr class="dt-stack">
            <td class="dt-label" valign="top" style="padding:12px 18px;width:34%;font-size:13px;font-weight:600;letter-spacing:.2px;color:#6b7aa3;{{ $loop->first ? '' : 'border-top:1px solid #e6eaf3;' }}">{{ $label }}</td>
            <td valign="top" style="padding:12px 18px;font-size:15px;font-weight:600;color:#0b1120;{{ $loop->first ? '' : 'border-top:1px solid #e6eaf3;' }}">{!! \App\Support\EmailBody::inline($value) !!}</td>
          </tr>
        @endforeach
      </table>
      @break
    @case('button')
      @include('emails.partials.button', ['url' => $block['url'], 'label' => $block['label']])
      @if($block['note'])<p style="margin:2px 0 18px;font-size:13px;color:#6b7aa3;">{{ ucfirst($block['note']) }}</p>@else<div style="height:14px;line-height:14px;font-size:0;">&nbsp;</div>@endif
      @break
    @case('signoff')
      <p style="margin:8px 0 0;padding-top:18px;border-top:1px solid #e6eaf3;color:#4a5680;">{!! collect($block['lines'])->map(fn ($l, $i) => $i === 1 ? '<strong style="color:#0b1120;">'.e($l).'</strong>' : \App\Support\EmailBody::inline($l))->implode('<br>') !!}</p>
      @break
  @endswitch
@endforeach
