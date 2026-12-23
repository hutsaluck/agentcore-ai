<?php

namespace Tests\Feature;

use Tests\TestCase;

final class ExampleTest extends TestCase
{
    public function test_workspace_requires_a_session(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/api/v1/cases')->assertUnauthorized();
    }
}
