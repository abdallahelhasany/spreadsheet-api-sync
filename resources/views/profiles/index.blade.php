@extends('layouts.app')
@section('title', 'Profiles')
@section('content')
<div class="header-row">
  <div>
    <h1>Sync profiles</h1>
    <p class="sub">Each profile links one spreadsheet to one API resource.</p>
  </div>
  <a href="{{ route('profiles.create') }}" class="btn">New profile</a>
</div>

<div class="card">
  @if($profiles->isEmpty())
    <div class="empty">No profiles yet.</div>
  @else
  <table>
    <thead><tr><th>Name</th><th>Sheet</th><th>API</th><th>Key column</th><th>Records</th><th>Runs</th><th>Conflicts</th><th>Schedule</th><th></th></tr></thead>
    <tbody>
    @foreach($profiles as $profile)
      <tr>
        <td><a href="{{ route('profiles.show', $profile) }}">{{ $profile->name }}</a><br><span class="muted" style="font-size:12px">owner: {{ $profile->owner->name ?? '—' }}</span></td>
        <td><span class="badge sky">{{ $profile->sheet_driver }}</span></td>
        <td><span class="badge sky">{{ $profile->api_driver }}</span></td>
        <td class="mono">{{ $profile->key_column }}</td>
        <td>{{ $profile->records_count }}</td>
        <td>{{ $profile->runs_count }}</td>
        <td>@if($profile->open_conflicts_count)<span class="badge warn">{{ $profile->open_conflicts_count }}</span>@else<span class="muted">0</span>@endif</td>
        <td class="muted">{{ $profile->schedule_interval_minutes ? 'every '.$profile->schedule_interval_minutes.' min' : 'manual' }}</td>
        <td style="text-align:right"><a class="btn small secondary" href="{{ route('profiles.edit', $profile) }}">Edit</a></td>
      </tr>
    @endforeach
    </tbody>
  </table>
  {{ $profiles->links() }}
  @endif
</div>
@endsection
