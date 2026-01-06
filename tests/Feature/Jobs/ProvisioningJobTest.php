<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ProvisioningJob;
use App\Mail\ProvisioningCompleted;
use App\Mail\ProvisioningFailed;
use App\Models\ProvisioningRequest;
use App\Models\User;
use App\Services\ServerAvatarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ProvisioningJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
    }

    public function test_provisioning_job_happy_path()
    {
        // 1. Mock the service
        $serverAvatarMock = Mockery::mock(ServerAvatarService::class);
        $this->app->instance(ServerAvatarService::class, $serverAvatarMock);

        // Define expectations
        $serverAvatarMock->shouldReceive('createServer')->once()->andReturn(['id' => 123]);
        $serverAvatarMock->shouldReceive('pollServerStatus')->once()->andReturn(['id' => 123, 'agent_status' => 'ready', 'ssh_status' => 'ready', 'ip_address' => '1.1.1.1']);
        $serverAvatarMock->shouldReceive('createDatabase')->once()->andReturn(['id' => 456]);
        $serverAvatarMock->shouldReceive('createApplication')->once()->andReturn(['id' => 789]);
        $serverAvatarMock->shouldReceive('pollApplicationStatus')->once()->andReturn(['id' => 789, 'status' => 'active']);
        $serverAvatarMock->shouldReceive('createSystemUser')->once()->andReturn(['id' => 101]);


        // 2. Create the request model
        $user = User::factory()->create();
        $request = ProvisioningRequest::factory()->for($user)->create([
            'request_data' => [
                'provider_type' => 'hetzner',
                'domain' => 'example.com',
                'hetzner_region' => 'fsn1',
                'hetzner_plan' => 'cx11',
                'web_server' => 'nginx',
                'application' => 'wordpress',
                'app_system_user' => 'sysuser',
                'app_system_password' => 'password',
                'database_name' => 'dbname',
                'database_user' => 'dbuser',
                'database_password' => 'dbpass',
                'wp_admin_email' => 'admin@example.com',
                'wp_admin_user' => 'admin',
                'wp_admin_password' => 'wppass',
                'wp_site_title' => 'Test Site',
                'wp_language' => 'en_US',
                'www_enabled' => true,
            ]
        ]);

        // 3. Dispatch the job
        ProvisioningJob::dispatchSync($request);

        // 4. Assert outcomes
        $request->refresh();
        $this->assertEquals('app_active', $request->status);
        $this->assertNotNull($request->completed_at);
        $this->assertDatabaseHas('application_configs', ['domain' => 'example.com']);
        $this->assertDatabaseHas('generated_credentials', ['provisioning_request_id' => $request->id]);
        
        Mail::assertSent(ProvisioningCompleted::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email);
        });
        Mail::assertNotSent(ProvisioningFailed::class);
    }
    
    public function test_provisioning_job_handles_failure()
    {
        $serverAvatarMock = Mockery::mock(ServerAvatarService::class);
        $this->app->instance(ServerAvatarService::class, $serverAvatarMock);
        
        $serverAvatarMock->shouldReceive('createServer')->once()->andThrow(new \Exception('API Error'));

        $user = User::factory()->create();
        $request = ProvisioningRequest::factory()->for($user)->create();

        // Use a try-catch as dispatchSync will rethrow the exception
        try {
            ProvisioningJob::dispatchSync($request);
        } catch (\Exception $e) {
            // Expected
        }

        $request->refresh();
        $this->assertEquals('failed', $request->status);
        $this->assertStringContainsString('API Error', $request->error_message);
        
        // Note: The failure email is sent from the `failed()` method of the job,
        // which isn't called by dispatchSync. A full queue worker would trigger it.
        // We can test that logic separately if needed.
    }
}
