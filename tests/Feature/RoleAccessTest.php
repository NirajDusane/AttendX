<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCollege;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase, BuildsCollege;

    /** [method, route name, route params, roles allowed] */
    public static function routes(): array
    {
        $su = ['super_admin'];
        $ad = ['admin'];
        $both = ['super_admin', 'admin'];

        return [
            'setup.form'      => ['get', 'setup.form', [], $su],
            'setup.save'      => ['post', 'setup.save', [], $su],
            'dashboard'       => ['get', 'dashboard', [], $both],
            'admin.dashboard' => ['get', 'admin.dashboard', [], $ad],
            'admin.logs'      => ['get', 'admin.logs', [], $both],
            'admin.manage'    => ['get', 'admin.manage', [], $su],
            'admin.store'     => ['post', 'admin.store', [], $su],
            'admin.upload'    => ['post', 'admin.upload', [], $su],
            'admin.reset'     => ['post', 'admin.reset', [999999], $su],
            'admin.delete'    => ['delete', 'admin.delete', [999999], $su],
            'templates.index' => ['get', 'templates.index', [], $su],
            'templates.create' => ['get', 'templates.create', [], $su],
            'templates.store' => ['post', 'templates.store', [], $su],
            'templates.edit'  => ['get', 'templates.edit', [999999], $su],
            'templates.update' => ['post', 'templates.update', [999999], $su],
            'templates.destroy' => ['delete', 'templates.destroy', [999999], $su],
            'departments.index' => ['get', 'departments.index', [], $su],
            'departments.store' => ['post', 'departments.store', [], $su],
            'departments.update' => ['put', 'departments.update', [999999], $su],
            'academic-sessions.index' => ['get', 'academic-sessions.index', [], $su],
            'academic-sessions.store' => ['post', 'academic-sessions.store', [], $su],
            'academic-sessions.update' => ['put', 'academic-sessions.update', [999999], $su],
            'academic-sessions.current' => ['post', 'academic-sessions.current', [999999], $su],
            'class-groups.index'   => ['get', 'class-groups.index', [], $both],
            'class-groups.store'   => ['post', 'class-groups.store', [], $both],
            'class-groups.update'  => ['put', 'class-groups.update', [999999], $both],
            'class-groups.toggle'  => ['post', 'class-groups.toggle', [999999], $both],
            'class-groups.history' => ['get', 'class-groups.history', [999999], $both],
            'class-groups.assign'  => ['post', 'class-groups.assign', [999999], $both],
            'teacher.dashboard'    => ['get', 'teacher.dashboard', [], ['teacher']],
            'my-class-groups'      => ['get', 'my-class-groups', [], ['teacher']],
            'my-class'             => ['get', 'my-class', [], ['student']],
            'teacher.manage'  => ['get', 'teacher.manage', [], $ad],
            'teacher.store'   => ['post', 'teacher.store', [], $ad],
            'teacher.upload'  => ['post', 'teacher.upload', [], $ad],
            'teacher.reset'   => ['post', 'teacher.reset', [999999], $ad],
            'teacher.delete'  => ['delete', 'teacher.delete', [999999], $ad],
        ];
    }

    #[DataProvider('routes')]
    public function test_route_is_restricted_to_the_right_roles(string $method, string $name, array $params, array $allowed): void
    {
        $this->seedCollege();
        $deptId = $this->dept();
        $url = route($name, $params);

        // Guests are always sent to login
        $this->{$method}($url)->assertRedirect(route('login'));

        foreach (['super_admin', 'admin', 'teacher', 'student'] as $role) {
            $user = $this->user($role, $role === 'super_admin' ? null : $deptId);
            $response = $this->actingAs($user)->{$method}($url);

            if (in_array($role, $allowed, true)) {
                $this->assertNotSame(403, $response->getStatusCode(), "$role should be allowed on $name");
                $this->assertLessThan(500, $response->getStatusCode(), "$role got a server error on $name");
            } else {
                $this->assertSame(403, $response->getStatusCode(), "$role must be blocked from $name");
            }
        }
    }

    public function test_state_changing_routes_reject_get(): void
    {
        $this->seedCollege();
        $su = $this->user('super_admin');

        $this->actingAs($su)->get('/delete-admin/1')->assertStatus(405);
        $this->actingAs($su)->get('/reset-password/1')->assertStatus(405);
    }

    public function test_forms_carry_csrf_tokens(): void
    {
        $this->seedCollege();
        $deptId = $this->dept();
        $su = $this->user('super_admin');
        $admin = $this->user('admin', $deptId);

        foreach (['admin.manage', 'templates.create', 'departments.index'] as $name) {
            $this->actingAs($su)->get(route($name))->assertSee('name="_token"', false);
        }
        $this->actingAs($admin)->get(route('teacher.manage'))->assertSee('name="_token"', false);
    }
}
