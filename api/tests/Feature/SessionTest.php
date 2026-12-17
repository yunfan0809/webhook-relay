<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_issues_a_token(): void
    {
        $this->postJson('/api/session')->assertOk()->assertJsonStructure(['token']);
    }
}
