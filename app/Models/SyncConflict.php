<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncConflict extends Model
{
    use HasFactory;

    protected $fillable = [
        'sync_profile_id',
        'sync_record_id',
        'sync_run_id',
        'record_key',
        'row_number',
        'type',
        'sheet_data',
        'api_data',
        'base_data',
        'status',
        'resolution',
        'resolved_data',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'sheet_data' => 'array',
            'api_data' => 'array',
            'base_data' => 'array',
            'resolved_data' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(SyncProfile::class, 'sync_profile_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(SyncRecord::class, 'sync_record_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class, 'sync_run_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Human-readable description of what clashed. */
    public function describeType(): string
    {
        return match ($this->type) {
            'edit_edit' => 'Edited on both sides',
            'edit_delete' => 'Edited in the sheet, deleted from the API',
            'delete_edit' => 'Deleted from the sheet, edited on the API',
            'duplicate_new' => 'Same key added on both sides with different data',
            default => $this->type,
        };
    }
}
