<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'football_planner_test' || config('database.connections.mysql.username') !== 'football_test') {
            throw new \RuntimeException('Refusing tests outside dedicated football_planner_test MySQL database.');
        }

        return $app;
    }
}
