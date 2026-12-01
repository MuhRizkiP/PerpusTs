<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        Http::fake([
            'https://archive.org/*' => Http::response(['response' => ['numFound' => 0, 'docs' => []]]),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
