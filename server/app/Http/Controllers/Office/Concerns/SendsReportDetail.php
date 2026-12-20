<?php

namespace App\Http\Controllers\Office\Concerns;

use App\Domain\Office\ReportDetail;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Support\Exports\Exporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The panel behind a figure (App\Domain\Office\ReportDetail): shown on screen, or as Excel, CSV or PDF. */
trait SendsReportDetail
{
    private function detail(?array $detail): JsonResponse
    {
        abort_if($detail === null, 404, 'There are no details for this.');

        return response()->json(ReportDetail::shown($detail));
    }

    private function detailFile(Request $request, Exporter $exporter, string $report, ?array $detail): StreamedResponse|JsonResponse
    {
        abort_if($detail === null, 404, 'There are no details for this.');
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 422, 'Choose Excel, CSV or PDF.');
        $x = ReportDetail::sheets($report, $detail);
        $actor = Actor::user($request->user(), 'web');
        try {
            return match ($format) {
                'pdf' => $exporter->pdf($actor, $x['title'], $x['sheets'], $x['filters']),
                'xlsx' => $exporter->xlsx($actor, $x['title'], $x['sheets'], $x['filters']),
                default => $exporter->csv($actor, $x['title'], $x['sheets'], $x['filters']),
            };
        } catch (DomainException $e) { // e.g. a licence that does not allow output
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }
    }
}
