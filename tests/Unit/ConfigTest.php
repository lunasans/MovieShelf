<?php

namespace Tests\Unit;

use Tests\TestCase;

class ConfigTest extends TestCase
{
    public function test_logging_config_uses_custom_path()
    {
        $channels = config('logging.channels');

        $this->assertArrayHasKey('single', $channels);
        $this->assertStringContainsString('laravel.log', $channels['single']['path']);
    }

    public function test_database_default_host_is_defined()
    {
        $this->assertTrue(defined('DEFAULT_HOST'));
        $this->assertEquals('127.0.0.1', DEFAULT_HOST);
    }
}
