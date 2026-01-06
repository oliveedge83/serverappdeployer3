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
        Schema::create('provisioned_servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('provider'); // hetzner, custom_vps, etc.
            $table->string('provider_server_id'); // ID returned by ServerAvatar
            $table->string('name');
            $table->string('ip_address')->nullable();
            $table->string('region');
            $table->string('size_slug');
            $table->string('os_version');
            $table->string('web_server'); // nginx, apache, openlitespeed, etc.
            $table->string('database_type'); // mysql, postgresql, etc.
            $table->string('status')->default('provisioning'); // provisioning, ready, failed, etc.
            $table->timestamp('last_status_synced_at')->nullable();
            $table->json('metadata')->nullable(); // extra data from ServerAvatar
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('provisioned_servers');
    }
};
