<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A department is also the course: it has a name, a length in years and a structure
 * (semester-based or year-based).
 */
class Department extends Model
{
    public const STRUCTURES = ['semester', 'year'];

    protected $fillable = ['name', 'code', 'no_of_years', 'structure_type', 'is_active'];

    protected function casts(): array
    {
        return [
            'no_of_years' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Number of periods (semesters or years) in a course. */
    public static function periodCountFor(?string $structure, int $years): int
    {
        return $structure === 'year' ? $years : $years * 2;
    }

    public static function periodLabelFor(?string $structure): string
    {
        return $structure === 'year' ? 'Year' : 'Semester';
    }

    public function periodCount(): int
    {
        return self::periodCountFor($this->structure_type, (int) $this->no_of_years);
    }

    public function periodLabel(): string
    {
        return self::periodLabelFor($this->structure_type);
    }

    public function classGroups(): HasMany
    {
        return $this->hasMany(ClassGroup::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
