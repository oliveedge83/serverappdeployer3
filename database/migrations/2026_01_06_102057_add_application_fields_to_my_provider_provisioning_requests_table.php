<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('my_provider_provisioning_requests', function (Blueprint $table) {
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
        });
    }

    public function down(): void
    {
        Schema::table('my_provider_provisioning_requests', function (Blueprint $table) {
            $table->dropColumn([
                'application',
                'application_id',
                'domain',
                'www_enabled',
                'site_language',
                'timezone',
                'application_name',
                'php_version',
                'app_system_user',
                'app_system_password',
                'database_name',
                'database_user',
                'database_password',
                'wp_admin_email',
                'wp_admin_user',
                'wp_admin_password',
                'wp_site_title',
                'wp_lscache',
                'additional_app_config',
            ]);
        });
    }
};
