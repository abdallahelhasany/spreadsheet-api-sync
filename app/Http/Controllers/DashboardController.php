<?php

namespace App\Http\Controllers;

use App\Models\SyncConflict;
use App\Models\SyncProfile;
use App\Models\SyncRun;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = Auth::user();

        $profiles = SyncProfile::query()
            ->visibleTo($user)
            ->withCount(['records', 'openConflicts'])
            ->with(['runs' => fn ($q) => $q->latest('id')->limit(1)])
            ->latest('id')
            ->get();

        $profileIds = $profiles->pluck('id');

        $recentRuns = SyncRun::query()
            ->whereIn('sync_profile_id', $profileIds)
            ->with('profile')
            ->latest('id')
            ->limit(10)
            ->get();

        $openConflicts = SyncConflict::query()
            ->whereIn('sync_profile_id', $profileIds)
            ->where('status', 'open')
            ->count();

        return view('dashboard', [
            'profiles' => $profiles,
            'recentRuns' => $recentRuns,
            'openConflicts' => $openConflicts,
            'trackedRecords' => $profiles->sum('records_count'),
        ]);
    }
}
