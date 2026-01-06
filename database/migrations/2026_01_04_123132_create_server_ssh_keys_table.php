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
        Schema::create('server_ssh_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provisioned_server_id')->constrained()->onDelete('cascade');
            $table->text('public_key');
            $table->text('private_key'); // Will be encrypted
            $table->string('fingerprint')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('server_ssh_keys');
    }
};
