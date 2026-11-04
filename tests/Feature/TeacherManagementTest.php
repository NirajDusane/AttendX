<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class TeacherManagementTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private $hod;
    private int $deptA;
    private int $deptB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->seedTemplates();
        $this->deptA = $this->dept('A');
        $this->deptB = $this->dept('B');
        $this->hod = $this->user('admin', $this->deptA);
    }

    private function newTeacher(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Tara', 'middle_name' => 'M', 'last_name' => 'Rao',
            'email' => 'tara@example.com', 'mobile' => '9444444441',
        ], $overrides);
    }

    public function test_teacher_without_class_assignment_is_allowed(): void
    {
        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacher(['middle_name' => '']))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $t = DB::table('users')->where('email', 'tara@example.com')->first();
        $this->assertSame('teacher', $t->role);
        $this->assertSame($this->deptA, (int) $t->department_id);
        $this->assertSame(0, DB::table('class_teachers')->count());
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_class_teacher_assignment_is_created_when_semester_given(): void
    {
        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacher(['semester_number' => 3, 'division' => 'b']))
            ->assertSessionHas('success');

        $tid = DB::table('users')->where('email', 'tara@example.com')->value('id');
        $row = DB::table('class_teachers')->where('teacher_id', $tid)->first();
        $this->assertSame(3, (int) $row->semester_number);
        $this->assertSame('B', $row->division);
        $this->assertSame($this->deptA, (int) $row->department_id);
        $this->assertSame($this->currentSessionId(), (int) $row->academic_session_id);
    }

    public function test_duplicate_email_or_mobile_gives_validation_error_not_a_crash(): void
    {
        $this->user('teacher', $this->deptA, ['email' => 'tara@example.com']);
        $this->user('teacher', $this->deptA, ['mobile' => '9555555555']);

        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacher())->assertSessionHasErrors('email');
        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacher(['email' => 'new@example.com', 'mobile' => '9555555555']))
            ->assertSessionHasErrors('mobile');
    }

    public function test_semester_without_current_session_is_a_clear_error(): void
    {
        DB::table('academic_sessions')->update(['is_current' => false]);

        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacher(['semester_number' => 2]))->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'tara@example.com']);
    }

    public function test_missing_teacher_template_creates_nobody(): void
    {
        DB::table('email_templates')->where('slug', 'teacher-credentials')->delete();

        $this->actingAs($this->hod)->post(route('teacher.store'), $this->newTeacher())->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'tara@example.com']);
    }

    public function test_hod_without_department_cannot_create_teachers(): void
    {
        $orphan = $this->user('admin', null);

        $this->actingAs($orphan)->post(route('teacher.store'), $this->newTeacher())->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'tara@example.com']);
    }

    public function test_list_shows_only_own_department_and_no_duplicates_across_sessions(): void
    {
        $mine = $this->user('teacher', $this->deptA, ['first_name' => 'Mineteacher']);
        $this->user('teacher', $this->deptB, ['first_name' => 'Otherteacher']);
        $oldSession = DB::table('academic_sessions')->insertGetId(['name' => '2023-2024', 'is_current' => false, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$oldSession, $this->currentSessionId()] as $sid) {
            DB::table('class_teachers')->insert([
                'teacher_id' => $mine->id, 'department_id' => $this->deptA, 'academic_session_id' => $sid,
                'semester_number' => 1, 'division' => 'A', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $html = $this->actingAs($this->hod)->get(route('teacher.manage'))->assertOk()->assertDontSee('Otherteacher')->getContent();
        $this->assertSame(1, substr_count($html, 'Mineteacher'));
    }

    public function test_reset_and_delete_work_for_own_teachers_only(): void
    {
        $mine = $this->user('teacher', $this->deptA);
        $theirs = $this->user('teacher', $this->deptB);
        $admin = $this->user('admin', $this->deptA);

        $this->actingAs($this->hod)->post(route('teacher.reset', $mine->id))->assertSessionHas('success');
        $this->assertCount(1, $this->sentEmails());
        $this->assertStringContainsString('login', $this->sentEmails()[0]->getHtmlBody()); // teacher-credentials template

        $this->actingAs($this->hod)->post(route('teacher.reset', $theirs->id))->assertNotFound();
        $this->actingAs($this->hod)->delete(route('teacher.delete', $theirs->id))->assertNotFound();
        $this->actingAs($this->hod)->delete(route('teacher.delete', $admin->id))->assertNotFound();
        $this->actingAs($this->hod)->delete(route('teacher.delete', 99999))->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $theirs->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->actingAs($this->hod)->delete(route('teacher.delete', $mine->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $mine->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Deleted Teacher account: ' . $mine->email]);
    }

    public function test_bulk_upload_handles_mixed_rows(): void
    {
        $this->user('teacher', $this->deptA, ['email' => 'exists@example.com']);
        $this->user('teacher', $this->deptA, ['mobile' => '9666666666']);
        $csv = implode("\n", [
            'FN,MN,LN,Sem,Div,Email,Mobile',
            'Anil,,Pawar,2,a,anil@example.com,9777777771',   // class teacher
            'Beena,,Nair,,,beena@example.com,9777777772',    // no class assignment
            'Chitra,,Das,,,chitra@example.com,',             // blank mobile
            'Dev,,Rai,,,dev@example.com,',                   // second blank mobile
            'Eka,,Sen,1,A,exists@example.com,9777777775',    // duplicate email
            'Fali,,Pal,1,A,fali@example.com,9666666666',     // duplicate mobile
            'Gita,,Roy,1,A,not-an-email,9777777777',         // bad email
            'Short,Row',                                     // too few columns
        ]);

        $this->actingAs($this->hod)->post(route('teacher.upload'), [
            'upload_file' => UploadedFile::fake()->createWithContent('t.csv', $csv),
        ])->assertSessionHasNoErrors();

        $created = DB::table('users')->whereIn('email', ['anil@example.com', 'beena@example.com', 'chitra@example.com', 'dev@example.com'])->get();
        $this->assertCount(4, $created);
        $this->assertTrue($created->every(fn ($u) => (int) $u->department_id === $this->deptA && $u->role === 'teacher'));
        $this->assertSame(1, DB::table('class_teachers')->count());          // only Anil
        $this->assertNull(DB::table('users')->where('email', 'dev@example.com')->value('mobile'));
        $this->assertCount(4, $this->sentEmails());
        $this->assertDatabaseMissing('users', ['email' => 'fali@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'not-an-email']);
        $this->assertNotEmpty(session('error'));
    }

    public function test_bulk_upload_without_template_creates_nobody(): void
    {
        DB::table('email_templates')->where('slug', 'teacher-credentials')->delete();
        $csv = "FN,MN,LN,Sem,Div,Email,Mobile\nAnil,,Pawar,2,a,anil@example.com,9777777771";

        $this->actingAs($this->hod)->post(route('teacher.upload'), [
            'upload_file' => UploadedFile::fake()->createWithContent('t.csv', $csv),
        ])->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'anil@example.com']);
    }
}
