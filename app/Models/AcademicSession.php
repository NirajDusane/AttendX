<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AcademicSession extends Model
{
    protected $fillable = ['name', 'start_date', 'end_date', 'is_current'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /** Today's date in the college's own calendar (storage is UTC, the college runs on IST). */
    private static function collegeToday(): string
    {
        return now('Asia/Kolkata')->toDateString();
    }

    /**
     * Sessions that can take new class groups: the current session, or one that has not ended yet.
     * A session with no end date that is not current does not qualify.
     */
    public function scopeOpenForClassGroups(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('is_current', true)
                ->orWhere(fn (Builder $ended) => $ended->whereNotNull('end_date')->whereDate('end_date', '>=', self::collegeToday()));
        });
    }

    public function isOpenForClassGroups(): bool
    {
        return $this->is_current
            || ($this->end_date !== null && $this->end_date->toDateString() >= self::collegeToday());
    }
}
