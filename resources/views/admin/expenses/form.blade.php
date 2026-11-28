@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $editing = $expense->exists;
  $scope = old('scope', $expense->scope);
  $shared = collect(old('shared_departures', $shared))->map(fn ($id) => (int) $id)->all();
  $label = fn ($d) => ($d->tour?->name ?? 'Deleted tour').' · '.$d->departs_at->timezone($tz)->format('M j, Y');
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-center gap-2"><a class="btn btn-light btn-sm" href="{{ route('expenses.index') }}" aria-label="All expenses"><i class="ri-arrow-left-line"></i></a><h4 class="mb-0">{{ $editing ? 'Edit expense' : 'Record expense' }}</h4></div>
  </div>
  @include('admin.includes.validation_errors')

  <form method="post" action="{{ $editing ? route('expenses.update', $expense) : route('expenses.store') }}" enctype="multipart/form-data" class="row g-3">@csrf @if($editing) @method('PUT') @endif
    <div class="col-xl-8">
      <div class="card tl-card"><div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="x-date">Date paid</label><input class="form-control" type="date" id="x-date" name="spent_on" value="{{ old('spent_on', $expense->spent_on?->toDateString()) }}" required></div>
        <div class="col-md-8"><label class="form-label" for="x-payee">Paid to (vendor / supplier / person)</label><input class="form-control" id="x-payee" name="payee" list="payees" maxlength="150" value="{{ old('payee', $expense->payee) }}" required><datalist id="payees">@foreach($payees as $p)<option value="{{ $p }}">@endforeach</datalist></div>
        <div class="col-md-6"><label class="form-label" for="x-cat">Category</label><select class="form-select" id="x-cat" name="expense_category_id" required><option value="">Choose…</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('expense_category_id', $expense->expense_category_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label" for="x-method">Paid by</label><select class="form-select" id="x-method" name="method">@foreach(\App\Models\Expense::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method', $expense->method) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="x-amount">Amount (incl. tax)</label><div class="input-group"><span class="input-group-text">CA$</span><input class="form-control" id="x-amount" type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount', $expense->amount) }}" required></div></div>
        <div class="col-md-4"><label class="form-label" for="x-tax">of which tax</label><div class="input-group"><span class="input-group-text">CA$</span><input class="form-control" id="x-tax" type="number" step="0.01" min="0" name="tax_amount" value="{{ old('tax_amount', $expense->tax_amount ?? '0.00') }}"></div></div>
        <div class="col-md-4"><label class="form-label" for="x-ref">Reference</label><input class="form-control" id="x-ref" name="reference" maxlength="120" value="{{ old('reference', $expense->reference) }}" placeholder="Invoice no."></div>
        <div class="col-12"><label class="form-label" for="x-desc">Note</label><input class="form-control" id="x-desc" name="description" maxlength="500" value="{{ old('description', $expense->description) }}"></div>
        <div class="col-12"><label class="form-label" for="x-receipt">Receipt</label><input class="form-control" id="x-receipt" type="file" name="receipt" accept="image/*,.heic,.pdf">@if($expense->receipt_path)<div class="form-text">A receipt is attached; upload to replace it.</div>@endif</div>
      </div></div>
    </div>

    <div class="col-xl-4">
      <div class="card tl-card msg-sticky"><div class="card-body">
        <label class="form-label">Applies to</label>
        @foreach(\App\Models\Expense::SCOPES as $k => $l)
          <div class="form-check mb-1"><input class="form-check-input" type="radio" name="scope" id="x-scope-{{ $k }}" value="{{ $k }}" @checked($scope === $k) data-scope-radio><label class="form-check-label" for="x-scope-{{ $k }}">{{ $l }}</label></div>
        @endforeach
        <div class="mt-3" data-scope-box="departure" @if($scope !== 'departure') hidden @endif>
          <label class="form-label" for="x-dep">Trip date</label>
          <select class="form-select" id="x-dep" name="tour_departure_id"><option value="">Choose…</option>@foreach($departures as $d)<option value="{{ $d->id }}" @selected((int) old('tour_departure_id', $expense->tour_departure_id) === $d->id)>{{ $label($d) }}</option>@endforeach</select>
        </div>
        <div class="mt-3" data-scope-box="shared" @if($scope !== 'shared') hidden @endif>
          <label class="form-label" for="x-shared">Dates that share it</label>
          <select class="form-select" id="x-shared" name="shared_departures[]" multiple size="8">@foreach($departures as $d)<option value="{{ $d->id }}" @selected(in_array($d->id, $shared, true))>{{ $label($d) }}</option>@endforeach</select>
          <div class="form-text mb-2">Hold Ctrl (⌘) to pick several.</div>
          <label class="form-label" for="x-alloc">Split</label>
          <select class="form-select" id="x-alloc" name="allocation">@foreach(\App\Models\Expense::ALLOCATIONS as $k => $l)<option value="{{ $k }}" @selected(old('allocation', $expense->allocation ?? 'passengers') === $k)>{{ $l }}</option>@endforeach</select>
          <div class="form-text">By passengers: each date carries its share of the people booked (equal if none yet).</div>
        </div>
        <div class="mt-3 text-muted" data-scope-box="overhead" @if($scope !== 'overhead') hidden @endif>Office rent, software, insurance… counted in net profit for the period, not on any trip.</div>
        <button class="btn btn-primary w-100 mt-3">{{ $editing ? 'Save' : 'Record expense' }}</button>
        <div class="form-text">It counts in profit after approval.</div>
      </div></div>
    </div>
  </form>

</div></div></div>
<script>
document.querySelectorAll('[data-scope-radio]').forEach(function (r) {
  r.addEventListener('change', function () { document.querySelectorAll('[data-scope-box]').forEach(function (b) { b.hidden = b.dataset.scopeBox !== r.value; }); });
});
</script>
@include('admin.includes.footer')
