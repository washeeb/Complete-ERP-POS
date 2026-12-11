<?php

namespace App\Domain\Org;

use App\Domain\Customers\Loyalty;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\CrmLead;
use App\Models\Customer;
use App\Models\MaintenanceAsset;
use App\Models\PricingRule;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StoredValue;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Modules\ModuleParts;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Words;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Duplicates (owner 2026-11-28): the same product, supplier, customer, category or brand created twice. "Merge into…"
 * keeps one: what is current moves to it (barcodes, supplier links, loyalty points, gift cards, memberships, CRM,
 * products of a category or brand), and the copy is archived, pointing at the kept one. Posted history (sales,
 * invoices, bills, stock movements, ledgers) is never rewritten: it stays on the copy, which the kept record's page
 * links to. What must be settled first (stock on hand, money owed either way, open orders) is said in plain words.
 *
 * It also finds likely duplicates: while a record is being created (same name, phone, e-mail, TIN or barcode) and
 * across the company (Possible duplicates).
 */
final class MergeService
{
    /** kind => [model, permission to merge, audit name, label]. */
    public const KINDS = [
        'product' => [Product::class, 'catalog.manage', 'product', 'product'],
        'supplier' => [Supplier::class, 'suppliers.manage', 'supplier', 'supplier'],
        'customer' => [Customer::class, 'customers.manage', 'customer', 'customer'],
        'category' => [Category::class, 'catalog.manage', 'category', 'category'],
        'brand' => [Brand::class, 'catalog.manage', 'brand', 'brand'],
    ];

    /** Words that do not make two names different ("Kasapreko Ltd" = "Kasapreko Company Limited"). */
    private const NOISE = ['ltd', 'limited', 'co', 'company', 'enterprise', 'enterprises', 'ent', 'plc', 'inc', 'gh', 'ghana', 'the', 'and'];

    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly Loyalty $loyalty) {}

    public static function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? throw new DomainException('Only products, suppliers, customers, categories and brands are merged.');
    }

    public function find(string $kind, string $id): Model
    {
        $class = self::kind($kind)[0];

        return $class::findOrFail($id);
    }

    public function allowed(?User $user, string $kind): bool
    {
        return $user !== null && $this->authz->allowsAnywhere($user, self::kind($kind)[1]);
    }

    // --- finding duplicates -------------------------------------------------------------------------------------------

    /** A name as people mean it: case, spacing, punctuation and company words ignored. */
    public static function normal(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $name))), -1, PREG_SPLIT_NO_EMPTY);
        $kept = array_values(array_diff($words, self::NOISE));

        return implode(' ', $kept ?: $words);
    }

    /** The last nine digits: 024 123 4567, +233 24 123 4567 and 233241234567 are one number. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    private static function taxKey(?string $tax): ?string
    {
        $t = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $tax));

        return strlen($t) >= 5 ? $t : null;
    }

    /** Two names close enough to be one (a typing slip): equal once normalised, or 90 % alike when long enough. */
    private static function alike(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        if (min(mb_strlen($a), mb_strlen($b)) < 6) {
            return false;
        }
        similar_text($a, $b, $percent);

        return $percent >= 90;
    }

    /**
     * Existing records that look like the one being created or edited, with why.
     *
     * @param  array{name?: ?string, phone?: ?string, email?: ?string, tax_no?: ?string, barcode?: ?string, industry_id?: ?string}  $what
     * @return list<array{id: string, name: string, detail: ?string, why: string}>
     */
    public function similar(string $kind, array $what, ?string $exceptId = null): array
    {
        [$class] = self::kind($kind);
        $found = [];
        $add = function (Model $r, string $why) use (&$found, $exceptId) {
            if ($r->getKey() === $exceptId || isset($found[$r->getKey()])) {
                return;
            }
            $found[$r->getKey()] = ['id' => $r->getKey(), 'name' => (string) $r->name, 'detail' => $this->detail($r), 'why' => $why];
        };
        $base = fn () => $this->live($class::query(), $class)
            ->when(($what['industry_id'] ?? null) && $this->hasColumn($class, 'industry_id'), fn ($q) => $q->where(fn ($q) => $q->where('industry_id', $what['industry_id'])->orWhereNull('industry_id')));

        if ($kind === 'customer' || $kind === 'supplier') {
            if ($p = self::phoneKey($what['phone'] ?? null)) {
                $base()->whereRaw("regexp_replace(coalesce(phone, ''), '\\D', '', 'g') like ?", ['%'.$p])->limit(5)->get()->each(fn ($r) => $add($r, 'same phone'));
            }
            if (filled($what['email'] ?? null)) {
                $base()->whereRaw('lower(email) = ?', [mb_strtolower(trim($what['email']))])->limit(5)->get()->each(fn ($r) => $add($r, 'same e-mail'));
            }
            if ($t = self::taxKey($what['tax_no'] ?? null)) {
                $base()->whereRaw("upper(regexp_replace(coalesce(tax_no, ''), '[^A-Za-z0-9]', '', 'g')) = ?", [$t])->limit(5)->get()->each(fn ($r) => $add($r, 'same TIN'));
            }
        }
        if ($kind === 'product' && filled($what['barcode'] ?? null)) {
            $ids = Barcode::where('code', trim($what['barcode']))->pluck('product_id');
            $base()->whereIn('id', $ids)->limit(5)->get()->each(fn ($r) => $add($r, 'same barcode'));
        }
        $name = self::normal($what['name'] ?? null);
        if (mb_strlen($name) >= 3) {
            $first = explode(' ', $name)[0];
            $base()->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_substr($first, 0, 4), '%_\\').'%'])->limit(400)->get()
                ->filter(fn ($r) => self::alike($name, self::normal($r->name)))
                ->take(5)->each(fn ($r) => $add($r, self::normal($r->name) === $name ? 'same name' : 'similar name'));
        }

        return array_values(array_slice($found, 0, 8));
    }

    /**
     * Possible duplicates across the company: groups of records with the same name (or nearly), phone, e-mail or TIN,
     * in the same industry. Largest first.
     *
     * @return list<array{why: string, records: list<array{id: string, name: string, detail: ?string, created_at: ?string}>}>
     */
    public function groups(string $kind, int $limit = 200): array
    {
        [$class] = self::kind($kind);
        $rows = $this->live($class::query(), $class)->orderBy('created_at')->limit(20000)->get();
        $parent = [];
        $why = [];
        $root = function (string $id) use (&$parent, &$root) {
            return ($parent[$id] ?? $id) === $id ? $id : ($parent[$id] = $root($parent[$id]));
        };
        $join = function (string $a, string $b, string $reason) use (&$parent, &$why, $root) {
            [$ra, $rb] = [$root($a), $root($b)];
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
            $why[$root($a)][$reason] = true;
        };
        $keys = ['name' => fn ($r) => self::normal($r->name)];
        if ($kind === 'customer' || $kind === 'supplier') {
            $keys += ['phone' => fn ($r) => self::phoneKey($r->phone), 'e-mail' => fn ($r) => filled($r->email) ? mb_strtolower(trim($r->email)) : null, 'TIN' => fn ($r) => self::taxKey($r->tax_no)];
        }
        $industry = $this->hasColumn($class, 'industry_id');
        foreach ($keys as $reason => $key) {
            $seen = [];
            foreach ($rows as $r) {
                $k = $key($r);
                if ($k === null || $k === '') {
                    continue;
                }
                $k = ($industry ? $r->industry_id : '').'|'.$k;
                isset($seen[$k]) ? $join($seen[$k], $r->getKey(), "same {$reason}") : $seen[$k] = $r->getKey();
            }
        }
        $byId = $rows->keyBy(fn ($r) => $r->getKey());
        $groups = collect($byId->keys())->groupBy(fn ($id) => $root($id))->filter(fn ($ids) => $ids->count() > 1)
            ->map(function ($ids, $r) use ($byId, $why) {
                $members = $ids->map(fn ($id) => $byId[$id]);
                $reasons = array_keys($why[$r] ?? []);
                foreach ($why as $k => $w) { // a group joined under another root keeps every reason
                    if ($ids->contains($k) && $k !== $r) {
                        $reasons = array_merge($reasons, array_keys($w));
                    }
                }

                return ['why' => implode(', ', array_unique($reasons)), 'records' => $members->map(fn ($m) => ['id' => $m->getKey(), 'name' => (string) $m->name,
                    'detail' => $this->detail($m), 'created_at' => $m->created_at?->toIso8601String()])->values()->all()];
            })->sortByDesc(fn ($g) => count($g['records']))->values();

        return $groups->take($limit)->all();
    }

    // --- merging ------------------------------------------------------------------------------------------------------

    /**
     * What merging $copy into $keep would do, and what stops it.
     *
     * @return array{moves: list<string>, blockers: list<string>}
     */
    public function preview(string $kind, Model $copy, Model $keep): array
    {
        $blockers = $this->commonBlockers($kind, $copy, $keep);
        $moves = [];
        $c = "“{$copy->name}”";
        $k = "“{$keep->name}”";
        switch ($kind) {
            case 'product':
                if ($copy->base_uom_id !== $keep->base_uom_id) {
                    $blockers[] = 'They are counted in different units: only the same product counted the same way can be merged.';
                }
                foreach (DB::table('stock_levels as s')->join('warehouses as w', 'w.id', '=', 's.warehouse_id')->where('s.product_id', $copy->getKey())
                    ->where('s.on_hand', '!=', 0)->get(['w.name', 's.on_hand']) as $s) {
                    $blockers[] = "{$c} still has ".(float) $s->on_hand." in {$s->name}: adjust it to 0 (and the same into {$k}) or transfer it first.";
                }
                $units = DB::table('product_uoms as pu')->join('uoms as u', 'u.id', '=', 'pu.uom_id')->where('pu.product_id', $copy->getKey())->get(['pu.id', 'pu.uom_id', 'u.code']);
                $codes = 0;
                foreach ($units as $u) {
                    $n = Barcode::where('product_uom_id', $u->id)->count();
                    if ($n && ! DB::table('product_uoms')->where('product_id', $keep->getKey())->where('uom_id', $u->uom_id)->exists()) {
                        $blockers[] = "{$k} has no unit {$u->code}: add it first, so the ".Words::count($n, 'barcode').' on it can move.';
                    }
                    $codes += $n;
                }
                $codes && $moves[] = Words::count($codes, 'barcode').' '.Words::verb($codes, 'moves', 'move')." to {$k}, so scanning them sells {$k}.";
                ($n = SupplierProduct::where('product_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'supplier link').' '.Words::verb($n, 'moves', 'move')." (those {$k} does not have yet).";
                Branch::whereNotNull('till_favourites')->get()->contains(fn ($b) => in_array($copy->getKey(), (array) $b->till_favourites, true))
                    && $moves[] = "Till favourites showing {$c} show {$k} instead.";
                break;
            case 'supplier':
                if ($bal = (int) DB::table('supplier_balances')->where('supplier_id', $copy->getKey())->value('balance_minor')) {
                    $blockers[] = "{$c} has a balance of ".$this->money($bal, $copy).': pay it, or clear it with a credit note, first.';
                }
                $open = PurchaseOrder::where('supplier_id', $copy->getKey())->whereIn('status', ['draft', 'pending_approval', 'approved', 'partially_received'])->pluck('number');
                $open->isNotEmpty() && $blockers[] = 'Finish or cancel its open purchase orders first: '.$open->take(5)->implode(', ').($open->count() > 5 ? '…' : '').'.';
                ($n = SupplierProduct::where('supplier_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'product link').' (supplier codes, prices) '.Words::verb($n, 'moves', 'move')." to {$k}.";
                ($n = SupplierDocument::where('supplier_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'document').' '.Words::verb($n, 'moves', 'move')." to {$k}.";
                break;
            case 'customer':
                if ($bal = (int) DB::table('customer_balances')->where('customer_id', $copy->getKey())->value('balance_minor')) {
                    $blockers[] = "{$c} ".($bal > 0 ? 'owes ' : 'is owed ').$this->money(abs($bal), $copy).': settle it first (a payment or a credit note).';
                }
                ($p = $this->loyalty->balance($copy->getKey())) && $moves[] = Words::count((int) $p, 'loyalty point').' '.Words::verb((int) $p, 'moves', 'move')." to {$k}.";
                ($n = StoredValue::where('customer_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'gift card or store credit', 'gift cards or store credits').' '.Words::verb($n, 'moves', 'move')." to {$k}.";
                ($n = CrmLead::where('customer_id', $copy->getKey())->count() + CrmDeal::where('customer_id', $copy->getKey())->count()
                    + CrmActivity::where('customer_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'CRM lead, deal or note', 'CRM leads, deals and notes').' '.Words::verb($n, 'moves', 'move')." to {$k}.";
                ($n = MaintenanceAsset::where('customer_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'serviced asset').' '.Words::verb($n, 'moves', 'move')." to {$k}.";
                break;
            case 'category':
            case 'brand':
                $col = "{$kind}_id";
                ($n = Product::where($col, $copy->getKey())->count()) && $moves[] = Words::count($n, 'product').' '.Words::verb($n, 'moves', 'move')." to {$k}.";
                if ($kind === 'category') {
                    ($n = Category::where('parent_id', $copy->getKey())->count()) && $moves[] = "{$n} sub-categor(y/ies) move under {$k}.";
                    ($n = PricingRule::where('category_id', $copy->getKey())->count()) && $moves[] = Words::count($n, 'pricing rule').' '.Words::verb($n, 'moves', 'move')." to {$k}.";
                }
                break;
        }
        foreach (ModuleParts::get()->mergeMoves()[$kind] ?? [] as [$class, $column, $what]) { // the industry modules' records, e.g. memberships
            ($n = $class::where($column, $copy->getKey())->count()) && $moves[] = Words::count($n, $what).' '.Words::verb($n, 'moves', 'move')." to {$k}.";
        }
        foreach (ModuleParts::get()->mergeSteps()[$kind] ?? [] as $step) { // e.g. a patient record
            array_push($moves, ...app($step)->moves($copy, $keep, $k, $c));
        }
        $moves[] = $kind === 'brand' ? "{$c} is then removed (nothing refers to it any more)."
            : "{$c} is archived, marked “merged into {$keep->name}”. Its past ".($kind === 'product' ? 'sales and stock movements' : 'documents')." stay on it and can be opened from {$k}.";

        return ['moves' => $moves, 'blockers' => array_values(array_unique($blockers))];
    }

    public function merge(Actor $actor, string $kind, Model $copy, Model $keep, string $reason): Model
    {
        [, $permission, $name] = self::kind($kind);
        if (! $actor->user || ! $this->authz->allowsAnywhere($actor->user, $permission)) {
            throw new AccessDenied("Merging needs the right to manage {$name}s.");
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new DomainException('Say why (for example "created twice").');
        }
        if ($blockers = $this->preview($kind, $copy, $keep)['blockers']) {
            throw new DomainException('It cannot be merged yet: '.implode(' ', $blockers));
        }
        $why = mb_substr("Merged “{$copy->name}” into “{$keep->name}”: {$reason}", 0, 255);
        $move = function (string $class, string $column) use ($actor, $copy, $keep, $why) {
            foreach ($class::where($column, $copy->getKey())->get() as $row) {
                $row->{$column} = $keep->getKey();
                $this->recorder->save($actor, $row, Str::snake(class_basename($class)).'.updated', $why);
            }
        };

        return $this->recorder->transaction(function () use ($actor, $kind, $copy, $keep, $why, $name, $move) {
            switch ($kind) {
                case 'product':
                    foreach (DB::table('product_uoms')->where('product_id', $copy->getKey())->get() as $u) {
                        $target = DB::table('product_uoms')->where('product_id', $keep->getKey())->where('uom_id', $u->uom_id)->value('id');
                        foreach (Barcode::where('product_uom_id', $u->id)->get() as $code) {
                            $code->forceFill(['product_id' => $keep->getKey(), 'product_uom_id' => $target]);
                            $this->recorder->save($actor, $code, 'barcode.updated', $why);
                        }
                        foreach (SupplierProduct::where('product_uom_id', $u->id)->get() as $link) {
                            if ($target && ! SupplierProduct::where('supplier_id', $link->supplier_id)->where('product_uom_id', $target)->exists()) {
                                $link->forceFill(['product_id' => $keep->getKey(), 'product_uom_id' => $target]);
                                $this->recorder->save($actor, $link, 'supplier_product.updated', $why);
                            }
                        }
                    }
                    foreach (Branch::whereNotNull('till_favourites')->get() as $b) {
                        $ids = (array) $b->till_favourites;
                        if (in_array($copy->getKey(), $ids, true)) {
                            $b->till_favourites = array_values(array_unique(array_map(fn ($id) => $id === $copy->getKey() ? $keep->getKey() : $id, $ids)));
                            $this->recorder->save($actor, $b, 'branch.till_favourites_changed', $why, $b->id);
                        }
                    }
                    break;
                case 'supplier':
                    foreach (SupplierProduct::where('supplier_id', $copy->getKey())->get() as $link) {
                        if (! SupplierProduct::where('supplier_id', $keep->getKey())->where('product_uom_id', $link->product_uom_id)->exists()) {
                            $link->supplier_id = $keep->getKey();
                            $this->recorder->save($actor, $link, 'supplier_product.updated', $why);
                        }
                    }
                    $move(SupplierDocument::class, 'supplier_id');
                    break;
                case 'customer':
                    if ($points = $this->loyalty->balance($copy->getKey())) {
                        $doc = (string) Str::uuid7();
                        // Two types: the ledger takes one entry per (document, type), so one type would drop the second.
                        $this->loyalty->post($actor, $copy, 'merge_out', -$points, 'customer_merge', $doc, "Merged into {$keep->name}");
                        $this->loyalty->post($actor, $keep, 'merge_in', $points, 'customer_merge', $doc, "Merged from {$copy->name}");
                    }
                    foreach ([StoredValue::class, CrmLead::class, CrmDeal::class, CrmActivity::class, MaintenanceAsset::class] as $class) {
                        $move($class, 'customer_id');
                    }
                    break;
                case 'category':
                case 'brand':
                    $move(Product::class, "{$kind}_id");
                    if ($kind === 'category') {
                        $move(PricingRule::class, 'category_id');
                        foreach (Category::where('parent_id', $copy->getKey())->whereKeyNot($keep->getKey())->get() as $child) {
                            $child->parent_id = $keep->getKey();
                            $this->recorder->save($actor, $child, 'category.updated', $why);
                        }
                    }
                    break;
            }
            foreach (ModuleParts::get()->mergeMoves()[$kind] ?? [] as [$class, $column]) {
                $move($class, $column);
            }
            foreach (ModuleParts::get()->mergeSteps()[$kind] ?? [] as $step) {
                app($step)->apply($copy, $keep, $move);
            }
            $this->recorder->audit->record($actor, "{$name}.merged_from", $keep, ['merged' => [null, $copy->name]], $why);
            if ($kind === 'brand') {
                $this->recorder->audit->record($actor, 'brand.deleted', $copy, ['name' => [$copy->name, null]], $why);
                $copy->delete();

                return $keep;
            }
            $copy->forceFill(['merged_into_id' => $keep->getKey(), 'archived_at' => now(), 'archived_by' => $actor->user?->id,
                'archive_reason' => mb_substr("Merged into {$keep->name}", 0, 255), 'is_active' => false]);
            $this->recorder->save($actor, $copy, "{$name}.merged", $why);

            return $keep;
        });
    }

    /**
     * For a record's page: what it was merged into, what was merged into it (their history stays on them), and
     * whether this person may merge it into another.
     *
     * @return array{into: ?array{id: string, name: string}, from: list<array{id: string, name: string, detail: ?string}>, can: bool}
     */
    public function block(string $kind, Model $record, ?User $user): array
    {
        $into = $record->merged_into_id ? self::kind($kind)[0]::find($record->merged_into_id) : null;

        return ['into' => $into ? ['id' => $into->getKey(), 'name' => (string) $into->name] : null, 'from' => $this->mergedFrom($kind, $record),
            'can' => ! $record->archived_at && ! $record->merged_into_id && $this->allowed($user, $kind)];
    }

    /** Records merged into this one (their history stays on them). */
    public function mergedFrom(string $kind, Model $keep): array
    {
        if ($kind === 'brand') {
            return [];
        }
        $class = self::kind($kind)[0];

        return $class::where('merged_into_id', $keep->getKey())->orderBy('name')->get()
            ->map(fn ($r) => ['id' => $r->getKey(), 'name' => (string) $r->name, 'detail' => $this->detail($r)])->all();
    }

    // --- helpers ------------------------------------------------------------------------------------------------------

    private function commonBlockers(string $kind, Model $copy, Model $keep): array
    {
        $out = [];
        if ($copy->getKey() === $keep->getKey()) {
            return ['Choose another '.self::kind($kind)[3].' to keep.'];
        }
        if ($kind !== 'brand' && ($copy->merged_into_id || $keep->merged_into_id)) {
            $out[] = ($copy->merged_into_id ? "“{$copy->name}”" : "“{$keep->name}”").' was already merged into another.';
        }
        if ($kind !== 'brand' && $keep->archived_at) {
            $out[] = "“{$keep->name}” is archived: restore it first, or keep the other one.";
        }
        if ($this->hasColumn($copy::class, 'industry_id') && $copy->industry_id && $keep->industry_id && $copy->industry_id !== $keep->industry_id) {
            $out[] = 'They belong to different industries.';
        }

        return $out;
    }

    /** Records people still use: not archived and not merged away. */
    private function live($query, string $class)
    {
        return $class === Brand::class ? $query : $query->whereNull('merged_into_id')->whereNull('archived_at');
    }

    private function hasColumn(string $class, string $column): bool
    {
        static $cache = [];
        $table = (new $class)->getTable();

        return $cache["{$table}.{$column}"] ??= Schema::hasColumn($table, $column);
    }

    /** A short line that tells two records apart: code or SKU, phone, e-mail. */
    private function detail(Model $r): ?string
    {
        $bits = array_filter([$r->sku ?? $r->code ?? null, $r->phone ?? null, $r->email ?? null]);

        return $bits ? implode(' · ', $bits) : null;
    }

    private function money(int $minor, Model $of): string
    {
        return Money::display($minor, (string) DB::table('tenants')->where('id', $of->tenant_id)->value('currency_code'));
    }
}
