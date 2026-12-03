@extends('layouts.app')
@section('title', 'Conflict '.$conflict->record_key)
@section('content')
@php($profile = $conflict->profile)
@php($fields = array_values($profile->column_mapping))
@php($isDelete = in_array($conflict->type, ['edit_delete', 'delete_edit']))

<div class="header-row">
  <div>
    <h1>Conflict: <span class="mono">{{ $conflict->record_key }}</span></h1>
    <p class="sub">{{ $conflict->describeType() }} · detected {{ $conflict->created_at->diffForHumans() }} in run <a href="{{ route('runs.show', $conflict->sync_run_id) }}">#{{ $conflict->sync_run_id }}</a></p>
  </div>
  <a class="btn secondary" href="{{ route('profiles.show', $profile) }}">Back to profile</a>
</div>

@if($conflict->isOpen())
<div class="flash error" style="border-color:var(--warn);background:rgba(176,122,42,.08);color:var(--warn)">
  This record is frozen: neither side was overwritten. Pick which version wins, or merge field by field.
</div>

<div class="card">
  <h2>Side by side</h2>
  <div class="pair">
    <div>
      <h3>Sheet version</h3>
      @if($conflict->sheet_data === null)
        <p class="muted">Deleted from the sheet.</p>
      @else
        @foreach($fields as $field)
          @php($differs = ($conflict->api_data !== null || $conflict->base_data !== null) && ($conflict->sheet_data[$field] ?? '') !== (($conflict->api_data ?? $conflict->base_data)[$field] ?? ''))
          <div class="kv {{ $differs ? 'changed' : '' }}"><span class="k">{{ $field }}</span><span class="v">{{ $conflict->sheet_data[$field] ?? '' }}</span></div>
        @endforeach
      @endif
    </div>
    <div>
      <h3>API version</h3>
      @if($conflict->api_data === null)
        <p class="muted">Deleted from the API.</p>
      @else
        @foreach($fields as $field)
          @php($differs = ($conflict->sheet_data !== null || $conflict->base_data !== null) && ($conflict->api_data[$field] ?? '') !== (($conflict->sheet_data ?? $conflict->base_data)[$field] ?? ''))
          <div class="kv {{ $differs ? 'changed' : '' }}"><span class="k">{{ $field }}</span><span class="v">{{ $conflict->api_data[$field] ?? '' }}</span></div>
        @endforeach
      @endif
    </div>
  </div>
  @if($conflict->base_data)
  <p class="muted" style="margin-top:12px;font-size:12.5px">Highlighted rows differ between the two versions. The last synced state is kept in the record history.</p>
  @endif
</div>

<div class="grid cols-2">
  <div class="card">
    <h2>Pick a winner</h2>
    <form method="POST" action="{{ route('conflicts.resolve', $conflict) }}">
      @csrf
      @if($conflict->sheet_data !== null)
      <div class="field" style="display:flex;gap:8px;align-items:center">
        <input type="radio" id="res_sheet" name="resolution" value="sheet" style="width:auto">
        <label for="res_sheet" style="margin:0">Sheet wins: write the sheet version to the API</label>
      </div>
      @else
      <div class="field" style="display:flex;gap:8px;align-items:center">
        <input type="radio" id="res_sheet" name="resolution" value="sheet" style="width:auto">
        <label for="res_sheet" style="margin:0">Sheet wins: the sheet deleted it, so delete it on the API too</label>
      </div>
      @endif
      @if($conflict->api_data !== null)
      <div class="field" style="display:flex;gap:8px;align-items:center">
        <input type="radio" id="res_api" name="resolution" value="api" style="width:auto">
        <label for="res_api" style="margin:0">API wins: write the API version to the sheet</label>
      </div>
      @else
      <div class="field" style="display:flex;gap:8px;align-items:center">
        <input type="radio" id="res_api" name="resolution" value="api" style="width:auto">
        <label for="res_api" style="margin:0">API wins: the API deleted it, so remove it from the sheet too</label>
      </div>
      @endif
      @error('resolution')<div class="error-text">{{ $message }}</div>@enderror
      <button type="submit" class="btn">Apply choice</button>
    </form>
  </div>

  @unless($isDelete)
  <div class="card">
    <h2>Merge fields</h2>
    <form method="POST" action="{{ route('conflicts.resolve', $conflict) }}">
      @csrf
      <input type="hidden" name="resolution" value="merge">
      @foreach($fields as $field)
        @php($sv = $conflict->sheet_data[$field] ?? '')
        @php($av = $conflict->api_data[$field] ?? '')
        <div class="field">
          <label>{{ $field }}@if($sv !== $av) <span class="badge warn">differs</span>@endif</label>
          <input type="text" name="merged[{{ $field }}]" value="{{ old("merged.$field", $sv !== $av ? $sv : $sv) }}" @disabled($field === $profile->keyField())>
          @if($field === $profile->keyField())<input type="hidden" name="merged[{{ $field }}]" value="{{ $sv }}">@endif
          @if($sv !== $av)<div class="muted" style="font-size:12px;margin-top:3px">sheet: <span class="diff-new">{{ $sv }}</span> · api: <span class="diff-new">{{ $av }}</span></div>@endif
          @error("merged.$field")<div class="error-text">{{ $message }}</div>@enderror
        </div>
      @endforeach
      <button type="submit" class="btn">Apply merged record to both sides</button>
    </form>
  </div>
  @endunless
</div>
@else
<div class="card">
  <h2>Resolved</h2>
  <p>Resolution: <span class="badge brand">{{ $conflict->resolution }}</span> by {{ $conflict->resolver->name ?? '—' }}, {{ $conflict->resolved_at?->diffForHumans() }}.</p>
  @if($conflict->resolved_data)
    @foreach($fields as $field)
      <div class="kv"><span class="k">{{ $field }}</span><span class="v">{{ $conflict->resolved_data[$field] ?? '' }}</span></div>
    @endforeach
  @else
    <p class="muted">The record was deleted on both sides.</p>
  @endif
</div>
@endif
@endsection
