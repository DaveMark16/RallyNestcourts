<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'actor_label',
        'action',
        'record_type',
        'record_id',
        'details',
        'ip',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Write one line in the audit trail. Every create, update and sale calls this.
     */
    public static function record(string $action, ?Model $record = null, array $details = []): self
    {
        return static::create([
            'user_id' => auth()->id(),
            'actor_label' => auth()->user()?->name,
            'action' => $action,
            'record_type' => $record ? class_basename($record) : null,
            'record_id' => $record?->getKey(),
            'details' => $details ?: null,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
