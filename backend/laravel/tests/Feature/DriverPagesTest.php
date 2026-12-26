<?php

namespace Tests\Feature;

use Tests\TestCase;

class DriverPagesTest extends TestCase
{
    public function test_driver_start_page_is_available(): void
    {
        $this->get('/')->assertOk()->assertSee('Temukan slot parkir');
    }
}
