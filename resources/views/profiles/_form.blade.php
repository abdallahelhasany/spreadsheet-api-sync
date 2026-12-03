@php $editing = $profile->exists; @endphp
<form method="POST" action="{{ $editing ? route('profiles.update', $profile) : route('profiles.store') }}" enctype="multipart/form-data">
  @csrf
  @if($editing) @method('PUT') @endif

  <div class="card">
    <h2>Basics</h2>
    <div class="field">
      <label for="name">Profile name</label>
      <input type="text" id="name" name="name" value="{{ old('name', $profile->name) }}" required>
      @error('name')<div class="error-text">{{ $message }}</div>@enderror
    </div>
    <div class="grid cols-2">
      <div class="field">
        <label for="schedule_interval_minutes">Schedule interval (minutes, empty = manual only)</label>
        <input type="number" id="schedule_interval_minutes" name="schedule_interval_minutes" min="5" max="10080" value="{{ old('schedule_interval_minutes', $profile->schedule_interval_minutes) }}">
        @error('schedule_interval_minutes')<div class="error-text">{{ $message }}</div>@enderror
      </div>
      <div class="field">
        <label for="key_column">Key column (matches rows across both sides)</label>
        <input type="text" id="key_column" name="key_column" value="{{ old('key_column', $profile->key_column) }}" placeholder="sku" required>
        @error('key_column')<div class="error-text">{{ $message }}</div>@enderror
      </div>
    </div>
  </div>

  <div class="card">
    <h2>Sheet source</h2>
    <div class="field">
      <label for="sheet_driver">Driver</label>
      <select id="sheet_driver" name="sheet_driver">
        <option value="csv" @selected(old('sheet_driver', $profile->sheet_driver ?? 'csv') === 'csv')>CSV file (offline)</option>
        <option value="google" @selected(old('sheet_driver', $profile->sheet_driver) === 'google')>Google Sheets</option>
      </select>
      @error('sheet_driver')<div class="error-text">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="sheet_file">CSV file {{ $editing ? '(leave empty to keep the current sheet)' : '' }}</label>
      <input type="file" id="sheet_file" name="sheet_file" accept=".csv,text/csv">
      @error('sheet_file')<div class="error-text">{{ $message }}</div>@enderror
    </div>
    <div class="grid cols-2">
      <div class="field">
        <label for="google_spreadsheet_id">Google spreadsheet ID</label>
        <input type="text" id="google_spreadsheet_id" name="google_spreadsheet_id" value="{{ old('google_spreadsheet_id', $profile->sheet_config['spreadsheet_id'] ?? '') }}">
        @error('google_spreadsheet_id')<div class="error-text">{{ $message }}</div>@enderror
      </div>
      <div class="field">
        <label for="google_sheet_name">Google tab name</label>
        <input type="text" id="google_sheet_name" name="google_sheet_name" value="{{ old('google_sheet_name', $profile->sheet_config['sheet_name'] ?? '') }}">
        @error('google_sheet_name')<div class="error-text">{{ $message }}</div>@enderror
      </div>
    </div>
    <div class="field">
      <label for="google_access_token">Google access token</label>
      <input type="text" id="google_access_token" name="google_access_token" value="{{ old('google_access_token', $profile->sheet_config['access_token'] ?? '') }}" autocomplete="off">
      @error('google_access_token')<div class="error-text">{{ $message }}</div>@enderror
    </div>
  </div>

  <div class="card">
    <h2>API target</h2>
    <div class="field">
      <label for="api_driver">Driver</label>
      <select id="api_driver" name="api_driver">
        <option value="fake" @selected(old('api_driver', $profile->api_driver ?? 'fake') === 'fake')>Fake API (built-in store)</option>
        <option value="http" @selected(old('api_driver', $profile->api_driver) === 'http')>HTTP REST API</option>
      </select>
      @error('api_driver')<div class="error-text">{{ $message }}</div>@enderror
    </div>
    <div class="grid cols-2">
      <div class="field">
        <label for="http_base_url">Base URL</label>
        <input type="text" id="http_base_url" name="http_base_url" value="{{ old('http_base_url', $profile->api_config['base_url'] ?? '') }}" placeholder="http://localhost:8000">
        @error('http_base_url')<div class="error-text">{{ $message }}</div>@enderror
      </div>
      <div class="field">
        <label for="http_path">Resource path</label>
        <input type="text" id="http_path" name="http_path" value="{{ old('http_path', $profile->api_config['path'] ?? '') }}" placeholder="/api/sandbox/…/records">
        @error('http_path')<div class="error-text">{{ $message }}</div>@enderror
      </div>
    </div>
    <div class="field">
      <label for="http_token">Bearer token (optional)</label>
      <input type="text" id="http_token" name="http_token" value="{{ old('http_token', $profile->api_config['token'] ?? '') }}" autocomplete="off">
      @error('http_token')<div class="error-text">{{ $message }}</div>@enderror
    </div>
  </div>

  <div class="card">
    <h2>Column mapping</h2>
    <p class="sub">One row per spreadsheet column: which API field it feeds. Field names must be unique, letters/underscores only.</p>
    @error('mapping')<div class="error-text">{{ $message }}</div>@enderror
    @php
      $rows = old('mapping');
      if (!$rows) {
          $rows = [];
          foreach (($profile->column_mapping ?? []) as $col => $field) { $rows[] = ['column' => $col, 'field' => $field]; }
          if (!$rows) { $rows = [['column' => '', 'field' => ''], ['column' => '', 'field' => ''], ['column' => '', 'field' => '']]; }
      }
    @endphp
    <table style="max-width:640px">
      <thead><tr><th>Sheet column</th><th>API field</th><th>Required?</th></tr></thead>
      <tbody>
      @foreach($rows as $i => $row)
        <tr>
          <td><input type="text" name="mapping[{{ $i }}][column]" value="{{ $row['column'] ?? '' }}">
            @error("mapping.$i.column")<div class="error-text">{{ $message }}</div>@enderror</td>
          <td><input type="text" name="mapping[{{ $i }}][field]" value="{{ $row['field'] ?? '' }}">
            @error("mapping.$i.field")<div class="error-text">{{ $message }}</div>@enderror</td>
          <td style="text-align:center"><input type="checkbox" name="required_fields[]" value="{{ $row['field'] ?? '' }}" style="width:auto"
            @checked(in_array($row['field'] ?? '', old('required_fields', $profile->required_fields ?? [])))></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    @error('required_fields')<div class="error-text">{{ $message }}</div>@enderror
    <p class="muted" style="font-size:12.5px;margin-top:8px">Blank rows are ignored. To add a pair, type it into an empty row; to remove one, clear both cells.</p>
  </div>

  <div class="actions">
    <button type="submit" class="btn">{{ $editing ? 'Save changes' : 'Create profile' }}</button>
    <a class="btn secondary" href="{{ $editing ? route('profiles.show', $profile) : route('profiles.index') }}">Cancel</a>
  </div>
</form>
