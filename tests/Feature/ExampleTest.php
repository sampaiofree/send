<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_application_entry_redirects_to_the_panel(): void
    {
        $this->get('/')->assertRedirect('/app');
    }
}
