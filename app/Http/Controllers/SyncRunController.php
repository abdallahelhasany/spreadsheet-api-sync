<?php

namespace App\Http\Controllers;

use App\Models\SyncRun;

class SyncRunController extends Controller
{
    public function show(SyncRun $run)
    {
        $this->authorize('view', $run->profile);

        $run->load(['items' => fn ($q) => $q->orderBy('row_number')->orderBy('id'), 'profile', 'triggeredBy']);

        return view('runs.show', compact('run'));
    }
}
