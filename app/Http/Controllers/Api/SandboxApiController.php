<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SyncProfile;
use Illuminate\Http\Request;

/**
 * A small real REST API backed by each profile's fake store, so the HTTP
 * adapter path can be exercised end-to-end offline: point a profile's HTTP
 * adapter at /api/sandbox/{api_token}/records.
 */
class SandboxApiController extends Controller
{
    public function index(string $token)
    {
        $profile = $this->profileFor($token);

        return response()->json([
            'data' => $profile->fakeApiRecords()
                ->orderBy('record_key')
                ->get()
                ->map(fn ($r) => $r->data)
                ->values(),
        ]);
    }

    public function store(Request $request, string $token)
    {
        $profile = $this->profileFor($token);
        $data = $this->validatedData($request, $profile);

        $record = $profile->fakeApiRecords()->updateOrCreate(
            ['record_key' => $data[$profile->keyField()]],
            ['data' => $data],
        );

        return response()->json(['data' => $record->data], 201);
    }

    public function show(string $token, string $key)
    {
        $profile = $this->profileFor($token);
        $record = $profile->fakeApiRecords()->where('record_key', $key)->firstOrFail();

        return response()->json(['data' => $record->data]);
    }

    public function update(Request $request, string $token, string $key)
    {
        $profile = $this->profileFor($token);
        $record = $profile->fakeApiRecords()->where('record_key', $key)->firstOrFail();
        $data = $this->validatedData($request, $profile);

        if ($data[$profile->keyField()] !== $key) {
            return response()->json(['message' => 'The key field cannot be changed.'], 422);
        }

        $record->update(['data' => $data]);

        return response()->json(['data' => $record->data]);
    }

    public function destroy(string $token, string $key)
    {
        $profile = $this->profileFor($token);
        $profile->fakeApiRecords()->where('record_key', $key)->delete();

        return response()->json(null, 204);
    }

    private function profileFor(string $token): SyncProfile
    {
        return SyncProfile::where('api_token', $token)->firstOrFail();
    }

    private function validatedData(Request $request, SyncProfile $profile): array
    {
        $fields = array_values($profile->column_mapping);
        $data = [];
        foreach ($fields as $field) {
            $value = $request->input($field);
            $data[$field] = is_scalar($value) || $value === null ? trim((string) $value) : '';
        }

        if ($data[$profile->keyField()] === '') {
            abort(response()->json(['message' => "The key field [{$profile->keyField()}] is required."], 422));
        }

        return $data;
    }
}
