<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Partie d'un cours : regroupe des chapitres (« I. Le concept et les bases » → I.1, I.2, I.3).
 */
class CourseSection extends Model
{
    protected $fillable = [
        'course_id',
        'title',
        'introduction',
        'conclusion',
        'position',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class, 'section_id')->orderBy('position');
    }
}
