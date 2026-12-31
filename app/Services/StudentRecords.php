<?php

namespace App\Services;

use App\Models\StudentAccount;
use App\Models\User;
use App\Support\Sealed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Server-side rules for the `students` collection, applied inside the same
 * transaction as every save (CrmStore::apply):
 *
 *  - who added the student (`createdBy`) is written by the server and cannot be changed;
 *  - the same student cannot be added twice (same e-mail, mobile, registration
 *    no., roll, or name + date of birth);
 *  - photos and documents are moved into `student_files`; the record keeps a link;
 *  - each student with an e-mail gets a login account (`student_accounts`).
 */
class StudentRecords
{
    public const REF_COLUMNS = ['email_ref', 'phone_ref', 'reg_ref', 'roll_ref', 'namedob_ref'];

    public const PHOTO_SLOTS = ['studentPhoto', 'fatherPhoto', 'motherPhoto', 'guardianPhoto'];

    private const MAX_PHOTO_BYTES = 2 * 1024 * 1024;

    private const MAX_DOCUMENT_BYTES = 1024 * 1024;

    private const DOCUMENT_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'zip' => 'application/zip',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public const FILE_URL_PREFIX = '/media/student-files/';

    /** Fields that must not repeat, normalised (null = not given). */
    public static function refs(array $data): array
    {
        $profile = is_array($data['profile'] ?? null) ? $data['profile'] : [];
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $phone = preg_replace('/\D+/', '', strtr((string) ($data['phone'] ?? ''), self::BANGLA_DIGITS));
        if (strlen($phone) >= 10) {
            $phone = substr($phone, -10);          // 01XXXXXXXXX, +8801XXXXXXXXX → same number
        } else {
            $phone = '';
        }
        $name = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($data['name'] ?? ''))));
        $dob = trim((string) ($profile['dob'] ?? ''));

        $cut = fn (string $v) => $v === '' ? null : mb_substr($v, 0, 191);

        return [
            'email_ref' => $cut(filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ''),
            'phone_ref' => $phone === '' ? null : Sealed::blind($phone),
            'reg_ref' => $cut(mb_strtoupper(trim((string) ($data['reg'] ?? '')))),
            'roll_ref' => $cut(mb_strtoupper(trim((string) ($data['roll'] ?? '')))),
            'namedob_ref' => $name !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) ? $cut($name.'|'.$dob) : null,
        ];
    }

    private const BANGLA_DIGITS = [
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
        '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
    ];

    /**
     * Rewrites the students op before it is checked and written:
     * server-owned fields, file links and the duplicate-check refs.
     */
    public function prepare(array $op, ?User $actor): array
    {
        $current = $this->currentRows(array_keys($op['upsert']));
        foreach ($op['upsert'] as $rk => $u) {
            $rk = (string) $rk;
            $data = json_decode($u['data'], true);
            if (! is_array($data)) {
                continue;
            }
            $before = isset($current[$rk]) ? (json_decode($current[$rk]->data, true) ?: []) : null;

            if (! $op['replace']) {
                if ($before === null) {
                    if ($actor) {
                        $data['createdBy'] = [
                            'id' => (string) $actor->cpi_user_id,
                            'name' => (string) $actor->name,
                            'role' => (string) $actor->role,
                            'at' => now()->toIso8601String(),
                        ];
                    }
                } elseif (isset($before['createdBy'])) {
                    $data['createdBy'] = $before['createdBy'];
                } else {
                    unset($data['createdBy']);
                }
            }

            $data = $this->storeFiles($rk, $data);
            $json = $this->withServerFields($u['data'], $data);
            $op['upsert'][$rk]['data'] = $json === $u['data'] ? $u['data'] : $json;
            $op['upsert'][$rk]['refs'] = self::refs($data);
            $op['upsert'][$rk]['oldRefs'] = isset($current[$rk])
                ? array_map(fn ($c) => $current[$rk]->{$c}, array_combine(self::REF_COLUMNS, self::REF_COLUMNS))
                : null;
            if ($op['upsert'][$rk]['data'] !== $u['data']) {
                $op['rewritten'] = true;
            }
        }

        return $op;
    }

    /**
     * $json with only the fields the server owns replaced. The rest is decoded as objects,
     * so an empty `{}` (discounts, results) is not stored back as `[]`, which the page could not fill again.
     */
    private function withServerFields(string $json, array $data): string
    {
        $record = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (isset($data['createdBy'])) {
            $record->createdBy = $data['createdBy'];
        } else {
            unset($record->createdBy);
        }
        if (array_key_exists('uploads', $data)) {
            $record->uploads = is_array($data['uploads']) ? (object) $data['uploads'] : $data['uploads'];
        }

        return json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    }

    /** Throws when a new or changed value is already used by another student. */
    public function checkDuplicates(array $op): void
    {
        if ($op['replace'] || ! $op['upsert']) {
            return;
        }
        $inThisSave = array_map('strval', [...array_keys($op['upsert']), ...array_keys($op['delete'])]);
        $seen = [];
        foreach ($op['upsert'] as $rk => $u) {
            foreach ($u['refs'] ?? [] as $column => $value) {
                if ($value === null) {
                    continue;
                }
                // Unchanged values are not re-checked, so records saved before this rule can still be edited.
                if (($u['oldRefs'][$column] ?? null) === $value) {
                    $seen[$column][$value] = true;

                    continue;
                }
                $taken = isset($seen[$column][$value]) || DB::table('students')
                    ->where($column, $value)
                    ->whereNotIn('record_key', $inThisSave)
                    ->exists();
                if ($taken) {
                    throw new CrmConflict('duplicate_student', [substr($column, 0, -4)]);
                }
                $seen[$column][$value] = true;
            }
        }
    }

    /** Keep login accounts in step with the student records just written. */
    public function syncAccounts(array $op): void
    {
        if ($op['replace']) {
            $this->syncAllAccounts();

            return;
        }
        $deleted = array_map('strval', array_keys($op['delete']));
        if ($deleted) {
            StudentAccount::whereIn('student_key', $deleted)->delete();
            DB::table('student_files')->whereIn('student_key', $deleted)->delete();
        }
        foreach ($op['upsert'] as $rk => $u) {
            $data = json_decode($u['data'], true);
            if (is_array($data)) {
                $this->syncAccount((string) $rk, $data);
            }
        }
    }

    private function syncAllAccounts(): void
    {
        $keys = [];
        DB::table('students')->orderBy('id')->select(['id', 'record_key', 'data'])->chunkById(500, function ($rows) use (&$keys) {
            foreach ($rows as $row) {
                $keys[] = $row->record_key;
                $data = json_decode(Sealed::open($row->data), true);
                if (is_array($data)) {
                    $this->syncAccount($row->record_key, $data);
                }
            }
        });
        StudentAccount::whereNotIn('student_key', $keys)->delete();
        DB::table('student_files')->whereNotIn('student_key', $keys)->delete();
    }

    private function syncAccount(string $key, array $data): void
    {
        $email = self::refs($data)['email_ref'];
        $account = StudentAccount::firstWhere('student_key', $key);
        if ($email !== null && StudentAccount::where('email', $email)->where('student_key', '!=', $key)->exists()) {
            Log::warning("Student {$key}: e-mail {$email} already belongs to another student account; login not created.");
            $email = null;
        }
        if (! $account && $email === null) {
            return;
        }
        $account ??= new StudentAccount([
            'student_key' => $key,
            // Unusable until the student or staff sets a password.
            'password' => Str::random(64),
            'created_by' => (string) ($data['createdBy']['id'] ?? ''),
        ]);
        if ($account->exists && $account->email !== $email) {
            // A changed e-mail ends sign-ins and pending reset links made for the old one.
            DB::table('student_password_reset_tokens')->where('email', (string) $account->email)->delete();
            $account->remember_token = null;
        }
        $account->forceFill([
            'student_key' => $key,
            'email' => $email,
            'name' => mb_substr(trim((string) ($data['name'] ?? '')), 0, 190),
        ])->save();
    }

    // ------------------------------------------------------------------ files

    private function storeFiles(string $rk, array $data): array
    {
        if (! isset($data['uploads']) || ! is_array($data['uploads'])) {
            return $data;
        }
        $uploads = $data['uploads'];
        foreach (self::PHOTO_SLOTS as $slot) {
            if (! array_key_exists($slot, $uploads)) {
                continue;
            }
            $url = $this->storePhoto($rk, $uploads[$slot]);
            if ($url === null) {
                unset($uploads[$slot]);
            } else {
                $uploads[$slot] = $url;
            }
        }
        if (array_key_exists('documentFile', $uploads)) {
            $doc = $this->storeDocument($rk, $uploads['documentFile']);
            if ($doc === null) {
                unset($uploads['documentFile']);
            } else {
                $uploads['documentFile'] = $doc;
            }
        }
        foreach (array_keys($uploads) as $slot) {
            if (! in_array($slot, [...self::PHOTO_SLOTS, 'documentFile'], true)) {
                unset($uploads[$slot]);
            }
        }
        $data['uploads'] = $uploads;

        return $data;
    }

    private function storePhoto(string $rk, mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        if ($this->isOwnFileUrl($rk, $value)) {
            return $value;
        }
        if (! preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#', $value, $m)) {
            return null;
        }
        $bytes = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_PHOTO_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return $this->put($rk, $bytes, $mime, '');
    }

    private function storeDocument(string $rk, mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $name = mb_substr(basename(str_replace('\\', '/', trim((string) ($value['name'] ?? 'document')))), 0, 150) ?: 'document';
        $data = $value['data'] ?? null;
        if (is_string($data) && $this->isOwnFileUrl($rk, $data)) {
            return ['name' => $name, 'size' => (int) ($value['size'] ?? 0), 'type' => (string) ($value['type'] ?? ''), 'data' => $data];
        }
        if (! is_string($data) || ! preg_match('#^data:[^;,]*(;[^,]*)?;base64,([A-Za-z0-9+/=\s]+)$#', $data, $m)) {
            return null;
        }
        $bytes = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_DOCUMENT_BYTES) {
            return null;
        }
        $mime = self::DOCUMENT_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? 'application/octet-stream';

        return ['name' => $name, 'size' => strlen($bytes), 'type' => $mime, 'data' => $this->put($rk, $bytes, $mime, $name)];
    }

    private function put(string $rk, string $bytes, string $mime, string $name): string
    {
        $hash = hash('sha256', $bytes);
        $exists = DB::table('student_files')->where('student_key', $rk)->where('hash', $hash)->exists();
        if (! $exists) {
            DB::table('student_files')->insert([
                'student_key' => $rk, 'hash' => $hash, 'mime' => $mime, 'name' => $name,
                'size' => strlen($bytes), 'content' => $bytes, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return self::fileUrl($rk, $hash);
    }

    public static function fileUrl(string $rk, string $hash): string
    {
        return self::FILE_URL_PREFIX.rawurlencode($rk).'/'.$hash;
    }

    private function isOwnFileUrl(string $rk, string $value): bool
    {
        return preg_match('#^'.preg_quote(self::FILE_URL_PREFIX.rawurlencode($rk).'/', '#').'([a-f0-9]{64})$#', $value, $m) === 1
            && DB::table('student_files')->where('student_key', $rk)->where('hash', $m[1])->exists();
    }

    /** Files no longer linked from the record (replaced photos). */
    public function pruneFiles(array $op): void
    {
        foreach ($op['upsert'] as $rk => $u) {
            preg_match_all('#'.preg_quote(self::FILE_URL_PREFIX, '#').'[^/"]+/([a-f0-9]{64})#', $u['data'], $m);
            $keep = $m[1] ?? [];
            DB::table('student_files')->where('student_key', (string) $rk)->whereNotIn('hash', $keep ?: [''])->delete();
        }
    }

    // --------------------------------------------------------------- backfill

    /** One-time: refs, owner links, files and accounts for data saved before these rules. */
    public function backfill(): void
    {
        DB::table('students')->orderBy('id')->select(['id', 'record_key', 'data'])->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $row->data = Sealed::open($row->data);
                $data = json_decode($row->data, true);
                if (! is_array($data)) {
                    continue;
                }
                $data = $this->storeFiles($row->record_key, $data);
                $json = $this->withServerFields($row->data, $data);
                $update = self::refs($data);
                if ($json !== $row->data) {
                    $update['data'] = Sealed::seal('students', $json);
                }
                DB::table('students')->where('id', $row->id)->update($update);
            }
        });

        foreach (['invoices', 'custody_items', 'custody_events'] as $table) {
            DB::table($table)->orderBy('id')->select(['id', 'data'])->chunkById(500, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    $owner = (string) ((json_decode($row->data, true) ?: [])['studentId'] ?? '');
                    if ($owner !== '') {
                        DB::table($table)->where('id', $row->id)->update(['owner_ref' => mb_substr($owner, 0, 191)]);
                    }
                }
            });
        }

        $this->syncAllAccounts();
    }

    /** @return array<string, object> */
    private function currentRows(array $keys): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('strval', $keys))), 500) as $chunk) {
            foreach (DB::table('students')->whereIn('record_key', $chunk)->get(['record_key', 'data', ...self::REF_COLUMNS]) as $row) {
                $row->data = Sealed::open($row->data);
                $out[$row->record_key] = $row;
            }
        }

        return $out;
    }
}
