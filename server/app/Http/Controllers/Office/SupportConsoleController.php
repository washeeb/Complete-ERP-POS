<?php

namespace App\Http\Controllers\Office;

use App\Domain\Licensing\Vendor\SupportConsole;
use App\Domain\Licensing\Vendor\VendorLicensing;
use App\Http\Controllers\Controller;
use App\Models\Vendor\VendorLicense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Licences → Support console on the licence server (restored 2026-12-03): every client installation worst first, and
 * one installation's whole health report. Only SyncLytics staff on the licence server (VendorLicensing::allowed); a
 * client's own server has no licences to show and answers 403.
 */
final class SupportConsoleController extends Controller
{
    /** q: client or reference; show: attention (needs attention or not reporting) | all */
    public function index(Request $request): JsonResponse
    {
        abort_unless(VendorLicensing::allowed($request->user()), 403);
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $rows = SupportConsole::licences()->map(fn (VendorLicense $l) => SupportConsole::row($l));
        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower($r['client'].' '.$r['reference']), $q));
        }
        $all = $rows;
        if ($request->query('show') === 'attention') {
            $rows = $rows->whereIn('state', ['fail', 'silent']);
        }

        return response()->json(['rows' => $rows->values()->all(), 'total' => $rows->count(), 'counts' => $all->countBy('state')->all(),
            'labels' => SupportConsole::LABELS]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        abort_unless(VendorLicensing::allowed($request->user()), 403);
        $l = VendorLicense::query()->with('client')->findOrFail($id);

        return response()->json(SupportConsole::detail($l));
    }
}
