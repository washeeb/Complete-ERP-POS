<?php

namespace App\Http\Controllers\Office;

use App\Domain\Office\CounterScreen;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Support\Exports\Exporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Scale items in the new back office (App\Domain\Office\CounterScreen): the scale list with its export. (Health checks
 * are in the Pharmacy module: HealthChecksController.)
 */
class CounterController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r, bool $can): CounterScreen
    {
        $this->allowed($can);

        return new CounterScreen($r->user());
    }

    public function scale(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, CounterScreen::canScale())->scaleItems());
    }

    public function scaleExport(Request $request, Exporter $exporter): StreamedResponse|JsonResponse
    {
        $x = $this->screen($request, CounterScreen::canScale())->scaleSheets();
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 422, 'Choose Excel, CSV or PDF.');
        $actor = Actor::user($request->user(), 'web');
        try {
            return match ($format) {
                'pdf' => $exporter->pdf($actor, $x['title'], $x['sheets'], $x['filters']),
                'xlsx' => $exporter->xlsx($actor, $x['title'], $x['sheets'], $x['filters']),
                default => $exporter->csv($actor, $x['title'], $x['sheets'], $x['filters']),
            };
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }
    }
}
