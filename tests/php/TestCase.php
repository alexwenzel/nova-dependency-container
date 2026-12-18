<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * The shared operator table, also read by the Vitest tests (tests/js).
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function dependencyCases()
    {
        $table = json_decode(file_get_contents(__DIR__.'/../fixtures/dependency-cases.json'), true);

        return $table['cases'];
    }
}
