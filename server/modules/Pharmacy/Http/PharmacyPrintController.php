<?php

namespace Modules\Pharmacy\Http;

use App\Http\Controllers\PrintController;
use App\Models\PriceList;
use App\Models\Warehouse;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Pharmacy\Domain\NhisClaims;
use Modules\Pharmacy\Domain\PharmacyReports;
use Modules\Pharmacy\Models\NhisClaim;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The pharmacy's printouts and files: the controlled-drug register and the NHIS claims (same checks as every printout). */
class PharmacyPrintController extends PrintController
{
    /** Controlled-drug register for a warehouse and period (Pharmacy): every movement with a running balance. */
    public function controlledRegister(Request $request): View
    {
        $w = Warehouse::findOrFail((string) $request->query('warehouse'));
        $this->allow($request, ['pharmacy.manage', 'pharmacy.dispense'], $w->branch_id, $w->tenant_id);
        [$from, $to] = $this->period($request);

        return view('print.controlled-register', ['warehouse' => $w, 'from' => $from, 'to' => $to, 'products' => PharmacyReports::controlledRegister($w->id, $from, $to),
            'company' => $this->company($w->branch_id), 'licence' => app(Settings::class)->get('pharmacy.premises_licence_no', $w->tenant_id),
            'superintendent' => app(Settings::class)->get('pharmacy.superintendent', $w->tenant_id)]);
    }

    /** NHIS claims list (CSV): medicines dispensed on prescription to NHIS members over a period. */
    public function nhisClaims(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user && $this->authz->allowsAnywhere($user, 'pharmacy.manage'), 403);
        $branchIds = $this->authz->branchIds($user, 'pharmacy.manage');
        [$from, $to] = $this->period($request);
        $rows = PharmacyReports::nhisClaims($branchIds, $from, $to);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Prescription', 'Date', 'Receipt', 'Patient', 'NHIS no.', 'NHIS expires', 'Prescriber', 'Prescriber reg. no.', 'Facility', 'Prescription ref.',
                'Pharmacist', 'Medicine', 'Generic name', 'Strength', 'FDA reg. no.', 'Qty', 'Unit', 'Amount'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [$r->number, Carbon::parse($r->occurred_at)->toDateString(), $r->receipt_no, $r->patient, $r->nhis_no, $r->nhis_expires_on, $r->prescriber_name,
                    $r->prescriber_reg_no, $r->facility, $r->reference, $r->pharmacist_name, $r->medicine, $r->generic_name, $r->strength, $r->fda_reg_no,
                    rtrim(rtrim((string) $r->qty, '0'), '.'), $r->uom_code, number_format($r->line_total_minor / 100, 2, '.', '')], ',', '"', '');
            }
            fclose($out);
        }, "nhis-claims-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv']);
    }

    /** One NHIS claim's sales (CSV), to send to the NHIA. The NHIS part of each sale is on its first row. */
    public function nhisClaim(Request $request, string $claim): StreamedResponse
    {
        $c = NhisClaim::with('branch')->findOrFail($claim);
        $this->allow($request, [NhisClaims::PERMISSION], $c->branch_id, $c->tenant_id);
        $rows = PharmacyReports::claimLines($c->id);
        $exp = Money::exponent((string) PriceList::where('is_default', true)->value('currency_code'));
        $amount = fn ($minor) => $minor === null ? '' : number_format($minor / 10 ** $exp, $exp, '.', '');

        return response()->streamDownload(function () use ($rows, $amount) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Receipt', 'Patient', 'NHIS no.', 'Prescription', 'Prescriber', 'Prescriber reg. no.', 'Facility', 'Prescription ref.', 'Medicine',
                'Generic name', 'Strength', 'FDA reg. no.', 'Qty', 'Unit', 'Amount', 'NHIS price per base unit', 'NHIS part of the sale'], ',', '"', '');
            $seen = [];
            foreach ($rows as $r) {
                fputcsv($out, [Carbon::parse($r->occurred_at)->toDateString(), $r->receipt_no, $r->patient, $r->nhis_no, $r->number, $r->prescriber_name, $r->prescriber_reg_no,
                    $r->facility, $r->reference, $r->medicine, $r->generic_name, $r->strength, $r->fda_reg_no, rtrim(rtrim((string) $r->qty, '0'), '.'), $r->uom_code,
                    $amount((int) $r->line_total_minor), $amount($r->nhis_price_minor === null ? null : (int) $r->nhis_price_minor),
                    isset($seen[$r->sale_id]) ? '' : $amount((int) $r->nhis_minor)], ',', '"', '');
                $seen[$r->sale_id] = true;
            }
            fclose($out);
        }, "nhis-claim-{$c->number}.csv", ['Content-Type' => 'text/csv']);
    }
}
