<?php

namespace App\Domain\Hr;

use App\Domain\Branding\Branding;
use App\Domain\Messaging\Messenger;
use App\Domain\Messaging\Phone;
use App\Domain\Messaging\Templates;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Http\Controllers\PrintController;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipSend;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Support\PdfOptions;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Payslips sent when HR presses Send (a paid payroll; everyone, or the people ticked):
 *  - by e-mail, the person's payslip as a PDF locked with AES-256 (qpdf) by their own payslip password, or until they
 *    set one their date of birth (DDMMYYYY); the password is never in the message, only which one it is;
 *  - a WhatsApp (when set up) or SMS notice that it is ready, without amounts.
 * Each send is kept (payslip_sends) with how it went; the messages themselves go through the relay like any other.
 */
final class PayslipSender
{
    public const PERMISSIONS = ['payroll.prepare', 'payroll.pay'];

    public function __construct(private readonly Messenger $messenger, private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    public function allowed(Actor $actor): bool
    {
        return $actor->user && $this->authz->allowsAny($actor->user, self::PERMISSIONS);
    }

    /**
     * @param  list<string>|null  $payslipIds  the ones ticked (null: everyone in the payroll)
     * @return array{emailed: int, noticed: int, skipped: list<array{name: string, why: string}>}
     */
    public function send(Actor $actor, PayrollRun $run, ?array $payslipIds = null): array
    {
        if (! $this->allowed($actor)) {
            throw new AccessDenied;
        }
        if ($run->status !== 'paid') {
            throw new DomainException('Payslips are sent once the payroll is paid.');
        }
        $slips = Payslip::where('payroll_run_id', $run->id)->when($payslipIds !== null, fn ($q) => $q->whereIn('id', $payslipIds))->get();
        if ($slips->isEmpty()) {
            throw new DomainException('Tick the payslips to send.');
        }
        $tenant = Tenant::findOrFail($run->tenant_id);
        $mail = Templates::find($tenant->id, 'payslip', 'email');
        $wa = Templates::find($tenant->id, 'payslip', 'whatsapp');
        $sms = Templates::find($tenant->id, 'payslip', 'sms');
        $useWa = $wa?->is_active && $this->messenger->provider($tenant->id, 'whatsapp');
        // WhatsApp when it is set up, else SMS, as other messages: with no SMS provider yet the message is still kept, and the
        // sent list says "Not sent (no provider set up)", so HR sees what is missing.
        $notice = $useWa ? $wa : ($sms?->is_active ? $sms : null);
        $qpdf = $mail?->is_active ? self::qpdf() : null;
        $people = Employee::whereIn('id', $slips->pluck('employee_id'))->get()->keyBy('id');
        $year = PayslipList::yearSoFar($run, $slips->pluck('employee_id')->all());
        $month = $run->period_start->format('F Y');
        $tally = ['emailed' => 0, 'noticed' => 0, 'skipped' => []];

        // Lock each PDF before the transaction (dompdf and qpdf take a moment each); only the locked file is kept.
        $files = [];
        foreach ($slips as $p) {
            $e = $people[$p->employee_id] ?? null;
            [$password, $kind] = $e ? self::password($e) : [null, null];
            if ($e && $qpdf && $password && filter_var((string) $e->email, FILTER_VALIDATE_EMAIL)) {
                try {
                    $files[$p->id] = [$this->lockedPdf($run, $p, $year[$p->employee_id] ?? null, $password, $qpdf), $kind];
                } catch (Throwable $x) {
                    report($x);
                    $files[$p->id] = [null, $kind, mb_substr($x->getMessage(), 0, 90)];
                }
            }
        }

        $this->recorder->transaction(function () use ($actor, $run, $slips, $people, $tenant, $mail, $notice, $qpdf, $files, $month, &$tally) {
            foreach ($slips as $p) {
                $e = $people[$p->employee_id] ?? null;
                if (! $e) {
                    continue;
                }
                $company = PrintController::companyOf($tenant->id, $p->branch_id);
                $name = Str::before(trim($e->name), ' ') ?: $e->name;
                $vars = ['company' => ($company['trading_name'] ?? null) ?: $company['name'], 'name' => $name, 'month' => $month];
                [$path, $kind, $failed] = ($files[$p->id] ?? [null, self::password($e)[1]]) + [2 => null];
                $row = ['tenant_id' => $tenant->id, 'payroll_run_id' => $run->id, 'payslip_id' => $p->id, 'employee_id' => $e->id, 'sent_by_name' => mb_substr($actor->name, 0, 120),
                    'password_kind' => $kind, 'email_status' => 'skipped', 'notice_status' => 'skipped'];
                $email = filter_var((string) $e->email, FILTER_VALIDATE_EMAIL) ? (string) $e->email : null;
                $why = match (true) {
                    ! $mail?->is_active => 'Payslips by e-mail are switched off (Messaging → Templates)',
                    ! $email => 'No e-mail address',
                    ! $qpdf => 'qpdf is not installed on the server, so the PDF cannot be locked',
                    $kind === null => 'No payslip password and no date of birth',
                    $path === null => mb_substr('The PDF could not be made'.($failed ? ": {$failed}" : ''), 0, 120),
                    default => null,
                };
                if ($why === null) {
                    [$subject, $body, $params] = Templates::render($mail, $vars + ['password_hint' => $kind === 'own' ? 'the payslip password you set' : 'your date of birth as DDMMYYYY (for example 14031990)']);
                    $m = $this->messenger->queue($tenant->id, 'email', $email, $body, $subject, $params, 'payslip', $run->number, $actor->name,
                        $path, 'Payslip-'.$run->period_start->format('Y-m').'.pdf');
                    $row += ['email_to' => $email, 'email_message_id' => $m?->id];
                    $row['email_status'] = $m ? 'queued' : 'skipped';
                    $tally['emailed'] += $m ? 1 : 0;
                } else {
                    $row['email_note'] = $why;
                }
                $phone = $e->phone && Phone::looksValid((string) $e->phone) ? (string) $e->phone : null;
                if ($notice && $phone) {
                    [, $body, $params] = Templates::render($notice, $vars + ['how' => $row['email_status'] === 'queued' ? 'It is in your e-mail.'
                        : ($e->user_id ? 'See it in ZionEX under My leave & payslips.' : 'Ask HR for your copy.')]);
                    $m = $this->messenger->queue($tenant->id, $notice->channel, $phone, $body, null, $params, $notice->whatsapp_template ?: 'payslip', $run->number, $actor->name);
                    $row += ['notice_channel' => $notice->channel, 'notice_to' => mb_substr($phone, 0, 40), 'notice_message_id' => $m?->id];
                    $row['notice_status'] = $m ? 'queued' : 'skipped';
                    $tally['noticed'] += $m ? 1 : 0;
                } else {
                    $row['notice_note'] = ! $notice ? 'Payslip messages are switched off (Messaging → Templates)' : 'No phone number';
                }
                PayslipSend::create($row);
                if ($row['email_status'] !== 'queued' && $row['notice_status'] !== 'queued') {
                    $tally['skipped'][] = ['name' => $e->name, 'why' => $row['email_note'] ?? $row['notice_note']];
                }
            }
            $this->recorder->audit->record($actor, 'payroll.payslips_sent', $run, ['emailed' => [null, $tally['emailed']], 'notices' => [null, $tally['noticed']],
                'not_sent' => [null, count($tally['skipped'])]]);
            $this->recorder->outbox->publishRaw($actor, 'payroll_run', $run->id, 1, 'payroll.payslips_sent', ['emailed' => $tally['emailed'], 'noticed' => $tally['noticed']]);
        });

        return $tally;
    }

    /**
     * The password that opens the person's PDF: theirs, else their date of birth (DDMMYYYY).
     *
     * @return array{0: ?string, 1: 'own'|'birth'|null}
     */
    public static function password(Employee $e): array
    {
        if ((string) $e->payslip_password !== '') {
            return [(string) $e->payslip_password, 'own'];
        }

        return $e->date_of_birth ? [$e->date_of_birth->format('dmY'), 'birth'] : [null, null];
    }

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

    /** The payslip as a PDF on the private disk, locked (AES-256) by the password; the unlocked copy never stays. */
    private function lockedPdf(PayrollRun $run, Payslip $p, ?array $year, string $password, string $qpdf): string
    {
        $tenant = Tenant::findOrFail($run->tenant_id);
        $company = PrintController::companyOf($tenant->id, $p->branch_id);
        $html = view('print.payslip-pdf', ['run' => $run, 'p' => $p, 'company' => $company, 'brand' => Branding::forTenant($tenant, $company['industry_id'], $company['branch_id']),
            'logo' => Branding::logoDataUri($tenant->id, industryId: $company['industry_id'], branchId: $company['branch_id']), 'year' => $year, 'y' => $year,
            'currency' => $tenant->currency_code])->render();
        $pdf = new Dompdf(PdfOptions::make());
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $dir = "payslips/{$run->id}";
        Storage::disk('local')->makeDirectory($dir);
        $plain = Storage::disk('local')->path("{$dir}/{$p->id}.open.pdf");
        $locked = "{$dir}/{$p->id}.pdf";
        file_put_contents($plain, $pdf->output());
        try {
            // The password goes to qpdf in a job file of its own (QPDFJob JSON), never on its command line where others on the
            // server could read it. (An @file of arguments is not read by the qpdf 11 that Ubuntu ships; the job file is.)
            $args = Storage::disk('local')->path("{$dir}/{$p->id}.json");
            file_put_contents($args, json_encode(['inputFile' => $plain, 'outputFile' => Storage::disk('local')->path($locked),
                'encrypt' => ['userPassword' => $password, 'ownerPassword' => Str::random(32), '256bit' => ['print' => 'full', 'modify' => 'none', 'extract' => 'n']]],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $run = new Process([$qpdf, '--job-json-file='.$args]);
            $run->setTimeout(60)->run();
            // 3: done, with warnings about the PDF itself (older qpdf versions give some on generated PDFs).
            if (! in_array($run->getExitCode(), [0, 3], true) || ! is_file(Storage::disk('local')->path($locked))) {
                throw new \RuntimeException('qpdf: '.mb_substr(trim($run->getErrorOutput() ?: $run->getOutput()), 0, 300));
            }
        } finally {
            @unlink($plain);
            @unlink($args ?? '');
        }

        return $locked;
    }
}
