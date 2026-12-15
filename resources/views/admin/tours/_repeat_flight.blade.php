{{-- One flight row (tour settings brief §2). Times are local, as printed on the ticket. --}}
@php($dt = fn ($v) => $v ? str_replace(' ', 'T', substr((string) $v, 0, 16)) : '')
<div class="tf-repeat-row border rounded p-2" data-repeater-row>
  <div class="row g-2">
    <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Airline</label><input class="form-control" name="flights[{{ $i }}][airline]" value="{{ $f['airline'] ?? '' }}" maxlength="120" placeholder="e.g. Air Canada"></div>
    <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Flight no.</label><input class="form-control" name="flights[{{ $i }}][number]" value="{{ $f['number'] ?? '' }}" maxlength="30" placeholder="AC 870"></div>
    <div class="col-md-3 col-6"><label class="form-label small fw-semibold mb-1">From</label><input class="form-control" name="flights[{{ $i }}][from]" value="{{ $f['from'] ?? '' }}" maxlength="120" placeholder="Toronto (YYZ)"></div>
    <div class="col-md-3 col-6"><label class="form-label small fw-semibold mb-1">To</label><input class="form-control" name="flights[{{ $i }}][to]" value="{{ $f['to'] ?? '' }}" maxlength="120" placeholder="Paris (CDG)"></div>
    <div class="col-md-1 d-flex align-items-end"><button type="button" class="btn btn-outline-danger w-100" data-repeater-remove aria-label="Remove this flight" title="Remove this flight"><i class="ri-delete-bin-line"></i></button></div>
    <div class="col-md-3 col-6"><label class="form-label small fw-semibold mb-1">Departs</label><input type="datetime-local" class="form-control" name="flights[{{ $i }}][departs_at]" value="{{ $dt($f['departs_at'] ?? '') }}"></div>
    <div class="col-md-3 col-6"><label class="form-label small fw-semibold mb-1">Arrives</label><input type="datetime-local" class="form-control" name="flights[{{ $i }}][arrives_at]" value="{{ $dt($f['arrives_at'] ?? '') }}"></div>
    <div class="col-md-6"><label class="form-label small fw-semibold mb-1">Notes</label><input class="form-control" name="flights[{{ $i }}][notes]" value="{{ $f['notes'] ?? '' }}" maxlength="500" placeholder="e.g. 1 checked bag included"></div>
  </div>
</div>
