<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'customer_email',
        'subject',
        'body',
        'status',
        'category',
        'urgency',
        'sentiment',
        'ai_suggested_reply',
        'ai_confidence',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'ai_confidence' => 'decimal:3',
            'processed_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
