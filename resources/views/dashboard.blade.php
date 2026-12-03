@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="header-row">
  <div>
    <h1>Dashboard</h1>
    <p class="sub">Every sync profile at a glance: what is in step, what is drifting, what needs a decision.</p>
  </div>
  <a href="{{ route('profiles.create') }}" class="btn">New profile</a>
</div>

<div class="grid cols-4" style="margin-bottom:16px">
  <div class="stat"><div class="num">{{ $profiles->count() }}</div><div class="lbl">Sync profiles</div></div>
  <div class="stat"><div class="num">{{ $trackedRecords }}</div><div class="lbl">Tracked records</div></div>
  <div class="stat"><div class="num" style="{{ $openConflicts ? 'color:var(--warn)' : '' }}">{{ $openConflicts }}</div><div class="lbl">Open conflicts</div></div>
  <div class="stat"><div class="num">{{ $recentRuns->count() }}</div><div class="lbl">Recent runs</div></div>
</div>

<div class="card">
  <h2>Profiles</h2>
  @if($profiles->isEmpty())
    <div class="empty">No sync profiles yet. Create one to link a spreadsheet to an API.</div>
  @else
  <table>
    <thead><tr><th>Name</th><th>Sheet</th><th>API</th><th>Records</th><th>Conflicts</th><th>Schedule</th><th>Last run</th><th></th></tr></thead>
    <tbody>
    @foreach($profiles as $profile)
      @php($last = $profile->runs->first())
      <tr>
        <td><a href="{{ route('profiles.show', $profile) }}">{{ $profile->name }}</a></td>
        <td><span class="badge sky">{{ $profile->sheet_driver }}</span></td>
        <td><span class="badge sky">{{ $profile->api_driver }}</span></td>
        <td>{{ $profile->records_count }}</td>
        <td>@if($profile->open_conflicts_count)<span class="badge warn">{{ $profile->open_conflicts_count }} open</span>@else<span class="badge ok">clear</span>@endif</td>
        <td class="muted">{{ $profile->schedule_interval_minutes ? 'every '.$profile->schedule_interval_minutes.' min' : 'manual' }}</td>
        <td class="muted">{{ $last?->created_at?->diffForHumans() ?? 'never' }}</td>
        <td style="text-align:right">
          <form method="POST" action="{{ route('profiles.run', $profile) }}" class="inline">@csrf
            <button class="btn small secondary" type="submit">Run now</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="card">
  <h2>Recent runs</h2>
  @if($recentRuns->isEmpty())
    <div class="empty">Nothing has run yet.</div>
  @else
  <table>
    <thead><tr><th>Run</th><th>Profile</th><th>Trigger</th><th>Status</th><th>Changes</th><th>Conflicts</th><th>Skipped</th><th>When</th></tr></thead>
    <tbody>
    @foreach($recentRuns as $run)
      <tr>
        <td><a href="{{ route('runs.show', $run) }}">#{{ $run->id }}</a></td>
        <td>{{ $run->profile->name }}</td>
        <td class="muted">{{ $run->trigger }}</td>
        <td><span class="badge {{ $run->status === 'completed' ? 'ok' : ($run->status === 'failed' ? 'danger' : 'muted') }}">{{ $run->status }}</span></td>
        <td>{{ $run->totalChanges() }}</td>
        <td>{{ $run->countFor('conflict') }}</td>
        <td>{{ $run->countFor('skipped') }}</td>
        <td class="muted">{{ $run->created_at->diffForHumans() }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
@endsection
