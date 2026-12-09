<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /** The root is a public welcome page; staff reach their login from its footer. */
    public function test_visitors_see_the_welcome_page_with_a_staff_login_link(): void
    {
        $this->get('/')->assertOk()->assertSee('Staff log in');
        $this->get('/login')->assertOk();
    }
}
