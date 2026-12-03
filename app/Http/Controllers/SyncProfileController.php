<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSyncProfileRequest;
use App\Models\SyncProfile;
use App\Services\Sync\AdapterFactory;
use App\Services\Sync\SyncEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SyncProfileController extends Controller
{
    public function index()
    {
        $profiles = SyncProfile::query()
            ->visibleTo(Auth::user())
            ->withCount(['records', 'openConflicts', 'runs'])
            ->latest('id')
            ->paginate(15);

        return view('profiles.index', compact('profiles'));
    }

    public function create()
    {
        $this->authorize('create', SyncProfile::class);

        return view('profiles.create', ['profile' => new SyncProfile(['schedule_interval_minutes' => 60])]);
    }

    public function store(StoreSyncProfileRequest $request)
    {
        $profile = new SyncProfile();
        $profile->fill([
            'user_id' => $request->user()->id,
            'name' => $request->string('name'),
            'sheet_driver' => $request->string('sheet_driver'),
            'api_driver' => $request->string('api_driver'),
            'key_column' => $request->string('key_column'),
            'column_mapping' => $request->columnMapping(),
            'required_fields' => $request->input('required_fields', []),
            'schedule_interval_minutes' => $request->input('schedule_interval_minutes'),
            'api_token' => Str::random(48),
        ]);
        $profile->sheet_config = $this->sheetConfig($request, $profile);
        $profile->api_config = $this->apiConfig($request, $profile);
        $profile->save();

        return redirect()->route('profiles.show', $profile)->with('status', 'Profile created. Run it once to establish the baseline.');
    }

    public function show(SyncProfile $profile, AdapterFactory $adapters)
    {
        $this->authorize('view', $profile);

        $sheetPreview = null;
        $sheetError = null;
        $apiRecords = null;
        $apiError = null;

        try {
            $sheet = $adapters->sheetFor($profile);
            $sheetPreview = ['header' => $sheet->header(), 'rows' => collect($sheet->rows())->take(15)->all()];
        } catch (Throwable $e) {
            $sheetError = $e->getMessage();
        }

        try {
            $apiRecords = collect($adapters->apiFor($profile)->all())->take(15);
        } catch (Throwable $e) {
            $apiError = $e->getMessage();
        }

        $runs = $profile->runs()->with('triggeredBy')->latest('id')->paginate(10, ['*'], 'runs_page');
        $conflicts = $profile->conflicts()->with('resolver')->where('status', 'open')->latest('id')->get();
        $resolved = $profile->conflicts()->with('resolver')->where('status', 'resolved')->latest('resolved_at')->limit(10)->get();

        return view('profiles.show', compact('profile', 'sheetPreview', 'sheetError', 'apiRecords', 'apiError', 'runs', 'conflicts', 'resolved'));
    }

    public function edit(SyncProfile $profile)
    {
        $this->authorize('update', $profile);

        return view('profiles.edit', compact('profile'));
    }

    public function update(StoreSyncProfileRequest $request, SyncProfile $profile)
    {
        $this->authorize('update', $profile);

        $profile->fill([
            'name' => $request->string('name'),
            'key_column' => $request->string('key_column'),
            'column_mapping' => $request->columnMapping(),
            'required_fields' => $request->input('required_fields', []),
            'schedule_interval_minutes' => $request->input('schedule_interval_minutes'),
        ]);

        // Sheet/API driver and connection swap is allowed; a replaced CSV wipes
        // tracked state only for keys the new file no longer carries, via the
        // normal diff on the next run.
        $profile->sheet_driver = $request->string('sheet_driver');
        $profile->api_driver = $request->string('api_driver');
        $profile->sheet_config = $this->sheetConfig($request, $profile);
        $profile->api_config = $this->apiConfig($request, $profile);
        $profile->save();

        return redirect()->route('profiles.show', $profile)->with('status', 'Profile updated.');
    }

    public function destroy(SyncProfile $profile)
    {
        $this->authorize('delete', $profile);
        $path = $profile->sheet_config['path'] ?? null;
        $profile->delete();
        if ($path && str_starts_with($path, storage_path('app/sheets/'))) {
            @unlink($path);
        }

        return redirect()->route('profiles.index')->with('status', 'Profile deleted.');
    }

    public function runNow(SyncProfile $profile, SyncEngine $engine)
    {
        $this->authorize('operate', $profile);

        try {
            $run = $engine->run($profile, 'manual', Auth::user());
        } catch (Throwable $e) {
            return redirect()->route('profiles.show', $profile)->with('error', 'Sync failed: '.$e->getMessage());
        }

        return redirect()->route('runs.show', $run)->with('status', 'Sync run finished.');
    }

    public function uploadSheet(Request $request, SyncProfile $profile)
    {
        $this->authorize('operate', $profile);

        $request->validate(['sheet_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        if ($profile->sheet_driver !== 'csv') {
            return back()->with('error', 'Only CSV-backed profiles accept a sheet upload.');
        }

        $path = $this->storeCsv($request, $profile);
        $profile->update(['sheet_config' => ['path' => $path]]);

        return back()->with('status', 'Sheet replaced. The next run diffs it against the API.');
    }

    public function downloadSheet(SyncProfile $profile, AdapterFactory $adapters)
    {
        $this->authorize('view', $profile);

        if ($profile->sheet_driver !== 'csv') {
            abort(404);
        }

        $path = $profile->sheet_config['path'] ?? null;
        abort_unless($path && is_file($path), 404);

        return response()->download($path, Str::slug($profile->name).'.csv', ['Content-Type' => 'text/csv']);
    }

    private function sheetConfig(StoreSyncProfileRequest $request, SyncProfile $profile): array
    {
        if ($request->string('sheet_driver')->toString() === 'csv') {
            if ($request->hasFile('sheet_file')) {
                return ['path' => $this->storeCsv($request, $profile)];
            }

            return $profile->sheet_config ?? ['path' => null];
        }

        return [
            'spreadsheet_id' => $request->string('google_spreadsheet_id')->toString(),
            'sheet_name' => $request->string('google_sheet_name')->toString(),
            'access_token' => $request->string('google_access_token')->toString(),
        ];
    }

    private function storeCsv(Request $request, SyncProfile $profile): string
    {
        $dir = storage_path('app/sheets');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $path = $dir.'/profile-'.($profile->id ?? Str::random(8)).'-'.Str::random(8).'.csv';
        $request->file('sheet_file')->move($dir, basename($path));

        return $path;
    }

    private function apiConfig(StoreSyncProfileRequest $request, SyncProfile $profile): array
    {
        if ($request->string('api_driver')->toString() === 'fake') {
            return ['store' => 'database'];
        }

        return [
            'base_url' => rtrim($request->string('http_base_url')->toString(), '/'),
            'path' => $request->string('http_path')->toString(),
            'key_field' => $request->columnMapping()[$request->string('key_column')->toString()] ?? $request->string('key_column')->toString(),
            'token' => $request->string('http_token')->toString() ?: null,
        ];
    }
}
