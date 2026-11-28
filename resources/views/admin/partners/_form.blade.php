{{-- Partner details (add and edit). --}}
<div class="row g-3">
  <div class="col-md-6"><label class="form-label" for="pf-name">Name</label><input class="form-control" id="pf-name" name="name" maxlength="150" value="{{ old('name', $partner?->name) }}" required></div>
  <div class="col-md-6"><label class="form-label" for="pf-company">Company <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" id="pf-company" name="company" maxlength="150" value="{{ old('company', $partner?->company) }}"></div>
  <div class="col-md-6"><label class="form-label" for="pf-email">Email</label><input class="form-control" id="pf-email" type="email" name="email" value="{{ old('email', $partner?->email) }}"></div>
  <div class="col-md-6"><label class="form-label" for="pf-phone">Phone</label><input class="form-control" id="pf-phone" name="phone" maxlength="40" value="{{ old('phone', $partner?->phone) }}"></div>
  @if($partner)
    <div class="col-md-6"><label class="form-label" for="pf-status">Status</label><select class="form-select" id="pf-status" name="status">@foreach(\App\Models\Partner::STATUSES as $k => [$l])<option value="{{ $k }}" @selected(old('status', $partner->status) === $k)>{{ $l }}</option>@endforeach</select>
      <div class="form-text">Paused: the referral link and portal links stop bringing new bookings.</div></div>
  @endif
  <div class="col-12"><label class="form-label" for="pf-payout">How to pay them <span class="text-muted fw-normal">(optional)</span></label><textarea class="form-control" id="pf-payout" name="payout_instructions" rows="2" placeholder="e.g. Interac e-Transfer to partner@example.com">{{ old('payout_instructions', $partner?->payout_instructions) }}</textarea></div>
  <div class="col-12"><label class="form-label" for="pf-notes">Notes <span class="text-muted fw-normal">(staff only)</span></label><textarea class="form-control" id="pf-notes" name="notes" rows="2">{{ old('notes', $partner?->notes) }}</textarea></div>
</div>
