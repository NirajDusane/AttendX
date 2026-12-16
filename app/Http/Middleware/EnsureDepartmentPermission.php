<?php

namespace App\Http\Middleware;

use App\Support\DepartmentAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a teacher reach a screen only if a Vice HOD role in effect gives them one of the listed permissions
 * in at least one department. Usage: ->middleware('dept.access:manage_teachers') or several names (any one is enough).
 *
 * The Super Admin and the HOD pass untouched, so nothing changes for them: the controllers still do the
 * department limits and the "no department" messages they always did. Any other kind of user is refused.
 * This check only opens the door. Every action still checks the exact department through the Gates.
 */
class EnsureDepartmentPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user && in_array($user->role, ['super_admin', 'admin'], true)) {
            return $next($request);
        }

        if ($user && $user->role === 'teacher') {
            foreach ($permissions as $permission) {
                if (DepartmentAccess::departmentIds($user, $permission) !== []) {
                    return $next($request);
                }
            }
        }

        abort(403, 'You do not have permission to access this page.');
    }
}
