<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - `activity_log`: who changed what, written by the server;
 * - two-step sign-in (authenticator app) columns on `users`;
 * - permission rows of the two newest pages for the built-in roles, so the
 *   server knows them before a Super Admin next saves the matrix.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->index();
            $table->string('user_id', 191)->index();
            $table->string('user_name', 191)->default('');
            $table->string('role', 191)->default('');
            $table->string('ip', 45)->nullable();
            $table->string('action', 40);
            $table->string('data_key', 191)->index();
            $table->string('record_key', 191)->default('')->index();
            $table->string('label', 191)->default('');
            $table->text('changes')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->default(0);
        });

        $settings = config('crm.settings_table');
        $matrix = json_decode((string) DB::table($settings)->where('setting_key', 'roleMatrix')->value('value'), true);
        if (is_array($matrix)) {
            $before = $matrix;
            foreach (['admin', 'accounts', 'admission', 'teacher'] as $role) {
                foreach (['completed', 'disabledStudents'] as $page) {
                    if (isset($matrix[$role]) && ! isset($matrix[$role][$page])) {
                        $write = $role === 'admin';
                        $matrix[$role][$page] = ['view' => true, 'create' => $write, 'edit' => $write, 'delete' => false, 'export' => true];
                    }
                }
            }
            if ($matrix !== $before) {
                DB::table($settings)->where('setting_key', 'roleMatrix')->update(['value' => json_encode($matrix, JSON_FORCE_OBJECT)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_recovery', 'two_factor_confirmed_at', 'two_factor_last_step']));
    }
};
