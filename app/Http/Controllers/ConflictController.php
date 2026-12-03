<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResolveConflictRequest;
use App\Models\SyncConflict;
use App\Services\Sync\ResolveConflict;
use Illuminate\Validation\ValidationException;

class ConflictController extends Controller
{
    public function show(SyncConflict $conflict)
    {
        $this->authorize('view', $conflict->profile);

        return view('conflicts.show', compact('conflict'));
    }

    public function resolve(ResolveConflictRequest $request, SyncConflict $conflict, ResolveConflict $action)
    {
        try {
            $action->handle(
                $conflict,
                $request->string('resolution')->toString(),
                $request->input('merged'),
                $request->user(),
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not apply the resolution: '.$e->getMessage());
        }

        return redirect()->route('profiles.show', $conflict->profile)->with('status', "Conflict on [{$conflict->record_key}] resolved.");
    }
}
