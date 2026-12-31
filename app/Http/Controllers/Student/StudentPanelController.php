<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureStudentCanSignIn;
use App\Services\CrmConflict;
use App\Services\CrmStore;
use App\Services\StudentPanelData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Support\PasswordRules;
use App\Support\Sealed;
use Illuminate\View\View;

class StudentPanelController extends Controller
{
    public function show(Request $request, StudentPanelData $data): View|RedirectResponse
    {
        $account = Auth::guard('student')->user();
        $info = $data->forStudent($account->student_key);
        if ($info === null) {
            Auth::guard('student')->logout();

            return redirect()->route('student.login');
        }

        return view('student.panel', $info + ['account' => $account]);
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $account = Auth::guard('student')->user();
        $request->validateWithBag('password', [
            'current_password' => ['required', 'string', 'current_password:student'],
            'password' => [...PasswordRules::rules(), 'confirmed'],
        ]);
        $account->forceFill([
            'password' => $request->input('password'),
            'password_set_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
        // Other devices are signed out by EnsureStudentCanSignIn (the password changed); this one stays.
        $request->session()->put('student_pw', EnsureStudentCanSignIn::fingerprint($account));

        return redirect()->to(route('student.panel').'#password')->with('passwordChanged', true);
    }

    /**
     * The student's own profile photo. The image is decoded, resized and re-encoded as JPEG
     * (drops metadata and anything hidden in the file), then saved like a staff edit so the
     * staff portal sees it on its next sync.
     */
    public function uploadPhoto(Request $request, CrmStore $store): RedirectResponse
    {
        $back = redirect()->to(route('student.panel').'#profile');
        $request->validateWithBag('photo', [
            'photo' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=80,min_height=80,max_width=8000,max_height=8000'],
        ]);
        $jpeg = $this->normalisedJpeg($request->file('photo')->getRealPath());
        if ($jpeg === null) {
            return $back->withErrors(['photo' => 'unreadable'], 'photo');
        }
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode($jpeg);
        $key = Auth::guard('student')->user()->student_key;

        for ($try = 0; $try < 3; $try++) {
            $row = DB::table('students')->where('record_key', $key)->first(['position', 'data', 'revision']);
            // As objects: an empty {} must not come back as [].
            $data = $row ? json_decode(Sealed::open($row->data)) : null;
            if (! $data instanceof \stdClass) {
                return $back->withErrors(['photo' => 'missing'], 'photo');
            }
            $data->uploads = (object) ((array) ($data->uploads ?? []));
            $data->uploads->studentPhoto = $dataUrl;
            try {
                $store->apply([[
                    'key' => 'students',
                    'kind' => 'list',
                    'upsert' => [[$key, (int) $row->position, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $row->revision]],
                ]]);

                return $back->with('photoChanged', true);
            } catch (CrmConflict) {
                continue;   // staff saved this student at the same moment: read again and retry
            }
        }
        Log::warning('Student photo upload kept conflicting', ['student' => $key]);

        return $back->withErrors(['photo' => 'busy'], 'photo');
    }

    /** Square-ish 600px max JPEG, EXIF orientation applied; null if GD cannot read it. */
    private function normalisedJpeg(string $path): ?string
    {
        $bytes = @file_get_contents($path);
        $img = $bytes !== false ? @imagecreatefromstring($bytes) : false;
        if (! $img) {
            return null;
        }
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $rotate = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($rotate) {
                $img = imagerotate($img, $rotate, 0) ?: $img;
            }
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 600 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // transparent PNG -> white
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($out, null, 85);
        $jpeg = (string) ob_get_clean();

        return $jpeg !== '' ? $jpeg : null;
    }
}
