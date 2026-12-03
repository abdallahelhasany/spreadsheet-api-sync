<?php

namespace App\Http\Controllers;

use App\Models\SyncProfile;
use Illuminate\Http\Request;

/**
 * UI over the fake API store, so API-side changes (the "other system") can be
 * made in the demo: create, edit and delete records, then run the sync.
 */
class FakeApiRecordController extends Controller
{
    public function store(Request $request, SyncProfile $profile)
    {
        $this->authorize('operate', $profile);
        abort_unless($profile->api_driver === 'fake', 404);

        $data = $this->validatedData($request, $profile);
        $profile->fakeApiRecords()->create([
            'record_key' => $data[$profile->keyField()],
            'data' => $data,
        ]);

        return back()->with('status', 'API record created.');
    }

    public function update(Request $request, SyncProfile $profile, string $key)
    {
        $this->authorize('operate', $profile);
        abort_unless($profile->api_driver === 'fake', 404);

        $record = $profile->fakeApiRecords()->where('record_key', $key)->firstOrFail();
        $data = $this->validatedData($request, $profile);

        if ($data[$profile->keyField()] !== $key) {
            return back()->with('error', 'The key field cannot be changed from here; delete and recreate instead.');
        }

        $record->update(['data' => $data]);

        return back()->with('status', "API record [{$key}] updated.");
    }

    public function destroy(SyncProfile $profile, string $key)
    {
        $this->authorize('operate', $profile);
        abort_unless($profile->api_driver === 'fake', 404);

        $profile->fakeApiRecords()->where('record_key', $key)->delete();

        return back()->with('status', "API record [{$key}] deleted.");
    }

    private function validatedData(Request $request, SyncProfile $profile): array
    {
        $rules = ['record' => ['required', 'array']];
        foreach (array_values($profile->column_mapping) as $field) {
            $rules["record.{$field}"] = ['nullable', 'string', 'max:2000'];
        }
        $request->validate($rules);

        $data = [];
        foreach (array_values($profile->column_mapping) as $field) {
            $data[$field] = trim((string) $request->input("record.{$field}", ''));
        }

        if ($data[$profile->keyField()] === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                "record.{$profile->keyField()}" => 'The key field is required.',
            ]);
        }

        return $data;
    }
}
