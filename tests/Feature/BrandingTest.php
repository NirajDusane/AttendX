<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

/**
 * P0-04: the product is called AttendX. The old name must not come back.
 */
class BrandingTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    private const OLD_NAME = 'Attendance Pro';

    public function test_login_page_title_uses_the_product_name(): void
    {
        $this->seedCollege();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>System Login | AttendX</title>', false)
            ->assertDontSee(self::OLD_NAME);
    }

    public function test_layout_default_title_uses_the_product_name(): void
    {
        $this->seedCollege();
        $this->actingAs($this->user('super_admin'));

        // Every page sets its own title, so render the layout alone to see the default.
        // $errors is normally shared by the web middleware, so give it an empty bag.
        $html = view('layouts.app', ['errors' => new ViewErrorBag()])->render();

        $this->assertStringContainsString('<title>AttendX</title>', $html);
        $this->assertStringNotContainsString(self::OLD_NAME, $html);
    }

    public function test_signed_in_pages_do_not_show_the_old_name(): void
    {
        $this->seedCollege();

        $this->actingAs($this->user('super_admin'))->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(self::OLD_NAME);
        $this->actingAs($this->user('admin', $this->dept()))->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(self::OLD_NAME);
    }

    public function test_no_view_file_still_uses_the_old_name(): void
    {
        $found = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_contains($file->getContents(), self::OLD_NAME)) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found, 'Old product name found in: ' . implode(', ', $found));
    }

    public function test_example_env_file_names_the_app_attendx(): void
    {
        $lines = preg_split('/\R/', File::get(base_path('.env.example')));

        $this->assertContains('APP_NAME=AttendX', $lines);
    }
}
