<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('my_custom_server_provisioned_servers')) {
            return;
        }

        Schema::create('my_custom_server_provisioned_servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->onDelete('cascade')
                ->index('idx_mcsps_user_id');
            
            $table->unsignedBigInteger('my_custom_server_provisioning_id');
            $table->foreign('my_custom_server_provisioning_id')
                ->references('id')
                ->on('my_custom_server_provisionings')
                ->onDelete('cascade')
                ->index('idx_mcsps_provisioning_id');
            
            // Server identification
            $table->string('server_name');
            $table->string('server_ip');
            $table->string('root_password')->nullable(); // Encrypted
            $table->integer('ssh_port')->default(22);
            
            // Server configuration
            $table->enum('web_server', ['nginx', 'apache2', 'openlitespeed', 'mern']);
            $table->enum('database_type', ['mysql', 'mariadb', 'mongodb']);
            $table->boolean('nodejs')->default(false);
            
            // Application details
            $table->string('application')->nullable();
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
            
            // SSH Keys
            $table->text('generated_ssh_private_key')->nullable(); // Encrypted
            $table->text('generated_ssh_public_key')->nullable();
            
            // ServerAvatar integration
            $table->string('serveravatar_server_id')->nullable();
            $table->json('serveravatar_response')->nullable();
            
            // Status tracking
            $table->enum('status', [
                'pending',
                'generating_ssh_keys',
                'ssh_keys_generated',
                'connecting_to_server',
                'installing_serveravatar',
                'serveravatar_installed',
                'installing_application',
                'active',
                'stopped',
                'terminated',
                'failed'
            ])->default('pending');
            $table->text('failure_reason')->nullable();
            $table->json('status_log')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            
            $table->timestamps();
            
            $table->index(['user_id', 'status'], 'idx_mcsps_user_status');
            $table->index(['status', 'created_at'], 'idx_mcsps_status_created');
            $table->index(['server_ip'], 'idx_mcsps_server_ip');
            $table->index(['domain'], 'idx_mcsps_domain');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('my_custom_server_provisioned_servers')) {
            Schema::dropIfExists('my_custom_server_provisioned_servers');
        }
    }
};
