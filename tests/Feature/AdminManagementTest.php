<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private $su;
    private int $deptId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->seedTemplates();
        $this->deptId = $this->dept('BCA');
        $this->su = $this->user('super_admin');
    }

    private function newAdmin(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Asha', 'middle_name' => 'K', 'last_name' => 'Patil',
            'email' => 'asha@example.com', 'mobile' => '9000000001', 'department_id' => $this->deptId,
        ], $overrides);
    }

    public function test_store_admin_creates_user_and_sends_credentials(): void
    {
        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdmin())->assertSessionHas('success');

        $row = DB::table('users')->where('email', 'asha@example.com')->first();
        $this->assertSame('admin', $row->role);
        $this->assertSame($this->deptId, (int) $row->department_id);
        $this->assertSame('active', $row->status);

        $mails = $this->sentEmails();
        $this->assertCount(1, $mails);
        $this->assertSame('asha@example.com', $mails[0]->getTo()[0]->getAddress());
        $this->assertSame('Welcome to Test College, Asha', $mails[0]->getSubject());
        $this->assertStringNotContainsString('{{', $mails[0]->getHtmlBody());
        $this->assertStringContainsString('Asha Patil', $mails[0]->getHtmlBody());
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->su->id, 'action' => 'Added new Admin: asha@example.com']);
    }

    public function test_store_admin_without_template_fails_cleanly_and_creates_nobody(): void
    {
        DB::table('email_templates')->where('slug', 'admin-credentials')->delete();

        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdmin())->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'asha@example.com']);
        $this->assertCount(0, $this->sentEmails());
    }

    public function test_store_admin_validation(): void
    {
        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdmin(['email' => $this->su->email]))->assertSessionHasErrors('email');
        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdmin(['department_id' => 99999]))->assertSessionHasErrors('department_id');
        $this->actingAs($this->su)->post(route('admin.store'), $this->newAdmin(['mobile' => $this->su->mobile]))->assertSessionHasErrors('mobile');
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_reset_password_kills_the_old_password_and_emails_a_link(): void
    {
        $admin = $this->user('admin', $this->deptId);
        $old = $admin->password;

        $this->actingAs($this->su)->post(route('admin.reset', $admin->id))->assertSessionHas('success');

        $this->assertNotSame($old, DB::table('users')->where('id', $admin->id)->value('password'));
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_reset_fails_without_changing_password_if_template_missing(): void
    {
        DB::table('email_templates')->where('slug', 'admin-credentials')->delete();
        $admin = $this->user('admin', $this->deptId);

        $this->actingAs($this->su)->post(route('admin.reset', $admin->id))->assertSessionHas('error');

        $this->assertSame($admin->password, DB::table('users')->where('id', $admin->id)->value('password'));
    }

    public function test_admin_routes_only_touch_admin_accounts(): void
    {
        $teacher = $this->user('teacher', $this->deptId);

        $this->actingAs($this->su)->post(route('admin.reset', $teacher->id))->assertNotFound();
        $this->actingAs($this->su)->delete(route('admin.delete', $teacher->id))->assertNotFound();
        $this->actingAs($this->su)->post(route('admin.reset', 99999))->assertNotFound();
        $this->actingAs($this->su)->delete(route('admin.delete', 99999))->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $teacher->id]);
    }

    public function test_delete_admin_and_super_admin_is_protected(): void
    {
        $admin = $this->user('admin', $this->deptId);
        $other = $this->user('super_admin');

        $this->actingAs($this->su)->delete(route('admin.delete', $admin->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Deleted Admin account: ' . $admin->email]);

        $this->actingAs($this->su)->delete(route('admin.delete', $other->id))->assertNotFound();
        $this->actingAs($this->su)->delete(route('admin.delete', $this->su->id))->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->assertDatabaseHas('users', ['id' => $this->su->id]);
    }

    public function test_bulk_upload_creates_departments_and_admins_and_reports_problems(): void
    {
        $csv = implode("\n", [
            'First Name,Middle Name,Last Name,Mobile,Email,Department',
            'Ravi,S,Kale,9111111111,ravi@example.com,B.Sc Computer Science',
            'Mina,,Joshi,,mina@example.com,BBA',
            'Neha,,Shah,,neha@example.com,BBA',            // second blank mobile
            'Dup,,Licate,9222222222,ravi@example.com,BBA',  // duplicate email
            'Bad,,Mail,9333333333,not-an-email,BBA',        // bad email
            'Short,Row',                                    // too few columns
        ]);

        $response = $this->actingAs($this->su)->post(route('admin.upload'), [
            'csv_file' => UploadedFile::fake()->createWithContent('admins.csv', $csv),
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('users')->where('role', 'admin')->count());   // Ravi, Mina, Neha
        $this->assertNull(DB::table('users')->where('email', 'mina@example.com')->value('mobile'));
        $this->assertNull(DB::table('users')->where('email', 'neha@example.com')->value('mobile'));
        // Department names are standardised; two admins of the same course share one department row
        $this->assertSame(1, DB::table('departments')->where('name', 'BACHELOR OF BUSINESS ADMINISTRATION')->count());
        $this->assertSame(1, DB::table('departments')->where('name', 'BACHELOR OF SCIENCE (COMPUTER SCIENCE)')->count());
        $this->assertNotNull(DB::table('departments')->where('name', 'BACHELOR OF BUSINESS ADMINISTRATION')->value('created_at'));
        $this->assertSame(
            DB::table('departments')->where('name', 'BACHELOR OF BUSINESS ADMINISTRATION')->value('id'),
            DB::table('users')->where('email', 'mina@example.com')->value('department_id')
        );
        $this->assertCount(3, $this->sentEmails());
        $this->assertStringContainsString('Skipped', (string) session('error') . (string) session('success'));
    }

    public function test_bulk_upload_without_template_creates_nobody(): void
    {
        DB::table('email_templates')->where('slug', 'admin-credentials')->delete();
        $csv = "First,Middle,Last,Mobile,Email,Dept\nRavi,S,Kale,9111111111,ravi@example.com,BBA";

        $this->actingAs($this->su)->post(route('admin.upload'), [
            'csv_file' => UploadedFile::fake()->createWithContent('admins.csv', $csv),
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'ravi@example.com']);
    }

    public function test_bulk_upload_rejects_wrong_file_type(): void
    {
        $this->actingAs($this->su)->post(route('admin.upload'), [
            'csv_file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('csv_file');
    }

    public function test_manage_admins_page_lists_admins_and_departments(): void
    {
        $this->user('admin', $this->deptId, ['first_name' => 'Zed']);

        $this->actingAs($this->su)->get(route('admin.manage'))->assertOk()->assertSee('Zed')->assertSee('BCA');
    }
}
