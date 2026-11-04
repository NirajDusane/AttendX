<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * Milestone 1: departments / courses and academic sessions.
 */
class AcademicStructureTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private $su;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();   // creates the current session "2024-2025" without dates
        $this->su = $this->user('super_admin');
    }

    private function seedSession(string $name, string $start, string $end, bool $current = false): int
    {
        return DB::table('academic_sessions')->insertGetId([
            'name' => $name, 'start_date' => $start, 'end_date' => $end, 'is_current' => $current,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function currentNames(): array
    {
        return DB::table('academic_sessions')->where('is_current', true)->pluck('name')->all();
    }

    // ================= Departments / courses =================

    public function test_new_department_defaults_to_semester_and_active(): void
    {
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'BCA', 'no_of_years' => 3])->assertSessionHas('success');

        $row = DB::table('departments')->where('name', 'BCA')->first();
        $this->assertSame('semester', $row->structure_type);
        $this->assertSame(1, (int) $row->is_active);
        $this->assertNull($row->code);
    }

    public function test_department_with_code_and_year_structure(): void
    {
        $this->actingAs($this->su)->post(route('departments.store'), [
            'name' => 'Bachelor of Arts', 'code' => 'ba', 'no_of_years' => 3, 'structure_type' => 'year',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'BCA', 'no_of_years' => 3])->assertSessionHasNoErrors();

        $arts = DB::table('departments')->where('name', 'Bachelor of Arts')->first();
        $this->assertSame('BA', $arts->code);          // stored in capitals
        $this->assertSame('year', $arts->structure_type);

        $this->actingAs($this->su)->get(route('departments.index'))
            ->assertOk()
            ->assertSee('3 Years')        // year-based: 3 periods
            ->assertSee('6 Semesters');   // semester-based: 3 years x 2
    }

    public function test_period_count_follows_the_course_structure(): void
    {
        $this->assertSame(6, Department::periodCountFor('semester', 3));
        $this->assertSame(3, Department::periodCountFor('year', 3));
        $this->assertSame(4, Department::periodCountFor('semester', 2));
        $this->assertSame(6, Department::periodCountFor(null, 3));   // unknown structure behaves like semester

        $this->assertSame('Semester', Department::periodLabelFor('semester'));
        $this->assertSame('Year', Department::periodLabelFor('year'));

        $dept = new Department(['no_of_years' => 4, 'structure_type' => 'year']);
        $this->assertSame(4, $dept->periodCount());
        $this->assertSame('Year', $dept->periodLabel());
    }

    public function test_department_code_and_structure_validation(): void
    {
        $this->dept('BCA');
        DB::table('departments')->where('name', 'BCA')->update(['code' => 'BCA']);

        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'Other', 'code' => 'bca', 'no_of_years' => 3])->assertSessionHasErrors('code');
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'Other', 'code' => str_repeat('X', 21), 'no_of_years' => 3])->assertSessionHasErrors('code');
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'Other', 'no_of_years' => 3, 'structure_type' => 'trimester'])->assertSessionHasErrors('structure_type');
        $this->assertSame(1, DB::table('departments')->count());

        // two departments without a code are fine
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'One', 'no_of_years' => 2])->assertSessionHasNoErrors();
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'Two', 'no_of_years' => 2])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('departments')->count());

        // updating keeps its own code, but cannot take another department's code
        $two = DB::table('departments')->where('name', 'Two')->value('id');
        $this->actingAs($this->su)->put(route('departments.update', $two), ['name' => 'Two', 'no_of_years' => 2, 'code' => 'BCA'])->assertSessionHasErrors('code');
        $bca = DB::table('departments')->where('name', 'BCA')->value('id');
        $this->actingAs($this->su)->put(route('departments.update', $bca), ['name' => 'BCA', 'no_of_years' => 3, 'code' => 'bca'])->assertSessionHasNoErrors();
    }

    public function test_department_update_changes_structure_and_toggles_active_with_log_entries(): void
    {
        $id = $this->dept('BCA');

        // a form that does not send the flag leaves the department active
        $this->actingAs($this->su)->put(route('departments.update', $id), ['name' => 'BCA', 'no_of_years' => 3, 'structure_type' => 'year'])->assertSessionHas('success');
        $row = DB::table('departments')->where('id', $id)->first();
        $this->assertSame('year', $row->structure_type);
        $this->assertSame(1, (int) $row->is_active);

        $this->actingAs($this->su)->put(route('departments.update', $id), ['name' => 'BCA', 'no_of_years' => 3, 'is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('departments')->where('id', $id)->value('is_active'));
        $this->assertSame('year', DB::table('departments')->where('id', $id)->value('structure_type'));   // untouched when not sent
        $this->assertDatabaseHas('activity_logs', ['action' => 'Deactivated department: BCA']);

        $this->actingAs($this->su)->put(route('departments.update', $id), ['name' => 'BCA', 'no_of_years' => 3, 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('departments')->where('id', $id)->value('is_active'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'Activated department: BCA']);

        // saving without changing the flag writes no activation entry
        $before = DB::table('activity_logs')->where('action', 'like', '%ctivated department%')->count();
        $this->actingAs($this->su)->put(route('departments.update', $id), ['name' => 'BCA', 'no_of_years' => 3, 'is_active' => '1']);
        $this->assertSame($before, DB::table('activity_logs')->where('action', 'like', '%ctivated department%')->count());

        $this->actingAs($this->su)->put(route('departments.update', $id), ['name' => 'BCA', 'no_of_years' => 3, 'structure_type' => 'trimester'])->assertSessionHasErrors('structure_type');
    }

    public function test_department_list_shows_hod_and_teacher_counts(): void
    {
        $a = $this->dept('Alpha');
        $b = $this->dept('Beta');
        $this->user('admin', $a);
        $this->user('teacher', $a);
        $this->user('teacher', $a);
        $this->user('teacher', $b);

        $rows = $this->actingAs($this->su)->get(route('departments.index'))->assertOk()->viewData('departments')->keyBy('name');

        $this->assertSame(1, (int) $rows['Alpha']->admin_count);
        $this->assertSame(2, (int) $rows['Alpha']->teacher_count);
        $this->assertSame(0, (int) $rows['Beta']->admin_count);
        $this->assertSame(1, (int) $rows['Beta']->teacher_count);
    }

    public function test_inactive_department_is_hidden_from_the_hod_form_and_rejected(): void
    {
        $this->seedTemplates();
        $active = $this->dept('Active Dept');
        $dormant = $this->dept('Dormant Dept');
        DB::table('departments')->where('id', $dormant)->update(['is_active' => false]);

        $this->actingAs($this->su)->get(route('admin.manage'))->assertOk()->assertSee('Active Dept')->assertDontSee('Dormant Dept');

        $payload = ['first_name' => 'Hari', 'last_name' => 'Om', 'email' => 'hari@example.com', 'mobile' => '9555555551'];
        $this->actingAs($this->su)->post(route('admin.store'), $payload + ['department_id' => $dormant])->assertSessionHasErrors('department_id');
        $this->assertDatabaseMissing('users', ['email' => 'hari@example.com']);

        $this->actingAs($this->su)->post(route('admin.store'), $payload + ['department_id' => $active])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'hari@example.com', 'department_id' => $active]);
    }

    public function test_bulk_upload_skips_hods_for_an_inactive_department(): void
    {
        $this->seedTemplates();
        DB::table('departments')->insert(['name' => 'BACHELOR OF COMMERCE', 'no_of_years' => 3, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);

        $csv = "First Name,Middle Name,Last Name,Mobile,Email,Department\nRavi,,Kale,9111111111,ravi@example.com,B.Com";
        $this->actingAs($this->su)->post(route('admin.upload'), ['csv_file' => UploadedFile::fake()->createWithContent('a.csv', $csv)]);

        $this->assertDatabaseMissing('users', ['email' => 'ravi@example.com']);
        $this->assertStringContainsString('inactive', (string) session('error'));
        $this->assertCount(0, $this->sentEmails());
    }

    public function test_class_teacher_period_limit_follows_the_course_structure(): void
    {
        $this->seedTemplates();
        $semesterDept = $this->dept('Semester Course');   // 3 years, semester based: 6 periods
        $yearDept = DB::table('departments')->insertGetId(['name' => 'Year Course', 'no_of_years' => 3, 'structure_type' => 'year', 'created_at' => now(), 'updated_at' => now()]);
        $hodSem = $this->user('admin', $semesterDept);
        $hodYear = $this->user('admin', $yearDept);

        $teacher = fn (string $n, int $period) => ['first_name' => 'T', 'last_name' => $n, 'email' => "$n@example.com", 'mobile' => '9' . random_int(100000000, 999999999), 'semester_number' => $period, 'division' => 'A'];

        $this->actingAs($hodSem)->post(route('teacher.store'), $teacher('s7', 7))->assertSessionHasErrors('semester_number');
        $this->actingAs($hodSem)->post(route('teacher.store'), $teacher('s6', 6))->assertSessionHasNoErrors();

        $this->actingAs($hodYear)->post(route('teacher.store'), $teacher('y4', 4))->assertSessionHasErrors('semester_number');
        $this->actingAs($hodYear)->post(route('teacher.store'), $teacher('y3', 3))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['email' => 's7@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'y4@example.com']);
        $this->assertDatabaseHas('users', ['email' => 's6@example.com']);
        $this->assertDatabaseHas('users', ['email' => 'y3@example.com']);
    }

    // ================= Academic sessions =================

    public function test_sessions_page_lists_sessions_and_marks_the_current_one(): void
    {
        $this->seedSession('2025-2026', '2025-06-01', '2026-05-31');

        $this->actingAs($this->su)->get(route('academic-sessions.index'))
            ->assertOk()->assertSee('2024-2025')->assertSee('2025-2026')->assertSee('Current')->assertSee('Set current');
    }

    public function test_session_can_be_added_with_dates_and_logged(): void
    {
        $this->actingAs($this->su)->post(route('academic-sessions.store'), ['name' => '2025-2026', 'start_date' => '2025-06-01', 'end_date' => '2026-05-31'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $row = DB::table('academic_sessions')->where('name', '2025-2026')->first();
        $this->assertSame('2025-06-01', $row->start_date);
        $this->assertSame('2026-05-31', $row->end_date);
        $this->assertSame(0, (int) $row->is_current);
        $this->assertSame(['2024-2025'], $this->currentNames());   // adding does not change the current session
        $this->assertDatabaseHas('activity_logs', ['action' => 'Added academic session: 2025-2026']);
    }

    public function test_session_can_be_added_as_current(): void
    {
        $this->actingAs($this->su)->post(route('academic-sessions.store'), ['name' => '2025-2026', 'start_date' => '2025-06-01', 'end_date' => '2026-05-31', 'make_current' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['2025-2026'], $this->currentNames());
    }

    public function test_session_validation(): void
    {
        $post = fn (array $data) => $this->actingAs($this->su)->post(route('academic-sessions.store'), $data);

        $post(['name' => '', 'start_date' => '', 'end_date' => ''])->assertSessionHasErrors(['name', 'start_date', 'end_date']);
        $post(['name' => 'X', 'start_date' => 'not a date', 'end_date' => '2026-05-31'])->assertSessionHasErrors('start_date');
        $post(['name' => 'X', 'start_date' => '2026-05-31', 'end_date' => '2025-06-01'])->assertSessionHasErrors('end_date');   // ends before it starts
        $post(['name' => 'X', 'start_date' => '2026-05-31', 'end_date' => '2026-05-31'])->assertSessionHasErrors('end_date');   // must end after it starts
        $post(['name' => '2024-2025', 'start_date' => '2030-06-01', 'end_date' => '2031-05-31'])->assertSessionHasErrors('name');   // duplicate name
        $post(['name' => str_repeat('N', 51), 'start_date' => '2030-06-01', 'end_date' => '2031-05-31'])->assertSessionHasErrors('name');

        $this->assertSame(1, DB::table('academic_sessions')->count());
    }

    public function test_overlapping_sessions_are_rejected_but_adjacent_ones_are_fine(): void
    {
        $this->seedSession('2025-2026', '2025-06-01', '2026-05-31');
        $post = fn (string $name, string $start, string $end) => $this->actingAs($this->su)->post(route('academic-sessions.store'), ['name' => $name, 'start_date' => $start, 'end_date' => $end]);

        $post('Overlap A', '2026-05-01', '2027-04-30')->assertSessionHasErrors('start_date');   // starts inside
        $post('Overlap B', '2025-01-01', '2025-06-01')->assertSessionHasErrors('start_date');   // ends on the first day
        $post('Overlap C', '2025-07-01', '2025-08-01')->assertSessionHasErrors('start_date');   // fully inside
        $post('Overlap D', '2025-01-01', '2027-01-01')->assertSessionHasErrors('start_date');   // wraps around it
        $post('Overlap E', '2026-05-31', '2027-05-30')->assertSessionHasErrors('start_date');   // starts on the last day

        $post('Next', '2026-06-01', '2027-05-31')->assertSessionHasNoErrors();                  // starts the day after
        $post('Before', '2024-06-01', '2025-05-31')->assertSessionHasNoErrors();                // ends the day before

        $this->assertDatabaseMissing('academic_sessions', ['name' => 'Overlap A']);
        $this->assertDatabaseHas('academic_sessions', ['name' => 'Next']);
        $this->assertDatabaseHas('academic_sessions', ['name' => 'Before']);
    }

    public function test_session_update_checks_overlap_against_other_sessions_only(): void
    {
        $a = $this->seedSession('2024-2025 (dated)', '2024-06-01', '2025-05-31');
        $b = $this->seedSession('2025-2026', '2025-06-01', '2026-05-31');

        // keeping its own dates (and changing the name) is fine
        $this->actingAs($this->su)->put(route('academic-sessions.update', $b), ['name' => '2025-26', 'start_date' => '2025-06-01', 'end_date' => '2026-05-31'])->assertSessionHasNoErrors();
        $this->assertSame('2025-26', DB::table('academic_sessions')->where('id', $b)->value('name'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'Updated academic session: 2025-26']);

        // stretching it into the previous session is not
        $this->actingAs($this->su)->put(route('academic-sessions.update', $b), ['name' => '2025-26', 'start_date' => '2025-05-31', 'end_date' => '2026-05-31'])->assertSessionHasErrors('start_date');
        $this->assertSame('2025-06-01', DB::table('academic_sessions')->where('id', $b)->value('start_date'));

        // name clash and bad dates
        $this->actingAs($this->su)->put(route('academic-sessions.update', $b), ['name' => '2024-2025 (dated)', 'start_date' => '2025-06-01', 'end_date' => '2026-05-31'])->assertSessionHasErrors('name');
        $this->actingAs($this->su)->put(route('academic-sessions.update', $b), ['name' => '2025-26', 'start_date' => '2026-05-31', 'end_date' => '2025-06-01'])->assertSessionHasErrors('end_date');

        $this->actingAs($this->su)->put(route('academic-sessions.update', 999999), ['name' => 'Z', 'start_date' => '2040-01-01', 'end_date' => '2040-12-31'])->assertNotFound();
        $this->assertNotNull($a);
    }

    public function test_an_existing_session_without_dates_can_be_given_dates(): void
    {
        $legacy = DB::table('academic_sessions')->where('name', '2024-2025')->value('id');

        $this->actingAs($this->su)->put(route('academic-sessions.update', $legacy), ['name' => '2024-2025', 'start_date' => '2024-06-01', 'end_date' => '2025-05-31'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2024-06-01', DB::table('academic_sessions')->where('id', $legacy)->value('start_date'));
        $this->assertSame(['2024-2025'], $this->currentNames());   // editing never changes which session is current
    }

    public function test_set_current_switches_to_exactly_one_session(): void
    {
        $next = $this->seedSession('2025-2026', '2025-06-01', '2026-05-31');
        $third = $this->seedSession('2026-2027', '2026-06-01', '2027-05-31');
        $this->assertSame(['2024-2025'], $this->currentNames());

        $this->actingAs($this->su)->post(route('academic-sessions.current', $next))->assertSessionHas('success');
        $this->assertSame(['2025-2026'], $this->currentNames());
        $this->assertSame(3, DB::table('academic_sessions')->count());   // nothing was removed
        $this->assertDatabaseHas('activity_logs', ['action' => 'Set current academic session: 2025-2026']);

        // doing it again changes nothing
        $this->actingAs($this->su)->post(route('academic-sessions.current', $next))->assertSessionHas('success');
        $this->assertSame(['2025-2026'], $this->currentNames());

        $this->actingAs($this->su)->post(route('academic-sessions.current', $third));
        $this->assertSame(['2026-2027'], $this->currentNames());
        $this->assertSame('2026-2027', AcademicSession::current()->name);

        $this->actingAs($this->su)->post(route('academic-sessions.current', 999999))->assertNotFound();
        $this->assertSame(['2026-2027'], $this->currentNames());
    }

    public function test_set_current_repairs_a_database_that_somehow_has_two_current_sessions(): void
    {
        $this->seedSession('Duplicate current', '2025-06-01', '2026-05-31', true);
        $this->assertCount(2, $this->currentNames());

        $target = DB::table('academic_sessions')->where('name', '2024-2025')->value('id');
        $this->actingAs($this->su)->post(route('academic-sessions.current', $target));

        $this->assertSame(['2024-2025'], $this->currentNames());
    }

    public function test_hod_dashboard_follows_the_current_session(): void
    {
        $dept = $this->dept('BCA');
        $hod = $this->user('admin', $dept);
        $next = $this->seedSession('2025-2026', '2025-06-01', '2026-05-31');

        $this->actingAs($hod)->get(route('admin.dashboard'))->assertOk()->assertSee('2024-2025');

        $this->actingAs($this->su)->post(route('academic-sessions.current', $next));

        $this->actingAs($hod)->get(route('admin.dashboard'))->assertOk()->assertSee('2025-2026');
    }

    // ================= Access =================

    public function test_non_super_admins_cannot_use_these_screens(): void
    {
        $dept = $this->dept('BCA');
        $session = DB::table('academic_sessions')->value('id');

        foreach (['admin', 'teacher', 'student'] as $role) {
            $user = $this->user($role, $dept);
            $this->actingAs($user)->get(route('academic-sessions.index'))->assertForbidden();
            $this->actingAs($user)->post(route('academic-sessions.store'), ['name' => 'Hack', 'start_date' => '2040-01-01', 'end_date' => '2040-12-31'])->assertForbidden();
            $this->actingAs($user)->put(route('academic-sessions.update', $session), ['name' => 'Hack', 'start_date' => '2040-01-01', 'end_date' => '2040-12-31'])->assertForbidden();
            $this->actingAs($user)->post(route('academic-sessions.current', $session))->assertForbidden();
            $this->actingAs($user)->post(route('departments.store'), ['name' => 'Hack', 'no_of_years' => 3])->assertForbidden();
        }

        $this->assertDatabaseMissing('academic_sessions', ['name' => 'Hack']);
        $this->assertDatabaseMissing('departments', ['name' => 'Hack']);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('academic-sessions.index'))->assertRedirect(route('login'));
        $this->post(route('academic-sessions.store'), [])->assertRedirect(route('login'));
    }

    public function test_sidebar_shows_the_sessions_link_to_super_admins_only(): void
    {
        $dept = $this->dept('BCA');

        $this->actingAs($this->su)->get(route('dashboard'))->assertOk()->assertSee('Academic Sessions');
        $this->actingAs($this->user('admin', $dept))->get(route('admin.dashboard'))->assertOk()->assertDontSee('Academic Sessions');
    }
}
