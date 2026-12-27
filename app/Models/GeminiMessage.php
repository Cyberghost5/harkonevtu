<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeminiMessage extends Model
{
    protected $fillable = [
        'conversation_id',
        'role',
        'content',
        'tools_used',
        'interaction_id',
        'usage',
    ];

    protected $casts = [
        'tools_used' => 'array',
        'usage'      => 'array',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(GeminiConversation::class, 'conversation_id');
    }
}
