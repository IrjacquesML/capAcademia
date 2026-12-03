<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificateAppreciation extends Model
{
    protected $fillable = [
        'user_id',
        'course_id',
        'average',
        'mention',
        'appreciation',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'average' => 'decimal:2',
            'issued_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
