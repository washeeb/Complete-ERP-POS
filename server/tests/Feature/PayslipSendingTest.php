<?php

use App\Domain\Hr\HrService;
use App\Domain\Hr\PayrollService;
use App\Domain\Hr\PayslipSender;
use App\Domain\Support\AccessDenied;
use App\Models\Account;
use App\Models\Employee;
use App\Models\Message;
use App\Models\MessageProvider;
use App\Models\PayslipSend;
use App\Models\Till;
use App\Security\ScopeType;
use App\Support\PdfLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

// Payslips by e-mail (a PDF locked with AES-256 by the person's own payslip password, else their date of birth) and a
// WhatsApp / SMS notice without amounts, when HR presses Send on a paid payroll (HR part 4; free).
beforeEach(function () {
    config(['erp.qpdf' => env('ERP_QPDF', 'qpdf')]);
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $till = Till::where('branch_id', $this->hq->id)->first();
    $this->cashier = withMfa(staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, $till->id));
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->fm = staff($this->owner, 'kwame', 5, 'finance_manager');
    $this->y = now()->year + 1;
    $hr = app(HrService::class);
    $mk = fn (string $name, array $extra) => $hr->saveEmployee(actorFor($this->hrm), new Employee, $extra + ['name' => $name, 'branch_id' => $this->hq->id,
        'hire_date' => "{$this->y}-01-01", 'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 250000]);
    $this->esi = $mk('Esi Cashier', ['user_id' => $this->cashier->id, 'email' => 'esi@example.test', 'phone' => '0244000111', 'date_of_birth' => '1990-03-14']);
    $this->ama = $mk('Ama Cleaner', ['email' => 'ama@example.test', 'phone' => '0244000222', 'date_of_birth' => '1985-11-02']);
    $this->kojo = $mk('Kojo Guard', ['phone' => '0244000333']); // no e-mail, no date of birth
    $pay = app(PayrollService::class);
    $this->run = $pay->prepare(actorFor($this->hrm), $this->y, 3);
    $pay->approve(actorFor($this->fm), $this->run);
    $this->paid = fn () => $pay->pay(actorFor($this->fm), $this->run->fresh(), Account::where('system_key', 'bank')->sole(), Account::where('system_key', 'cash_office')->sole(), "{$this->y}-03-31");
});

function opensWith(string $file, string $password): bool
{
    $p = new Process([config('erp.qpdf'), '--password='.$password, '--check', $file]);
    $p->run();

    return $p->isSuccessful();
}

it('sends a locked PDF by e-mail and a notice without amounts, once the payroll is paid, and keeps how each went', function () {
    if (! PdfLock::qpdf()) {
        $this->markTestSkipped('qpdf is not installed here (ERP_QPDF).');
    }
    (new MessageProvider)->forceFill(['tenant_id' => $this->tenant->id, 'channel' => 'sms', 'provider' => 'webhook', 'credentials' => ['url' => 'https://sms.example.test'], 'is_active' => true])->save();
    $this->actingAs($this->hrm, 'web')->postJson("/office-api/payroll/{$this->run->id}/send")->assertStatus(422)->assertJsonPath('detail', 'Payslips are sent once the payroll is paid.');
    ($this->paid)();

    // Esi sets her own payslip password; Ama has none, so her date of birth opens hers.
    $this->actingAs($this->cashier, 'web')->postJson('/office-api/my-hr/payslip-password', ['password' => 'mango-77', 'password_confirmation' => 'mango-77'])->assertOk();
    expect($this->getJson('/office-api/my-hr')->json('payslip_password'))->toMatchArray(['set' => true, 'birth' => true])
        ->and(DB::table('employees')->where('id', $this->esi->id)->value('payslip_password'))->not->toContain('mango-77')
        ->and(json_encode(DB::table('audit_events')->where('action', 'employee.payslip_password_set')->get()))->not->toContain('mango-77');

    $r = $this->actingAs($this->hrm, 'web')->postJson("/office-api/payroll/{$this->run->id}/send")->assertOk()->json();
    expect(PayslipSend::pluck('email_note')->filter()->values()->all())->toBe(['No e-mail address']) // Kojo only; else it says why the PDF failed
        ->and($r['message'])->toBe('2 payslips e-mailed, 3 notices sent.')->and($r['skipped'])->toBe([]);

    $mails = Message::where('channel', 'email')->where('template_key', 'payslip')->get()->keyBy('to');
    expect($mails)->toHaveCount(2)
        ->and($mails['esi@example.test']->body)->toContain('the payslip password you set')->not->toContain('mango-77')
        ->and($mails['ama@example.test']->body)->toContain('your date of birth as DDMMYYYY')->not->toContain('02111985');
    $esiPdf = Storage::disk('local')->path($mails['esi@example.test']->attachment_path);
    $amaPdf = Storage::disk('local')->path($mails['ama@example.test']->attachment_path);
    expect(file_get_contents($esiPdf))->toContain('/Encrypt')->and(opensWith($esiPdf, 'mango-77'))->toBeTrue()->and(opensWith($esiPdf, '14031990'))->toBeFalse()
        ->and(opensWith($amaPdf, '02111985'))->toBeTrue()->and(opensWith($amaPdf, 'wrong'))->toBeFalse()
        ->and(glob(dirname($esiPdf).'/*.open.pdf'))->toBe([])->and(glob(dirname($esiPdf).'/*.json'))->toBe([]); // no unlocked copy, no password file left

    // The notices never carry amounts; Kojo (no e-mail) is told to ask HR.
    $sms = Message::where('channel', 'sms')->where('template_key', 'payslip')->get()->keyBy('to');
    expect($sms)->toHaveCount(3)->and($sms['0244000111']->body)->toContain('It is in your e-mail.')->and($sms['0244000333']->body)->toContain('Ask HR for your copy.');
    foreach ($sms as $m) {
        expect($m->body)->not->toMatch('/\d[\d,]*\.\d\d/')->not->toContain('GH');
    }

    $sends = $this->getJson("/office-api/payroll/{$this->run->id}/sends")->assertOk()->json();
    $kojo = collect($sends['rows'])->firstWhere('name', 'Kojo Guard');
    expect($sends['rows'])->toHaveCount(3)->and($kojo['email'])->toBe('No e-mail address')->and(PayslipSend::count())->toBe(3)
        ->and(DB::table('audit_events')->where('action', 'payroll.payslips_sent')->count())->toBe(1);

    // Only the ones ticked, again: a resend is a new row; the first stays.
    $esiSlip = DB::table('payslips')->where('payroll_run_id', $this->run->id)->where('employee_id', $this->esi->id)->value('id');
    $this->postJson("/office-api/payroll/{$this->run->id}/send", ['payslips' => [$esiSlip]])->assertOk()->assertJsonPath('message', '1 payslip e-mailed, 1 notice sent.');
    expect(PayslipSend::count())->toBe(4);
});

it('says why a payslip could not go, and sends nothing for someone without the right', function () {
    ($this->paid)();
    config(['erp.qpdf' => 'no-such-qpdf-here']);
    $r = $this->actingAs($this->hrm, 'web')->postJson("/office-api/payroll/{$this->run->id}/send")->assertOk()->json();
    // No SMS provider yet: the notices are still kept (the relay then says "no provider set up"), never an unlocked PDF.
    expect($r['message'])->toBe('3 notices sent.')->and($r['skipped'])->toBe([])
        ->and(PayslipSend::pluck('email_note')->unique()->sort()->values()->all())->toBe(['No e-mail address', 'qpdf is not installed on the server, so the PDF cannot be locked'])
        ->and(Message::where('template_key', 'payslip')->pluck('channel')->unique()->all())->toBe(['sms']);
    // With the payslip message switched off too, nothing goes, and HR is told why for each person.
    DB::table('message_templates')->where('key', 'payslip')->update(['is_active' => false]);
    $r = $this->postJson("/office-api/payroll/{$this->run->id}/send")->assertOk()->json();
    expect($r['message'])->toBe('3 not sent.')->and(collect($r['skipped'])->pluck('why')->unique()->values()->all())
        ->toBe(['Payslips by e-mail are switched off (Messaging → Templates)']);
    expect(fn () => app(PayslipSender::class)->send(actorFor($this->cashier), $this->run->fresh()))->toThrow(AccessDenied::class);
    $this->actingAs($this->cashier, 'web')->postJson('/office-api/my-hr/payslip-password', ['password' => 'abc', 'password_confirmation' => 'abc'])->assertStatus(422);
});
