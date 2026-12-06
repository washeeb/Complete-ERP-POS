<?php

namespace Modules\Pharmacy\Http;

use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Support\Ui\FinanceUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Pharmacy\Domain\HealthReadings;
use Modules\Pharmacy\Models\HealthReading;
use Modules\Pharmacy\Office\HealthChecksScreen;
use Modules\Pharmacy\Office\Rules\HealthReadingsRules;

/**
 * Health checks in the new back office (HealthChecksScreen): the readings list, Record a reading
 * (HealthReadings::record) and Add a fee service, as the current page.
 */
class HealthChecksController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r, bool $can): HealthChecksScreen
    {
        $this->allowed($can);

        return new HealthChecksScreen($r->user());
    }

    public function readings(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HealthChecksScreen::canHealth())->readings($request->query()));
    }

    public function readingForm(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HealthChecksScreen::canHealth())->readingForm());
    }

    public function patients(Request $request): JsonResponse
    {
        $screen = $this->screen($request, HealthChecksScreen::canHealth());

        return response()->json(['results' => $screen->patients(mb_substr(trim((string) $request->query('q', '')), 0, 60))]);
    }

    public function record(Request $request, HealthReadings $svc): JsonResponse
    {
        $this->screen($request, HealthChecksScreen::canHealth());
        $d = $request->validate(['customer_id' => ['nullable', 'uuid'], 'branch_id' => ['required', Rule::in(array_keys(FinanceUi::branches()))],
            'kind' => ['required', Rule::in(array_keys(HealthReading::KINDS))], 'systolic' => ['nullable', 'integer'], 'diastolic' => ['nullable', 'integer'],
            'pulse' => ['nullable', 'integer', 'min:0', 'max:300'], 'value' => ['nullable', 'numeric'], 'result' => ['nullable', 'string', 'max:20'], 'note' => ['nullable', 'string', 'max:255']],
            ['branch_id.*' => 'Choose the branch.', 'kind.*' => 'Choose what was measured.']);

        return $this->act(fn (Actor $actor) => ['id' => $svc->record($actor, $d)->id, 'message' => 'Reading saved.']);
    }

    /** A fee service sold at the till like a product, with no stock; with a reading, the till asks for it. */
    public function addService(Request $request): JsonResponse
    {
        $this->screen($request, HealthChecksScreen::canAddService());
        $d = $request->validate(['name' => ['required', 'string', 'max:160'], 'price' => ['required', 'numeric', 'min:0'], 'reading_kind' => ['nullable', Rule::in(array_keys(HealthReading::KINDS))],
            'tax_group_id' => ['required', 'uuid']], ['name.*' => 'Name the service.', 'price.*' => 'Enter the fee.', 'tax_group_id.*' => 'Choose the tax.']);

        return $this->act(fn (Actor $actor) => ['id' => HealthReadingsRules::addService($actor, $d)->id, 'message' => 'Service added: find it at the till by name.']);
    }
}
