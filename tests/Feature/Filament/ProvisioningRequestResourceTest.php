<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProvisioningRequestResource;
use App\Filament\Resources\ProvisioningRequestResource\Pages\CreateProvisioningRequest;
use App\Jobs\ProvisioningJob;
use App\Models\User;
use App\Services\ServerAvatarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProvisioningRequestResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminUser = User::factory()->create();
        $this->actingAs($this->adminUser);

        // This is a basic setup. Your app might have a more complex permission system.
        Permission::create(['name' => 'view-any ProvisioningRequest']);
        Permission::create(['name' => 'create ProvisioningRequest']);
        $role = Role::create(['name' => 'admin']);
        $role->givePermissionTo(Permission::all());
        $this->adminUser->assignRole('admin');

        Queue::fake();
        
        // Mock the service to prevent real API calls
        $serverAvatarMock = Mockery::mock(ServerAvatarService::class);
        $serverAvatarMock->shouldReceive('getHetznerRegions')->andReturn([
            ['id' => 'fsn1', 'name' => 'Falkenstein'],
            ['id' => 'nbg1', 'name' => 'Nuremberg'],
        ]);
        $serverAvatarMock->shouldReceive('getWpLanguages')->andReturn(['en_US' => 'English (US)']);
        $this->app->instance(ServerAvatarService::class, $serverAvatarMock);
    }
    
    public function test_admin_can_render_list_and_create_pages()
    {
        $this->get(ProvisioningRequestResource::getUrl('index'))->assertSuccessful();
        $this->get(ProvisioningRequestResource::getUrl('create'))->assertSuccessful();
    }

    public function test_wizard_step_validation_fails_with_missing_data()
    {
        Livewire::test(CreateProvisioningRequest::class)
            // Step 1 -> go to step 2 without data
            ->call('goToNextStep')
            // Should be redirected back to step 1 because provider_type is required
            // but the wizard does not enforce it until submission. Let's test a later step.
            
            // Go to step 2
            ->set('data.provider_type', 'hetzner')
            ->call('goToNextStep')
            
            // Try to go to step 3 with missing region and plan
            ->call('goToNextStep')
            ->assertHasErrors(['data.hetzner_region', 'data.hetzner_plan']);
    }

    public function test_wizard_state_is_persisted_between_steps()
    {
        Livewire::test(CreateProvisioningRequest::class)
            // Step 1
            ->set('data.provider_type', 'custom')
            ->call('goToNextStep')
            
            // Step 2
            ->assertSet('data.provider_type', 'custom')
            ->set('data.custom_ip', '1.2.3.4')
            ->call('goToNextStep')
            
            // Step 3
            ->assertSet('data.custom_ip', '1.2.3.4')
            ->call('goToPreviousStep')
            
            // Back to Step 2
            ->assertSet('data.custom_ip', '1.2.3.4');
    }

    public function test_conditional_fields_appear_for_custom_vps()
    {
        Livewire::test(CreateProvisioningRequest::class)
            ->set('data.provider_type', 'hetzner')
            ->call('goToNextStep')
            ->assertSee('Hetzner Region')
            ->assertDontSee('Server IP Address')
            
            ->call('goToPreviousStep') // Back to step 1
            
            ->set('data.provider_type', 'custom')
            ->call('goToNextStep')
            ->assertSee('Server IP Address')
            ->assertDontSee('Hetzner Region');
    }
    
    public function test_full_wizard_submission_dispatches_job_and_creates_request()
    {
        Livewire::test(CreateProvisioningRequest::class)
            // Step 1
            ->set('data.provider_type', 'hetzner')
            ->call('goToNextStep')
            
            // Step 2
            ->set('data.hetzner_region', 'fsn1')
            ->set('data.hetzner_plan', 'cx11')
            ->call('goToNextStep')
            
            // Step 3
            ->set('data.web_server', 'nginx')
            ->call('goToNextStep')

            // Step 4
            ->set('data.application', 'wordpress')
            ->call('goToNextStep')

            // Step 5
            ->set('data.domain', 'livewire-test.com')
            ->set('data.www_enabled', true)
            ->call('goToNextStep')
            
            // Step 6
            ->set('data.wp_admin_email', 'admin@livewire-test.com')
            ->set('data.wp_site_title', 'LW Test')
            ->set('data.wp_language', 'en_US')
            ->call('goToNextStep')

            // Step 7
            ->set('data.confirmation', true)
            
            // Submit
            ->call('create')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('provisioning_requests', [
            'provider_type' => 'hetzner',
            'user_id' => $this->adminUser->id,
            'status' => 'pending',
        ]);
        
        Queue::assertPushed(ProvisioningJob::class);
    }
}