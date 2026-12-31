<?php

use App\Services\StudentRecords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Student logins and account control:
 *  - `student_accounts`: one login per student record (e-mail + password),
 *    signed in through the separate `student` guard at /student-panel;
 *  - `users.status` / `suspended_until`: staff accounts can be suspended or blocked;
 *  - `students.*_ref`: indexed copies of the fields that must not repeat
 *    (e-mail, mobile, registration no., roll, name + date of birth);
 *  - `owner_ref` on invoices and custody rows: the student they belong to,
 *    so one student's data is found without reading every row;
 *  - `student_files`: photos and documents, kept out of the student JSON so
 *    the portal does not download every picture on every page load.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('student_key', 191)->unique();
            $table->string('email', 191)->nullable()->unique();
            $table->string('name', 191)->default('');
            $table->string('password');
            $table->timestamp('password_set_at')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('suspended_until')->nullable();
            $table->string('created_by', 191)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('student_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('student_files', function (Blueprint $table) {
            $table->id();
            $table->string('student_key', 191)->index();
            $table->string('hash', 64);
            $table->string('mime', 100);
            $table->string('name', 191)->default('');
            $table->unsignedInteger('size')->default(0);
            $table->binary('content');
            $table->timestamps();
            $table->unique(['student_key', 'hash']);
        });
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement('ALTER TABLE student_files MODIFY content MEDIUMBLOB NOT NULL');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 16)->default('active')->after('active');
            $table->timestamp('suspended_until')->nullable()->after('status');
        });

        Schema::table('students', function (Blueprint $table) {
            foreach (StudentRecords::REF_COLUMNS as $column) {
                $table->string($column, 191)->nullable()->index();
            }
        });
        foreach (['invoices', 'custody_items', 'custody_events'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('owner_ref', 191)->nullable()->index();
            });
        }

        app(StudentRecords::class)->backfill();
    }

    public function down(): void
    {
        foreach (['invoices', 'custody_items', 'custody_events'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['owner_ref']);
                $table->dropColumn('owner_ref');
            });
        }
        Schema::table('students', function (Blueprint $table) {
            foreach (StudentRecords::REF_COLUMNS as $column) {
                $table->dropIndex([$column]);
                $table->dropColumn($column);
            }
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['status', 'suspended_until']);
        });
        Schema::dropIfExists('student_files');
        Schema::dropIfExists('student_password_reset_tokens');
        Schema::dropIfExists('student_accounts');
    }
};
