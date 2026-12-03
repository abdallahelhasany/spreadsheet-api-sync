<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncRun extends Model
{
    use HasFactory;

    public const ACTIONS = [
        'created_sheet', 'created_api',
        'updated_sheet', 'updated_api',
        'deleted_sheet', 'deleted_api',
        'conflict', 'skipped',
    ];

    protected $fillable = [
        'sync_profile_id',
        'user_id',
        'trigger',
        'status',
        'counts',
        'error',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(SyncProfile::class, 'sync_profile_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SyncRunItem::class);
    }

    public function countFor(string $action): int
    {
        return (int) ($this->counts[$action] ?? 0);
    }

    public function totalChanges(): int
    {
        return collect($this->counts ?? [])->except(['skipped', 'unchanged'])->sum();
    }
}
