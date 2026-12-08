@include('admin.includes.header')
{{-- Sprint note 46: deleted records, ready to restore. --}}
@php
  $tz = \App\Support\TripTime::tz();
  [, $typeLabel, $openRoute] = $types[$type];
@endphp
<div class="main-content"><div class="page-content"><div class="container-fluid">
  <div class="row"><div class="col-12"><div class="page-title-box d-flex flex-wrap align-items-baseline gap-2">
    <h4 class="mb-0">Recently deleted</h4>
    <span class="text-muted">Deleted records are kept here and can be restored. Who deleted what is in the <a href="{{ route('activity-log.index', ['action' => 'deleted']) }}">activity history</a>.</span>
  </div></div></div>
  @include('admin.includes.flash')

  <div class="d-flex flex-wrap gap-2 mb-3" role="tablist">
    @foreach($types as $key => [, $label])
      <a class="btn btn-sm {{ $key === $type ? 'btn-primary' : 'btn-light' }}" href="{{ route('trash.index', ['type' => $key]) }}">{{ $label }} <span class="badge {{ $key === $type ? 'bg-light text-body' : 'bg-secondary' }} ms-1">{{ $counts[$key] }}</span></a>
    @endforeach
  </div>

  <div class="card"><div class="card-body p-0">
    @if($items->isEmpty())
      <div class="text-center text-muted py-5"><i class="ri-delete-bin-line fs-1 d-block mb-2"></i>No deleted {{ strtolower($typeLabel) }}.</div>
    @else
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>{{ \Illuminate\Support\Str::singular($typeLabel) }}</th><th>Deleted</th><th class="text-end">Action</th></tr></thead>
      <tbody>@foreach($items as $item)
        <tr>
          <td><strong>{{ \App\Support\Activity::label($item) ?? '#'.$item->getKey() }}</strong>@if($item->email ?? null)<div class="small text-muted">{{ $item->email }}</div>@endif</td>
          <td>{{ $item->deleted_at->timezone($tz)->format('M j, Y g:i A') }}<div class="small text-muted">{{ $item->deleted_at->diffForHumans() }}</div></td>
          <td class="text-end"><form method="post" action="{{ route('trash.restore', [$type, $item->getKey()]) }}">@csrf<button class="btn btn-sm btn-success"><i class="ri-arrow-go-back-line me-1"></i>Restore</button></form></td>
        </tr>
      @endforeach</tbody>
    </table></div>
    <div class="p-3">{{ $items->links() }}</div>
    @endif
  </div></div>
</div></div>
@include('admin.includes.footer')
