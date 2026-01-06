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
        Schema::create('generated_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provisioning_request_id')->constrained()->cascadeOnDelete();
            $table->enum('credential_type', ['system_user', 'database_user', 'wp_admin', 'mautic_admin']);
            $table->text('username'); // Encrypted
            $table->text('password'); // Encrypted
            $table->json('additional_data')->nullable(); // Encrypted
            $table->timestamps();

            $table->index(['provisioning_request_id', 'credential_type'], 'gen_creds_prov_req_id_cred_type_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generated_credentials');
    }
};
