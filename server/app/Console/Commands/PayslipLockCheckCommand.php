<?php

namespace App\Console\Commands;

use App\Support\PdfLock;
use App\Support\PdfOptions;
use Dompdf\Dompdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proves on this server that payslips sent by e-mail are locked: makes a test PDF the way payslips are made, locks it with
 * the same code, and checks that it opens with its password only and is AES-256. Changes nothing. Run by the packaging
 * tests for every way of installing, and by hand when "Send payslips" says the PDF cannot be locked.
 */
class PayslipLockCheckCommand extends Command
{
    protected $signature = 'erp:payslip-lock-check';

    protected $description = 'Check that this server can lock payslip PDFs with a password (qpdf)';

    public function handle(): int
    {
        $qpdf = PdfLock::qpdf();
        if (! $qpdf) {
            $this->error('qpdf does not run here, so payslips cannot be locked or e-mailed. Install qpdf (Ubuntu: apt install qpdf), or put its full path in ERP_QPDF in the .env file.');

            return self::FAILURE;
        }
        $disk = Storage::disk('local');
        $dir = 'payslips/check-'.Str::lower(Str::random(8));
        try {
            $disk->makeDirectory($dir);
            [$plain, $locked] = [$disk->path("{$dir}/open.pdf"), $disk->path("{$dir}/locked.pdf")];
            $pdf = new Dompdf(PdfOptions::make());
            $pdf->loadHtml('<h1>Payslip lock check</h1><p>GH₵ 1,234.56</p>', 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();
            file_put_contents($plain, $pdf->output());
            $password = 'Ɛsi "1" \\ '.Str::random(6); // letters, quotes and spaces a person may choose
            PdfLock::lock($qpdf, $plain, $locked, $password);
            $with = PdfLock::opens($qpdf, $locked, $password);
            $problem = match (true) {
                $with === null => 'the locked file does not open with its password',
                ! str_contains($with, 'AESv3') => 'the file is not locked with AES-256',
                PdfLock::opens($qpdf, $locked, '') !== null => 'the file opens without a password',
                PdfLock::opens($qpdf, $locked, 'wrong') !== null => 'the file opens with a wrong password',
                default => null,
            };
        } catch (Throwable $e) {
            $problem = $e->getMessage();
        } finally {
            $disk->deleteDirectory($dir);
        }
        if ($problem) {
            $this->error("Payslips cannot be locked on this server: {$problem}.");

            return self::FAILURE;
        }
        $this->info('Payslips are locked with AES-256 on this server: a test PDF opened with its password only.');

        return self::SUCCESS;
    }
}
