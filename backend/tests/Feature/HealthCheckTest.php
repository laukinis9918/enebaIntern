<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\HealthCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_the_database_connection(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'checks' => [
                    'database' => 'ok',
                ],
            ]);
    }

    public function test_health_endpoint_returns_service_unavailable_if_database_is_down(): void
    {
        $this->mock(HealthCheckService::class)
            ->shouldReceive('databaseIsReachable')
            ->once()
            ->andReturn(false);

        $this->getJson('/api/health')
            ->assertServiceUnavailable()
            ->assertExactJson([
                'status' => 'unavailable',
                'checks' => [
                    'database' => 'unavailable',
                ],
            ]);
    }

    public function test_users_can_issue_sanctum_bearer_tokens(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('feature-test');

        $this->assertNotEmpty($token->plainTextToken);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'feature-test',
        ]);
    }
}
