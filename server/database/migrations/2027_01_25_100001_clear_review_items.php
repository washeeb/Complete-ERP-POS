<?php

use App\Domain\Pos\SaleService;
use App\Support\Words;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Review items say exactly what to deal with. One open item per repeating situation (a product below zero in a
 * warehouse) with how often it happened; and the items already there are reworded the same way (a one-time backfill):
 * "1 line(s) sold at a price different from the current one" names the product and both prices, and "is at -2.000"
 * becomes "is at -2 BOX".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_items', function (Blueprint $t) {
            $t->string('group_key', 150)->nullable(); // the same situation, still open, is brought up to date instead of repeated
            $t->unsignedInteger('occurrences')->default(1);
            $t->timestamp('last_seen_at')->nullable();
            $t->index(['tenant_id', 'type', 'group_key', 'status']);
        });
        $this->reword();
    }

    /** The items already there, in the new wording (also run by its test). */
    public function reword(): void
    {
        DB::table('review_items')->where('type', 'offline_price')->where('summary', 'like', '%line(s) sold at a price different%')->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $r) {
                    $details = json_decode((string) $r->details, true) ?: [];
                    $lines = $details['lines'] ?? [];
                    if (! $lines) {
                        continue;
                    }
                    $receipt = trim(explode(':', $r->summary, 2)[0]);
                    $currency = DB::table('sales')->where('id', $r->subject_id)->value('currency_code') ?: 'GHS';
                    DB::table('review_items')->where('id', $r->id)->update(['summary' => Words::fit($receipt.': '.SaleService::priceDiffSummary($lines, $currency)),
                        'details' => json_encode($details + ['currency' => $currency, 'sale_id' => $r->subject_id, 'receipt_no' => $receipt])]);
                }
            });

        DB::table('review_items')->where('type', 'negative_stock')->where('summary', 'like', '% — count it')->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $r) {
                    if (! preg_match('/^(.*) is at (-?[\d.]+) in (\S+) after (.*) — count it$/u', $r->summary, $m)) {
                        continue;
                    }
                    $p = DB::table('products')->leftJoin('uoms', 'uoms.id', '=', 'products.base_uom_id')->where('products.id', $r->subject_id)
                        ->first(['products.sku', 'uoms.code as unit']);
                    $wh = DB::table('warehouses')->where('tenant_id', $r->tenant_id)->where('code', $m[3])->value('id');
                    $details = (json_decode((string) $r->details, true) ?: []) + ['product_id' => $r->subject_id, 'warehouse_id' => $wh, 'on_hand' => $m[2],
                        'unit' => $p?->unit, 'after' => $m[4]];
                    DB::table('review_items')->where('id', $r->id)->update([
                        'summary' => Words::fit("{$m[1]}".($p?->sku ? " ({$p->sku})" : '').' is at '.Words::qty($m[2], $p?->unit)." in {$m[3]} after {$m[4]}: count it and put the stock right"),
                        'details' => json_encode($details), 'group_key' => $wh ? "negative_stock:{$wh}:{$r->subject_id}" : null]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('review_items', function (Blueprint $t) {
            $t->dropIndex(['tenant_id', 'type', 'group_key', 'status']);
            $t->dropColumn(['group_key', 'occurrences', 'last_seen_at']);
        });
    }
};
