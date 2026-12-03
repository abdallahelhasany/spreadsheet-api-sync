@extends('layouts.app')
@section('title', 'Run #'.$run->id)
@section('content')
<div class="header-row">
  <div>
    <h1>Run #{{ $run->id }} — {{ $run->profile->name }}</h1>
    <p class="sub">
      Trigger: {{ $run->trigger }}@if($run->triggeredBy) by {{ $run->triggeredBy->name }}@endif
      · Started {{ $run->started_at?->toDayDateTimeString() }}
      @if($run->finished_at)· finished {{ $run->finished_at->diffForHumans() }}@endif
    </p>
  </div>
  <a class="btn secondary" href="{{ route('profiles.show', $run->profile) }}">Back to profile</a>
</div>

@if($run->status === 'failed')
<div class="flash error">The run failed: {{ $run->error }}</div>
@endif

<div class="grid cols-4" style="margin-bottom:16px">
  <div class="stat"><div class="num">{{ $run->countFor('created_sheet') + $run->countFor('created_api') }}</div><div class="lbl">Created (sheet + api)</div></div>
  <div class="stat"><div class="num">{{ $run->countFor('updated_sheet') + $run->countFor('updated_api') }}</div><div class="lbl">Updated</div></div>
  <div class="stat"><div class="num">{{ $run->countFor('deleted_sheet') + $run->countFor('deleted_api') }}</div><div class="lbl">Deleted</div></div>
  <div class="stat"><div class="num" style="{{ $run->countFor('conflict') ? 'color:var(--warn)' : '' }}">{{ $run->countFor('conflict') }}</div><div class="lbl">Conflicts</div></div>
</div>
<div class="grid cols-4" style="margin-bottom:16px">
  <div class="stat"><div class="num">{{ $run->countFor('skipped') }}</div><div class="lbl">Skipped</div></div>
  <div class="stat"><div class="num">{{ $run->countFor('unchanged') }}</div><div class="lbl">Unchanged</div></div>
  <div class="stat"><div class="num">{{ $run->totalChanges() }}</div><div class="lbl">Total changes</div></div>
  <div class="stat"><div class="num">{{ $run->items->count() }}</div><div class="lbl">Log entries</div></div>
</div>

<div class="card">
  <h2>Sync log</h2>
  @if($run->items->isEmpty())
    <div class="empty">No changes were needed, both sides were already in step.</div>
  @else
  <table>
    <thead><tr><th>Row</th><th>Record</th><th>Action</th><th>Detail</th></tr></thead>
    <tbody>
    @foreach($run->items as $item)
      @php($tone = match(true) {
        str_starts_with($item->action, 'created') => 'ok',
        str_starts_with($item->action, 'updated') => 'brand',
        str_starts_with($item->action, 'deleted') => 'danger',
        $item->action === 'conflict' => 'warn',
        default => 'muted',
      })
      <tr>
        <td class="muted">{{ $item->row_number ?? '—' }}</td>
        <td class="mono">{{ $item->record_key ?? '—' }}</td>
        <td><span class="badge {{ $tone }}">{{ $item->action }}</span></td>
        <td>{{ $item->detail }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
@endsection
