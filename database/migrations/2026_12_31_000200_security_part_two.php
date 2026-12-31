<?php

use App\Services\StudentRecords;
use App\Support\Sealed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - `login_devices`: browsers each account has signed in from (new-device alerts);
 * - two-step sign-in for students;
 * - phone and NID numbers already stored are encrypted (App\Support\Sealed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_devices', function (Blueprint $table) {
            $table->id();
            $table->string('guard', 20);
            $table->unsignedBigInteger('account_id');
            $table->string('device_hash', 64);
            $table->string('ip', 45)->nullable();
            $table->string('agent', 250)->default('');
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->unique(['guard', 'account_id', 'device_hash']);
        });

        Schema::table('student_accounts', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->default(0);
        });

        $this->rewrite(fn (string $key, string $json) => Sealed::seal($key, $json));
    }

    public function down(): void
    {
        $this->rewrite(fn (string $key, string $json) => (string) Sealed::open($json));
        Schema::dropIfExists('login_devices');
        Schema::table('student_accounts', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_recovery', 'two_factor_confirmed_at', 'two_factor_last_step']));
    }

    private function rewrite(callable $change): void
    {
        DB::transaction(function () use ($change) {
            foreach (array_keys(config('crm.sealed')) as $key) {
                $table = config("crm.collections.$key.table");
                DB::table($table)->orderBy('id')->select(['id', 'data'])->chunkById(200, function ($rows) use ($table, $key, $change) {
                    foreach ($rows as $row) {
                        $new = $change($key, $row->data);
                        $update = $new === $row->data ? [] : ['data' => $new];
                        if ($key === 'students') {
                            $update['phone_ref'] = StudentRecords::refs(json_decode((string) Sealed::open($new), true) ?: [])['phone_ref'];
                        }
                        if ($update) {
                            DB::table($table)->where('id', $row->id)->update($update);
                        }
                    }
                });
            }
        });
    }
};
