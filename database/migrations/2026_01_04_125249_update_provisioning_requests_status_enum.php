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
        Schema::table('provisioning_requests', function (Blueprint $table) {
            $table->enum('status', [
                'pending',
                'ssh_key_generating',
                'server_creating',
                'server_ready',
                'app_deploying',
                'app_active',
                'failed'
            ])->default('pending')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('provisioning_requests', function (Blueprint $table) {
            $table->enum('status', [
                'pending',
                'server_creating',
                'server_ready',
                'app_deploying',
                'app_active',
                'failed'
            ])->default('pending')->change();
        });
    }
};
