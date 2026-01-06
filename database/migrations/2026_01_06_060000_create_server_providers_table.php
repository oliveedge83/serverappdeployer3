<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name'); // User-defined name
            $table->enum('provider', ['linode', 'hetzner', 'vultr', 'digitalocean']);
            $table->text('api_key')->nullable(); // Encrypted
            $table->text('api_secret')->nullable(); // Encrypted (for providers that need it)
            $table->boolean('is_validated')->default(false);
            $table->timestamp('last_validated_at')->nullable();
            $table->json('validation_response')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->index(['user_id', 'provider']);
            $table->unique(['user_id', 'provider', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_providers');
    }
};