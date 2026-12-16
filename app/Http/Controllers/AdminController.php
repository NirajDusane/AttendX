<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Rap2hpoutre\FastExcel\FastExcel;
use App\Models\Department;
use App\Models\DepartmentRoleAssignment;
use App\Support\DepartmentAccess;
use App\Support\PasswordSetupLinks;
use App\Support\UserSessions;


class AdminController extends Controller
{
    // Email template slugs the system looks up when sending credentials
    private const ADMIN_TEMPLATE = 'admin-credentials';
    private const TEACHER_TEMPLATE = 'teacher-credentials';

    public function dashboard()
    {
        $user = Auth::user();

        // 1. Fetch Department Name
        $deptName = DB::table('departments')->where('id', $user->department_id)->value('name');

        // 2. 🔥 DYNAMIC: Fetch Current Academic Session from DB
        $currentSession = DB::table('academic_sessions')->where('is_current', true)->first();

        // 3. Stats for this Admin's department
        $teacherCount = DB::table('users')
            ->where('role', 'teacher')
            ->where('department_id', $user->department_id)
            ->count();

        $studentCount = DB::table('users')
            ->where('role', 'student')
            ->where('department_id', $user->department_id)
            ->count();

        return view('admin.dashboard', compact('user', 'deptName', 'teacherCount', 'studentCount', 'currentSession'));
    }

    public function activityLogs()
    {
        $user = Auth::user();

        // 🏗️ Base Query
        $query = DB::table('activity_logs')
            ->leftJoin('users', 'activity_logs.user_id', '=', 'users.id')
            ->select('activity_logs.*', 'users.first_name', 'users.last_name', 'users.email', 'users.role');

        // 🛡️ SECURITY FILTER:
        // If the logged-in person is NOT a super_admin, hide super_admin's logs.
        if ($user->role !== 'super_admin') {
            $query->where('users.role', '!=', 'super_admin');

            // Optional: If you want Admin to see ONLY his department logs, add this:
            $query->where('users.department_id', '=', $user->department_id);
        }

        $logs = $query->latest()->paginate(20);

        return view('admin.activity-logs', compact('logs'));
    }

    // ==========================================
    // EMAIL HELPERS
    // ==========================================

    private function findTemplate(string $slug)
    {
        return DB::table('email_templates')->where('slug', $slug)->first();
    }

    private function missingTemplateMessage(string $slug): string
    {
        return "Email template '$slug' was not found. Create it under Email Templates first.";
    }

    private function links(): PasswordSetupLinks
    {
        return app(PasswordSetupLinks::class);
    }

    /**
     * Fill the template placeholders and send the "set your password" email. Returns false (and logs) if the
     * mail could not be sent. No password is ever put in an email. The link goes where the template puts
     * {{set_password_link}}; a template that has no such placeholder gets a standard block added at the end.
     * The old {{password}} placeholder is replaced by nothing, so older saved templates keep working.
     */
    private function sendEmailFromTemplate($template, $userEmail, $firstName, $lastName, string $link): bool
    {
        $college = DB::table('college_settings')->first();
        $college_name = $college->college_name ?? 'Our College';

        $values = [
            '{{first_name}}'        => $firstName,
            '{{last_name}}'         => $lastName,
            '{{email}}'             => $userEmail,
            '{{password}}'          => '',
            '{{college_name}}'      => $college_name,
            '{{link_valid_hours}}'  => PasswordSetupLinks::VALID_HOURS,
        ];

        $subject = str_replace('{{set_password_link}}', '', $template->subject);
        $content = $template->content;

        foreach ($values as $key => $value) {
            $subject = str_replace($key, (string) $value, $subject);
            $content = str_replace($key, e((string) $value), $content); // escaped: the body is HTML
        }

        $safeLink = e($link);
        if (str_contains($content, '{{set_password_link}}')) {
            $content = str_replace('{{set_password_link}}', $safeLink, $content);
        } else {
            $content .= '<p>To set your password, open this link: <a href="' . $safeLink . '">' . $safeLink . '</a></p>'
                . '<p>The link is valid for ' . PasswordSetupLinks::VALID_HOURS . ' hours and can be used once.</p>';
        }

        try {
            Mail::html($content, function ($message) use ($userEmail, $subject) {
                $message->to($userEmail)->subject($subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::error("Mail failed for $userEmail: " . $e->getMessage());
            return false;
        }
    }
    // Read the first sheet of an uploaded CSV / Excel file as a list of rows (header row included)
    private function readUploadedRows(UploadedFile $file): array
    {
        // FastExcel picks its reader from the file extension, but PHP's upload temp file has none
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
            $extension = 'csv'; // .txt uploads are treated as CSV
        }

        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . Str::uuid() . '.' . $extension;
        copy($file->getRealPath(), $tmp);

        try {
            return (new FastExcel)->withoutHeaders()->import($tmp)->values()->all();
        } finally {
            @unlink($tmp);
        }
    }

    // One spreadsheet cell as trimmed text ('' when empty)
    private function cell(array $row, int $index): string
    {
        $value = $row[$index] ?? '';

        if ($value instanceof \DateTimeInterface) {
            return '';
        }
        if (is_float($value) && floor($value) == $value) {
            return sprintf('%.0f', $value); // numeric cells such as phone numbers
        }

        return trim((string) $value);
    }

    private function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return false;
            }
        }
        return true;
    }

    // Build the flash message shown after a bulk upload
    private function uploadResult(string $label, int $created, int $emailed, array $errors)
    {
        $message = "Processed! $created $label added";
        if ($emailed < $created) {
            $message .= " (" . ($created - $emailed) . " email(s) could not be sent - use Reset Password to resend)";
        }
        $message .= '.';

        if (count($errors) === 0) {
            return back()->with('success', $message);
        }

        $shown = implode('; ', array_slice($errors, 0, 3));
        $more = count($errors) > 3 ? ' ... and ' . (count($errors) - 3) . ' more' : '';

        return back()->with('error', "$message Skipped: $shown$more");
    }

    /**
     * Reset a user's access: the current password stops working at once, sessions end, and a fresh
     * set-password link is emailed. Nothing changes if the email cannot be sent.
     */
    private function resetCredentials($user, string $templateSlug, string $label)
    {
        $template = $this->findTemplate($templateSlug);
        if (!$template) {
            return back()->with('error', $this->missingTemplateMessage($templateSlug));
        }

        $endedSessions = 0;

        try {
            DB::transaction(function () use ($user, $template, &$endedSessions) {
                // The old password must stop working everywhere at once. This is undone if the email fails.
                DB::table('users')->where('id', $user->id)->update([
                    'password' => $this->links()->unusablePasswordHash(),
                    'updated_at' => now()
                ]);

                $endedSessions = UserSessions::endFor($user->id);

                $link = $this->links()->issue($user->id, Auth::id());

                if (!$this->sendEmailFromTemplate($template, $user->email, $user->first_name, $user->last_name, $link)) {
                    throw new \RuntimeException('mail failed');
                }
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', 'The email could not be sent, so nothing was changed. Check the mail settings and try again.');
        }

        $this->logActivity("Reset password for $label: " . $user->email);
        $this->logEndedSessions($endedSessions, $user->email, "after password reset");
        return back()->with('success', 'A new set-password link has been sent to ' . $user->email . '. The old password no longer works.');
    }

    // ==========================================
    // MANAGE ADMINS (Super Admin)
    // ==========================================

    // Display the Admin Management Page
    public function manageAdmins()
    {
        // Only active departments can receive a new HOD
        $departments = DB::table('departments')->where('is_active', true)->orderBy('name')->get();

        // Using Join to get Department Name instead of just ID
        $admins = DB::table('users')
            ->leftJoin('departments', 'users.department_id', '=', 'departments.id')
            ->where('users.role', 'admin')
            ->select('users.*', 'departments.name as department_name')
            ->get();

        return view('admin.manage-admins', compact('departments', 'admins'));
    }

    // Manual Admin Registration
    public function storeAdmin(Request $request)
    {
        // 1. Validate the incoming request
        $request->validate([
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'mobile' => 'nullable|string|max:20|unique:users,mobile',
            'department_id' => ['required', Rule::exists('departments', 'id')->where('is_active', true)]
        ]);

        // 2. The credentials email needs its template, so check it before creating anyone
        $template = $this->findTemplate(self::ADMIN_TEMPLATE);
        if (!$template) {
            Log::warning("Email template '" . self::ADMIN_TEMPLATE . "' not found in database.");
            return back()->withInput()->with('error', $this->missingTemplateMessage(self::ADMIN_TEMPLATE));
        }

        // 3. Save the Admin with a password nobody knows, and make their set-password link
        $link = DB::transaction(function () use ($request) {
            $userId = DB::table('users')->insertGetId([
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'mobile' => $request->mobile,
                'password' => $this->links()->unusablePasswordHash(),
                'role' => 'admin',
                'department_id' => $request->department_id,
                'status' => 'active',
                'created_at' => now()
            ]);

            return $this->links()->issue($userId, Auth::id());
        });

        // 4. Log the activity in our activity_logs table
        $this->logActivity("Added new Admin: " . $request->email);

        // 5. Send the set-password link
        if (!$this->sendEmailFromTemplate($template, $request->email, $request->first_name, $request->last_name, $link)) {
            return back()->with('warning', 'Admin created, but the email could not be sent. Use Reset Password to send a new set-password link.');
        }

        return back()->with('success', 'Admin created successfully! A set-password link has been sent to their email.');
    }

    // Bulk CSV / Excel Upload for Admins
    public function uploadAdmins(Request $request)
    {
        $request->validate(['csv_file' => 'required|mimes:csv,txt,xlsx,xls']);

        $template = $this->findTemplate(self::ADMIN_TEMPLATE);
        if (!$template) {
            return back()->with('error', $this->missingTemplateMessage(self::ADMIN_TEMPLATE));
        }

        $rows = $this->readUploadedRows($request->file('csv_file'));

        $created = 0;
        $emailed = 0;
        $errors = [];

        // CSV Columns: 0:FN, 1:MN, 2:LN, 3:Mobile, 4:Email, 5:Department
        foreach ($rows as $index => $data) {
            if ($index === 0 || $this->isBlankRow($data)) {
                continue; // Header row / empty line
            }

            $rowNo = $index + 1;

            if (count($data) < 6) {
                $errors[] = "Row $rowNo (missing columns)";
                continue;
            }

            $first = $this->cell($data, 0);
            $middle = $this->cell($data, 1);
            $last = $this->cell($data, 2);
            $mobile = $this->cell($data, 3);
            $email = $this->cell($data, 4);
            $deptName = $this->standardizeDepartmentName($this->cell($data, 5));

            if ($first === '' || $last === '' || $deptName === '') {
                $errors[] = "Row $rowNo (name or department missing)";
                continue;
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Row $rowNo ($email is not a valid email)";
                continue;
            }
            if (DB::table('users')->where('email', $email)->exists()) {
                $errors[] = "$email (email already exists)";
                continue;
            }
            if ($mobile !== '' && DB::table('users')->where('mobile', $mobile)->exists()) {
                $errors[] = "$email (mobile $mobile already exists)";
                continue;
            }

            // An existing department that has been deactivated cannot receive new HODs
            $existingDept = DB::table('departments')->where('name', $deptName)->first();
            if ($existingDept && !$existingDept->is_active) {
                $errors[] = "$email (department is inactive)";
                continue;
            }

            $link = DB::transaction(function () use ($deptName, $first, $middle, $last, $mobile, $email) {
                // Auto-create the department if it is new (existing departments are left untouched)
                $dept = DB::table('departments')->where('name', $deptName)->first();
                $deptId = $dept ? $dept->id : DB::table('departments')->insertGetId([
                    'name' => $deptName,
                    'no_of_years' => 3,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

                $userId = DB::table('users')->insertGetId([
                    'first_name' => $first,
                    'middle_name' => $middle !== '' ? $middle : null,
                    'last_name' => $last,
                    'mobile' => $mobile !== '' ? $mobile : null,
                    'email' => $email,
                    'password' => $this->links()->unusablePasswordHash(),
                    'role' => 'admin',
                    'department_id' => $deptId,
                    'status' => 'active',
                    'created_at' => now()
                ]);

                return $this->links()->issue($userId, Auth::id());
            });
            $created++;

            if ($this->sendEmailFromTemplate($template, $email, $first, $last, $link)) {
                $emailed++;
            }
        }

        $this->logActivity("Bulk uploaded $created Admins via File");

        return $this->uploadResult('Admins', $created, $emailed, $errors);
    }

    // Reset an Admin's password and email it
    public function resetPassword($id)
    {
        $user = DB::table('users')->where('id', $id)->where('role', 'admin')->first();
        abort_if(!$user, 404);

        return $this->resetCredentials($user, self::ADMIN_TEMPLATE, 'Admin');
    }

    // Delete Admin
    public function deleteAdmin($id)
    {
        $user = DB::table('users')->where('id', $id)->where('role', 'admin')->first();
        abort_if(!$user, 404);

        if (!$this->deleteUserRow($user->id)) {
            return back()->with('error', 'This account is linked to records that must be kept (for example lectures, attendance or blacklist history), so it cannot be deleted.');
        }

        $this->logEndedSessions(UserSessions::endFor($user->id), $user->email, "after the account was deleted");
        $this->logActivity("Deleted Admin account: " . $user->email);
        return back()->with('success', 'Admin deleted successfully.');
    }

    /** Log how many sign-in sessions were ended for an account (count only, nothing secret). Silent when none. */
    private function logEndedSessions(int $count, string $email, string $reason): void
    {
        if ($count > 0) {
            $this->logActivity("Ended $count sign-in session(s) for $email $reason");
        }
    }

    /**
     * Delete one user row. History tables point at users with ON DELETE RESTRICT, so the database
     * refuses when such records exist. Returns false in that case instead of crashing the page.
     */
    private function deleteUserRow(int $userId): bool
    {
        try {
            DB::table('users')->where('id', $userId)->delete();
        } catch (QueryException $e) {
            // 1451 = "Cannot delete or update a parent row: a foreign key constraint fails"
            if (($e->errorInfo[1] ?? null) === 1451) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    // ==========================================
    // EMAIL TEMPLATES (Super Admin)
    // ==========================================

    // List Templates
    public function listTemplates()
    {
        $templates = DB::table('email_templates')->get();
        return view('admin.templates.index', compact('templates'));
    }

    // Validation shared by create and edit
    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'subject' => 'required|string|max:255',
            'content' => ['required', 'string', function ($attribute, $value, $fail) {
                // Quill saves "<p><br></p>" for an empty editor
                if (trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '') {
                    $fail('The template content cannot be empty.');
                }
            }],
        ]);
    }

    // Store Template
    public function storeTemplate(Request $request)
    {
        $data = $this->validateTemplate($request);

        $slug = Str::slug($data['name']);
        if ($slug === '' || DB::table('email_templates')->where('slug', $slug)->exists()) {
            return back()->withInput()->withErrors(['name' => 'A template with this name already exists (or the name has no letters/numbers).']);
        }

        DB::table('email_templates')->insert([
            'name' => $data['name'],
            'slug' => $slug,
            'subject' => $data['subject'],
            'content' => $data['content'],
            'created_at' => now()
        ]);
        return redirect()->route('templates.index')->with('success', 'Template Created!');
    }

    // Show the edit form with existing template data
    public function editTemplate($id)
    {
        $template = DB::table('email_templates')->where('id', $id)->first();
        abort_if(!$template, 404);

        return view('admin.templates.edit', compact('template'));
    }

    // Update the template in the database (the slug never changes, so lookups keep working)
    public function updateTemplate(Request $request, $id)
    {
        abort_if(!DB::table('email_templates')->where('id', $id)->exists(), 404);

        $data = $this->validateTemplate($request);

        DB::table('email_templates')->where('id', $id)->update([
            'name' => $data['name'],
            'subject' => $data['subject'],
            'content' => $data['content'],
            'updated_at' => now()
        ]);

        return redirect()->route('templates.index')->with('success', 'Template Updated Successfully!');
    }

    // Delete a template (the ones used for sending credentials are protected)
    public function deleteTemplate($id)
    {
        $template = DB::table('email_templates')->where('id', $id)->first();
        abort_if(!$template, 404);

        if (in_array($template->slug, [self::ADMIN_TEMPLATE, self::TEACHER_TEMPLATE], true)) {
            return back()->with('error', "The '{$template->slug}' template is used to send login details and cannot be deleted. Edit it instead.");
        }

        DB::table('email_templates')->where('id', $id)->delete();

        $this->logActivity("Deleted email template: " . $template->slug);
        return back()->with('success', 'Template deleted.');
    }

    private function standardizeDepartmentName($course)
    {
        $course = strtoupper(trim($course));

        // Cleanup regex (Remove patterns like 2019 Pattern etc)
        $course = preg_replace("/\(\s*REV\.?\s*\d{4}\s*\)/i", "", $course);
        $course = preg_replace("/\(\s*\d{4}\s*PATTERN.*?\)/i", "", $course);
        $course = preg_replace("/\(.*?20\d{2}.*?\)/", "", $course);
        $course = preg_replace("/\s+/", " ", $course);
        $course = trim($course);

        // Logic to extract specialization (text after degree name)
        $spec = "";
        if (str_contains($course, "COMPUTER")) {
            $spec = "COMPUTER SCIENCE";
        }

        // Mapping Logic
        if (preg_match("/\bB\.?\s*SC\b/i", $course)) {
            return "BACHELOR OF SCIENCE" . ($spec ? " ($spec)" : "");
        }
        if (preg_match("/\bB\.?\s*COM\b/i", $course)) {
            return "BACHELOR OF COMMERCE";
        }
        if (preg_match("/\bB\.?\s*A\b/i", $course)) {
            return "BACHELOR OF ARTS";
        }
        if (preg_match("/\bB\.?\s*B\.?\s*A\b/i", $course)) {
            if (str_contains($course, "COMPUTER") || str_contains($course, "CA")) {
                return "BACHELOR OF BUSINESS ADMINISTRATION (COMPUTER APPLICATION)";
            }
            return "BACHELOR OF BUSINESS ADMINISTRATION";
        }
        if (preg_match("/\bM\.?\s*SC\b/i", $course)) {
            return "MASTER OF SCIENCE" . ($spec ? " ($spec)" : "");
        }
        if (str_contains($course, "MBA")) return "MASTER OF BUSINESS ADMINISTRATION";
        if (str_contains($course, "MCA")) return "MASTER OF COMPUTER APPLICATION";

        return $course;
    }

    // ==========================================
    // MANAGE TEACHERS (HOD Level)
    // ==========================================

    private const NO_DEPARTMENT_MESSAGE = 'Your account is not assigned to a department yet. Ask the Super Admin to assign one.';

    // Highest semester / year number a class can have in this department (follows its course structure)
    private function maxPeriodFor($departmentId): int
    {
        $department = Department::find($departmentId);

        return $department ? ($department->periodCount() ?: 12) : 12;
    }

    /** The departments the logged-in user may manage teachers in (a HOD: their own; a Vice HOD: those on their role). */
    private function teacherDepartmentIds(): array
    {
        return DepartmentAccess::departmentIds(Auth::user(), 'manage_teachers') ?? [];
    }

    /**
     * The department a teacher screen works on, or null when there is none.
     * One department (every HOD, and a Vice HOD with one): that department; the request cannot change it.
     * Several departments (a Vice HOD): the one asked for in department_id, which must be one of theirs (else 403).
     * When none is asked for, a page opens on the first one; a form post gets null so the person must choose.
     */
    private function resolveTeacherDepartment(Request $request, bool $defaultToFirst): ?int
    {
        $ids = $this->teacherDepartmentIds();

        if (count($ids) <= 1) {
            return $ids[0] ?? null;
        }

        if (filled($request->input('department_id'))) {
            abort_unless(in_array((int) $request->input('department_id'), $ids, true), 403);

            return (int) $request->input('department_id');
        }

        return $defaultToFirst ? $ids[0] : null;
    }

    /** Why a department could not be chosen: no department at all, or a Vice HOD who has to pick one. */
    private function noTeacherDepartmentMessage(): string
    {
        return count($this->teacherDepartmentIds()) > 1
            ? 'Please choose a department first.'
            : self::NO_DEPARTMENT_MESSAGE;
    }

    // A teacher of a department the logged-in user may manage teachers in, or 404
    private function ownTeacherOrFail($id)
    {
        $ids = $this->teacherDepartmentIds();
        abort_if($ids === [], 404);

        $teacher = DB::table('users')
            ->where('id', $id)
            ->where('role', 'teacher')
            ->whereIn('department_id', $ids)
            ->first();
        abort_if(!$teacher, 404);

        return $teacher;
    }

    /**
     * A Vice HOD may not reset the password of, or delete, a teacher who holds Vice HOD rights (now or later).
     * That would let them take over a more powerful account. Only the HOD or the Super Admin can.
     * Every other kind of user is not limited by this.
     */
    private function isProtectedFromViceHod($teacherId): bool
    {
        if (Auth::user()->role !== 'teacher') {
            return false;
        }

        return DepartmentRoleAssignment::query()->openOrUpcoming(now())->where('user_id', $teacherId)->exists();
    }

    private const PROTECTED_MESSAGE = 'This teacher holds Vice HOD rights, so only the HOD or the Super Admin can reset the password or delete the account.';

    public function manageTeachers(Request $request)
    {
        $departmentId = $this->resolveTeacherDepartment($request, true);

        if ($departmentId === null) {
            return redirect()->route('admin.dashboard')->with('error', self::NO_DEPARTMENT_MESSAGE);
        }

        $currentSession = DB::table('academic_sessions')->where('is_current', true)->first();

        // Fetch teachers only for this Admin's Department; class info comes from the current session only
        $teachers = DB::table('users')
            ->leftJoin('class_teachers', function ($join) use ($currentSession) {
                $join->on('users.id', '=', 'class_teachers.teacher_id')
                    ->where('class_teachers.academic_session_id', '=', $currentSession->id ?? 0);
            })
            ->where('users.role', 'teacher')
            ->where('users.department_id', $departmentId)
            ->select('users.*', 'class_teachers.semester_number', 'class_teachers.division')
            ->get();

        $ids = $this->teacherDepartmentIds();
        $departments = count($ids) > 1 ? Department::query()->whereIn('id', $ids)->orderBy('name')->get() : collect();
        $department = Department::find($departmentId);

        // Teachers a Vice HOD may not reset or delete (they hold Vice HOD rights themselves)
        $protectedIds = Auth::user()->role === 'teacher'
            ? DepartmentRoleAssignment::query()->openOrUpcoming(now())->whereIn('user_id', $teachers->pluck('id'))->pluck('user_id')->all()
            : [];

        return view('admin.manage-teachers', compact('teachers', 'currentSession', 'departments', 'department', 'protectedIds'));
    }

    // Manual Form Upload
    public function storeTeacher(Request $request)
    {
        $departmentId = $this->resolveTeacherDepartment($request, false);

        if ($departmentId === null) {
            return back()->with('error', $this->noTeacherDepartmentMessage());
        }

        // A semester can't be higher than the department's course length (2 semesters per year)
        $maxSemester = $this->maxPeriodFor($departmentId);

        $request->validate([
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'mobile' => 'nullable|string|max:20|unique:users,mobile',
            // Class teacher assignment is optional; fill both to make this teacher a class teacher
            'semester_number' => "nullable|integer|min:1|max:$maxSemester|required_with:division",
            'division' => 'nullable|string|max:10',
        ]);

        $template = $this->findTemplate(self::TEACHER_TEMPLATE);
        if (!$template) {
            Log::warning("Email template '" . self::TEACHER_TEMPLATE . "' not found in database.");
            return back()->withInput()->with('error', $this->missingTemplateMessage(self::TEACHER_TEMPLATE));
        }

        $assignClass = $request->filled('semester_number');
        $currentSession = DB::table('academic_sessions')->where('is_current', true)->first();

        if ($assignClass && !$currentSession) {
            return back()->withInput()->with('error', 'No current academic session is set, so a class cannot be assigned. Leave the semester empty or ask the Super Admin to set a session.');
        }

        $link = null;

        DB::transaction(function () use ($request, $departmentId, $assignClass, $currentSession, &$link) {
            // 1. Insert User (Teacher)
            $teacherId = DB::table('users')->insertGetId([
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'mobile' => $request->mobile,
                'password' => $this->links()->unusablePasswordHash(),
                'role' => 'teacher',
                'department_id' => $departmentId, // Auto-assigned to HOD's dept
                'status' => 'active',
                'created_at' => now()
            ]);

            // 2. Optionally assign as Class Teacher
            if ($assignClass) {
                DB::table('class_teachers')->insert([
                    'teacher_id' => $teacherId,
                    'department_id' => $departmentId,
                    'academic_session_id' => $currentSession->id,
                    'semester_number' => (int) $request->semester_number,
                    'division' => $request->filled('division') ? strtoupper($request->division) : null,
                    'created_at' => now()
                ]);
            }

            // 3. The teacher sets their own password through this link
            $link = $this->links()->issue($teacherId, Auth::id());
        });

        $this->logActivity(($assignClass ? "Added new Teacher & Class Teacher: " : "Added new Teacher: ") . $request->email);

        // 4. Send Email
        if (!$this->sendEmailFromTemplate($template, $request->email, $request->first_name, $request->last_name, $link)) {
            return back()->with('warning', 'Teacher added, but the email could not be sent. Use Reset Password to send a new set-password link.');
        }

        return back()->with('success', $assignClass ? 'Teacher added and assigned successfully!' : 'Teacher added successfully!');
    }

    // Bulk CSV / Excel Upload for Teachers
    public function uploadTeachers(Request $request)
    {
        $request->validate(['upload_file' => 'required|mimes:csv,txt,xlsx,xls']);

        $departmentId = $this->resolveTeacherDepartment($request, false);

        if ($departmentId === null) {
            return back()->with('error', $this->noTeacherDepartmentMessage());
        }

        $template = $this->findTemplate(self::TEACHER_TEMPLATE);
        if (!$template) {
            return back()->with('error', $this->missingTemplateMessage(self::TEACHER_TEMPLATE));
        }

        $currentSession = DB::table('academic_sessions')->where('is_current', true)->first();
        $maxSemester = $this->maxPeriodFor($departmentId);

        $rows = $this->readUploadedRows($request->file('upload_file'));

        $created = 0;
        $emailed = 0;
        $errors = []; // 🟢 Array to store errors instead of crashing

        // CSV Columns: 0:FN, 1:MN, 2:LN, 3:Sem, 4:Div, 5:Email, 6:Mobile
        foreach ($rows as $index => $data) {
            if ($index === 0 || $this->isBlankRow($data)) {
                continue; // Header row / empty line
            }

            $rowNo = $index + 1;

            // Mobile (column 6) may be empty, everything up to Email is needed
            if (count($data) < 6) {
                $errors[] = "Row $rowNo (missing columns)";
                continue;
            }

            $first = $this->cell($data, 0);
            $middle = $this->cell($data, 1);
            $last = $this->cell($data, 2);
            $semester = $this->cell($data, 3);
            $division = $this->cell($data, 4);
            $email = $this->cell($data, 5);
            $mobile = $this->cell($data, 6);

            if ($first === '' || $last === '') {
                $errors[] = "Row $rowNo (first or last name missing)";
                continue;
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Row $rowNo ($email is not a valid email)";
                continue;
            }
            if (DB::table('users')->where('email', $email)->exists()) {
                $errors[] = "$email (email already exists)";
                continue;
            }
            if ($mobile !== '' && DB::table('users')->where('mobile', $mobile)->exists()) {
                $errors[] = "$email (mobile $mobile already exists)";
                continue;
            }

            // Class teacher assignment is optional: it needs a valid semester
            $assignClass = $semester !== '' || $division !== '';
            if ($assignClass) {
                if (!ctype_digit($semester) || (int) $semester < 1 || (int) $semester > $maxSemester) {
                    $errors[] = "$email (semester must be a number from 1 to $maxSemester)";
                    continue;
                }
                if (!$currentSession) {
                    $errors[] = "$email (no current academic session set for class assignment)";
                    continue;
                }
            }

            $link = DB::transaction(function () use ($first, $middle, $last, $mobile, $email, $departmentId, $assignClass, $currentSession, $semester, $division) {
                // 1. Insert Teacher
                $teacherId = DB::table('users')->insertGetId([
                    'first_name' => $first,
                    'middle_name' => $middle !== '' ? $middle : null,
                    'last_name' => $last,
                    'mobile' => $mobile !== '' ? $mobile : null,
                    'email' => $email,
                    'password' => $this->links()->unusablePasswordHash(),
                    'role' => 'teacher',
                    'department_id' => $departmentId,
                    'status' => 'active',
                    'created_at' => now()
                ]);

                // 2. Optionally assign Class Teacher
                if ($assignClass) {
                    DB::table('class_teachers')->insert([
                        'teacher_id' => $teacherId,
                        'department_id' => $departmentId,
                        'academic_session_id' => $currentSession->id,
                        'semester_number' => (int) $semester,
                        'division' => $division !== '' ? strtoupper($division) : null,
                        'created_at' => now()
                    ]);
                }

                // 3. The teacher sets their own password through this link
                return $this->links()->issue($teacherId, Auth::id());
            });
            $created++;

            // 4. Send Email
            if ($this->sendEmailFromTemplate($template, $email, $first, $last, $link)) {
                $emailed++;
            }
        }

        $this->logActivity("Bulk uploaded $created Teachers via File");

        return $this->uploadResult('Teachers', $created, $emailed, $errors);
    }

    // Reset a teacher's password (own department only)
    public function resetTeacherPassword($id)
    {
        $teacher = $this->ownTeacherOrFail($id);

        if ($this->isProtectedFromViceHod($teacher->id)) {
            return back()->with('error', self::PROTECTED_MESSAGE);
        }

        return $this->resetCredentials($teacher, self::TEACHER_TEMPLATE, 'Teacher');
    }

    // Delete a teacher (own department only)
    public function deleteTeacher($id)
    {
        $teacher = $this->ownTeacherOrFail($id);

        if ($this->isProtectedFromViceHod($teacher->id)) {
            return back()->with('error', self::PROTECTED_MESSAGE);
        }

        // Class teacher history must never be destroyed, so a teacher who has been a class teacher is kept
        if (DB::table('class_teacher_assignments')->where('teacher_id', $teacher->id)->exists()) {
            return back()->with('error', 'This teacher has class teacher history, which must be kept, so the account cannot be deleted.');
        }

        if (!$this->deleteUserRow($teacher->id)) {
            return back()->with('error', 'This teacher is linked to records that must be kept (for example lectures or attendance), so the account cannot be deleted.');
        }

        $this->logEndedSessions(UserSessions::endFor($teacher->id), $teacher->email, "after the account was deleted");
        $this->logActivity("Deleted Teacher account: " . $teacher->email);
        return back()->with('success', 'Teacher deleted successfully.');
    }
}
