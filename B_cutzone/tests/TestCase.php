<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Safety guard: tests wipe the database, so they may only run on cutzone_testing.
     * Set DB_DATABASE to cutzone_testing in phpunit.xml.
     */
    protected function setUp(): void
    {
        $database = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE');

        if ($database !== 'cutzone_testing') {
            throw new RuntimeException('Tests must run on the cutzone_testing database. Check phpunit.xml.');
        }

        parent::setUp();
    }
    protected function setUpTraits()
    {
        $connection = config('database.default');

        if (config("database.connections.{$connection}.database") !== 'cutzone_testing') {
            throw new \RuntimeException('Tests must run on the cutzone_testing database (check phpunit.xml and config cache).');
        }

        return parent::setUpTraits();
    }
}
