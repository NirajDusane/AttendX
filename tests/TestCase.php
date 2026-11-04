<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run against anything but the dedicated test database,
     * because RefreshDatabase drops every table it finds.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $database = $app['config']->get('database.connections.' . $app['config']->get('database.default') . '.database');

        if ($database !== 'smart_attendance_test') {
            throw new \RuntimeException("Tests must run on 'smart_attendance_test', not '{$database}'.");
        }

        return $app;
    }
}
