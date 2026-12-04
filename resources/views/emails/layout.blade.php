{{--
  DreamTour email layout — matches the website (dark ink header with the logo, brand pink, Poppins headings,
  rounded white card). Table-based with inline styles so it renders the same in Gmail, Outlook and Apple Mail;
  600px wide, full width on phones.
  Sections: preheader, status + tone (pill: pending | confirmed | info | alert), title, intro, body,
  audience (customer | admin), footer_note (e.g. the campaign unsubscribe text).
--}}
@php
  $tones = ['pending' => ['#fff4e0', '#9a5b00'], 'confirmed' => ['#e3f6ea', '#17663a'], 'info' => ['#fff0f6', '#d0045a'], 'alert' => ['#fde8e8', '#a11a1a']];
  [$pillBg, $pillFg] = $tones[trim($__env->yieldContent('tone', 'info'))] ?? $tones['info'];
  $isAdmin = trim($__env->yieldContent('audience')) === 'admin';
  $site = setting('site_name', 'DreamTour');
  $siteUrl = rtrim(config('app.url'), '/');
  $phone = setting('phone');
  $whatsapp = preg_replace('/\D/', '', (string) setting('whatsapp'));
  $email = setting('email');
  $logo = $siteUrl.'/assets/email/logo.png';
  $socials = $isAdmin ? collect() : \App\Models\Social::where('is_active', true)->whereNotNull('link')->orderBy('order')->get(['title', 'link']);
  $head = "Poppins,'Segoe UI',Arial,Helvetica,sans-serif";
  $font = "Inter,'Segoe UI',Arial,Helvetica,sans-serif";
@endphp
<!doctype html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="x-apple-disable-message-reformatting">
  <meta name="color-scheme" content="light">
  <meta name="supported-color-schemes" content="light">
  <title>@yield('title')</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
  <style>
    @media only screen and (max-width: 620px) {
      .dt-pad { padding-left: 22px !important; padding-right: 22px !important; }
      .dt-title { font-size: 25px !important; line-height: 31px !important; }
      .dt-stack { display: block !important; }
      .dt-stack td { display: block !important; width: auto !important; }
      .dt-stack td.dt-label { padding-bottom: 0 !important; }
      .dt-stack td + td { border-top: 0 !important; padding-top: 2px !important; }
      .dt-chip { display: block !important; margin: 0 0 8px !important; }
    }
    a { color: #d0045a; }
  </style>
</head>
<body style="margin:0;padding:0;background:#f4f6fb;-webkit-text-size-adjust:100%;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;font-size:1px;line-height:1px;">@yield('preheader')&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;</div>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6fb;">
    <tr><td align="center" style="padding:28px 12px;">
      <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">

        {{-- Brand header --}}
        <tr><td class="dt-pad" style="background:#0b1120;border-radius:18px 18px 0 0;padding:24px 32px;">
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
            <td><a href="{{ $siteUrl }}" style="text-decoration:none;"><img src="{{ $logo }}" width="190" height="33" alt="{{ $site }}" style="display:block;border:0;width:190px;height:auto;color:#ffffff;font-family:{{ $head }};font-size:22px;font-weight:800;"></a></td>
            @if($isAdmin)<td align="right" style="font-family:{{ $font }};font-size:12px;color:#9aa3c0;">Office notification</td>@endif
          </tr></table>
        </td></tr>
        <tr><td style="background:#f80a6a;background-image:linear-gradient(90deg,#f80a6a,#ff559c);height:4px;line-height:4px;font-size:0;">&nbsp;</td></tr>

        {{-- Heading --}}
        <tr><td class="dt-pad" style="background:#ffffff;padding:34px 32px 6px;font-family:{{ $font }};color:#262d47;">
          @hasSection('status')
            <span style="display:inline-block;background:{{ $pillBg }};color:{{ $pillFg }};font-size:11px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;border-radius:999px;padding:6px 12px;">@yield('status')</span>
          @endif
          <h1 class="dt-title" style="margin:14px 0 0;font-family:{{ $head }};font-size:29px;line-height:35px;font-weight:800;letter-spacing:-.4px;color:#0b1120;">@yield('title')</h1>
          @hasSection('intro')
            <p style="margin:12px 0 0;font-size:16px;line-height:25px;color:#4a5680;">@yield('intro')</p>
          @endif
        </td></tr>

        {{-- Body --}}
        <tr><td class="dt-pad" style="background:#ffffff;padding:14px 32px 34px;font-family:{{ $font }};font-size:15px;line-height:24px;color:#262d47;">
          @yield('body')
        </td></tr>

        {{-- Help --}}
        @unless($isAdmin)
          <tr><td class="dt-pad" style="background:#fff0f6;padding:24px 32px;font-family:{{ $font }};">
            <p style="margin:0 0 12px;font-family:{{ $head }};font-size:16px;font-weight:700;color:#0b1120;">Questions? We're here to help.</p>
            @if($phone)<a class="dt-chip" href="tel:{{ setting('phone_link', $phone) }}" style="display:inline-block;margin:0 8px 8px 0;padding:9px 14px;border-radius:999px;background:#ffffff;border:1px solid #ffe0ee;color:#0b1120;font-size:14px;font-weight:600;text-decoration:none;">&#9742;&nbsp; {{ $phone }}</a>@endif
            @if($whatsapp)<a class="dt-chip" href="https://wa.me/{{ $whatsapp }}" style="display:inline-block;margin:0 8px 8px 0;padding:9px 14px;border-radius:999px;background:#ffffff;border:1px solid #ffe0ee;color:#0b1120;font-size:14px;font-weight:600;text-decoration:none;">WhatsApp</a>@endif
            @if($email)<a class="dt-chip" href="mailto:{{ $email }}" style="display:inline-block;margin:0 8px 8px 0;padding:9px 14px;border-radius:999px;background:#ffffff;border:1px solid #ffe0ee;color:#0b1120;font-size:14px;font-weight:600;text-decoration:none;">{{ $email }}</a>@endif
            <p style="margin:4px 0 0;font-size:13px;color:#6b7aa3;">Or simply reply to this email.</p>
          </td></tr>
        @endunless

        {{-- Footer --}}
        <tr><td class="dt-pad" style="background:#0b1120;border-radius:0 0 18px 18px;padding:26px 32px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#9aa3c0;">
          @if($isAdmin)
            Sent automatically by <a href="{{ $siteUrl }}" style="color:#ffffff;">{{ parse_url($siteUrl, PHP_URL_HOST) }}</a>. Reply to this email to answer the customer directly.
          @else
            <p style="margin:0 0 14px;font-family:{{ $head }};font-size:15px;font-style:italic;color:#ffffff;">Don't just dream places — <span style="color:#ff559c;">go and see them.</span></p>
            @if($socials->isNotEmpty())
              <p style="margin:0 0 14px;">@foreach($socials as $s)<a href="{{ $s->link }}" style="color:#ffffff;text-decoration:none;font-weight:600;">{{ $s->title }}</a>@unless($loop->last)<span style="color:#4a5680;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endunless @endforeach</p>
            @endif
            @hasSection('footer_note')
              <p style="margin:0;">@yield('footer_note')</p>
            @else
              <p style="margin:0 0 12px;">You are receiving this email about your booking or request with {{ $site }}.</p>
              {{ $site }}@if(setting('address')) · {{ setting('address') }}@endif · <a href="{{ $siteUrl }}" style="color:#ffffff;">{{ parse_url($siteUrl, PHP_URL_HOST) }}</a>
            @endif
          @endif
        </td></tr>

      </table>
    </td></tr>
  </table>
</body>
</html>
