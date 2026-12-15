<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-user editing:
 *  - `revision` on every record / setting (a save must name the revision it
 *    started from, otherwise someone else changed it in between);
 *  - `unique_ref` keeps invoice numbers and student ST IDs unique;
 *  - `link_ref` indexes payment → invoice for the overpayment check;
 *  - `crm_tombstones` lets open pages learn about deletions;
 *  - `crm_meta.revision` is the global change counter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_meta', function (Blueprint $table) {
            $table->string('meta_key', 64)->primary();
            $table->unsignedBigInteger('value')->default(0);
        });
        DB::table('crm_meta')->insert(['meta_key' => 'revision', 'value' => 0]);

        Schema::create('crm_tombstones', function (Blueprint $table) {
            $table->id();
            $table->string('data_key', 191);
            $table->string('record_key', 191)->default('');
            $table->unsignedBigInteger('revision')->index();
        });

        Schema::table(config('crm.settings_table'), function (Blueprint $table) {
            $table->unsignedBigInteger('revision')->default(0)->index();
        });

        foreach (config('crm.collections') as $collection) {
            Schema::table($collection['table'], function (Blueprint $table) {
                $table->unsignedBigInteger('revision')->default(0)->index();
                $table->string('unique_ref', 191)->nullable();
                $table->string('link_ref', 191)->nullable()->index();
            });

            $this->backfill($collection);

            Schema::table($collection['table'], function (Blueprint $table) {
                $table->unique('unique_ref');
            });
        }
    }

    private function backfill(array $collection): void
    {
        $unique = $collection['unique'] ?? null;
        $link = $collection['link'] ?? null;
        if (! $unique && ! $link) {
            return;
        }

        $seen = [];
        DB::table($collection['table'])->orderBy('id')->select(['id', 'data'])
            ->chunkById(500, function ($rows) use ($collection, $unique, $link, &$seen) {
                foreach ($rows as $row) {
                    $data = json_decode($row->data, true) ?: [];
                    $update = [];
                    if ($unique) {
                        $ref = trim((string) ($data[$unique] ?? ''));
                        if ($ref !== '' && isset($seen[strtoupper($ref)])) {
                            Log::warning("Duplicate {$unique} '{$ref}' in {$collection['table']} row {$row->id}; not indexed.");
                            $ref = '';
                        }
                        if ($ref !== '') {
                            $seen[strtoupper($ref)] = true;
                            $update['unique_ref'] = strtoupper($ref);
                        }
                    }
                    if ($link && isset($data[$link]) && $data[$link] !== '') {
                        $update['link_ref'] = (string) $data[$link];
                    }
                    if ($update) {
                        DB::table($collection['table'])->where('id', $row->id)->update($update);
                    }
                }
            });
    }

    public function down(): void
    {
        foreach (config('crm.collections') as $collection) {
            Schema::table($collection['table'], function (Blueprint $table) {
                $table->dropUnique(['unique_ref']);
                $table->dropIndex(['link_ref']);
                $table->dropIndex(['revision']);
                $table->dropColumn(['revision', 'unique_ref', 'link_ref']);
            });
        }
        Schema::table(config('crm.settings_table'), function (Blueprint $table) {
            $table->dropIndex(['revision']);
            $table->dropColumn('revision');
        });
        Schema::dropIfExists('crm_tombstones');
        Schema::dropIfExists('crm_meta');
    }
};
