<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One table per CPI CRM collection (see config/crm.php) plus app_settings.
 * Each record row keeps the record's full JSON in `data`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('crm.settings_table'), function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 191)->unique();
            $table->json('value');
            $table->timestamps();
        });

        foreach (config('crm.collections') as $collection) {
            Schema::create($collection['table'], function (Blueprint $table) {
                $table->id();
                $table->string('record_key', 191)->unique();
                $table->unsignedInteger('position')->default(0)->index();
                $table->json('data');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(config('crm.collections')) as $collection) {
            Schema::dropIfExists($collection['table']);
        }
        Schema::dropIfExists(config('crm.settings_table'));
    }
};
