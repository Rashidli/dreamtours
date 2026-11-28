@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-cms.css') }}?v={{ @filemtime(public_path('assets/css/admin-cms.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  [$sl, $st] = \App\Models\LandingPage::STATUSES[$page->status];
  $selectedTours = collect(old('tour_ids', $page->tour_ids ?? []))->map(fn ($id) => (int) $id)->all();
  $mainTour = $tours->firstWhere('id', (int) old('tour_id', $page->tour_id));
  $canPublish = auth()->user()->can('publish-landing-pages');
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('landing-pages.index') }}" aria-label="All pages"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $page->name }}</h4><span class="badge rounded-pill bg-{{ $st }} bg-opacity-10 text-{{ $st }}">{{ $sl }}</span></div>
      <span class="text-muted">{{ \App\Models\LandingPage::KINDS[$page->kind] }} · {{ url('/lp/'.$page->slug) }}</span></div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-light" href="{{ route('landing-pages.preview', $page) }}" target="_blank" rel="noopener"><i class="ri-eye-line me-1"></i>Preview</a>
      @if($page->status === 'published')<button type="button" class="btn btn-light" data-copy="{{ $page->url() }}"><i class="ri-file-copy-line me-1"></i>Copy link</button>@endif
      <form method="post" action="{{ route('landing-pages.copy', $page) }}">@csrf<button class="btn btn-light"><i class="ri-file-copy-2-line me-1"></i>Clone</button></form>
      @if($canPublish)
        @if($page->status === 'published')
          <form method="post" action="{{ route('landing-pages.status', $page) }}" data-confirm="Unpublish this page? Visitors and ads pointing to it get “not found”." data-confirm-button="Unpublish">@csrf<input type="hidden" name="to" value="draft"><button class="btn btn-outline-danger">Unpublish</button></form>
        @else
          <form method="post" action="{{ route('landing-pages.status', $page) }}">@csrf<input type="hidden" name="to" value="published"><button class="btn btn-primary"><i class="ri-send-plane-line me-1"></i>Publish</button></form>
        @endif
        @if($page->status !== 'archived')<form method="post" action="{{ route('landing-pages.status', $page) }}" data-confirm="Archive this page? It goes offline and leaves the list (its leads stay)." data-confirm-button="Archive">@csrf<input type="hidden" name="to" value="archived"><button class="btn btn-link text-muted">Archive</button></form>@endif
      @endif
    </div>
  </div>
  @include('admin.includes.flash')
  @include('admin.includes.validation_errors')

  <form method="post" action="{{ route('landing-pages.update', $page) }}" enctype="multipart/form-data" id="lp-form" class="row g-3">@csrf @method('PUT')
    <input type="hidden" name="sections" id="lp-sections">
    <div class="col-xl-8">
      <div class="card tl-card mb-3"><div class="card-body row g-3">
        <h5 class="col-12 mb-0">Top of the page</h5>
        <div class="col-md-8"><label class="form-label" for="f-headline">Headline</label><input class="form-control" id="f-headline" name="headline" maxlength="200" value="{{ old('headline', $page->headline) }}"></div>
        <div class="col-md-4"><label class="form-label" for="f-slug">Address</label><div class="input-group"><span class="input-group-text">/lp/</span><input class="form-control" id="f-slug" name="slug" maxlength="120" value="{{ old('slug', $page->slug) }}" required></div></div>
        <div class="col-12"><label class="form-label" for="f-sub">Subtitle</label><input class="form-control" id="f-sub" name="subtitle" maxlength="300" value="{{ old('subtitle', $page->subtitle) }}"></div>
        @include('admin.cms_ui.media_field', ['field' => 'hero_image', 'label' => 'Desktop image', 'cols' => 6, 'current' => $page->hero_image, 'preview' => \App\Support\LandingPages::image($page->hero_image), 'hint' => 'Wide photo. Empty: the tour photo is used.'])
        @include('admin.cms_ui.media_field', ['field' => 'hero_image_mobile', 'label' => 'Mobile image', 'cols' => 6, 'current' => $page->hero_image_mobile, 'preview' => \App\Support\LandingPages::image($page->hero_image_mobile), 'hint' => 'Optional, taller crop for phones.'])
        <div class="col-md-4"><label class="form-label" for="f-price">Promotional price <span class="text-muted fw-normal">(optional)</span></label><div class="input-group"><span class="input-group-text">CA$</span><input class="form-control" id="f-price" type="number" step="0.01" min="0" name="promo_price" value="{{ old('promo_price', $page->promo_price) }}"></div></div>
        <div class="col-md-8"><label class="form-label" for="f-plabel">Price label</label><input class="form-control" id="f-plabel" name="promo_label" maxlength="120" value="{{ old('promo_label', $page->promo_label) }}" placeholder="e.g. Early-bird from"></div>
        <div class="col-12"><div class="ui-banner ui-banner-info mb-0"><i class="ri-information-fill ui-banner-icon" aria-hidden="true"></i><div class="ui-banner-body"><b>Display only.</b> A promotional price never changes what the booking form charges — guests pay the price of the date they choose, and the page says so. To sell at this price, change the date's price in the tour.@if($mainTour) Real price now: from {{ money($mainTour->departures->filter(fn ($d) => $d->is_bookable)->min('price') ?? 0) }}.@endif</div></div></div>
      </div></div>

      <div class="card tl-card"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><h5 class="mb-0">Sections</h5>
          <div class="d-flex gap-2"><select class="form-select" id="lp-add-type" aria-label="Section type">@foreach($types as $k => [$l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><button type="button" class="btn btn-light text-nowrap" id="lp-add"><i class="ri-add-line me-1"></i>Add section</button></div></div>
        <div id="lp-list"></div>
      </div></div>
    </div>

    <div class="col-xl-4">
      <div class="card tl-card mb-3"><div class="card-body">
        <h5 class="mb-2">Tour & dates</h5>
        @if($page->kind === 'single')
          <label class="form-label" for="f-tour">Tour</label>
          <select class="form-select mb-2" id="f-tour" name="tour_id"><option value="">Choose…</option>@foreach($tours as $t)<option value="{{ $t->id }}" @selected((int) old('tour_id', $page->tour_id) === $t->id)>{{ $t->name }}</option>@endforeach</select>
          <label class="form-label" for="f-dep">Featured date <span class="text-muted fw-normal">(optional)</span></label>
          <select class="form-select" id="f-dep" name="tour_departure_id"><option value="">The next open date</option>@foreach($mainTour?->departures ?? [] as $d)<option value="{{ $d->id }}" @selected((int) old('tour_departure_id', $page->tour_departure_id) === $d->id)>{{ $d->departs_at->timezone($tz)->format('D, M j, Y') }}{{ $d->is_bookable ? '' : ' (closed)' }}</option>@endforeach</select>
        @elseif($page->kind === 'multi')
          <label class="form-label" for="f-tours">Tours to compare</label>
          <select class="form-select" id="f-tours" name="tour_ids[]" multiple size="8">@foreach($tours as $t)<option value="{{ $t->id }}" @selected(in_array($t->id, $selectedTours, true))>{{ $t->name }}</option>@endforeach</select>
          <div class="form-text">Hold Ctrl (⌘) to pick up to 6.</div>
        @else
          <p class="text-muted mb-0">A promotion page has no tour; its requests come in as contact leads.</p>
        @endif
      </div></div>

      <div class="card tl-card mb-3"><div class="card-body">
        <h5 class="mb-2">Campaign & leads</h5>
        <div class="mb-2"><label class="form-label" for="f-camp">Campaign name</label><input class="form-control" id="f-camp" name="campaign_name" maxlength="150" value="{{ old('campaign_name', $page->campaign_name) }}"></div>
        <div class="mb-2"><label class="form-label" for="f-assign">Leads go to</label><select class="form-select" id="f-assign" name="assigned_user_id"><option value="">Nobody (unassigned)</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected((int) old('assigned_user_id', $page->assigned_user_id) === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="row g-2 mb-2">
          <div class="col-4"><label class="form-label" for="f-us">utm_source</label><input class="form-control" id="f-us" name="utm_source" maxlength="100" value="{{ old('utm_source', $page->utm_source) }}" placeholder="google"></div>
          <div class="col-4"><label class="form-label" for="f-um">utm_medium</label><input class="form-control" id="f-um" name="utm_medium" maxlength="100" value="{{ old('utm_medium', $page->utm_medium) }}" placeholder="cpc"></div>
          <div class="col-4"><label class="form-label" for="f-uc">utm_campaign</label><input class="form-control" id="f-uc" name="utm_campaign" maxlength="150" value="{{ old('utm_campaign', $page->utm_campaign) }}"></div>
        </div>
        <div class="form-text mb-2">Used when the visitor's own ad link has no UTM tags.</div>
        <label class="form-label" for="f-conv">Google Ads conversion <span class="text-muted fw-normal">(optional)</span></label>
        <input class="form-control" id="f-conv" name="conversion_send_to" maxlength="120" value="{{ old('conversion_send_to', $page->conversion_send_to) }}" placeholder="AW-123456789/AbCdEfGh">
        <div class="form-text">Fires after a request is sent, only for visitors who allowed marketing cookies.</div>
      </div></div>

      <div class="card tl-card msg-sticky"><div class="card-body">
        <h5 class="mb-2">Name & search</h5>
        <div class="mb-2"><label class="form-label" for="f-name">Name (staff only)</label><input class="form-control" id="f-name" name="name" maxlength="150" value="{{ old('name', $page->name) }}" required></div>
        <div class="mb-2"><label class="form-label" for="f-seo">Browser title</label><input class="form-control" id="f-seo" name="seo_title" maxlength="200" value="{{ old('seo_title', $page->seo_title) }}"></div>
        <div class="mb-2"><label class="form-label" for="f-seod">Description</label><input class="form-control" id="f-seod" name="seo_description" maxlength="300" value="{{ old('seo_description', $page->seo_description) }}"></div>
        <div class="form-check mb-3"><input type="hidden" name="noindex" value="0"><input class="form-check-input" type="checkbox" id="f-noindex" name="noindex" value="1" @checked(old('noindex', $page->noindex))><label class="form-check-label" for="f-noindex">Keep out of Google search (ads only)</label></div>
        <button class="btn btn-primary w-100">Save</button>
        <div class="form-text">{{ $page->status === 'published' ? 'Saving updates the live page.' : 'Saved as a draft until you publish.' }}</div>
      </div></div>
    </div>
  </form>

</div></div></div>
<style>
.lp-sec { border: 1px solid #ebebeb; border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; background: #fff; }
.lp-sec-head { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
.lp-sec-head .t { font-weight: 600; flex: 1; }
.lp-item { display: grid; grid-template-columns: 1fr 1.6fr auto; gap: 6px; margin-bottom: 6px; }
</style>
<script>
(function () {
  var TYPES = @json(collect($types)->map(fn ($t) => ['label' => $t[0], 'icon' => $t[1], 'data' => $t[2]])), sections = @json(old('sections') ? json_decode(old('sections'), true) : ($page->sections ?? []));
  var list = document.getElementById('lp-list');
  var LIVE = { dates: 'Filled live from the tour: open dates, seats and prices with Book buttons.', tours: 'Filled live: each chosen tour with its next date, price and Book button.', itinerary: 'Filled live from the tour itinerary.', inclusions: 'Filled live from the tour inclusions.', reviews: 'Approved reviews of this tour (or general reviews).', contact: 'Office phone, WhatsApp and email from Settings.' };
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
  function itemsEditor(sec, keys, labels) {
    var wrap = document.createElement('div');
    (sec.data.items || []).forEach(function (it, i) {
      var row = document.createElement('div'); row.className = 'lp-item';
      row.innerHTML = '<input class="form-control" placeholder="' + labels[0] + '" value="' + esc(it[keys[0]]) + '"><' + (keys[1] === 'a' ? 'textarea rows="2"' : 'input') + ' class="form-control" placeholder="' + labels[1] + '">' + (keys[1] === 'a' ? esc(it[keys[1]]) + '</textarea>' : '') + '<button type="button" class="btn btn-light" aria-label="Remove"><i class="ri-close-line"></i></button>';
      if (keys[1] !== 'a') row.children[1].value = it[keys[1]] || '';
      row.children[0].addEventListener('input', function () { it[keys[0]] = this.value; });
      row.children[1].addEventListener('input', function () { it[keys[1]] = this.value; });
      row.children[2].addEventListener('click', function () { sec.data.items.splice(i, 1); render(); });
      wrap.appendChild(row);
    });
    var add = document.createElement('button'); add.type = 'button'; add.className = 'btn btn-link p-0'; add.textContent = '+ Add';
    add.addEventListener('click', function () { var o = {}; o[keys[0]] = ''; o[keys[1]] = ''; (sec.data.items = sec.data.items || []).push(o); render(); });
    wrap.appendChild(add);
    return wrap;
  }
  function field(sec, key, label, tag, extra) {
    var w = document.createElement('div'); w.className = 'mb-2';
    w.innerHTML = '<label class="form-label">' + label + '</label>' + (tag === 'textarea' ? '<textarea class="form-control" rows="' + (extra || 4) + '"></textarea>' : '<input class="form-control"' + (tag === 'number' ? ' type="number" min="1" max="9"' : '') + '>');
    var el = w.lastChild; el.value = sec.data[key] == null ? '' : (Array.isArray(sec.data[key]) ? sec.data[key].join('\n') : sec.data[key]);
    el.addEventListener('input', function () { sec.data[key] = key === 'images' ? this.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean) : this.value; });
    return w;
  }
  function render() {
    list.innerHTML = '';
    if (!sections.length) list.innerHTML = '<p class="text-muted">No sections — add one above.</p>';
    sections.forEach(function (sec, i) {
      var t = TYPES[sec.type]; if (!t) return;
      sec.data = sec.data || {};
      var box = document.createElement('div'); box.className = 'lp-sec';
      box.innerHTML = '<div class="lp-sec-head"><i class="' + t.icon + '"></i><span class="t">' + esc(t.label) + '</span>'
        + '<button type="button" class="btn btn-light btn-sm" data-a="up" aria-label="Move up"' + (i ? '' : ' disabled') + '><i class="ri-arrow-up-line"></i></button>'
        + '<button type="button" class="btn btn-light btn-sm" data-a="down" aria-label="Move down"' + (i < sections.length - 1 ? '' : ' disabled') + '><i class="ri-arrow-down-line"></i></button>'
        + '<button type="button" class="btn btn-light btn-sm text-danger" data-a="remove" aria-label="Remove section"><i class="ri-delete-bin-line"></i></button></div>';
      box.appendChild(field(sec, 'heading', 'Heading'));
      if (sec.type === 'advantages') box.appendChild(itemsEditor(sec, ['title', 'text'], ['Point', 'One line about it (optional)']));
      if (sec.type === 'faq') box.appendChild(itemsEditor(sec, ['q', 'a'], ['Question', 'Answer']));
      if (sec.type === 'text') box.appendChild(field(sec, 'body', 'Text', 'textarea', 6));
      if (sec.type === 'form') { box.appendChild(field(sec, 'text', 'Text above the form')); box.appendChild(field(sec, 'button', 'Button')); }
      if (sec.type === 'gallery') box.appendChild(field(sec, 'images', 'Image links or stored file names — one per line', 'textarea', 4));
      if (sec.type === 'reviews') box.appendChild(field(sec, 'limit', 'How many', 'number'));
      if (LIVE[sec.type]) { var p = document.createElement('p'); p.className = 'text-muted mb-0'; p.textContent = LIVE[sec.type]; box.appendChild(p); }
      box.querySelectorAll('[data-a]').forEach(function (b) { b.addEventListener('click', function () {
        var a = b.dataset.a;
        if (a === 'remove') sections.splice(i, 1);
        if (a === 'up' && i) sections.splice(i - 1, 0, sections.splice(i, 1)[0]);
        if (a === 'down' && i < sections.length - 1) sections.splice(i + 1, 0, sections.splice(i, 1)[0]);
        render();
      }); });
      list.appendChild(box);
    });
  }
  document.getElementById('lp-add').addEventListener('click', function () {
    var type = document.getElementById('lp-add-type').value;
    sections.push({ type: type, data: JSON.parse(JSON.stringify(TYPES[type].data)) }); render();
    list.lastChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  document.getElementById('lp-form').addEventListener('submit', function () { document.getElementById('lp-sections').value = JSON.stringify(sections); });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-copy]'); if (b && navigator.clipboard) navigator.clipboard.writeText(b.dataset.copy).then(function () { if (window.dtToast) dtToast('Link copied.'); }); });
  render();
})();
</script>
@include('admin.includes.footer')
