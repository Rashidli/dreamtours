{{-- One hotel row (tour settings brief §2). $i is the row index, or __i__ in the template. --}}
<div class="tf-repeat-row border rounded p-2" data-repeater-row>
  <div class="row g-2">
    <div class="col-md-3"><label class="form-label small fw-semibold mb-1">City</label><input class="form-control" name="hotels[{{ $i }}][city]" value="{{ $h['city'] ?? '' }}" maxlength="120" placeholder="e.g. Quebec City"></div>
    <div class="col-md-6"><label class="form-label small fw-semibold mb-1">Full hotel name</label><input class="form-control @error('hotels.'.$i.'.name') is-invalid @enderror" name="hotels[{{ $i }}][name]" value="{{ $h['name'] ?? '' }}" maxlength="255" placeholder="e.g. Fairmont Le Château Frontenac">@error('hotels.'.$i.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Star rating</label><select class="form-select" name="hotels[{{ $i }}][stars]"><option value="">Not rated</option>@foreach($stars as $n => $text)<option value="{{ $n }}" @selected((string) ($h['stars'] ?? '') === (string) $n)>{{ $text }}</option>@endforeach</select></div>
    <div class="col"><label class="form-label small fw-semibold mb-1">Street address</label><input class="form-control" name="hotels[{{ $i }}][address]" value="{{ $h['address'] ?? '' }}" maxlength="500" placeholder="Street, city, province / state, postal code, country"></div>
    <div class="col-auto d-flex align-items-end"><button type="button" class="btn btn-outline-danger" data-repeater-remove aria-label="Remove this hotel" title="Remove this hotel"><i class="ri-delete-bin-line"></i></button></div>
  </div>
</div>
