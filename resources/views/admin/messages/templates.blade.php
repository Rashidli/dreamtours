@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-tour-form.css') }}?v={{ @filemtime(public_path('assets/css/admin-tour-form.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/admin-messages.css') }}?v={{ @filemtime(public_path('assets/css/admin-messages.css')) }}">
@php
  $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
  $canEdit = auth()->user()->can('edit-message-templates');
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">

  <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-baseline gap-2"><h4 class="mb-0">Templates & reminders</h4></div>
    <a class="btn btn-light" href="{{ route('messages.index') }}"><i class="ri-mail-line me-1"></i>Sent messages</a>
  </div>

  {{-- Reminder rules first: they act on their own, so their state must be obvious. --}}
  <div class="card tl-card mb-3"><div class="card-body">
    <div class="tf-head"><div class="tf-icon"><i class="ri-alarm-line"></i></div><div><h5>Automatic reminders</h5><p>Checked every morning at 9:00 (Toronto). Fully paid, cancelled, complimentary and paused bookings never get them, and neither do bookings with a payment waiting for verification. Bookings on a payment plan are asked only for the instalment that is due, on its date, with the “Instalment reminder” text. Nobody gets more than one a day.</p></div></div>
    @if($logOnly)<p class="text-warning mb-3"><i class="ri-alert-line me-1"></i>Email sending is not connected yet, so reminders would only be logged. Keep them off until email is set up.</p>@endif
    @foreach($rules as $rule)
      <form method="post" action="{{ route('message-rules.update', $rule) }}" class="msg-rule {{ $rule->is_active ? 'is-on' : '' }}">@csrf @method('PUT')
        <div class="msg-rule-main">
          <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="rule-{{ $rule->id }}" name="is_active" value="1" @checked($rule->is_active) @disabled(!$canEdit)><label class="form-check-label fw-semibold" for="rule-{{ $rule->id }}">{{ $rule->name }}</label></div>
          <span class="badge rounded-pill {{ $rule->is_active ? 'bg-success' : 'bg-light text-body' }}">{{ $rule->is_active ? 'On' : 'Off' }}</span>
        </div>
        <div class="row g-2 align-items-end mt-1">
          <div class="col-md-4"><label class="form-label" for="rule-{{ $rule->id }}-t">Template</label><select class="form-select" id="rule-{{ $rule->id }}-t" name="message_template_id" @disabled(!$canEdit)>@foreach($templates as $t)<option value="{{ $t->id }}" @selected($rule->message_template_id === $t->id)>{{ $t->name }}</option>@endforeach</select></div>
          <div class="col-md-3"><label class="form-label" for="rule-{{ $rule->id }}-d">Days before departure</label><input class="form-control" id="rule-{{ $rule->id }}-d" name="days_before" value="{{ implode(', ', $rule->days_before ?? []) }}" placeholder="14, 7, 3, 1" @disabled(!$canEdit)></div>
          <div class="col-md-3"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="rule-{{ $rule->id }}-due" name="on_due_date" value="1" @checked($rule->on_due_date) @disabled(!$canEdit)><label class="form-check-label" for="rule-{{ $rule->id }}-due">Also on the balance due date and instalment dates</label></div></div>
          @if($canEdit)<div class="col-md-2 d-flex gap-2 justify-content-md-end"><button class="btn btn-primary">Save</button></div>@endif
        </div>
      </form>
      @if($canEdit && $rule->is_active)
        <form method="post" action="{{ route('message-rules.run', $rule) }}" class="mt-2" data-confirm="Run “{{ $rule->name }}” now? Reminders due today are queued; ones already sent are skipped." data-confirm-button="Run now">@csrf<button class="btn btn-link p-0"><i class="ri-play-line me-1"></i>Run now</button></form>
      @endif
    @endforeach
  </div></div>

  <div class="card tl-card"><div class="card-body p-0">
    <div class="p-3 pb-0"><div class="tf-head mb-2"><div class="tf-icon"><i class="ri-file-text-line"></i></div><div><h5>Templates</h5><p>Texts with details like {Customer First Name} or {Remaining Balance} that are filled in for each guest. Every change is kept as a version.</p></div></div></div>
    <div class="table-responsive"><table class="table tl-table align-middle mb-0 msg-table">
      <thead><tr><th>Template</th><th>Subject</th><th>Version</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr></thead>
      <tbody>
      @foreach($templates as $t)
        <tr class="{{ $t->is_active ? '' : 'text-muted' }}">
          <td><span class="fw-semibold">{{ $t->name }}</span>@unless($t->is_active) <span class="badge rounded-pill bg-light text-body">Off</span>@endunless<span class="sub">{{ $t->description }}</span></td>
          <td class="msg-subject"><span class="d-block text-truncate">{{ $t->subject }}</span></td>
          <td class="text-nowrap">v{{ $t->version }}<span class="sub">{{ $t->updated_at->timezone($tz)->format('M j, Y') }}@if($t->updatedBy) · {{ $t->updatedBy->name }}@endif</span></td>
          <td class="text-end">@if($canEdit)<a class="btn btn-light btn-sm" href="{{ route('message-templates.edit', $t) }}"><i class="ri-pencil-line me-1"></i>Edit</a>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
  </div></div>

</div></div></div>@include('admin.includes.footer')
