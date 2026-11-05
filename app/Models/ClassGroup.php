<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One class of one course in one academic session.
 * Every class group belongs to exactly one department (no shared classes).
 */
class ClassGroup extends Model
{
    protected $fillable = ['department_id', 'academic_session_id', 'period_number', 'division', 'is_active'];

    protected function casts(): array
    {
        return [
            'period_number' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ClassTeacherAssignment::class);
    }

    /** The one open (not ended) class teacher assignment, if any. */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(ClassTeacherAssignment::class)->whereNull('ended_at');
    }

    /** Turn user input into the stored form: trimmed, upper case, empty means no division. */
    public static function normalizeDivision(?string $division): ?string
    {
        $division = strtoupper(trim((string) $division));

        return $division === '' ? null : $division;
    }

    /** e.g. "Semester 3 - Division A" or "Year 2" (needs the department relation). */
    public function label(): string
    {
        $label = ($this->department?->periodLabel() ?? 'Period') . ' ' . $this->period_number;

        return $this->division !== null ? $label . ' - Division ' . $this->division : $label;
    }

    /** e.g. "BCA - Semester 3 - Division A (2026-2027)", used in activity log messages. */
    public function fullLabel(): string
    {
        return ($this->department?->name ?? 'Department') . ' - ' . $this->label()
            . ' (' . ($this->academicSession?->name ?? 'Session') . ')';
    }
}
