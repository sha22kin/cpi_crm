<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Login accounts. Each row mirrors one record of the `roleUsers` collection
 * (name, email, role, active); only the password lives here alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('cpi_user_id', 191)->nullable()->unique()->after('id');
            $table->string('role', 64)->default('')->after('email');
            $table->boolean('active')->default(true)->after('role');
            $table->timestamp('password_set_at')->nullable()->after('password');
            $table->timestamp('last_login_at')->nullable()->after('password_set_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['cpi_user_id']);
            $table->dropColumn(['cpi_user_id', 'role', 'active', 'password_set_at', 'last_login_at']);
        });
    }
};
