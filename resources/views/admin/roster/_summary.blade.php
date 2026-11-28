{{-- Expected / arrived / boarded / missing / no-show per pickup stop (CRM §10–§11, AT-08). Recomputed on every load,
     and live by the check-in script (admin-checkin.js) from #rs-roster-data, also for marks still waiting offline.
     Each stop row links to that stop's passengers; on a phone it collapses to "name · arrived/expected · missing". --}}
@php
  $groups = $all->groupBy(fn ($row) => $row['passenger']->pickup_point_id ?? 0);
  $total = \App\Support\Attendance::counts($all->pluck('passenger'));
  $link = $link ?? fn (array $q) => request()->fullUrlWithQuery($q + ['page' => null]);
  $activeStop = (string) request('pickup', '');
  $rosterData = [
    'user' => auth()->id(),
    'departure' => $departure->id,
    'offlinePages' => $offlinePages ?? false,
    'undoAll' => auth()->user()->can('undo-check-in'),
    'ownUndoMinutes' => \App\Support\Attendance::OWN_UNDO_MINUTES,
    'statuses' => \App\Support\Attendance::STATUSES,
    'forward' => \App\Support\Attendance::FORWARD,
    'pax' => $all->mapWithKeys(fn ($row) => [$row['passenger']->id => [(int) ($row['passenger']->pickup_point_id ?? 0), $row['passenger']->attendance_status ?? 'expected']]),
  ];
@endphp
<script type="application/json" id="rs-roster-data">@json($rosterData)</script>
@if($total['missing'] && \App\Support\Attendance::alertWindow($departure))
  <div class="alert alert-danger d-flex gap-2 align-items-center rs-alert"><i class="ri-alarm-warning-line fs-4"></i><div><b data-sum-missing-text>{{ $total['missing'] }} still missing</b> — departure {{ $departure->departs_at->isPast() ? 'was' : 'is' }} at {{ $departure->departs_at->format('g:i A') }}. <a class="alert-link" href="{{ $link(['attendance' => 'missing']) }}#roster">Show who</a></div></div>
@endif
<div class="table-responsive"><table class="table crm-table rs-sum mb-0">
  <thead><tr><th>Pickup stop</th><th class="text-end">Expected</th><th class="text-end">Arrived</th><th class="text-end">Boarded</th><th class="text-end">Missing</th><th class="text-end">No-show</th></tr></thead>
  <tbody>
  @foreach($stops->pluck('id')->push(0)->filter(fn ($id) => $groups->has($id) || $id !== 0) as $stopId)
    @php
      $c = \App\Support\Attendance::counts(($groups[$stopId] ?? collect())->pluck('passenger'));
    @endphp
    <tr data-sum-row="{{ $stopId }}" class="{{ $activeStop === (string) $stopId ? 'is-active' : '' }} {{ $c['expected'] ? '' : 'is-empty' }} {{ $c['expected'] && !$c['missing'] ? 'is-done' : '' }}">
      <td><a class="text-body rs-sum-stop" href="{{ $link(['pickup' => $stopId]) }}#roster">{{ $stopId ? $stops->firstWhere('id', $stopId)?->name : 'No pickup stop' }}</a></td>
      <td class="amount fw-normal" data-sum="{{ $stopId }}:expected">{{ $c['expected'] }}</td>
      <td class="amount fw-normal text-info" data-sum="{{ $stopId }}:arrived">{{ $c['arrived'] }}</td>
      <td class="amount fw-normal text-success" data-sum="{{ $stopId }}:boarded">{{ $c['boarded'] }}</td>
      <td class="amount {{ $c['missing'] ? 'text-danger' : 'text-muted fw-normal' }}" data-sum="{{ $stopId }}:missing" data-href="{{ $link(['pickup' => $stopId, 'attendance' => 'missing']) }}#roster">@if($c['missing'])<a class="text-danger" href="{{ $link(['pickup' => $stopId, 'attendance' => 'missing']) }}#roster">{{ $c['missing'] }}</a>@else 0 @endif</td>
      <td class="amount fw-normal" data-sum="{{ $stopId }}:no_show">{{ $c['no_show'] }}</td>
    </tr>
  @endforeach
  </tbody>
  <tfoot><tr><td>Total</td><td class="amount" data-sum="total:expected">{{ $total['expected'] }}</td><td class="amount text-info" data-sum="total:arrived">{{ $total['arrived'] }}</td><td class="amount text-success" data-sum="total:boarded">{{ $total['boarded'] }}</td><td class="amount {{ $total['missing'] ? 'text-danger' : '' }}" data-sum="total:missing">{{ $total['missing'] }}</td><td class="amount" data-sum="total:no_show">{{ $total['no_show'] }}</td></tr></tfoot>
</table></div>
