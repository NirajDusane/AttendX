<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A teacher's time as Vice HOD of one department, with the permissions that come with it.
 * In effect from starts_at until ended_at (open-ended while ended_at is null).
 * Rows are history: they are ended, never deleted.
 */
class DepartmentRoleAssignment extends Model
{
    public const ROLE_VICE_HOD = 'vice_hod';

    protected $fillable = ['user_id', 'department_id', 'role', 'starts_at', 'ended_at', 'granted_by', 'ended_by'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(DepartmentRolePermission::class, 'assignment_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /** Roles that are in effect at $moment: started, and not yet ended. */
    public function scopeEffectiveAt(Builder $query, CarbonInterface $moment): Builder
    {
        return $query->where('starts_at', '<=', $moment)
            ->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $moment));
    }

    /**
     * Roles that have not finished: in effect now, or still to start. A role that was cancelled before it
     * started (it ends on its own start date) never gives anything, so it is not counted.
     */
    public function scopeOpenOrUpcoming(Builder $query, CarbonInterface $moment): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('ended_at')
            ->orWhere(fn (Builder $ended) => $ended->where('ended_at', '>', $moment)->whereColumn('ended_at', '>', 'starts_at')));
    }

    public function isEffectiveAt(CarbonInterface $moment): bool
    {
        return $this->starts_at <= $moment && ($this->ended_at === null || $this->ended_at > $moment);
    }

    /** @return array<int, string> permission names, sorted */
    public function permissionNames(): array
    {
        return $this->permissions()->orderBy('permission')->pluck('permission')->all();
    }
}
