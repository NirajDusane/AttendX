<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class TemplateAndDepartmentTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private $su;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCollege();
        $this->su = $this->user('super_admin');
    }

    // ---------- Email templates ----------

    public function test_create_template_generates_slug(): void
    {
        $this->actingAs($this->su)->post(route('templates.store'), [
            'name' => 'Admin Credentials', 'subject' => 'Hi {{first_name}}', 'content' => '<p>Body {{password}}</p>',
        ])->assertRedirect(route('templates.index'));

        $this->assertDatabaseHas('email_templates', ['slug' => 'admin-credentials', 'subject' => 'Hi {{first_name}}']);
    }

    public function test_template_validation_and_duplicate_name(): void
    {
        $this->seedTemplates();

        $this->actingAs($this->su)->post(route('templates.store'), ['name' => 'Admin Credentials', 'subject' => 's', 'content' => '<p>x</p>'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->su)->post(route('templates.store'), ['name' => '', 'subject' => '', 'content' => ''])
            ->assertSessionHasErrors(['name', 'subject', 'content']);
        $this->actingAs($this->su)->post(route('templates.store'), ['name' => 'Blank', 'subject' => 's', 'content' => '<p><br></p>'])
            ->assertSessionHasErrors('content');
        $this->assertSame(2, DB::table('email_templates')->count());
    }

    public function test_update_keeps_slug_when_renamed(): void
    {
        $this->seedTemplates();
        $id = DB::table('email_templates')->where('slug', 'admin-credentials')->value('id');

        $this->actingAs($this->su)->post(route('templates.update', $id), [
            'name' => 'Renamed', 'subject' => 'New subject', 'content' => '<p>New</p>',
        ])->assertRedirect(route('templates.index'));

        $row = DB::table('email_templates')->find($id);
        $this->assertSame('Renamed', $row->name);
        $this->assertSame('admin-credentials', $row->slug);
        $this->assertSame('New subject', $row->subject);
    }

    public function test_edit_page_loads_existing_content_with_snow_theme(): void
    {
        $this->seedTemplates();
        $id = DB::table('email_templates')->where('slug', 'admin-credentials')->value('id');

        $this->actingAs($this->su)->get(route('templates.edit', $id))
            ->assertOk()->assertSee('login', false)->assertSee("theme: 'snow'", false);
    }

    public function test_delete_template_but_not_the_ones_the_system_needs(): void
    {
        $this->seedTemplates();
        $custom = DB::table('email_templates')->insertGetId([
            'name' => 'Custom', 'slug' => 'custom', 'subject' => 's', 'content' => '<p>c</p>', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $protected = DB::table('email_templates')->where('slug', 'teacher-credentials')->value('id');

        $this->actingAs($this->su)->delete(route('templates.destroy', $custom))->assertSessionHas('success');
        $this->assertDatabaseMissing('email_templates', ['id' => $custom]);

        $this->actingAs($this->su)->delete(route('templates.destroy', $protected))->assertSessionHas('error');
        $this->assertDatabaseHas('email_templates', ['id' => $protected]);

        $this->actingAs($this->su)->delete(route('templates.destroy', 99999))->assertNotFound();
        $this->actingAs($this->su)->get(route('templates.edit', 99999))->assertNotFound();
    }

    public function test_template_list_page(): void
    {
        $this->seedTemplates();
        $this->actingAs($this->su)->get(route('templates.index'))->assertOk()->assertSee('admin-credentials');
    }

    // ---------- Departments ----------

    public function test_department_crud(): void
    {
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'BCA', 'no_of_years' => 3])->assertSessionHas('success');
        $this->assertDatabaseHas('departments', ['name' => 'BCA', 'no_of_years' => 3]);
        $id = DB::table('departments')->where('name', 'BCA')->value('id');

        $this->actingAs($this->su)->put(route('departments.update', $id), ['name' => 'BCA Honours', 'no_of_years' => 4])->assertSessionHas('success');
        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'BCA Honours', 'no_of_years' => 4]);

        $this->actingAs($this->su)->get(route('departments.index'))->assertOk()->assertSee('BCA Honours');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Added department: BCA']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Updated department: BCA Honours']);
    }

    public function test_department_validation(): void
    {
        $this->dept('BCA');
        $other = $this->dept('BBA');

        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'BCA', 'no_of_years' => 3])->assertSessionHasErrors('name');
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'X', 'no_of_years' => 0])->assertSessionHasErrors('no_of_years');
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => 'X', 'no_of_years' => 11])->assertSessionHasErrors('no_of_years');
        $this->actingAs($this->su)->post(route('departments.store'), ['name' => '', 'no_of_years' => 'abc'])->assertSessionHasErrors(['name', 'no_of_years']);
        $this->actingAs($this->su)->put(route('departments.update', $other), ['name' => 'BCA', 'no_of_years' => 3])->assertSessionHasErrors('name');
        // keeping its own name on update is fine
        $this->actingAs($this->su)->put(route('departments.update', $other), ['name' => 'BBA', 'no_of_years' => 3])->assertSessionHasNoErrors();
        $this->actingAs($this->su)->put(route('departments.update', 99999), ['name' => 'Z', 'no_of_years' => 3])->assertNotFound();
        $this->assertSame(2, DB::table('departments')->count());
    }
}
