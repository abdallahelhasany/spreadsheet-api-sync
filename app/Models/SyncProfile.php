<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'sheet_driver',
        'sheet_config',
        'api_driver',
        'api_config',
        'key_column',
        'column_mapping',
        'required_fields',
        'schedule_interval_minutes',
        'last_run_at',
        'api_token',
    ];

    protected function casts(): array
    {
        return [
            'sheet_config' => 'array',
            'api_config' => 'array',
            'column_mapping' => 'array',
            'required_fields' => 'array',
            'last_run_at' => 'datetime',
            'schedule_interval_minutes' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(SyncRecord::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    public function conflicts(): HasMany
    {
        return $this->hasMany(SyncConflict::class);
    }

    public function fakeApiRecords(): HasMany
    {
        return $this->hasMany(FakeApiRecord::class);
    }

    public function openConflicts(): HasMany
    {
        return $this->hasMany(SyncConflict::class)->where('status', 'open');
    }

    /** The api field that carries the record key. */
    public function keyField(): string
    {
        return $this->column_mapping[$this->key_column] ?? $this->key_column;
    }

    /** Profiles a user may see: their own, or everything for an admin. */
    public function scopeVisibleTo($query, User $user)
    {
        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        }
    }

    public function isDueForScheduledRun(): bool
    {
        if (! $this->schedule_interval_minutes) {
            return false;
        }

        if (! $this->last_run_at) {
            return true;
        }

        return $this->last_run_at->lte(now()->subMinutes($this->schedule_interval_minutes));
    }
}
