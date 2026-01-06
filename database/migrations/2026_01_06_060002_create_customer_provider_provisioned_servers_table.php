<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_provider_provisioned_servers')) {
            return;
        }

        Schema::create('customer_provider_provisioned_servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->onDelete('cascade')
                ->index('idx_cps_user_id');
            
            $table->unsignedBigInteger('my_provider_provisioning_request_id');
            $table->foreign('my_provider_provisioning_request_id')
                ->references('id')
                ->on('my_provider_provisioning_requests')
                ->onDelete('cascade')
                ->index('idx_cps_request_id');
            
            $table->unsignedBigInteger('server_provider_id');
            $table->foreign('server_provider_id')
                ->references('id')
                ->on('server_providers')
                ->onDelete('cascade')
                ->index('idx_cps_provider_id');
            
            $table->string('name');
            $table->string('provider');
            $table->string('provider_server_id');
            $table->string('ip_address');
            $table->string('region');
            $table->string('plan_slug');
            $table->text('ssh_private_key'); // Encrypted
            $table->text('ssh_public_key');
            $table->string('root_password'); // Encrypted
            $table->string('serveravatar_server_id')->nullable();
            $table->json('server_specs')->nullable();
            $table->enum('status', ['active', 'stopped', 'terminated', 'error']);
            $table->timestamps();
            
            $table->index(['user_id', 'provider'], 'idx_user_provider');
            $table->index(['provider', 'provider_server_id'], 'idx_provider_server');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('customer_provider_provisioned_servers')) {
            Schema::dropIfExists('customer_provider_provisioned_servers');
        }
    }
};