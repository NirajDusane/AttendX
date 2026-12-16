<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One permission (a name from DepartmentAccess::PERMISSIONS) given by one role assignment. */
class DepartmentRolePermission extends Model
{
    protected $fillable = ['assignment_id', 'permission'];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DepartmentRoleAssignment::class, 'assignment_id');
    }
}
