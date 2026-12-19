<?php

namespace App\Domain\Sales;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Inventory\StockLedger;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerRefund;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\SalePayment;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Security\Authorizer;
use App\Security\Reconfirm;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Money in and corrections on customer accounts. A payment settles the oldest open items first (or the ones
 * chosen); anything left over stays on the account as credit. A credit note cancels an invoice (or what is still
 * owed on it), optionally taking the goods back into stock; invoices themselves never change. Part credits (a later
 * price cut such as a rebate) and credit on the account are written by other services after their own checks; credit
 * on the account can be paid back.
 */
final class ReceivablesService
{
    public const METHODS = ['cash' => 'Cash', 'momo' => 'Mobile money', 'bank' => 'Bank transfer', 'cheque' => 'Cheque', 'card' => 'Card'];

    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly CustomerLedger $ledger,
        private readonly StockLedger $stock,
    ) {}

    /** @param  list<string>|null  $invoiceIds  settle only these documents (else oldest first) */
    public function recordPayment(Actor $actor, Customer $customer, Branch $branch, string $method, int $amountMinor, ?string $reference = null,
        ?string $receivedOn = null, ?array $invoiceIds = null, ?string $provider = null, ?string $note = null, ?string $shiftId = null): CustomerPayment
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'receivables.collect', $branch)) {
            throw new AccessDenied;
        }
        if (! array_key_exists($method, self::METHODS)) {
            throw new DomainException('Choose how the customer paid.');
        }
        if ($amountMinor <= 0) {
            throw new DomainException('Enter an amount above zero.');
        }
        if ($method === 'momo' && ! array_key_exists((string) $provider, SalePayment::MOMO_PROVIDERS)) {
            throw new DomainException('Choose the mobile money network.');
        }
        if (in_array($method, ['momo', 'bank', 'cheque'], true) && trim((string) $reference) === '') {
            throw new DomainException('Enter the transaction or cheque reference.');
        }
        $day = Carbon::parse($receivedOn ?? now()->toDateString());
        if ($day->isAfter(now()->endOfDay())) {
            throw new DomainException('A payment cannot be dated in the future.');
        }

        return $this->writePayment($actor, $customer, $branch, $method, $amountMinor, $reference, $day, $invoiceIds, $provider, $note, $shiftId);
    }

    /**
     * A mobile money payment the provider itself confirmed (the customer paid from the trade portal): recorded without a
     * person, settling the invoices the customer chose (else the oldest). The caller holds the transaction.
     *
     * @param  list<string>|null  $invoiceIds
     */
    public function recordConfirmedPayment(Actor $actor, Customer $customer, Branch $branch, string $network, int $amountMinor, string $reference, ?array $invoiceIds, string $note): CustomerPayment
    {
        $this->inTransaction();
        if (! array_key_exists($network, SalePayment::MOMO_PROVIDERS) || $amountMinor <= 0 || trim($reference) === '') {
            throw new LogicException('A confirmed payment needs its network, amount and reference.');
        }
        $open = $invoiceIds ? array_values(array_intersect($invoiceIds, array_column($this->ledger->openItems($customer->id), 'doc_id'))) : [];

        return $this->writePayment($actor, $customer, $branch, 'momo', $amountMinor, $reference, Carbon::today(), $open ?: null, $network, $note, null);
    }

    private function writePayment(Actor $actor, Customer $customer, Branch $branch, string $method, int $amountMinor, ?string $reference, Carbon $day,
        ?array $invoiceIds, ?string $provider, ?string $note, ?string $shiftId): CustomerPayment
    {
        $currency = Tenant::find($customer->tenant_id)->currency_code;

        return $this->recorder->transaction(function () use ($actor, $customer, $branch, $method, $amountMinor, $reference, $day, $invoiceIds, $provider, $note, $currency, $shiftId) {
            DB::table('customer_balances')->where('customer_id', $customer->id)->lockForUpdate()->first(); // one settlement at a time per customer
            $p = new CustomerPayment;
            $p->forceFill(['tenant_id' => $customer->tenant_id, 'number' => $this->numbers->next($customer->tenant_id, 'customer_payment'),
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'method' => $method, 'provider' => $method === 'momo' ? $provider : null,
                'reference' => $reference ? mb_substr(trim($reference), 0, 80) : null, 'currency_code' => $currency, 'amount_minor' => $amountMinor,
                'received_on' => $day->toDateString(), 'received_by_name' => $actor->name, 'note' => $note, 'shift_id' => $shiftId]);
            $this->recorder->save($actor, $p, 'customer_payment.received', branchId: $branch->id);
            $plan = $this->ledger->plan($customer->id, $amountMinor, $invoiceIds);
            $this->ledger->post($actor, $customer, 'payment', -$amountMinor, $currency, 'customer_payment', $p->id, $p->number, null, $branch->id,
                $day->copy()->setTimeFrom(now()), $plan);

            return $p;
        });
    }

    /**
     * Credit an invoice in full. What is still owed on it is cleared; if it was already paid, the amount stays on the
     * account as credit (to use against later invoices, or to refund). Goods can come back into a warehouse.
     */
    public function creditNote(Actor $actor, Invoice $invoice, string $reason, ?Warehouse $returnTo = null): CreditNote
    {
        $branch = Branch::findOrFail($invoice->branch_id);
        if (! $actor->user || ! $this->authz->allows($actor->user, 'receivables.credit_note', $branch)) {
            throw new AccessDenied;
        }
        if ($invoice->status !== 'posted') {
            throw new DomainException("Invoice {$invoice->number} is already credited.");
        }
        if (trim($reason) === '') {
            throw new DomainException('Give the reason for the credit note.');
        }
        // No goods back: a debt written off (always confirmed); goods back: like a refund, above the limit.
        Reconfirm::require($actor, (int) $invoice->total_minor, $returnTo ? 'a credit note' : 'writing off what a customer owes', always: $returnTo === null);
        $customer = Customer::findOrFail($invoice->customer_id);

        return $this->recorder->transaction(function () use ($actor, $invoice, $reason, $returnTo, $branch, $customer) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            [$net, $tax, $total] = $this->creditable($invoice); // what earlier part credits (rebates) left
            if ($total <= 0) {
                throw new DomainException("Invoice {$invoice->number} is already credited in full.");
            }
            $note = new CreditNote;
            $note->forceFill(['tenant_id' => $invoice->tenant_id, 'number' => $this->numbers->next($invoice->tenant_id, 'credit_note'), 'invoice_id' => $invoice->id,
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'warehouse_id' => $returnTo?->id, 'currency_code' => $invoice->currency_code,
                'net_minor' => $net, 'tax_minor' => $tax, 'total_minor' => $total,
                'reason' => mb_substr(trim($reason), 0, 255), 'goods_returned' => $returnTo !== null, 'approved_by_name' => $actor->name]);
            $this->recorder->save($actor, $note, 'credit_note.issued', $reason, $branch->id);

            $open = (int) collect($this->ledger->openItems($customer->id))->firstWhere('doc_id', $invoice->id)?->open_minor;
            $this->ledger->post($actor, $customer, 'credit_note', -$total, $invoice->currency_code, 'credit_note', $note->id, $note->number,
                null, $branch->id, null, $open > 0 ? [['to_type' => 'invoice', 'to_id' => $invoice->id, 'amount_minor' => $open]] : []);

            if ($returnTo) {
                $entries = $invoice->lines()->get()->map(fn ($l) => ['product' => Product::findOrFail($l->product_id),
                    'unit' => ProductUom::findOrFail($l->product_uom_id), 'qty_milli' => (int) round((float) $l->qty * 1000)])->all();
                $this->stock->post($actor, $returnTo, 'customer_return', $entries, "Return on {$note->number} ({$invoice->number})", 'credit_note', $note->id);
            }
            $invoice->status = 'credited';
            $this->recorder->save($actor, $invoice, 'invoice.credited', $reason, $branch->id);

            return $note;
        });
    }

    /**
     * Credit part of an invoice: a price cut after the sale, such as a volume rebate. The tax comes off in the invoice's
     * own proportion, and the note goes to GRA E-VAT against the invoice like any credit note. Held credit waits for the
     * customer's next invoices instead of settling this one. The caller has checked who may do this and holds the
     * transaction.
     */
    public function creditPart(Actor $actor, Invoice $invoice, int $netMinor, string $reason, string $kind = 'rebate', bool $held = false): CreditNote
    {
        $this->inTransaction();
        $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
        if ($invoice->status !== 'posted') {
            throw new DomainException("Invoice {$invoice->number} is already credited.");
        }
        [$leftNet, $leftTax, $leftTotal] = $this->creditable($invoice);
        if ($netMinor <= 0 || $netMinor > $leftNet) {
            throw new DomainException("Invoice {$invoice->number} has only ".Money::display(max(0, $leftNet), $invoice->currency_code).' left to credit before tax.');
        }
        $tax = $netMinor === $leftNet ? $leftTax : (int) round($netMinor * (int) $invoice->tax_minor / max(1, (int) $invoice->net_minor));
        $total = $netMinor === $leftNet ? $leftTotal : $netMinor + $tax;
        $customer = Customer::findOrFail($invoice->customer_id);
        $note = $this->note($actor, $customer, Branch::findOrFail($invoice->branch_id), $invoice, $netMinor, $tax, $total, $reason, $kind, $held);
        $open = (int) collect($this->ledger->openItems($customer->id))->firstWhere('doc_id', $invoice->id)?->open_minor;
        $this->ledger->post($actor, $customer, 'credit_note', -$total, $invoice->currency_code, 'credit_note', $note->id, $note->number, null, $note->branch_id, null,
            ! $held && $open > 0 ? [['to_type' => 'invoice', 'to_id' => $invoice->id, 'amount_minor' => min($open, $total)]] : []);
        if (! $held && $total > $open) {
            $this->ledger->applyCredits($actor, $customer); // the rest settles older debts, or stays as credit
        }

        return $note;
    }

    /**
     * Credit on a customer's account that belongs to no invoice and carries no tax (a rebate outside VAT). It settles
     * the oldest debts, or waits for the next invoices when held. The caller has checked access and holds the transaction.
     */
    public function accountCredit(Actor $actor, Customer $customer, Branch $branch, int $amountMinor, string $reason, string $kind = 'rebate', bool $held = false): CreditNote
    {
        $this->inTransaction();
        if ($amountMinor <= 0) {
            throw new DomainException('Enter an amount above zero.');
        }
        $note = $this->note($actor, $customer, $branch, null, $amountMinor, 0, $amountMinor, $reason, $kind, $held);
        $this->ledger->post($actor, $customer, 'credit_note', -$amountMinor, $note->currency_code, 'credit_note', $note->id, $note->number, null, $branch->id);
        if (! $held) {
            $this->ledger->applyCredits($actor, $customer);
        }

        return $note;
    }

    /**
     * Pay credit on the account back to the customer (cash, mobile money, bank, cheque). Only credit not yet used can
     * go; with $fromCreditNoteIds, only those notes' credit (a rebate paid out).
     *
     * @param  list<string>|null  $fromCreditNoteIds
     */
    public function refund(Actor $actor, Customer $customer, Branch $branch, string $method, int $amountMinor, ?string $reference = null, ?string $provider = null,
        ?string $note = null, ?array $fromCreditNoteIds = null): CustomerRefund
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'receivables.credit_note', $branch)) {
            throw new AccessDenied;
        }
        if (! array_key_exists($method, CustomerRefund::METHODS)) {
            throw new DomainException('Choose how the money is paid back.');
        }
        if ($amountMinor <= 0) {
            throw new DomainException('Enter an amount above zero.');
        }
        if ($method === 'momo' && ! array_key_exists((string) $provider, SalePayment::MOMO_PROVIDERS)) {
            throw new DomainException('Choose the mobile money network.');
        }
        if (in_array($method, ['momo', 'bank', 'cheque'], true) && trim((string) $reference) === '') {
            throw new DomainException('Enter the transaction or cheque reference.');
        }
        Reconfirm::require($actor, $amountMinor, 'paying money back to a customer', always: true);

        return $this->recorder->transaction(function () use ($actor, $customer, $branch, $method, $amountMinor, $reference, $provider, $note, $fromCreditNoteIds) {
            DB::table('customer_balances')->where('customer_id', $customer->id)->lockForUpdate()->first();
            $credits = array_values(array_filter($this->ledger->unallocatedCredits($customer->id, withHeld: true),
                fn ($c) => (int) $c->free_minor > 0 && ($fromCreditNoteIds === null || ($c->doc_type === 'credit_note' && in_array($c->doc_id, $fromCreditNoteIds, true)))));
            if (array_sum(array_map(fn ($c) => (int) $c->free_minor, $credits)) < $amountMinor) {
                throw new DomainException('There is not that much unused credit on the account.');
            }
            $r = new CustomerRefund;
            $r->forceFill(['tenant_id' => $customer->tenant_id, 'number' => $this->numbers->next($customer->tenant_id, 'customer_refund'), 'customer_id' => $customer->id,
                'branch_id' => $branch->id, 'method' => $method, 'provider' => $method === 'momo' ? $provider : null,
                'reference' => $reference ? mb_substr(trim($reference), 0, 80) : null, 'currency_code' => Tenant::find($customer->tenant_id)->currency_code,
                'amount_minor' => $amountMinor, 'paid_on' => now()->toDateString(), 'paid_by_name' => $actor->name, 'note' => $note ? mb_substr(trim($note), 0, 255) : null]);
            $this->recorder->save($actor, $r, 'customer_refund.paid', $note, $branch->id);
            $this->ledger->post($actor, $customer, 'refund', $amountMinor, $r->currency_code, 'customer_refund', $r->id, $r->number, null, $branch->id);
            $left = $amountMinor;
            $rows = [];
            foreach ($credits as $c) {
                $take = min($left, (int) $c->free_minor);
                $rows[] = ['from_type' => $c->doc_type, 'from_id' => $c->doc_id, 'to_type' => 'customer_refund', 'to_id' => $r->id, 'amount_minor' => $take];
                if (($left -= $take) === 0) {
                    break;
                }
            }
            $this->ledger->allocate($actor, $customer, $rows);

            return $r;
        });
    }

    /** What is left to credit on an invoice after earlier part credits: [net, tax, total]. */
    public function creditable(Invoice $invoice): array
    {
        $done = DB::table('credit_notes')->where('invoice_id', $invoice->id)->selectRaw('COALESCE(SUM(net_minor), 0) AS n, COALESCE(SUM(tax_minor), 0) AS t, COALESCE(SUM(total_minor), 0) AS g')->first();

        return [(int) $invoice->net_minor - (int) $done->n, (int) $invoice->tax_minor - (int) $done->t, (int) $invoice->total_minor - (int) $done->g];
    }

    private function note(Actor $actor, Customer $customer, Branch $branch, ?Invoice $invoice, int $net, int $tax, int $total, string $reason, string $kind, bool $held): CreditNote
    {
        if (! array_key_exists($kind, CreditNote::KINDS)) {
            throw new LogicException("Unknown credit note kind {$kind}.");
        }
        if (trim($reason) === '') {
            throw new DomainException('Give the reason for the credit note.');
        }
        $note = new CreditNote;
        $note->forceFill(['tenant_id' => $customer->tenant_id, 'number' => $this->numbers->next($customer->tenant_id, 'credit_note'), 'invoice_id' => $invoice?->id,
            'customer_id' => $customer->id, 'branch_id' => $branch->id, 'currency_code' => $invoice->currency_code ?? Tenant::find($customer->tenant_id)->currency_code,
            'net_minor' => $net, 'tax_minor' => $tax, 'total_minor' => $total, 'reason' => mb_substr(trim($reason), 0, 255), 'goods_returned' => false,
            'approved_by_name' => $actor->name, 'kind' => $kind, 'held' => $held]);
        $this->recorder->save($actor, $note, 'credit_note.issued', $reason, $branch->id);

        return $note;
    }

    private function inTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Part credits and confirmed payments are written inside the caller\'s transaction.');
        }
    }

    /** Open amount per document id (invoices and till credit sales) — for screens. */
    public function openAmounts(string $customerId): array
    {
        return collect($this->ledger->openItems($customerId))->mapWithKeys(fn ($i) => [$i->doc_id => (int) $i->open_minor])->all();
    }
}
