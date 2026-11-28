@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $editing = $guide->exists;
  $selectedTours = collect(old('tour_ids', $guide->tours?->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id)->all();
  $audience = old('audience', $guide->audience);
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('guides.index') }}" aria-label="All guides"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $editing ? $guide->title : 'New guide' }}</h4></div>
    @if($guide->publicUrl())<a class="btn btn-light" href="{{ $guide->publicUrl() }}" target="_blank" rel="noopener"><i class="ri-external-link-line me-1"></i>View on website</a>@endif
  </div>
  @include('admin.includes.validation_errors')

  <form method="post" action="{{ $editing ? route('guides.update', $guide) : route('guides.store') }}" enctype="multipart/form-data" class="row g-3">@csrf @if($editing) @method('PUT') @endif
    <div class="col-xl-8">
      <div class="card tl-card"><div class="card-body">
        <div class="mb-3"><label class="form-label" for="g-title">Title</label><input class="form-control" id="g-title" name="title" maxlength="180" value="{{ old('title', $guide->title) }}" required placeholder="e.g. Niagara Falls — leader notes"></div>
        <div class="mb-3"><label class="form-label" for="g-summary">Short description <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" id="g-summary" name="summary" maxlength="500" value="{{ old('summary', $guide->summary) }}"></div>
        <label class="form-label" for="g-body">Guide</label>
        <textarea class="form-control js-editor" id="g-body" name="body" rows="14">{{ old('body', $guide->body) }}</textarea>
      </div></div>

      <div class="card tl-card mt-3"><div class="card-body">
        <h5 class="mb-2">Files</h5>
        @if($editing && $guide->files->isNotEmpty())
          @foreach($guide->files as $file)
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><a href="{{ route('guides.file', $file) }}" target="_blank" rel="noopener"><i class="ri-attachment-2 me-1"></i>{{ $file->original_name }}</a><span class="text-muted">{{ $file->sizeLabel() }}</span></div>
          @endforeach
        @endif
        <input class="form-control mt-2" type="file" name="files[]" multiple accept=".pdf,image/*,.heic,.doc,.docx,.xls,.xlsx" aria-label="Add files">
        <div class="form-text">Maps, PDFs, photos — up to 10 files, 20 MB each.</div>
      </div></div>
    </div>

    <div class="col-xl-4">
      <div class="card tl-card msg-sticky"><div class="card-body">
        <label class="form-label">Who is it for?</label>
        @foreach(\App\Models\Guide::AUDIENCES as $k => [$l, $icon])
          <div class="form-check mb-1"><input class="form-check-input" type="radio" name="audience" id="g-aud-{{ $k }}" value="{{ $k }}" @checked($audience === $k) data-audience><label class="form-check-label" for="g-aud-{{ $k }}"><i class="{{ $icon }} me-1"></i>{{ $l }}</label></div>
        @endforeach
        <div class="form-text mb-3">Staff guides: leaders see them on their trips. Guest guides can go on the website and into messages ({Trip Guides}).</div>
        <div class="form-check form-switch mb-3" id="g-publish" @if($audience !== 'guests') hidden @endif><input type="hidden" name="is_published" value="0"><input class="form-check-input" type="checkbox" role="switch" id="g-pub" name="is_published" value="1" @checked(old('is_published', $guide->is_published))><label class="form-check-label" for="g-pub">Published on the website</label></div>

        <div class="mb-3"><label class="form-label" for="g-dest">Destination</label><select class="form-select" id="g-dest" name="destination_id"><option value="">None</option>@foreach($destinations as $d)<option value="{{ $d->id }}" @selected((int) old('destination_id', $guide->destination_id) === $d->id)>{{ $d->name }}</option>@endforeach</select>
          <div class="form-text">Every tour to this destination (or a place inside it) gets the guide.</div></div>
        <div class="mb-3"><label class="form-label" for="g-tours">Also these tours</label><select class="form-select" id="g-tours" name="tour_ids[]" multiple size="6">@foreach($tours as $t)<option value="{{ $t->id }}" @selected(in_array($t->id, $selectedTours, true))>{{ $t->name }}</option>@endforeach</select>
          <div class="form-text">Hold Ctrl (⌘ on Mac) to pick several.</div></div>
        <button class="btn btn-primary w-100">{{ $editing ? 'Save' : 'Create guide' }}</button>
      </div></div>
      @if($editing)
        @can('delete-guides')
          <form method="post" action="{{ route('guides.destroy', $guide) }}" class="mt-3 text-center" data-confirm="Remove “{{ $guide->title }}”? Leaders and guests no longer see it." data-confirm-button="Remove">@csrf @method('DELETE')<button class="btn btn-link text-danger"><i class="ri-delete-bin-line me-1"></i>Remove guide</button></form>
        @endcan
      @endif
    </div>
  </form>

  @if($editing && $guide->files->isNotEmpty())
    @can('edit-guides')
      <div class="mt-2">@foreach($guide->files as $file)<form method="post" action="{{ route('guides.files.destroy', [$guide, $file]) }}" class="d-inline" data-confirm="Remove {{ $file->original_name }}?" data-confirm-button="Remove">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger">Remove {{ $file->original_name }}</button></form>@endforeach</div>
    @endcan
  @endif

</div></div></div>
<script>
document.querySelectorAll('[data-audience]').forEach(function (r) { r.addEventListener('change', function () { document.getElementById('g-publish').hidden = r.value !== 'guests' || !r.checked; }); });
</script>
@include('admin.includes.footer')
