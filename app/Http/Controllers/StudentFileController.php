<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CrmAccess;
use App\Services\CrmPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Student photos and documents (/media/student-files/{student}/{sha256}).
 * Staff see the profile photo with any student page; documents and family photos
 * need permission for the full student record. A student sees only their own.
 */
class StudentFileController extends Controller
{
    public function show(Request $request, string $student, string $hash): Response
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $hash) === 1, 404);

        $staff = Auth::guard('web')->user();
        $own = Auth::guard('student')->user();
        $allowed = ($staff && $staff->canSignIn() && $this->staffMayOpen($staff, $student, $hash)) || ($own && $own->canSignIn() && hash_equals((string) $own->student_key, $student));
        abort_unless($allowed, 404);

        $file = DB::table('student_files')->where('student_key', $student)->where('hash', $hash)->first(['mime', 'name', 'content']);
        abort_if($file === null, 404);

        $image = in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true);
        $name = preg_replace('/[^\w.\- ]+/u', '_', $file->name ?: 'file') ?: 'file';

        return response($file->content, 200, [
            'Content-Type' => $image ? $file->mime : 'application/octet-stream',
            'Content-Disposition' => ($image ? 'inline' : 'attachment').'; filename="'.addcslashes($name, '"\\').'"',
            // The address changes whenever the file changes, so the browser may keep it.
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function staffMayOpen(User $staff, string $student, string $hash): bool
    {
        $access = new CrmAccess(new CrmPermissions($staff));
        if ($access->studentFull()) {
            return true;
        }
        if ($access->visibility('students') === 'none') {
            return false;
        }
        $data = json_decode((string) DB::table('students')->where('record_key', $student)->value('data'), true);

        return str_ends_with((string) ($data['uploads']['studentPhoto'] ?? ''), '/'.$hash);
    }
}
