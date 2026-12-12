<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'content',
        'category',
        'color',
        'is_pinned',
        'version',
        'last_conflict',
    ];

    protected $attributes = [
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'last_conflict' => 'array',
        ];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(NoteAttachment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
