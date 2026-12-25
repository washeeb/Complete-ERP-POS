<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

/** Locks a PDF with a password (AES-256) through qpdf, which the installers add. Used for payslips sent by e-mail. */
final class PdfLock
{
    /** qpdf's path when it runs here, else null. */
    public static function qpdf(): ?string
    {
        $bin = (string) config('erp.qpdf', 'qpdf');
        try {
            $p = new Process([$bin, '--version']);
            $p->setTimeout(10)->run();

            return $p->isSuccessful() && str_contains($p->getOutput(), 'qpdf') ? $bin : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Writes a locked copy of $plain to $locked. The password goes to qpdf in a job file of its own (QPDFJob JSON), never on
     * its command line where others on the server could read it. (An @file of arguments is not read by the qpdf 11 that
     * Ubuntu ships; the job file is.)
     */
    public static function lock(string $qpdf, string $plain, string $locked, string $password): void
    {
        $args = $locked.'.json';
        try {
            file_put_contents($args, json_encode(['inputFile' => $plain, 'outputFile' => $locked,
                'encrypt' => ['userPassword' => $password, 'ownerPassword' => Str::random(32), '256bit' => ['print' => 'full', 'modify' => 'none', 'extract' => 'n']]],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $run = new Process([$qpdf, '--job-json-file='.$args]);
            $run->setTimeout(60)->run();
            // 3: done, with warnings about the PDF itself (older qpdf versions give some on generated PDFs).
            if (! in_array($run->getExitCode(), [0, 3], true) || ! is_file($locked)) {
                throw new \RuntimeException('qpdf: '.mb_substr(trim($run->getErrorOutput() ?: $run->getOutput()), 0, 300));
            }
        } finally {
            @unlink($args);
        }
    }

    /** What qpdf says about opening the file with this password: null when it does not open, else its report. (--show-encryption would answer without it.) */
    public static function opens(string $qpdf, string $file, string $password): ?string
    {
        $key = $file.'.key';
        try {
            file_put_contents($key, $password."\n");
            $run = new Process([$qpdf, '--password-file='.$key, '--check', $file]);
            $run->setTimeout(60)->run();

            return in_array($run->getExitCode(), [0, 3], true) ? $run->getOutput() : null;
        } finally {
            @unlink($key);
        }
    }
}
