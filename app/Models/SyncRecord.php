<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'sync_profile_id',
        'record_key',
        'sheet_hash',
        'api_hash',
        'snapshot',
        'sheet_row',
        'sheet_present',
        'api_present',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'sheet_present' => 'boolean',
            'api_present' => 'boolean',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(SyncProfile::class, 'sync_profile_id');
    }
}
