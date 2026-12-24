<?php

namespace App\Domain\Finance;

use App\Domain\Assets\AssetService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Account;
use App\Models\Tenant;
use App\Support\Settings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Posts every money-moving record from the other modules into the general ledger, exactly once (gl_postings),
 * at head office. Records arrive in any order (branch servers and offline tills sync late), so each run simply
 * takes whatever is not posted yet. High-volume sources (till sales, stock, points) are summarised per branch and
 * day; documents (invoices, payments, bills) get one entry each so they can be traced.
 *
 * Something dated in a closed month posts on the first day of the next open month (owner decision 2026-10-12).
 */
final class AutoPoster
{
    public const KINDS = [
        'sales' => 'Till sales and returns', 'stock' => 'Stock movements (at cost)', 'invoices' => 'Customer invoices', 'credit_notes' => 'Credit notes and rebates', 'customer_refunds' => 'Credit paid back to customers',
        'customer_payments' => 'Customer payments', 'customer_openings' => 'Customer opening balances', 'online_orders' => 'Online orders',
        'shifts' => 'Till cash over / short', 'cash' => 'Till vaults, cash handovers and cash differences', 'loyalty' => 'Loyalty points', 'stored_value' => 'Gift cards and store credit',
        'supplier_bills' => 'Supplier bills', 'supplier_payments' => 'Supplier payments', 'landed_costs' => 'Landed costs (freight, duty)', 'supplier_openings' => 'Supplier opening balances',
        'supplier_returns' => 'Returns to suppliers', 'supplier_refunds' => 'Refunds from suppliers for returns',
        'money_transfers' => 'Money moved between accounts', 'expense_claims' => 'Expense claims paid', 'depreciation' => 'Depreciation', 'asset_disposals' => 'Assets disposed of',
        'staff_loans' => 'Staff loans and advances paid out', 'payroll' => 'Payroll (approved)', 'payroll_payments' => 'Payroll paid',
        'deposits' => 'Booking deposits (restaurant)', 'production' => 'Production labour and cost differences',
        'nhis_claims' => 'NHIS claims settled', 'project_billings' => 'Project work in progress moved to cost (invoiced or closed)',
        'stock_cost_runs' => 'Cost of past sales added by a cost run',
    ];

    /** How each kind of stock movement is balanced against the stock account. */
    public const STOCK_COUNTER = [
        'sale' => 'cogs', 'sale_return' => 'cogs', 'delivery' => 'cogs', 'customer_return' => 'cogs',
        'receipt' => 'grni', 'receipt_reversal' => 'grni',
        'transfer_out' => 'stock_in_transit', 'transfer_in' => 'stock_in_transit',
        'adjustment' => 'stock_adjustment', 'count' => 'stock_adjustment',
        'unit_conversion' => 'stock_adjustment', // a product's unit changed (Pack → Tablet): out and back in at the same value
        'stock_received' => 'stock_to_clear', // came in with a cost and no invoice: the accountant decides what it was
        'cost_set' => 'opening_equity', 'cost_change' => 'stock_adjustment', // a cost run: stock that never had a cost; a cost replaced (or the run's own account)
        'supplier_return' => 'supplier_returns', // held until the supplier settles (credit, replacement, refund or nothing)
        'opening' => 'opening_equity',
        'oversold_cost' => 'cogs', // goods sold below zero at no cost, costed when stock came in (StockLedger::settleOversold)
        'trade_in' => 'trade_in_clearing', // used items taken in on a sale (the sale's trade-in tender is on the other side)
        'production_issue' => 'wip', 'production_return' => 'wip', 'production_output' => 'wip', 'by_product' => 'wip', // work orders
        'project_issue' => 'project_wip', 'project_return' => 'project_wip', // projects (internal ones: straight to project costs)
        'maintenance_issue' => 'repairs', 'maintenance_return' => 'repairs', // parts on work orders (customers' equipment: warranty costs or cost of sales)
    ];

    /** Till tenders → the account the money (or claim) sits in. */
    public const TENDER = ['cash' => 'cash_till', 'momo' => 'momo', 'card' => 'card_clearing', 'account' => 'receivables',
        'points' => 'loyalty', 'gift_card' => 'stored_value', 'store_credit' => 'stored_value',
        'deposit' => 'customer_deposits', 'aggregator' => 'aggregator_receivable', 'trade_in' => 'trade_in_clearing', 'nhis' => 'nhis_receivable'];

    /** Money received or paid elsewhere (back office, online). */
    public const METHOD = ['cash' => 'cash_office', 'momo' => 'momo', 'card' => 'card_clearing', 'bank' => 'bank', 'cheque' => 'bank',
        'online' => 'online_clearing', 'free' => 'marketing',
        'rider' => 'cash_riders']; // cash a delivery rider took at the door, until they hand it in

    private string $tz = 'UTC';

    private ?string $hq = null;

    public function __construct(private readonly GeneralLedger $gl, private readonly AssetService $assets, private readonly Settings $settings) {}

    /** Container deposits held as owed to customers (setting) instead of counting as sales. */
    private function depositsAsLiability(string $tenantId): bool
    {
        return (bool) $this->settings->get('distribution.deposits_as_liability', $tenantId);
    }

    /**
     * @return array{posted: array<string, int>, errors: array<string, string>}
     */
    public function run(string $tenantId, int $batch = 2000): array
    {
        $tenant = Tenant::findOrFail($tenantId);
        $this->tz = $tenant->timezone ?: 'UTC';
        $this->hq = DB::table('branches')->where('tenant_id', $tenantId)->orderByDesc('is_hq')->orderBy('code')->value('id');
        $this->gl->forget();
        $actor = Actor::system($tenantId, 'Automatic posting', 'system');
        $this->assets->calculate($tenantId); // depreciation for months that have ended
        $posted = [];
        $errors = [];
        foreach (array_keys(self::KINDS) as $kind) {
            $posted[$kind] = 0;
            try {
                do {
                    $n = $this->{$kind}($actor, $batch);
                    $posted[$kind] += $n;
                } while ($n >= $batch);
            } catch (DomainException $e) {
                $errors[$kind] = $e->getMessage();
            }
        }

        return ['posted' => $posted, 'errors' => $errors];
    }

    /** Count of source rows not posted yet, per kind (for the month-end checks). */
    public function unposted(string $tenantId, ?string $upTo = null): array
    {
        $this->tz = Tenant::findOrFail($tenantId)->timezone ?: 'UTC';
        $out = [];
        foreach ($this->sources($tenantId) as $kind => [$q, $dateExpr]) {
            if ($upTo) {
                $q->whereRaw("{$dateExpr} <= ?", [$upTo]);
            }
            $out[$kind] = $q->count();
        }

        return $out;
    }

    /** @return array<string, array{0: Builder, 1: string}> each kind's unposted rows and its date expression */
    private function sources(string $tenantId): array
    {
        $d = fn (string $col) => $this->localDate($col);

        return [
            'sales' => [$this->unpostedQuery('sales', 'sale', $tenantId)->where('s.status', 'posted'), $d('s.occurred_at')],
            'stock' => [$this->unpostedQuery('stock_movements', 'stock_movement', $tenantId)->whereNotIn('s.type', ['putaway', 'batch_assign']), $d('s.occurred_at')], // moves inside a warehouse carry no value
            'invoices' => [$this->unpostedQuery('invoices', 'invoice', $tenantId), 's.issued_on'],
            'credit_notes' => [$this->unpostedQuery('credit_notes', 'credit_note', $tenantId), $d('s.created_at')],
            'customer_payments' => [$this->unpostedQuery('customer_payments', 'customer_payment', $tenantId), 's.received_on'],
            'customer_refunds' => [$this->unpostedQuery('customer_refunds', 'customer_refund', $tenantId), 's.paid_on'],
            'customer_openings' => [$this->unpostedQuery('customer_ledger', 'customer_ledger', $tenantId)->where('s.type', 'opening'), $d('s.occurred_at')],
            'online_orders' => [$this->unpostedQuery('sales_orders', 'sales_order', $tenantId)->where('s.status', 'fulfilled'), $d('s.fulfilled_at')],
            // A shift on a vault is settled by the cash chain (kind "cash"): the cashier's count, not the teller's, decides.
            // On a teller's own vault (light flow) it waits for the manager's recount, which sets the over/short.
            'shifts' => [$this->unpostedQuery('shifts', 'shift', $tenantId)->where('s.status', 'closed')->where('s.over_short_minor', '<>', 0)->whereNull('s.vault_session_id')
                ->where(fn ($q) => $q->whereNull('s.vault_id')->orWhereNotNull('s.checked_at')), $d('s.closed_at')],
            'cash' => [$this->unpostedQuery('cash_movements', 'cash_movement', $tenantId), $d('s.occurred_at')],
            'loyalty' => [$this->unpostedQuery('loyalty_ledger', 'loyalty_ledger', $tenantId)->whereIn('s.type', ['earn', 'reverse', 'expire', 'opening']), $d('s.occurred_at')],
            'stored_value' => [$this->unpostedQuery('stored_value_ledger', 'stored_value_ledger', $tenantId)
                ->where(fn ($w) => $w->where('s.type', 'expire')->orWhere(fn ($i) => $i->where('s.type', 'issue')
                    ->whereIn('s.doc_type', ['gift_card_sale', 'gift_card_opening', 'store_credit_opening']))), $d('s.occurred_at')],
            'supplier_bills' => [$this->unpostedQuery('supplier_bills', 'supplier_bill', $tenantId)->where('s.status', 'posted'), 's.bill_date'],
            'supplier_payments' => [$this->unpostedQuery('supplier_payments', 'supplier_payment', $tenantId), 's.paid_on'],
            'landed_costs' => [$this->unpostedQuery('landed_costs', 'landed_cost', $tenantId), $d('s.posted_at')],
            'stock_cost_runs' => [$this->unpostedQuery('stock_cost_runs', 'stock_cost_run', $tenantId)->whereIn('s.status', ['posted', 'reversed'])->where('s.catch_up_minor', '<>', 0), 's.effective_on'],
            'supplier_openings' => [$this->unpostedQuery('supplier_ledger', 'supplier_ledger', $tenantId)->where('s.type', 'opening'), $d('s.occurred_at')],
            // A refund return is booked when the money comes in (supplier_refunds); the others when the goods leave.
            'supplier_returns' => [$this->unpostedQuery('supplier_returns', 'supplier_return', $tenantId)->where('s.status', 'posted')->where('s.settlement', '<>', 'refund'), $d('s.posted_at')],
            'supplier_refunds' => [$this->unpostedQuery('supplier_returns', 'supplier_return_refund', $tenantId)->where('s.status', 'posted')->where('s.settlement', 'refund')
                ->whereNotNull('s.settled_at'), $d('s.settled_at')],
            'money_transfers' => [$this->unpostedQuery('money_transfers', 'money_transfer', $tenantId), 's.moved_on'],
            'expense_claims' => [$this->unpostedQuery('expense_claims', 'expense_claim', $tenantId)->where('s.status', 'paid'), 's.paid_on'],
            'depreciation' => [$this->unpostedQuery('asset_depreciation', 'asset_depreciation', $tenantId), "(date_trunc('month', s.month) + interval '1 month - 1 day')::date"],
            'asset_disposals' => [$this->unpostedQuery('fixed_assets', 'fixed_asset_disposal', $tenantId)->where('s.status', 'disposed'), 's.disposed_on'],
            'staff_loans' => [$this->unpostedQuery('employee_loans', 'employee_loan', $tenantId), 's.issued_on'],
            'payroll' => [$this->unpostedQuery('payroll_runs', 'payroll_run', $tenantId)->whereIn('s.status', ['approved', 'paid']), 's.period_end'],
            'payroll_payments' => [$this->unpostedQuery('payroll_runs', 'payroll_payment', $tenantId)->where('s.status', 'paid'), 's.paid_on'],
            'deposits' => [$this->unpostedQuery('deposit_movements', 'deposit_movement', $tenantId), $d('s.occurred_at')],
            'production' => [$this->unpostedQuery('work_order_costs', 'work_order_cost', $tenantId), $d('s.occurred_at')],
            'nhis_claims' => [$this->unpostedQuery('nhis_claims', 'nhis_claim', $tenantId)->where('s.status', 'settled'), 's.paid_on'],
            'project_billings' => [$this->unpostedQuery('project_billings', 'project_billing', $tenantId), 's.released_on'],
        ];
    }

    private function unpostedQuery(string $table, string $sourceType, string $tenantId): Builder
    {
        return DB::table("{$table} as s")->where('s.tenant_id', $tenantId)
            ->whereNotExists(fn ($q) => $q->from('gl_postings as g')->where('g.source_type', $sourceType)->whereColumn('g.source_id', 's.id'));
    }

    private function localDate(string $col): string
    {
        $tz = preg_replace('/[^A-Za-z_\/+-]/', '', $this->tz);

        return "(({$col} AT TIME ZONE 'UTC') AT TIME ZONE '{$tz}')::date";
    }

    private function rows(string $kind, string $tenantId, int $batch, array $select): array
    {
        [$q, $dateExpr] = $this->sources($tenantId)[$kind];

        return $q->selectRaw(implode(', ', [...$select, "{$dateExpr}::text AS d"]))->orderByRaw($dateExpr)->orderBy('s.id')->limit($batch)->get()->all();
    }

    /** Tax lines (credit on sales) from a stored breakdown. */
    private function taxLines(string|array|null $breakdown, int $sign, ?string $branchId, string $prefix = 'output_tax'): array
    {
        $rows = is_string($breakdown) ? json_decode($breakdown, true) : ($breakdown ?? []);

        return array_map(fn ($b) => ['account' => "{$prefix}:{$b['code']}", 'amount' => $sign * (int) $b['amount_minor'], 'branch_id' => $branchId], $rows);
    }

    private function sales(Actor $actor, int $batch): int
    {
        $rows = $this->rows('sales', $actor->tenantId, $batch, ['s.id', 's.branch_id', 's.net_minor', 's.tax_breakdown', 's.customer_id', 's.kind', 's.tip_minor']);
        if (! $rows) {
            return 0;
        }
        $payments = DB::table('sale_payments')->whereIn('sale_id', array_column($rows, 'id'))->get(['sale_id', 'method', 'amount_minor', 'account_id'])->groupBy('sale_id');
        $paidFrom = Account::withoutGlobalScopes()->whereIn('id', $payments->flatten(1)->pluck('account_id')->filter()->unique()->all())->get()->keyBy('id');
        $codes = DB::table('branches')->pluck('code', 'id');
        // Container deposits (net of empties bought back) per sale, when they are held as a liability rather than sales.
        $deposits = $this->depositsAsLiability($actor->tenantId) ? DB::table('sale_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('p.is_container', true)->whereIn('l.sale_id', array_column($rows, 'id'))->groupBy('l.sale_id')
            ->selectRaw('l.sale_id, SUM(l.net_minor)::bigint AS net')->pluck('net', 'sale_id') : collect();
        foreach (collect($rows)->groupBy(fn ($r) => "{$r->branch_id}|{$r->d}") as $group) {
            $lines = [];
            $first = $group->first();
            foreach ($group as $s) {
                $deposit = (int) ($deposits[$s->id] ?? 0);
                $lines[] = ['account' => 'sales_pos', 'amount' => -((int) $s->net_minor - $deposit), 'branch_id' => $s->branch_id];
                if ($deposit !== 0) { // lines carry the sale's sign: empties bought back and returns are negative
                    $lines[] = ['account' => 'container_deposits', 'amount' => -$deposit, 'branch_id' => $s->branch_id];
                }
                array_push($lines, ...$this->taxLines($s->tax_breakdown, -1, $s->branch_id));
                if ((int) $s->tip_minor > 0) {
                    $lines[] = ['account' => 'tips_payable', 'amount' => -(int) $s->tip_minor, 'branch_id' => $s->branch_id]; // owed to the waiter
                }
                foreach ($payments[$s->id] ?? [] as $p) {
                    if ($p->account_id) { // a refund paid from the office: the account it was paid from, no till
                        $lines[] = ['account' => $paidFrom[$p->account_id], 'amount' => (int) $p->amount_minor, 'branch_id' => $s->branch_id];

                        continue;
                    }
                    $key = self::TENDER[$p->method] ?? throw new DomainException("Till payment method “{$p->method}” has no account.", 'gl_account_missing');
                    $lines[] = ['account' => $key, 'amount' => (int) $p->amount_minor, 'branch_id' => $s->branch_id]
                        + ($key === 'receivables' ? ['party_type' => 'customer', 'party_id' => $s->customer_id] : []);
                }
            }
            $this->gl->post($actor, $first->d, 'auto', "Till sales {$codes[$first->branch_id]} {$first->d} ({$group->count()} receipts)", $lines,
                $group->map(fn ($s) => ['sale', $s->id])->all(), 'sales', late: true);
        }

        return count($rows);
    }

    /** Booking deposits: held as owed to the guest until used on the bill (a till tender), refunded, or kept after a no-show. */
    private function deposits(Actor $actor, int $batch): int
    {
        $rows = $this->rows('deposits', $actor->tenantId, $batch, ['s.id', 's.branch_id', 's.kind', 's.method', 's.amount_minor']);
        $codes = DB::table('branches')->pluck('code', 'id');
        foreach (collect($rows)->groupBy(fn ($r) => "{$r->branch_id}|{$r->d}") as $group) {
            $lines = [];
            $first = $group->first();
            foreach ($group as $m) {
                $a = (int) $m->amount_minor;
                $money = $m->method ? (self::TENDER[$m->method] ?? throw new DomainException("Deposit method “{$m->method}” has no account.", 'gl_account_missing')) : null;
                array_push($lines, ...match ($m->kind) {
                    'taken' => [['account' => $money, 'amount' => $a, 'branch_id' => $m->branch_id], ['account' => 'customer_deposits', 'amount' => -$a, 'branch_id' => $m->branch_id]],
                    'refunded' => [['account' => 'customer_deposits', 'amount' => $a, 'branch_id' => $m->branch_id], ['account' => $money, 'amount' => -$a, 'branch_id' => $m->branch_id]],
                    default => [['account' => 'customer_deposits', 'amount' => $a, 'branch_id' => $m->branch_id], ['account' => 'other_income', 'amount' => -$a, 'branch_id' => $m->branch_id]],
                });
            }
            $this->gl->post($actor, $first->d, 'auto', "Booking deposits {$codes[$first->branch_id]} {$first->d}", $lines,
                $group->map(fn ($m) => ['deposit_movement', $m->id])->all(), 'deposits', late: true);
        }

        return count($rows);
    }

    /** Work orders: labour and overhead charged into work in progress, and the cost left over when an order closes. */
    private function production(Actor $actor, int $batch): int
    {
        $rows = $this->rows('production', $actor->tenantId, $batch, ['s.id', 's.branch_id', 's.kind', 's.amount_minor']);
        $codes = DB::table('branches')->pluck('code', 'id');
        foreach (collect($rows)->groupBy(fn ($r) => "{$r->branch_id}|{$r->d}") as $group) {
            $lines = [];
            $first = $group->first();
            foreach ($group as $c) {
                $a = (int) $c->amount_minor;
                array_push($lines, ...($c->kind === 'labour'
                    ? [['account' => 'wip', 'amount' => $a, 'branch_id' => $c->branch_id], ['account' => 'production_absorbed', 'amount' => -$a, 'branch_id' => $c->branch_id]]
                    : [['account' => 'production_variance', 'amount' => $a, 'branch_id' => $c->branch_id], ['account' => 'wip', 'amount' => -$a, 'branch_id' => $c->branch_id]]));
            }
            $this->gl->post($actor, $first->d, 'auto', "Production {$codes[$first->branch_id]} {$first->d}", $lines,
                $group->map(fn ($c) => ['work_order_cost', $c->id])->all(), 'production', late: true);
        }

        return count($rows);
    }

    private function stock(Actor $actor, int $batch): int
    {
        $rows = $this->rows('stock', $actor->tenantId, $batch, ['s.id', 's.branch_id', 's.type', 's.product_id', 's.source_type', 's.source_id',
            'ROUND(s.qty_entered * COALESCE(s.unit_cost_minor, 0))::bigint AS value']);
        if (! $rows) {
            return 0;
        }
        // Goods arriving clear the sender's "in transit" (so a transfer between industries or companies leaves nothing
        // stranded on either side; between companies the ledger books what one now owes the other).
        $senders = DB::table('stock_transfers')->whereIn('id', collect($rows)->where('type', 'transfer_in')->where('source_type', 'stock_transfer')->pluck('source_id')->unique()->all())
            ->pluck('from_branch_id', 'id');
        $codes = DB::table('branches')->pluck('code', 'id');
        $runAccounts = $this->runAccounts(collect($rows)->where('source_type', 'stock_cost_run')->pluck('source_id')->unique()->all());
        // Stock issued to (or back from) a project: its work in progress, or its costs for an internal project.
        $projects = DB::table('project_issues as i')->join('projects as p', 'p.id', '=', 'i.project_id')
            ->whereIn('i.id', collect($rows)->whereIn('type', ['project_issue', 'project_return'])->pluck('source_id')->unique()->all())
            ->get(['i.id', 'p.id as project_id', 'p.billing'])->keyBy('id');
        // Parts on a customer's job: warranty and contract work is an after-sales cost; a chargeable job is a sale.
        $jobs = DB::table('maintenance_orders as o')->join('maintenance_assets as a', 'a.id', '=', 'o.asset_id')
            ->whereIn('o.id', collect($rows)->whereIn('type', ['maintenance_issue', 'maintenance_return'])->pluck('source_id')->unique()->all())
            ->get(['o.id', 'a.owner', 'o.chargeable'])->keyBy('id');
        // Containers sold with a held deposit are still ours: they move to "with customers" instead of cost of sales.
        $containers = $this->depositsAsLiability($actor->tenantId)
            ? array_flip(DB::table('products')->where('is_container', true)->whereIn('id', array_unique(array_column($rows, 'product_id')))->pluck('id')->all()) : [];
        foreach (collect($rows)->groupBy(fn ($r) => "{$r->branch_id}|{$r->d}") as $group) {
            $lines = [];
            $first = $group->first();
            foreach ($group as $m) {
                $counter = self::STOCK_COUNTER[$m->type] ?? throw new DomainException("Stock movement type “{$m->type}” has no account.", 'gl_account_missing');
                if ($m->source_type === 'stock_cost_run' && isset($runAccounts[$m->source_id])) {
                    $counter = $runAccounts[$m->source_id];
                }
                if (isset($containers[$m->product_id]) && in_array($m->type, ['sale', 'sale_return'], true)) {
                    $counter = 'containers_out';
                }
                $project = in_array($m->type, ['project_issue', 'project_return'], true) ? ($projects[$m->source_id] ?? null) : null;
                if ($project && $project->billing === 'internal') {
                    $counter = 'project_costs';
                }
                $job = in_array($m->type, ['maintenance_issue', 'maintenance_return'], true) ? ($jobs[$m->source_id] ?? null) : null;
                if ($job && $job->owner === 'customer') {
                    $counter = $job->chargeable ? 'cogs' : 'warranty_costs';
                }
                $lines[] = ['account' => 'inventory', 'amount' => (int) $m->value, 'branch_id' => $m->branch_id];
                $lines[] = ['account' => $counter, 'amount' => -(int) $m->value, 'project_id' => $project?->project_id,
                    'branch_id' => $m->type === 'transfer_in' && $m->source_type === 'stock_transfer' ? ($senders[$m->source_id] ?? $m->branch_id) : $m->branch_id];
            }
            $this->gl->post($actor, $first->d, 'auto', "Stock at cost {$codes[$first->branch_id]} {$first->d}", $lines,
                $group->map(fn ($m) => ['stock_movement', $m->id])->all(), 'stock', late: true);
        }

        return count($rows);
    }

    private function invoices(Actor $actor, int $batch): int
    {
        $rows = $this->rows('invoices', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.customer_id', 's.customer_name', 's.net_minor',
            's.total_minor', 's.tax_breakdown', 's.project_id']);
        foreach ($rows as $i) {
            $this->gl->post($actor, $i->d, 'auto', "Invoice {$i->number} {$i->customer_name}", [
                ['account' => 'receivables', 'amount' => (int) $i->total_minor, 'branch_id' => $i->branch_id, 'party_type' => 'customer', 'party_id' => $i->customer_id],
                ['account' => $i->project_id ? 'sales_projects' : 'sales_invoice', 'amount' => -(int) $i->net_minor, 'branch_id' => $i->branch_id, 'project_id' => $i->project_id],
                ...$this->taxLines($i->tax_breakdown, -1, $i->branch_id),
            ], [['invoice', $i->id]], 'invoices', late: true);
        }

        return count($rows);
    }

    private function credit_notes(Actor $actor, int $batch): int
    {
        $rows = $this->rows('credit_notes', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.customer_id', 's.net_minor', 's.tax_minor', 's.total_minor', 's.invoice_id', 's.kind']);
        foreach ($rows as $c) {
            $inv = $c->invoice_id ? DB::table('invoices')->where('id', $c->invoice_id)->first(['number', 'tax_minor', 'tax_breakdown']) : null;
            // Part of an invoice (a rebate, or what earlier rebates left): its tax in the invoice's proportion.
            $ratio = $inv && (int) $inv->tax_minor ? (int) $c->tax_minor / (int) $inv->tax_minor : 0;
            $tax = array_map(fn ($t) => ['amount_minor' => (int) round($t['amount_minor'] * $ratio)] + $t, $inv ? (json_decode($inv->tax_breakdown ?? '[]', true) ?: []) : []);
            $gap = (int) $c->tax_minor - array_sum(array_column($tax, 'amount_minor')); // rounding stays on the first tax
            if ($gap && $tax) {
                $tax[0]['amount_minor'] += $gap;
            }
            $this->gl->post($actor, $c->d, 'auto', ($c->kind === 'rebate' ? 'Rebate' : 'Credit note')." {$c->number}".($inv ? " on {$inv->number}" : ''), [
                ['account' => 'receivables', 'amount' => -(int) $c->total_minor, 'branch_id' => $c->branch_id, 'party_type' => 'customer', 'party_id' => $c->customer_id],
                ['account' => $c->kind === 'rebate' ? 'sales_rebates' : 'sales_invoice', 'amount' => (int) $c->net_minor, 'branch_id' => $c->branch_id],
                ...$this->taxLines($tax, 1, $c->branch_id),
            ], [['credit_note', $c->id]], 'credit_notes', late: true);
        }

        return count($rows);
    }

    private function customer_payments(Actor $actor, int $batch): int
    {
        $rows = $this->rows('customer_payments', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.customer_id', 's.method', 's.amount_minor', 's.shift_id']);
        foreach ($rows as $p) {
            $key = $p->method === 'cash' && $p->shift_id ? 'cash_till' : (self::METHOD[$p->method] ?? 'bank');
            $this->gl->post($actor, $p->d, 'auto', "Customer payment {$p->number}", [
                ['account' => $key, 'amount' => (int) $p->amount_minor, 'branch_id' => $p->branch_id],
                ['account' => 'receivables', 'amount' => -(int) $p->amount_minor, 'branch_id' => $p->branch_id, 'party_type' => 'customer', 'party_id' => $p->customer_id],
            ], [['customer_payment', $p->id]], 'customer_payments', late: true);
        }

        return count($rows);
    }

    private function customer_refunds(Actor $actor, int $batch): int
    {
        $rows = $this->rows('customer_refunds', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.customer_id', 's.method', 's.amount_minor']);
        foreach ($rows as $r) {
            $this->gl->post($actor, $r->d, 'auto', "Credit paid back {$r->number}", [
                ['account' => 'receivables', 'amount' => (int) $r->amount_minor, 'branch_id' => $r->branch_id, 'party_type' => 'customer', 'party_id' => $r->customer_id],
                ['account' => self::METHOD[$r->method] ?? 'bank', 'amount' => -(int) $r->amount_minor, 'branch_id' => $r->branch_id],
            ], [['customer_refund', $r->id]], 'customer_refunds', late: true);
        }

        return count($rows);
    }

    private function customer_openings(Actor $actor, int $batch): int
    {
        $rows = $this->rows('customer_openings', $actor->tenantId, $batch, ['s.id', 's.customer_id', 's.branch_id', 's.amount_minor']);
        foreach ($rows as $o) {
            $branch = $o->branch_id ?? $this->hq;
            $this->gl->post($actor, $o->d, 'auto', 'Customer opening balance', [
                ['account' => 'receivables', 'amount' => (int) $o->amount_minor, 'branch_id' => $branch, 'party_type' => 'customer', 'party_id' => $o->customer_id],
                ['account' => 'opening_equity', 'amount' => -(int) $o->amount_minor, 'branch_id' => $branch],
            ], [['customer_ledger', $o->id]], 'customer_openings', late: true);
        }

        return count($rows);
    }

    private function online_orders(Actor $actor, int $batch): int
    {
        $rows = $this->rows('online_orders', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.net_minor', 's.total_minor', 's.tax_breakdown', 's.payment_method']);
        foreach ($rows as $o) {
            $this->gl->post($actor, $o->d, 'auto', "Online order {$o->number}", [
                ['account' => self::METHOD[$o->payment_method ?? 'online'] ?? 'online_clearing', 'amount' => (int) $o->total_minor, 'branch_id' => $o->branch_id],
                ['account' => 'sales_online', 'amount' => -(int) $o->net_minor, 'branch_id' => $o->branch_id],
                ...$this->taxLines($o->tax_breakdown, -1, $o->branch_id),
            ], [['sales_order', $o->id]], 'online_orders', late: true);
        }

        return count($rows);
    }

    private function shifts(Actor $actor, int $batch): int
    {
        $rows = $this->rows('shifts', $actor->tenantId, $batch, ['s.id', 's.branch_id', 's.over_short_minor']);
        foreach ($rows as $s) {
            $this->gl->post($actor, $s->d, 'auto', ((int) $s->over_short_minor > 0 ? 'Cash over' : 'Cash short').' at shift close', [
                ['account' => 'cash_till', 'amount' => (int) $s->over_short_minor, 'branch_id' => $s->branch_id],
                ['account' => 'cash_over_short', 'amount' => -(int) $s->over_short_minor, 'branch_id' => $s->branch_id],
            ], [['shift', $s->id]], 'shifts', late: true);
        }

        return count($rows);
    }

    /** Cash moved between the cash accounts by the vault chain (CashControl): one entry each, so every step can be traced. */
    private function cash(Actor $actor, int $batch): int
    {
        $rows = $this->rows('cash', $actor->tenantId, $batch, ['s.id', 's.branch_id', 's.from_account', 's.to_account', 's.amount_minor', 's.memo', 's.party_type', 's.party_id']);
        foreach ($rows as $m) {
            $this->gl->post($actor, $m->d, 'auto', $m->memo, [
                ['account' => $m->to_account, 'amount' => (int) $m->amount_minor, 'branch_id' => $m->branch_id, 'party_type' => $m->party_type, 'party_id' => $m->party_id],
                ['account' => $m->from_account, 'amount' => -(int) $m->amount_minor, 'branch_id' => $m->branch_id],
            ], [['cash_movement', $m->id]], 'cash', late: true);
        }

        return count($rows);
    }

    /**
     * Points earned are a cost and a debt to the customer (1 point = 1 pesewa); points taken back or expired reverse it.
     * Points brought over from an old system (opening) are a debt already owed: against opening balances, not a cost.
     */
    private function loyalty(Actor $actor, int $batch): int
    {
        $rows = $this->rows('loyalty', $actor->tenantId, $batch, ['s.id', 's.points', 's.type']);
        foreach (collect($rows)->groupBy('d') as $d => $group) {
            $lines = [];
            foreach ($group->groupBy(fn ($r) => $r->type === 'opening' ? 'opening_equity' : 'loyalty_expense') as $counter => $part) {
                $sum = (int) $part->sum('points');
                $lines[] = ['account' => $counter, 'amount' => $sum, 'branch_id' => $this->hq];
                $lines[] = ['account' => 'loyalty', 'amount' => -$sum, 'branch_id' => $this->hq];
            }
            $this->gl->post($actor, $d, 'auto', "Loyalty points {$d}", $lines, $group->map(fn ($r) => ['loyalty_ledger', $r->id])->all(), 'loyalty', late: true);
        }

        return count($rows);
    }

    /** Gift cards sold in the back office (money in, debt to the holder), balances brought over at go-live, and balances that expired (income). */
    private function stored_value(Actor $actor, int $batch): int
    {
        $rows = $this->rows('stored_value', $actor->tenantId, $batch, ['s.id', 's.type', 's.amount_minor', 's.doc_number', 's.doc_type']);
        foreach (collect($rows)->groupBy('d') as $d => $group) {
            $lines = [];
            foreach ($group as $r) {
                $counter = match (true) {
                    $r->type === 'expire' => 'breakage',
                    str_ends_with((string) $r->doc_type, '_opening') => 'opening_equity', // unspent cards brought over from an old system
                    default => self::METHOD[strtok((string) $r->doc_number, ' ')] ?? 'cash_office',
                };
                $lines[] = ['account' => 'stored_value', 'amount' => -(int) $r->amount_minor, 'branch_id' => $this->hq];
                $lines[] = ['account' => $counter, 'amount' => (int) $r->amount_minor, 'branch_id' => $this->hq];
            }
            $this->gl->post($actor, $d, 'auto', "Gift cards and store credit {$d}", $lines, $group->map(fn ($r) => ['stored_value_ledger', $r->id])->all(),
                'stored_value', late: true);
        }

        return count($rows);
    }

    /**
     * Stock lines clear goods-received-not-billed at the receipt cost; any price difference goes to purchase price
     * differences. Recoverable tax is claimable input tax; tax that is not recoverable is a cost of the line.
     */
    private function supplier_bills(Actor $actor, int $batch): int
    {
        $rows = $this->rows('supplier_bills', $actor->tenantId, $batch, ['s.id', 's.number', 's.supplier_id', 's.branch_id', 's.total_minor', 's.supplier_invoice_no']);
        $recoverable = DB::table('tax_rates')->where('tenant_id', $actor->tenantId)->pluck('input_recoverable', 'code');
        $billing = DB::table('projects')->where('tenant_id', $actor->tenantId)->pluck('billing', 'id');
        foreach ($rows as $b) {
            $lines = [['account' => 'payables', 'amount' => -(int) $b->total_minor, 'branch_id' => $b->branch_id, 'party_type' => 'supplier', 'party_id' => $b->supplier_id]];
            foreach (DB::table('supplier_bill_lines')->where('supplier_bill_id', $b->id)->get() as $l) {
                $costAccount = $l->account_id ? Account::withoutGlobalScopes()->findOrFail($l->account_id) : 'price_variance';
                if ($l->goods_receipt_line_id) {
                    $lines[] = ['account' => 'grni', 'amount' => (int) $l->received_value_minor, 'branch_id' => $b->branch_id];
                    $lines[] = ['account' => $costAccount, 'amount' => (int) $l->net_minor - (int) $l->received_value_minor, 'branch_id' => $b->branch_id];
                } else { // an expense line, or a service on an order: charged to the department (cost centre) when given
                    // Bought for a billed project: its work in progress until invoiced.
                    $account = $l->project_id && ($billing[$l->project_id] ?? 'internal') !== 'internal' ? 'project_wip' : $costAccount;
                    $lines[] = ['account' => $account, 'amount' => (int) $l->net_minor, 'branch_id' => $b->branch_id, 'department_id' => $l->department_id, 'project_id' => $l->project_id];
                }
                foreach (json_decode($l->tax_breakdown, true) ?? [] as $t) {
                    $lines[] = ['account' => ($recoverable[$t['code']] ?? true) ? "input_tax:{$t['code']}" : $costAccount, 'amount' => (int) $t['amount_minor'], 'branch_id' => $b->branch_id];
                }
            }
            $this->gl->post($actor, $b->d, 'auto', "Supplier bill {$b->number} ({$b->supplier_invoice_no})", $lines, [['supplier_bill', $b->id]], 'supplier_bills', late: true);
        }

        return count($rows);
    }

    /** Freight and duty spread: out of "to spread", into stock (still on hand) and cost of sales (already sold). */
    /** Cost runs with their own account: [run id => account]. */
    private function runAccounts(array $runIds): array
    {
        if ($runIds === []) {
            return [];
        }
        $ids = DB::table('stock_cost_runs')->whereIn('id', $runIds)->whereNotNull('account_id')->pluck('account_id', 'id');
        $accounts = Account::withoutGlobalScopes()->whereIn('id', $ids->values()->unique()->all())->get()->keyBy('id');

        return $ids->map(fn ($id) => $accounts[$id])->all();
    }

    /** Sales made before a cost run cost nothing: the run adds their estimated cost, per branch, in one entry. */
    private function stock_cost_runs(Actor $actor, int $batch): int
    {
        $rows = $this->rows('stock_cost_runs', $actor->tenantId, $batch, ['s.id', 's.number']);
        $accounts = $this->runAccounts(array_column($rows, 'id'));
        foreach ($rows as $r) {
            $lines = [];
            foreach (DB::table('stock_cost_run_lines')->where('stock_cost_run_id', $r->id)->whereNotNull('branch_id')->groupBy('branch_id')->selectRaw('branch_id, SUM(catch_up_minor)::bigint AS v')->get() as $b) {
                $lines[] = ['account' => 'cogs', 'amount' => (int) $b->v, 'branch_id' => $b->branch_id];
                $lines[] = ['account' => $accounts[$r->id] ?? 'opening_equity', 'amount' => -(int) $b->v, 'branch_id' => $b->branch_id];
            }
            $this->gl->post($actor, $r->d, 'auto', "Cost of past sales {$r->number}", $lines, [['stock_cost_run', $r->id]], 'stock_cost_runs', late: true);
        }

        return count($rows);
    }

    private function landed_costs(Actor $actor, int $batch): int
    {
        $rows = $this->rows('landed_costs', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.total_minor', 's.to_stock_minor', 's.to_cogs_minor', 's.purpose']);
        foreach ($rows as $l) {
            $this->gl->post($actor, $l->d, 'auto', "Landed cost {$l->number}", array_values(array_filter([
                (int) $l->to_stock_minor !== 0 ? ['account' => 'inventory', 'amount' => (int) $l->to_stock_minor, 'branch_id' => $l->branch_id] : null,
                (int) $l->to_cogs_minor !== 0 ? ['account' => 'cogs', 'amount' => (int) $l->to_cogs_minor, 'branch_id' => $l->branch_id] : null,
                // Freight was put in clearing by its own bill; a discount or correction sits in price differences.
                ['account' => $l->purpose === 'bill' ? 'price_variance' : 'landed_clearing', 'amount' => -(int) $l->total_minor, 'branch_id' => $l->branch_id],
            ])), [['landed_cost', $l->id]], 'landed_costs', late: true);
        }

        return count($rows);
    }

    private function supplier_payments(Actor $actor, int $batch): int
    {
        $rows = $this->rows('supplier_payments', $actor->tenantId, $batch, ['s.id', 's.number', 's.supplier_id', 's.branch_id', 's.account_id', 's.amount_minor', 's.wht_minor', 's.discount_minor']);
        foreach ($rows as $p) {
            // The supplier's account goes down by the full amount; the bank by what was paid; the rest is owed to GRA.
            $wht = (int) $p->wht_minor;
            $discount = (int) $p->discount_minor;
            $this->gl->post($actor, $p->d, 'auto', "Supplier payment {$p->number}", array_values(array_filter([
                ['account' => 'payables', 'amount' => (int) $p->amount_minor, 'branch_id' => $p->branch_id, 'party_type' => 'supplier', 'party_id' => $p->supplier_id],
                ['account' => Account::withoutGlobalScopes()->findOrFail($p->account_id), 'amount' => -((int) $p->amount_minor - $wht - $discount), 'branch_id' => $p->branch_id],
                $wht > 0 ? ['account' => 'wht_payable', 'amount' => -$wht, 'branch_id' => $p->branch_id] : null,
                $discount > 0 ? ['account' => 'discount_received', 'amount' => -$discount, 'branch_id' => $p->branch_id] : null,
            ])), [['supplier_payment', $p->id]], 'supplier_payments', late: true);
        }

        return count($rows);
    }

    private function supplier_openings(Actor $actor, int $batch): int
    {
        $rows = $this->rows('supplier_openings', $actor->tenantId, $batch, ['s.id', 's.supplier_id', 's.branch_id', 's.amount_minor']);
        foreach ($rows as $o) {
            $branch = $o->branch_id ?? $this->hq;
            $this->gl->post($actor, $o->d, 'auto', 'Supplier opening balance', [
                ['account' => 'payables', 'amount' => -(int) $o->amount_minor, 'branch_id' => $branch, 'party_type' => 'supplier', 'party_id' => $o->supplier_id],
                ['account' => 'opening_equity', 'amount' => (int) $o->amount_minor, 'branch_id' => $branch],
            ], [['supplier_ledger', $o->id]], 'supplier_openings', late: true);
        }

        return count($rows);
    }

    /** Goods sent back: a credit note or replacement reduces what we owe the supplier; with no credit they are a stock loss. */
    private function supplier_returns(Actor $actor, int $batch): int
    {
        $rows = $this->rows('supplier_returns', $actor->tenantId, $batch, ['s.id', 's.number', 's.supplier_id', 's.branch_id', 's.settlement', 's.total_minor']);
        foreach ($rows as $r) {
            $debit = $r->settlement === 'none' ? ['account' => 'stock_adjustment']
                : ['account' => 'payables', 'party_type' => 'supplier', 'party_id' => $r->supplier_id];
            $this->gl->post($actor, $r->d, 'auto', "Returned to supplier {$r->number}", [
                $debit + ['amount' => (int) $r->total_minor, 'branch_id' => $r->branch_id],
                ['account' => 'supplier_returns', 'amount' => -(int) $r->total_minor, 'branch_id' => $r->branch_id],
            ], [['supplier_return', $r->id]], 'supplier_returns', late: true);
        }

        return count($rows);
    }

    /** The supplier refunded a return: the money in, the rest of its cost a stock loss. */
    private function supplier_refunds(Actor $actor, int $batch): int
    {
        $rows = $this->rows('supplier_refunds', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.total_minor', 's.refund_minor', 's.refund_account_id']);
        foreach ($rows as $r) {
            $refund = (int) $r->refund_minor;
            $lines = [['account' => 'supplier_returns', 'amount' => -(int) $r->total_minor, 'branch_id' => $r->branch_id],
                ['account' => 'stock_adjustment', 'amount' => (int) $r->total_minor - $refund, 'branch_id' => $r->branch_id]];
            if ($refund > 0) {
                $lines[] = ['account' => Account::withoutGlobalScopes()->findOrFail($r->refund_account_id), 'amount' => $refund, 'branch_id' => $r->branch_id];
            }
            $this->gl->post($actor, $r->d, 'auto', "Refund for return {$r->number}", $lines, [['supplier_return_refund', $r->id]], 'supplier_refunds', late: true);
        }

        return count($rows);
    }

    private function money_transfers(Actor $actor, int $batch): int
    {
        $rows = $this->rows('money_transfers', $actor->tenantId, $batch, ['s.id', 's.number', 's.from_account_id', 's.to_account_id', 's.branch_id', 's.to_branch_id', 's.amount_minor']);
        foreach ($rows as $t) {
            $this->gl->post($actor, $t->d, 'auto', "Money moved {$t->number}", [
                ['account' => Account::withoutGlobalScopes()->findOrFail($t->to_account_id), 'amount' => (int) $t->amount_minor, 'branch_id' => $t->to_branch_id],
                ['account' => Account::withoutGlobalScopes()->findOrFail($t->from_account_id), 'amount' => -(int) $t->amount_minor, 'branch_id' => $t->branch_id],
            ], [['money_transfer', $t->id]], 'money_transfers', late: true);
        }

        return count($rows);
    }

    /** What the NHIA paid on a claim comes in; what it did not pay is written off. */
    private function nhis_claims(Actor $actor, int $batch): int
    {
        $rows = $this->rows('nhis_claims', $actor->tenantId, $batch, ['s.id', 's.number', 's.branch_id', 's.claimed_minor', 's.paid_minor', 's.rejected_minor', 's.paid_method']);
        foreach ($rows as $c) {
            $this->gl->post($actor, $c->d, 'auto', "NHIS claim {$c->number}", array_values(array_filter([
                (int) $c->paid_minor ? ['account' => self::METHOD[$c->paid_method] ?? 'bank', 'amount' => (int) $c->paid_minor, 'branch_id' => $c->branch_id] : null,
                (int) $c->rejected_minor ? ['account' => 'nhis_rejected', 'amount' => (int) $c->rejected_minor, 'branch_id' => $c->branch_id] : null,
                ['account' => 'nhis_receivable', 'amount' => -(int) $c->claimed_minor, 'branch_id' => $c->branch_id],
            ])), [['nhis_claim', $c->id]], 'nhis_claims', late: true);
        }

        return count($rows);
    }

    private function expense_claims(Actor $actor, int $batch): int
    {
        $rows = $this->rows('expense_claims', $actor->tenantId, $batch, ['s.id', 's.number', 's.account_id', 's.paid_from_account_id', 's.branch_id', 's.amount_minor', 's.description', 's.project_id']);
        $billing = DB::table('projects')->where('tenant_id', $actor->tenantId)->pluck('billing', 'id');
        foreach ($rows as $e) {
            $wip = $e->project_id && ($billing[$e->project_id] ?? 'internal') !== 'internal'; // for a billed project: its work in progress
            $this->gl->post($actor, $e->d, 'auto', "Expense {$e->number}: {$e->description}", [
                ['account' => $wip ? 'project_wip' : Account::withoutGlobalScopes()->findOrFail($e->account_id), 'amount' => (int) $e->amount_minor, 'branch_id' => $e->branch_id,
                    'project_id' => $e->project_id],
                ['account' => Account::withoutGlobalScopes()->findOrFail($e->paid_from_account_id), 'amount' => -(int) $e->amount_minor, 'branch_id' => $e->branch_id],
            ], [['expense_claim', $e->id]], 'expense_claims', late: true);
        }

        return count($rows);
    }

    /** A billed project's costs leave work in progress for project costs when they are invoiced (or the project closes). */
    private function project_billings(Actor $actor, int $batch): int
    {
        $rows = $this->rows('project_billings', $actor->tenantId, $batch, ['s.id', 's.project_id', 's.branch_id', 's.released_minor', 's.reason']);
        $numbers = DB::table('projects')->whereIn('id', array_unique(array_column($rows, 'project_id')))->pluck('number', 'id');
        foreach ($rows as $r) {
            $this->gl->post($actor, $r->d, 'auto', 'Project '.($numbers[$r->project_id] ?? '').($r->reason === 'close' ? ' closed' : ' invoiced').': costs out of work in progress', [
                ['account' => 'project_costs', 'amount' => (int) $r->released_minor, 'branch_id' => $r->branch_id, 'project_id' => $r->project_id],
                ['account' => 'project_wip', 'amount' => -(int) $r->released_minor, 'branch_id' => $r->branch_id, 'project_id' => $r->project_id],
            ], [['project_billing', $r->id]], 'project_billings', late: true);
        }

        return count($rows);
    }

    /** One entry per month: each asset's charge to its class's depreciation expense and accumulated depreciation accounts. */
    private function depreciation(Actor $actor, int $batch): int
    {
        $rows = $this->rows('depreciation', $actor->tenantId, $batch, ['s.id', 's.amount_minor', 's.fixed_asset_id']);
        $assets = DB::table('fixed_assets as a')->join('asset_classes as c', 'c.id', '=', 'a.asset_class_id')
            ->whereIn('a.id', array_unique(array_column($rows, 'fixed_asset_id')))->get(['a.id', 'a.branch_id', 'c.expense_account_id', 'c.accumulated_account_id'])->keyBy('id');
        foreach (collect($rows)->groupBy('d') as $d => $group) {
            $lines = [];
            foreach ($group as $r) {
                $a = $assets[$r->fixed_asset_id];
                $lines[] = ['account' => Account::withoutGlobalScopes()->findOrFail($a->expense_account_id), 'amount' => (int) $r->amount_minor, 'branch_id' => $a->branch_id];
                $lines[] = ['account' => Account::withoutGlobalScopes()->findOrFail($a->accumulated_account_id), 'amount' => -(int) $r->amount_minor, 'branch_id' => $a->branch_id];
            }
            $this->gl->post($actor, min($d, now()->toDateString()), 'auto', 'Depreciation '.substr($d, 0, 7), $lines,
                $group->map(fn ($r) => ['asset_depreciation', $r->id])->all(), 'depreciation', late: true);
        }

        return count($rows);
    }

    /** Off the books: cost out, depreciation to date out, money in, and the difference is a gain or loss. */
    private function asset_disposals(Actor $actor, int $batch): int
    {
        $rows = $this->rows('asset_disposals', $actor->tenantId, $batch, ['s.id', 's.number', 's.name', 's.branch_id', 's.asset_class_id', 's.cost_minor',
            's.opening_depreciation_minor', 's.disposal_proceeds_minor', 's.proceeds_account_id']);
        foreach ($rows as $a) {
            $class = DB::table('asset_classes')->where('id', $a->asset_class_id)->first();
            $dep = (int) $a->opening_depreciation_minor + (int) DB::table('asset_depreciation')->where('fixed_asset_id', $a->id)->sum('amount_minor');
            $proceeds = (int) $a->disposal_proceeds_minor;
            $lines = [
                ['account' => Account::withoutGlobalScopes()->findOrFail($class->cost_account_id), 'amount' => -(int) $a->cost_minor, 'branch_id' => $a->branch_id],
                ['account' => Account::withoutGlobalScopes()->findOrFail($class->accumulated_account_id), 'amount' => $dep, 'branch_id' => $a->branch_id],
                ['account' => 'disposal', 'amount' => (int) $a->cost_minor - $dep - $proceeds, 'branch_id' => $a->branch_id],
            ];
            if ($proceeds > 0) {
                $lines[] = ['account' => Account::withoutGlobalScopes()->findOrFail($a->proceeds_account_id), 'amount' => $proceeds, 'branch_id' => $a->branch_id];
            }
            $this->gl->post($actor, $a->d, 'auto', "Asset {$a->number} {$a->name} disposed of", $lines, [['fixed_asset_disposal', $a->id]], 'asset_disposals', late: true);
        }

        return count($rows);
    }

    private function staff_loans(Actor $actor, int $batch): int
    {
        $rows = $this->rows('staff_loans', $actor->tenantId, $batch, ['s.id', 's.number', 's.principal_minor', 's.paid_from_account_id', 's.employee_id']);
        foreach ($rows as $l) {
            $branch = DB::table('employees')->where('id', $l->employee_id)->value('branch_id');
            $this->gl->post($actor, $l->d, 'auto', "Staff loan / advance {$l->number}", [
                ['account' => 'staff_loans', 'amount' => (int) $l->principal_minor, 'branch_id' => $branch, 'party_type' => 'employee', 'party_id' => $l->employee_id],
                ['account' => Account::withoutGlobalScopes()->findOrFail($l->paid_from_account_id), 'amount' => -(int) $l->principal_minor, 'branch_id' => $branch],
            ], [['employee_loan', $l->id]], 'staff_loans', late: true);
        }

        return count($rows);
    }

    /** Wages and the employer's SSNIT as costs; what is owed to GRA, SSNIT, pension trustees, the welfare fund and the staff as liabilities. */
    private function payroll(Actor $actor, int $batch): int
    {
        $rows = $this->rows('payroll', $actor->tenantId, $batch, ['s.id', 's.number', 's.year', 's.month']);
        $accounts = [];
        foreach ($rows as $run) {
            $lines = [];
            foreach (DB::table('payslips')->where('payroll_run_id', $run->id)->get() as $p) {
                $b = $p->branch_id;
                foreach (json_decode($p->lines, true) as $l) { // the company's own deductions, owed to whoever they are for
                    if ($l['kind'] === 'deduction' && isset($l['item'])) {
                        $own = ($l['account'] ?? null) ? $accounts[$l['account']] ??= Account::withoutGlobalScopes()->findOrFail($l['account']) : 'staff_deductions';
                        $lines[] = ['account' => $own, 'amount' => -(int) $l['amount_minor'], 'branch_id' => $b, 'memo' => $l['name']];
                    }
                }
                array_push($lines,
                    ['account' => 'salaries', 'amount' => (int) $p->gross_minor - (int) $p->tips_minor, 'branch_id' => $b],
                    ['account' => 'tips_payable', 'amount' => (int) $p->tips_minor, 'branch_id' => $b], // tips were owed since the sale
                    ['account' => 'ssnit_employer', 'amount' => (int) $p->ssnit_employer_minor, 'branch_id' => $b],
                    ['account' => 'ssnit', 'amount' => -(int) $p->tier1_minor, 'branch_id' => $b],
                    ['account' => 'tier2', 'amount' => -(int) $p->tier2_minor, 'branch_id' => $b],
                    ['account' => 'paye', 'amount' => -(int) $p->paye_minor, 'branch_id' => $b],
                    ['account' => 'tier3', 'amount' => -(int) $p->tier3_minor, 'branch_id' => $b],
                    ['account' => 'welfare', 'amount' => -(int) $p->welfare_minor, 'branch_id' => $b],
                    ['account' => 'staff_loans', 'amount' => -(int) $p->loans_minor, 'branch_id' => $b, 'party_type' => 'employee', 'party_id' => $p->employee_id],
                    ['account' => 'net_pay', 'amount' => -(int) $p->net_minor, 'branch_id' => $b],
                );
            }
            $this->gl->post($actor, $run->d, 'auto', sprintf('Payroll %s (%04d-%02d)', $run->number, $run->year, $run->month), $lines, [['payroll_run', $run->id]], 'payroll', late: true);
        }

        return count($rows);
    }

    private function payroll_payments(Actor $actor, int $batch): int
    {
        $rows = $this->rows('payroll_payments', $actor->tenantId, $batch, ['s.id', 's.number', 's.bank_account_id', 's.cash_account_id']);
        foreach ($rows as $run) {
            $lines = [];
            foreach (DB::table('payslips')->where('payroll_run_id', $run->id)->get() as $p) {
                if ((int) $p->net_minor === 0) {
                    continue;
                }
                $cash = (json_decode($p->employee, true)['pay_method'] ?? '') === 'cash';
                $lines[] = ['account' => 'net_pay', 'amount' => (int) $p->net_minor, 'branch_id' => $p->branch_id];
                $lines[] = ['account' => Account::withoutGlobalScopes()->findOrFail($cash ? $run->cash_account_id : $run->bank_account_id), 'amount' => -(int) $p->net_minor,
                    'branch_id' => $p->branch_id];
            }
            $this->gl->post($actor, $run->d, 'auto', "Salaries paid {$run->number}", $lines, [['payroll_payment', $run->id]], 'payroll_payments', late: true);
        }

        return count($rows);
    }
}
