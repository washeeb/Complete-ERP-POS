<?php

namespace App\Http\Controllers\Office;

use App\Domain\Org\MergeService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Duplicates in the new back office: likely duplicates while a record is typed, the Possible duplicates page, and
 * "Merge into…" with what it does and what stops it (App\Domain\Org\MergeService).
 */
class MergeController extends Controller
{
    public function __construct(private readonly MergeService $merges) {}

    private function kind(string $kind, Request $request): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        abort_unless(isset(MergeService::KINDS[$kind]), 404);
        abort_unless($this->merges->allowed($request->user(), $kind), 403, 'You cannot see this.');
    }

    /** Records that look like the one being typed (create or edit forms). */
    public function similar(Request $request, string $kind): JsonResponse
    {
        $this->kind($kind, $request);
        $q = $request->validate(['name' => ['nullable', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'string', 'max:200'],
            'tax_no' => ['nullable', 'string', 'max:60'], 'barcode' => ['nullable', 'string', 'max:80'], 'industry_id' => ['nullable', 'uuid'], 'except' => ['nullable', 'uuid']]);

        return response()->json(['matches' => $this->merges->similar($kind, $q, $q['except'] ?? null)]);
    }

    /** Possible duplicates across the company, in groups. */
    public function groups(Request $request, string $kind): JsonResponse
    {
        $this->kind($kind, $request);

        return response()->json(['groups' => $this->merges->groups($kind)]);
    }

    /** What merging would do, and what stops it. */
    public function preview(Request $request, string $kind): JsonResponse
    {
        $this->kind($kind, $request);
        $q = $request->validate(['copy' => ['required', 'uuid'], 'keep' => ['required', 'uuid']]);

        return response()->json($this->merges->preview($kind, $this->merges->find($kind, $q['copy']), $this->merges->find($kind, $q['keep'])));
    }

    /** Records of the same kind to merge into, by name (live ones only). */
    public function candidates(Request $request, string $kind): JsonResponse
    {
        $this->kind($kind, $request);
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'except' => ['required', 'uuid']]);
        $copy = $this->merges->find($kind, $q['except']);
        $class = MergeService::KINDS[$kind][0];
        $rows = $class::query()->whereKeyNot($copy->getKey())
            ->when($kind !== 'brand', fn ($w) => $w->whereNull('merged_into_id')->whereNull('archived_at'))
            ->when($copy->industry_id ?? null, fn ($w) => $w->where(fn ($w) => $w->where('industry_id', $copy->industry_id)->orWhereNull('industry_id')))
            ->when(filled($q['q'] ?? null), fn ($w) => $w->where(fn ($w) => $w->whereRaw('name ilike ?', ['%'.addcslashes($q['q'], '%_\\').'%'])
                ->when($kind === 'product', fn ($w) => $w->orWhereRaw('sku ilike ?', ['%'.addcslashes($q['q'], '%_\\').'%']))))
            ->orderBy('name')->limit(20)->get();
        $suggested = collect($this->merges->similar($kind, ['name' => $copy->name, 'phone' => $copy->phone ?? null, 'email' => $copy->email ?? null,
            'tax_no' => $copy->tax_no ?? null, 'industry_id' => $copy->industry_id ?? null], $copy->getKey()))->keyBy('id');

        return response()->json(['options' => $suggested->values()->map(fn ($m) => ['value' => $m['id'], 'label' => $m['name'], 'detail' => $m['why']])
            ->concat($rows->reject(fn ($r) => $suggested->has($r->getKey()))->map(fn ($r) => ['value' => $r->getKey(), 'label' => (string) $r->name,
                'detail' => $r->sku ?? $r->code ?? $r->phone ?? null]))->take(20)->values()]);
    }

    public function merge(Request $request, string $kind): JsonResponse
    {
        $this->kind($kind, $request);
        $data = $request->validate(['copy' => ['required', 'uuid'], 'keep' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:200']]);
        try {
            $keep = $this->merges->merge(Actor::user($request->user(), 'web'), $kind, $this->merges->find($kind, $data['copy']), $this->merges->find($kind, $data['keep']), $data['reason']);
        } catch (AccessDenied $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 403);
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }

        return response()->json(['keep' => ['id' => $keep->getKey(), 'name' => $keep->name], 'message' => 'Merged.']);
    }
}
