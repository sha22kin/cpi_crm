<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use ZipArchive;

/** Refuses uploaded documents that are not what their name says, carry active content, or hold a virus. */
class FileCheck
{
    /** Programs and scripts that never belong in a student's documents. */
    private const PROGRAM = '/\.(exe|dll|com|scr|pif|bat|cmd|ps1|vbs|vbe|js|jse|wsf|wsh|hta|msi|jar|lnk|reg|php\d?|phtml|phar|sh|apk|html?|svg|docm|xlsm|pptm|dotm)$/i';

    private const MAX_UNPACKED = 200 * 1024 * 1024;

    /** @return string|null why the file is refused, or null when it is fine */
    public function problem(string $name, string $bytes, bool $antivirus = true): ?string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ok = match ($ext) {
            'pdf' => str_contains(substr($bytes, 0, 1024), '%PDF-'),
            'jpg', 'jpeg' => str_starts_with($bytes, "\xFF\xD8\xFF"),
            'png' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            'zip', 'docx' => str_starts_with($bytes, "PK\x03\x04"),
            'doc' => str_starts_with($bytes, "\xD0\xCF\x11\xE0"),
            default => false,
        };
        if (! $ok) {
            return 'type';
        }
        // "#4A" style name escapes are undone first, so they cannot hide a script.
        if ($ext === 'pdf' && preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia)\b#', preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($m) => chr(hexdec($m[1])), $bytes))) {
            return 'active';
        }
        // Macros in an old Word file ("_VBA_PROJECT", stored as UTF-16).
        if ($ext === 'doc' && str_contains($bytes, mb_convert_encoding('_VBA_PROJECT', 'UTF-16LE'))) {
            return 'active';
        }

        $path = tempnam(sys_get_temp_dir(), 'cpi');
        try {
            if ($path === false || file_put_contents($path, $bytes) !== strlen($bytes)) {
                return 'virus';                      // an antivirus program blocked the write
            }
            if (in_array($ext, ['zip', 'docx'], true) && ($why = $this->archiveProblem($path, $ext))) {
                return $why;
            }

            return $antivirus && $this->infected($path) ? 'virus' : null;
        } finally {
            if ($path !== false) {
                @unlink($path);
            }
        }
    }

    private function archiveProblem(string $path, string $ext): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return 'type';
        }
        $size = 0;
        $word = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $size += (int) ($entry['size'] ?? 0);
            $name = (string) ($entry['name'] ?? '');
            $word = $word || $name === 'word/document.xml';
            if (preg_match(self::PROGRAM, rtrim($name, " .\0")) || preg_match('#vbaProject\.bin$#i', $name)) {
                $zip->close();

                return 'active';
            }
        }
        $zip->close();

        return $size > self::MAX_UNPACKED || ($ext === 'docx' && ! $word) ? 'type' : null;
    }

    /** Antivirus program from CRM_VIRUS_SCANNER: Windows Defender (MpCmdRun.exe) or ClamAV (clamscan / clamdscan). */
    private function infected(string $path): bool
    {
        $scanner = (string) config('crm.virus_scanner');
        if ($scanner === '') {
            return false;
        }
        $defender = str_contains(strtolower(basename(str_replace('\\', '/', $scanner))), 'mpcmdrun');
        $code = null;
        $output = '';
        try {
            $process = new Process($defender
                ? [$scanner, '-Scan', '-ScanType', '3', '-File', $path, '-DisableRemediation']
                : [$scanner, '--no-summary', $path], null, getenv());   // (all of it: a web server's default is cut short)
            $process->setTimeout(30);
            $code = $process->run();
            $output = $process->getOutput().$process->getErrorOutput();
        } catch (\Throwable $e) {
            report($e);
        }
        // Defender also answers 2 when it could not scan at all; only a named threat counts.
        $found = $defender ? $code === 2 && preg_match('/Threat\s|found [1-9]\d* threat/i', $output) : $code === 1;
        if ($found || ! is_readable($path)) {
            return true;
        }
        if ($code !== 0) {
            // The scanner itself failed: the checks above still applied, so staff can go on working.
            Log::error('Virus scanner did not run', ['scanner' => $scanner, 'exit' => $code, 'output' => mb_substr($output, 0, 500)]);
        }

        return false;
    }
}
