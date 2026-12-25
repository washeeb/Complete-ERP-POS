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
        self::job($qpdf, $plain, fn (string $in, string $out) => ['inputFile' => $in, 'outputFile' => $out,
            'encrypt' => ['userPassword' => $password, 'ownerPassword' => Str::random(32), '256bit' => ['print' => 'full', 'modify' => 'none', 'extract' => 'n']]],
            function (Process $run, string $out) use ($locked) {
                // 3: done, with warnings about the PDF itself (older qpdf versions give some on generated PDFs).
                if (! in_array($run->getExitCode(), [0, 3], true) || ! is_file($out)) {
                    throw new \RuntimeException('qpdf: '.mb_substr(trim($run->getErrorOutput() ?: $run->getOutput()), 0, 300));
                }
                if (! copy($out, $locked)) {
                    throw new \RuntimeException('the locked PDF could not be saved');
                }
            });
    }

    /** What qpdf says about opening the file with this password: null when it does not open, else its report. (--show-encryption would answer without it.) */
    public static function opens(string $qpdf, string $file, string $password): ?string
    {
        return self::job($qpdf, $file, fn (string $in) => ['inputFile' => $in, 'password' => $password, 'check' => ''],
            fn (Process $run) => match (true) {
                in_array($run->getExitCode(), [0, 3], true) => $run->getOutput(),
                str_contains($run->getErrorOutput(), 'invalid password') => null,
                default => throw new \RuntimeException('qpdf: '.mb_substr(trim($run->getErrorOutput()), 0, 300)), // not an answer about the password
            });
    }

    /**
     * Runs one qpdf job in a temporary folder only this user can read, and deletes the folder. Ubuntu 26.04 lets qpdf touch
     * only .pdf and .json files in the temporary and home folders (AppArmor), so it cannot work in the app's own storage.
     */
    private static function job(string $qpdf, string $file, callable $job, callable $done): mixed
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'pdf-lock-'.Str::random(16);
        if (! mkdir($dir, 0700)) {
            throw new \RuntimeException('no temporary folder could be made');
        }
        [$in, $out, $args] = ["{$dir}/in.pdf", "{$dir}/out.pdf", "{$dir}/job.json"];
        try {
            if (! copy($file, $in)) {
                throw new \RuntimeException('the PDF could not be read');
            }
            file_put_contents($args, json_encode($job($in, $out), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $run = new Process([$qpdf, '--job-json-file='.$args]);
            $run->setTimeout(60)->run();

            return $done($run, $out);
        } finally {
            array_map(fn (string $f) => is_file($f) && unlink($f), [$in, $out, $args]);
            @rmdir($dir);
        }
    }
}
