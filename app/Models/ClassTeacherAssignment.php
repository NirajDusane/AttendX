<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A teacher's time as class teacher of one class group. Open while ended_at is null.
 * Rows are history: they are closed, never deleted.
 */
class ClassTeacherAssignment extends Model
{
    protected $fillable = ['class_group_id', 'teacher_id', 'assigned_at', 'ended_at', 'assigned_by'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }
}
