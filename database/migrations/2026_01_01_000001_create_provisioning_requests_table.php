<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('provisioning_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('organization_id');
            $table->enum('status', ['pending', 'server_creating', 'server_ready', 'app_deploying', 'app_active', 'failed'])->default('pending');
            $table->enum('provider_type', ['hetzner', 'custom'])->nullable();
            $table->unsignedBigInteger('server_id')->nullable();
            $table->unsignedBigInteger('application_id')->nullable();
            $table->longText('request_data'); // Encrypted
            $table->longText('response_data')->nullable(); // Encrypted
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('status');
            $table->index('provider_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('provisioning_requests');
    }
};
