<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class ClassGroupTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private $su;
    private int $bca;      // semester based, 3 years -> 6 periods
    private int $bcom;     // year based, 3 years -> 3 periods
    private int $mca;      // semester based, 2 years -> 4 periods
    private int $sessionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCollege();
        $this->su = $this->user('super_admin');
        $this->bca = $this->course('BCA', 3);
        $this->bcom = $this->course('B.COM', 3, 'year');
        $this->mca = $this->course('MCA', 2);
        $this->sessionId = $this->currentSessionId();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'department_id' => $this->bca,
            'academic_session_id' => $this->sessionId,
            'period_number' => 3,
            'division' => 'a',
        ], $overrides);
    }

    private function create(array $overrides = [])
    {
        return $this->actingAs($this->su)->post(route('class-groups.store'), $this->payload($overrides));
    }

    private function assertDbRejects(callable $statement, string $message = 'The database accepted a row it must refuse.'): void
    {
        try {
            $statement();
        } catch (QueryException) {
            $this->addToAssertionCount(1);
            return;
        }

        $this->fail($message);
    }

    // ---------- 1-3: create, edit, no division ----------

    public function test_super_admin_creates_a_class_group(): void
    {
        $this->create()->assertSessionHas('success');

        $this->assertDatabaseHas('class_groups', [
            'department_id' => $this->bca,
            'academic_session_id' => $this->sessionId,
            'period_number' => 3,
            'division' => 'A', // stored upper case
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Created class group: BCA - Semester 3 - Division A (2024-2025)']);
    }

    public function test_class_group_can_be_edited(): void
    {
        $id = $this->classGroup($this->bca, null, 2, 'A');

        $this->actingAs($this->su)->put(route('class-groups.update', $id), [
            'academic_session_id' => $this->sessionId,
            'period_number' => 4,
            'division' => 'b',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('class_groups', ['id' => $id, 'period_number' => 4, 'division' => 'B']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Updated class group: BCA - Semester 4 - Division B (2024-2025)']);
    }

    public function test_editing_with_no_change_does_nothing(): void
    {
        $id = $this->classGroup($this->bca, null, 2, 'A');

        $this->actingAs($this->su)->put(route('class-groups.update', $id), [
            'academic_session_id' => $this->sessionId,
            'period_number' => 2,
            'division' => 'A',
        ])->assertSessionHas('warning');

        $this->assertDatabaseMissing('activity_logs', ['action' => 'Updated class group: BCA - Semester 2 - Division A (2024-2025)']);
    }

    public function test_class_group_without_a_division_is_allowed(): void
    {
        $this->create(['division' => ''])->assertSessionHas('success');
        $this->create(['division' => null, 'period_number' => 4])->assertSessionHas('success');

        $this->assertSame(2, DB::table('class_groups')->whereNull('division')->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'Created class group: BCA - Semester 3 (2024-2025)']);
    }

    public function test_division_must_be_letters_or_digits(): void
    {
        $this->create(['division' => 'A B!'])->assertSessionHasErrors('division');
        $this->assertSame(0, DB::table('class_groups')->count());
    }

    // ---------- 4-6: duplicates ----------

    public function test_duplicate_class_group_is_rejected(): void
    {
        $this->create()->assertSessionHas('success');
        $this->create()->assertSessionHasErrors('period_number');

        $this->assertSame(1, DB::table('class_groups')->count());
    }

    public function test_duplicate_division_is_rejected_but_another_division_is_fine(): void
    {
        $this->create(['division' => 'A'])->assertSessionHas('success');
        $this->create(['division' => 'a'])->assertSessionHasErrors('period_number'); // case does not matter
        $this->create(['division' => 'B'])->assertSessionHas('success');

        $this->assertSame(2, DB::table('class_groups')->count());
    }

    public function test_duplicate_group_without_division_is_rejected(): void
    {
        $this->create(['division' => ''])->assertSessionHas('success');
        $this->create(['division' => ''])->assertSessionHasErrors('period_number');
        $this->create(['division' => 'A'])->assertSessionHas('success'); // a division next to a no-division group is a different class

        $this->assertSame(2, DB::table('class_groups')->count());
    }

    public function test_same_class_is_allowed_in_another_session_or_department(): void
    {
        $other = $this->makeSession('2025-2026', ['end_date' => now()->addYear()->toDateString()]);

        $this->create()->assertSessionHas('success');
        $this->create(['academic_session_id' => $other])->assertSessionHas('success');
        $this->create(['department_id' => $this->mca])->assertSessionHas('success');

        $this->assertSame(3, DB::table('class_groups')->count());
    }

    public function test_edit_cannot_create_a_duplicate(): void
    {
        $this->classGroup($this->bca, null, 3, 'A');
        $id = $this->classGroup($this->bca, null, 3, 'B');

        $this->actingAs($this->su)->put(route('class-groups.update', $id), [
            'academic_session_id' => $this->sessionId,
            'period_number' => 3,
            'division' => 'A',
        ])->assertSessionHasErrors('period_number');

        $this->assertDatabaseHas('class_groups', ['id' => $id, 'division' => 'B']);
    }

    // ---------- 7-8: inactive department and session ----------

    public function test_inactive_department_is_rejected(): void
    {
        $inactive = $this->course('OLD', 3, 'semester', false);

        $this->create(['department_id' => $inactive])->assertSessionHasErrors('department_id');
        $this->assertSame(0, DB::table('class_groups')->count());
    }

    public function test_inactive_or_ended_session_is_rejected(): void
    {
        $ended = $this->makeSession('2020-2021', ['end_date' => now()->subYear()->toDateString()]);
        $noDates = $this->makeSession('Undated');

        $this->create(['academic_session_id' => $ended])->assertSessionHasErrors('academic_session_id');
        $this->create(['academic_session_id' => $noDates])->assertSessionHasErrors('academic_session_id');
        $this->create(['academic_session_id' => 999999])->assertSessionHasErrors('academic_session_id');
        $this->assertSame(0, DB::table('class_groups')->count());
    }

    public function test_upcoming_session_is_accepted(): void
    {
        $upcoming = $this->makeSession('2027-2028', [
            'start_date' => now()->addYear()->toDateString(),
            'end_date' => now()->addYears(2)->toDateString(),
        ]);

        $this->create(['academic_session_id' => $upcoming])->assertSessionHas('success');
    }

    public function test_a_group_in_an_ended_session_can_still_be_edited(): void
    {
        $ended = $this->makeSession('2020-2021', ['end_date' => now()->subYear()->toDateString()]);
        $id = $this->classGroup($this->bca, $ended, 2, 'A');

        $this->actingAs($this->su)->put(route('class-groups.update', $id), [
            'academic_session_id' => $ended,
            'period_number' => 3,
            'division' => 'A',
        ])->assertSessionHas('success');

        // ...but it cannot be moved into another ended session
        $other = $this->makeSession('2019-2020', ['end_date' => now()->subYears(2)->toDateString()]);
        $this->actingAs($this->su)->put(route('class-groups.update', $id), [
            'academic_session_id' => $other,
            'period_number' => 3,
            'division' => 'A',
        ])->assertSessionHasErrors('academic_session_id');
    }

    // ---------- 9-10: period limits follow the department ----------

    public function test_invalid_semester_number_is_rejected(): void
    {
        $this->create(['period_number' => 7])->assertSessionHasErrors('period_number'); // BCA has 6 semesters
        $this->create(['period_number' => 0])->assertSessionHasErrors('period_number');
        $this->create(['department_id' => $this->mca, 'period_number' => 5])->assertSessionHasErrors('period_number'); // MCA has 4

        $this->create(['period_number' => 6])->assertSessionHas('success');
        $this->create(['department_id' => $this->mca, 'period_number' => 4])->assertSessionHas('success');
        $this->assertSame(2, DB::table('class_groups')->count());
    }

    public function test_invalid_year_number_is_rejected(): void
    {
        $response = $this->create(['department_id' => $this->bcom, 'period_number' => 4]);
        $response->assertSessionHasErrors('period_number');
        $this->assertStringContainsString('Year must be between 1 and 3', session('errors')->first('period_number'));

        $this->create(['department_id' => $this->bcom, 'period_number' => 3])->assertSessionHas('success');
    }

    public function test_period_limit_follows_a_changed_course_length(): void
    {
        DB::table('departments')->where('id', $this->bca)->update(['no_of_years' => 4]);

        $this->create(['period_number' => 8])->assertSessionHas('success'); // 4 years -> 8 semesters
    }

    // ---------- 11: activate / deactivate ----------

    public function test_class_group_can_be_deactivated_and_reactivated(): void
    {
        $id = $this->classGroup($this->bca, null, 3, 'A');

        $this->actingAs($this->su)->post(route('class-groups.toggle', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('class_groups', ['id' => $id, 'is_active' => 0]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Deactivated class group: BCA - Semester 3 - Division A (2024-2025)']);

        $this->actingAs($this->su)->post(route('class-groups.toggle', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('class_groups', ['id' => $id, 'is_active' => 1]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Activated class group: BCA - Semester 3 - Division A (2024-2025)']);
    }

    public function test_group_cannot_be_activated_while_its_department_is_inactive(): void
    {
        $inactive = $this->course('OLD', 3, 'semester', false);
        $id = $this->classGroup($inactive, null, 1, null, false);

        $this->actingAs($this->su)->post(route('class-groups.toggle', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('class_groups', ['id' => $id, 'is_active' => 0]);
    }

    public function test_department_cannot_be_changed_by_an_edit(): void
    {
        $id = $this->classGroup($this->bca, null, 2, 'A');

        $this->actingAs($this->su)->put(route('class-groups.update', $id), [
            'department_id' => $this->mca,
            'academic_session_id' => $this->sessionId,
            'period_number' => 3,
            'division' => 'A',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('class_groups', ['id' => $id, 'department_id' => $this->bca, 'period_number' => 3]);
    }

    // ---------- 12: the database enforces the rules itself ----------

    public function test_database_refuses_duplicate_class_groups(): void
    {
        $this->classGroup($this->bca, null, 3, 'A');
        $this->classGroup($this->bca, null, 3, null);

        // same division
        $this->assertDbRejects(fn () => $this->classGroup($this->bca, null, 3, 'A'));
        // same class with no division: a plain nullable unique index would let this through
        $this->assertDbRejects(fn () => $this->classGroup($this->bca, null, 3, null));

        $this->assertSame(2, DB::table('class_groups')->count());
    }

    public function test_database_foreign_keys_and_checks_hold(): void
    {
        // unknown department / session
        $this->assertDbRejects(fn () => $this->classGroup(999999));
        $this->assertDbRejects(fn () => $this->classGroup($this->bca, 999999));
        // period 0
        $this->assertDbRejects(fn () => $this->classGroup($this->bca, null, 0));

        // a department or session that has class groups cannot be deleted
        $this->classGroup($this->bca, null, 1);
        $this->assertDbRejects(fn () => DB::table('departments')->where('id', $this->bca)->delete());
        $this->assertDbRejects(fn () => DB::table('academic_sessions')->where('id', $this->sessionId)->delete());
        $this->assertDatabaseHas('departments', ['id' => $this->bca]);
    }

    // ---------- list, filters, HOD without department ----------

    public function test_list_shows_groups_with_teacher_and_filters(): void
    {
        $other = $this->makeSession('2025-2026', ['end_date' => now()->addYear()->toDateString()]);
        $teacher = $this->user('teacher', $this->bca, ['first_name' => 'Amit', 'last_name' => 'Shah']);

        $g1 = $this->classGroup($this->bca, null, 3, 'A');
        $this->classGroup($this->bca, null, 3, null);
        $this->classGroup($this->bca, $other, 1, 'B');
        $this->classGroup($this->mca, null, 2, 'A');
        $this->addAssignment($g1, $teacher->id);

        $page = fn (array $query = []) => $this->actingAs($this->su)->get(route('class-groups.index', $query));

        $page()->assertOk()->assertSee('Amit Shah')->assertSee('Not assigned');

        $this->assertCount(4, $page()->viewData('classGroups'));
        $this->assertCount(3, $page(['department_id' => $this->bca])->viewData('classGroups'));
        $this->assertCount(1, $page(['academic_session_id' => $other, 'department_id' => ''])->viewData('classGroups'));
        $this->assertCount(2, $page(['period_number' => 3])->viewData('classGroups'));
        $this->assertCount(2, $page(['division' => 'A'])->viewData('classGroups'));
        $this->assertCount(1, $page(['division' => 'none'])->viewData('classGroups'));
        $this->assertCount(1, $page(['department_id' => $this->bca, 'period_number' => 3, 'division' => 'A'])->viewData('classGroups'));
    }

    public function test_hod_without_a_department_is_told_so(): void
    {
        $hod = $this->user('admin', null);

        $this->actingAs($hod)->get(route('class-groups.index'))->assertRedirect(route('admin.dashboard'))->assertSessionHas('error');
        $this->actingAs($hod)->post(route('class-groups.store'), $this->payload())->assertSessionHas('error');
        $this->assertSame(0, DB::table('class_groups')->count());
    }

    public function test_super_admin_must_choose_a_department(): void
    {
        $this->create(['department_id' => ''])->assertSessionHasErrors('department_id');
    }

    public function test_class_groups_and_assignments_cannot_be_deleted_from_the_app(): void
    {
        $id = $this->classGroup($this->bca, null, 1);

        $this->actingAs($this->su)->delete('/class-groups/' . $id)->assertStatus(405);
        $this->assertDatabaseHas('class_groups', ['id' => $id]);
    }
}
