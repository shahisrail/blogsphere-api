<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_responds_without_database_access(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_frontend_origin_receives_cors_header(): void
    {
        config()->set('cors.allowed_origins', ['https://blogsphere.devshahisrail.com']);

        $this->withHeader('Origin', 'https://blogsphere.devshahisrail.com')
            ->get('/api/categories')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://blogsphere.devshahisrail.com');
    }

    public function test_frontend_preflight_allows_authorization_header(): void
    {
        config()->set('cors.allowed_origins', ['https://blogsphere.devshahisrail.com']);

        $this->withHeaders([
            'Origin' => 'https://blogsphere.devshahisrail.com',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ])->options('/api/posts')->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://blogsphere.devshahisrail.com');
    }
}
