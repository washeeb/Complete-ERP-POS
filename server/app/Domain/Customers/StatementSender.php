<?php

namespace App\Domain\Customers;

use App\Domain\Branding\Branding;
use App\Domain\Messaging\Messenger;
use App\Domain\Messaging\Phone;
use App\Domain\Messaging\Templates;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\PrintController;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Tenant;
use App\Modules\ModuleParts;
use App\Support\Money;
use App\Support\PdfOptions;
use Carbon\CarbonInterface;
use Dompdf\Dompdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * A customer's statement for a period: the printed page, the PDF, and sending it by WhatsApp or SMS and e-mail with a
 * link to the PDF (no sign-in, that statement only, for 30 days). Modules add lines under it (Hooks\StatementPart).
 * Callers check who may send; every message is in the message log.
 */
final class StatementSender
{
    public const LINK_DAYS = 30;

    public function __construct(private readonly CustomerLedger $ledger, private readonly Messenger $messenger) {}

    /** @return array<string, mixed> what print.statement needs */
    public function data(Customer $customer, CarbonInterface $from, CarbonInterface $to): array
    {
        return ['customer' => $customer, 'company' => PrintController::companyOf($customer->tenant_id, $customer->home_branch_id), 'from' => $from, 'to' => $to,
            'statement' => $this->ledger->statement($customer->id, $from, $to), 'aging' => $this->ledger->aging($to, [$customer->id])[$customer->id] ?? null,
            'currency' => Tenant::withoutGlobalScopes()->findOrFail($customer->tenant_id)->currency_code, 'notes' => $this->notes($customer, $to), 'tenantId' => $customer->tenant_id];
    }

    /** @return list<string> */
    public function notes(Customer $customer, CarbonInterface $to): array
    {
        return array_values(array_merge([], ...array_map(fn ($part) => app($part)->notes($customer, $to), ModuleParts::get()->statementParts())));
    }

    public function pdf(Customer $customer, CarbonInterface $from, CarbonInterface $to): string
    {
        $pdf = new Dompdf(PdfOptions::make());
        $pdf->loadHtml(view('print.statement', $this->data($customer, $from, $to) + ['pdf' => true])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public static function link(Customer $customer, CarbonInterface $from, CarbonInterface $to): string
    {
        return URL::temporarySignedRoute('statement.pdf', now()->addDays(self::LINK_DAYS), ['customer' => $customer->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
    }

    /**
     * Send the statement: WhatsApp (or SMS) to the customer's phone and e-mail to their address, as the templates allow.
     * $later: logged for the message relay to deliver within seconds (many statements at once) instead of now.
     *
     * @return list<Message>
     */
    public function send(Actor $actor, Customer $customer, CarbonInterface $from, CarbonInterface $to, bool $later = false): array
    {
        $d = $this->data($customer, $from, $to);
        $m = fn (int $minor) => Money::display($minor, $d['currency']);
        $overdue = $this->ledger->overdueMinor($customer->id, Carbon::parse($to)->addDay());
        $vars = ['company' => Branding::nameForBranch(Tenant::withoutGlobalScopes()->findOrFail($customer->tenant_id), $customer->home_branch_id), 'customer' => $customer->name,
            'period' => $from->format('j M').' to '.$to->format('j M Y'), 'balance' => $m($d['statement']['closing']),
            'overdue' => $overdue > 0 ? ' Overdue: '.$m($overdue).'.' : '', 'notes' => $d['notes'] ? ' '.implode(' ', $d['notes']) : '', 'link' => self::link($customer, $from, $to)];
        $sent = $later ? $this->later($customer, $vars, $actor->name)
            : $this->messenger->toCustomer($customer->tenant_id, 'statement', $customer->phone, $customer->email, $vars, "Statement {$customer->code}", $actor->name);
        if (! $sent) {
            throw new DomainException("{$customer->name} has no phone or e-mail address the statement can go to, or statements are switched off (Setup → Templates).");
        }

        return $sent;
    }

    /** @return list<Message> the same choice of channels as Messenger::toCustomer, for the relay */
    private function later(Customer $customer, array $vars, string $by): array
    {
        $t = $customer->tenant_id;
        $ref = "Statement {$customer->code}";
        $out = [];
        if ($customer->phone && Phone::looksValid($customer->phone)) {
            $wa = Templates::find($t, 'statement', 'whatsapp');
            $sms = Templates::find($t, 'statement', 'sms');
            $out[] = $wa?->is_active && $this->messenger->provider($t, 'whatsapp') ? $this->messenger->later($t, 'whatsapp', $customer->phone, $wa, $vars, $ref, $by)
                : ($sms?->is_active ? $this->messenger->later($t, 'sms', $customer->phone, $sms, $vars, $ref, $by) : null);
        }
        $mail = Templates::find($t, 'statement', 'email');
        if ($customer->email && $mail?->is_active) {
            $out[] = $this->messenger->later($t, 'email', $customer->email, $mail, $vars, $ref, $by);
        }

        return array_values(array_filter($out));
    }
}
