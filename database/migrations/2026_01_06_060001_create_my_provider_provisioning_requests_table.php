<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('my_provider_provisioning_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('server_provider_id')->constrained()->onDelete('cascade');
            $table->string('server_name');
            $table->string('provider'); // linode, hetzner, vultr, digitalocean
            $table->string('region');
            $table->string('plan_slug');
            $table->string('image')->default('ubuntu-24.04');
            $table->string('root_password')->nullable(); // For Linode (user provided)
            $table->enum('web_server', ['nginx', 'apache', 'openlitespeed']);
            $table->enum('database_type', ['mysql', 'postgresql']);
            $table->boolean('nodejs')->default(false);
            $table->json('ssh_keys')->nullable(); // Array of SSH key IDs from provider
            
            // Application-specific fields
            $table->string('application')->nullable(); // wordpress, wordpress_recipe, custom, etc.
            $table->string('application_id')->nullable(); // For cloning recipes
            $table->string('domain')->nullable();
            $table->boolean('www_enabled')->default(true);
            $table->string('site_language')->nullable();
            $table->string('timezone')->nullable();
            
            // Credentials
            $table->string('application_name')->nullable();
            $table->string('php_version')->default('8.2');
            $table->string('app_system_user')->nullable();
            $table->string('app_system_password')->nullable(); // Encrypted
            $table->string('database_name')->nullable();
            $table->string('database_user')->nullable();
            $table->string('database_password')->nullable(); // Encrypted
            
            // WordPress-specific
            $table->string('wp_admin_email')->nullable();
            $table->string('wp_admin_user')->nullable();
            $table->string('wp_admin_password')->nullable(); // Encrypted
            $table->string('wp_site_title')->nullable();
            $table->boolean('wp_lscache')->default(false);
            
            // Other application-specific fields
            $table->json('additional_app_config')->nullable(); // Store additional app-specific config
            
            // ServerAvatar and provisioning fields
            $table->json('provider_response')->nullable(); // Store provider API response
            $table->string('provider_server_id')->nullable();
            $table->string('server_ip')->nullable();
            $table->string('extracted_root_password')->nullable(); // Encrypted
            $table->text('generated_ssh_private_key')->nullable(); // Encrypted
            $table->text('generated_ssh_public_key')->nullable();
            $table->string('serveravatar_server_id')->nullable();
            $table->json('serveravatar_response')->nullable();
            
            $table->enum('status', [
                'pending',
                'creating_server',
                'server_created',
                'setting_up_ssh',
                'ssh_configured',
                'installing_serveravatar',
                'serveravatar_installed',
                'installing_application',
                'completed',
                'failed'
            ])->default('pending');
            $table->text('failure_reason')->nullable();
            $table->json('status_log')->nullable(); // Track progress
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            
            $table->index(['user_id', 'status']);
            $table->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('my_provider_provisioning_requests');
    }
};
