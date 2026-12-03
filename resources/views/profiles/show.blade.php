@extends('layouts.app')
@section('title', $profile->name)
@section('content')
<div class="header-row">
  <div>
    <h1>{{ $profile->name }}</h1>
    <p class="sub">
      Sheet: <span class="badge sky">{{ $profile->sheet_driver }}</span>
      API: <span class="badge sky">{{ $profile->api_driver }}</span>
      Key: <span class="mono">{{ $profile->key_column }} → {{ $profile->keyField() }}</span>
      · {{ $profile->schedule_interval_minutes ? 'Scheduled every '.$profile->schedule_interval_minutes.' minutes' : 'Manual runs only' }}
      · Last run: {{ $profile->last_run_at?->diffForHumans() ?? 'never' }}
    </p>
  </div>
  <div class="actions">
    <form method="POST" action="{{ route('profiles.run', $profile) }}" class="inline">@csrf
      <button type="submit" class="btn">Run sync now</button>
    </form>
    <a class="btn secondary" href="{{ route('profiles.edit', $profile) }}">Edit</a>
  </div>
</div>

@if($conflicts->isNotEmpty())
<div class="card" style="border-color:var(--warn)">
  <h2>Open conflicts ({{ $conflicts->count() }})</h2>
  <table>
    <thead><tr><th>Record</th><th>Row</th><th>What clashed</th><th>Detected</th><th></th></tr></thead>
    <tbody>
    @foreach($conflicts as $conflict)
      <tr>
        <td class="mono">{{ $conflict->record_key }}</td>
        <td>{{ $conflict->row_number ?? '—' }}</td>
        <td>{{ $conflict->describeType() }}</td>
        <td class="muted">{{ $conflict->created_at->diffForHumans() }}</td>
        <td style="text-align:right"><a class="btn small" href="{{ route('conflicts.show', $conflict) }}">Resolve</a></td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif

<div class="card">
  <h2>Run history</h2>
  @if($runs->isEmpty())
    <div class="empty">No runs yet. Run the sync once to establish the baseline state.</div>
  @else
  <table>
    <thead><tr><th>Run</th><th>Trigger</th><th>By</th><th>Status</th><th>Created</th><th>Updated</th><th>Deleted</th><th>Conflicts</th><th>Skipped</th><th>When</th></tr></thead>
    <tbody>
    @foreach($runs as $run)
      <tr>
        <td><a href="{{ route('runs.show', $run) }}">#{{ $run->id }}</a></td>
        <td class="muted">{{ $run->trigger }}</td>
        <td class="muted">{{ $run->triggeredBy->name ?? '—' }}</td>
        <td><span class="badge {{ $run->status === 'completed' ? 'ok' : ($run->status === 'failed' ? 'danger' : 'muted') }}">{{ $run->status }}</span></td>
        <td>{{ $run->countFor('created_sheet') + $run->countFor('created_api') }}</td>
        <td>{{ $run->countFor('updated_sheet') + $run->countFor('updated_api') }}</td>
        <td>{{ $run->countFor('deleted_sheet') + $run->countFor('deleted_api') }}</td>
        <td>{{ $run->countFor('conflict') }}</td>
        <td>{{ $run->countFor('skipped') }}</td>
        <td class="muted">{{ $run->created_at->diffForHumans() }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  {{ $runs->appends(request()->except('runs_page'))->links() }}
  @endif
</div>

<div class="grid cols-2">
  <div class="card">
    <h2>Sheet (first 15 rows)</h2>
    @if($sheetError)
      <div class="flash error">{{ $sheetError }}</div>
    @elseif($sheetPreview)
      <div style="overflow-x:auto">
      <table>
        <thead><tr><th>#</th>@foreach($sheetPreview['header'] as $col)<th>{{ $col }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach($sheetPreview['rows'] as $num => $row)
          <tr><td class="muted">{{ $num }}</td>@foreach($sheetPreview['header'] as $col)<td>{{ $row[$col] ?? '' }}</td>@endforeach</tr>
        @endforeach
        </tbody>
      </table>
      </div>
      <div class="actions" style="margin-top:12px">
        @if($profile->sheet_driver === 'csv')
        <a class="btn small secondary" href="{{ route('profiles.sheet.download', $profile) }}">Download CSV</a>
        <form method="POST" action="{{ route('profiles.sheet.upload', $profile) }}" enctype="multipart/form-data" class="inline">
          @csrf
          <input type="file" name="sheet_file" accept=".csv,text/csv" style="width:auto" required>
          <button type="submit" class="btn small secondary">Replace sheet</button>
        </form>
        @endif
      </div>
    @endif
  </div>

  <div class="card">
    <h2>API records ({{ $profile->api_driver }}{{ $apiRecords ? ', first '.$apiRecords->count() : '' }})</h2>
    @if($apiError)
      <div class="flash error">{{ $apiError }}</div>
    @elseif($apiRecords !== null)
      @if($apiRecords->isEmpty())
        <div class="empty">The API side is empty.</div>
      @else
      <div style="overflow-x:auto">
      <table>
        <thead><tr>@foreach(array_values($profile->column_mapping) as $field)<th>{{ $field }}</th>@endforeach<th></th></tr></thead>
        <tbody>
        @foreach($apiRecords as $key => $record)
          <tr>
            @foreach(array_values($profile->column_mapping) as $field)<td>{{ $record[$field] ?? '' }}</td>@endforeach
            <td style="text-align:right;white-space:nowrap">
              @if($profile->api_driver === 'fake')
              <details style="display:inline-block">
                <summary class="btn small quiet" style="display:inline">Edit</summary>
                <form method="POST" action="{{ route('fake-api.update', [$profile, $key]) }}" style="text-align:left;background:var(--surface);border:1px solid var(--line);border-radius:8px;padding:12px;position:absolute;z-index:5">
                  @csrf @method('PUT')
                  @foreach(array_values($profile->column_mapping) as $field)
                    <div class="field"><label>{{ $field }}</label><input type="text" name="record[{{ $field }}]" value="{{ $record[$field] ?? '' }}"></div>
                  @endforeach
                  <button class="btn small" type="submit">Save</button>
                </form>
              </details>
              <form method="POST" action="{{ route('fake-api.destroy', [$profile, $key]) }}" class="inline" onsubmit="return confirm('Delete API record {{ $key }}?')">
                @csrf @method('DELETE')
                <button class="btn small quiet" type="submit">Delete</button>
              </form>
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
      </div>
      @endif
      @if($profile->api_driver === 'fake')
      <details style="margin-top:12px">
        <summary class="btn small secondary" style="display:inline-block">Add API record</summary>
        <form method="POST" action="{{ route('fake-api.store', $profile) }}" style="margin-top:12px">
          @csrf
          <div class="grid cols-2">
          @foreach(array_values($profile->column_mapping) as $field)
            <div class="field"><label>{{ $field }}</label><input type="text" name="record[{{ $field }}]"></div>
          @endforeach
          </div>
          <button class="btn small" type="submit">Create on the API</button>
        </form>
      </details>
      <p class="muted" style="font-size:12.5px;margin-top:10px">These controls act as the “other system”: edit here, then run the sync to see change detection. This profile also serves a real REST API at <span class="mono">/api/sandbox/{{ $profile->api_token }}/records</span> for the HTTP adapter.</p>
      @endif
    @endif
  </div>
</div>

@if($resolved->isNotEmpty())
<div class="card">
  <h2>Recently resolved conflicts</h2>
  <table>
    <thead><tr><th>Record</th><th>Clash</th><th>Resolution</th><th>By</th><th>When</th></tr></thead>
    <tbody>
    @foreach($resolved as $conflict)
      <tr>
        <td class="mono">{{ $conflict->record_key }}</td>
        <td>{{ $conflict->describeType() }}</td>
        <td><span class="badge brand">{{ $conflict->resolution }}</span></td>
        <td class="muted">{{ $conflict->resolver->name ?? '—' }}</td>
        <td class="muted">{{ $conflict->resolved_at?->diffForHumans() }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif
@endsection
