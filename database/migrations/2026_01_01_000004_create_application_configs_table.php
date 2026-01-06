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
        Schema::create('application_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provisioning_request_id')->constrained()->cascadeOnDelete();
            $table->string('framework');
            $table->string('domain');
            $table->boolean('www_enabled')->default(true);
            $table->unsignedBigInteger('server_id')->nullable();
            $table->unsignedBigInteger('application_id')->nullable();
            $table->json('additional_config')->nullable();
            $table->timestamps();

            $table->index(['provisioning_request_id', 'framework']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_configs');
    }
};
