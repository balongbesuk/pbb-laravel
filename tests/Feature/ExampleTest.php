<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        // Database kosong: portal mengarahkan ke wizard install.
        $response->assertRedirect('/install');
    }
}
