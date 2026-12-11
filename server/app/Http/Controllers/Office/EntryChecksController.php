<?php

namespace App\Http\Controllers\Office;

use App\Domain\Ai\AiUnavailable;
use App\Domain\Ai\Copilot;
use App\Domain\Ai\EntryCheckAdvisor;
use App\Domain\Analytics\EntryChecks;
use App\Domain\Office\EntryChecksScreen;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Progress;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Insights → Check entries (EntryChecksScreen): the findings, checking again now, marking one checked or fine,
 * ZionEX Business Intelligence's reading of the open ones, and who sees the page.
 */
class EntryChecksController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r): EntryChecksScreen
    {
        $this->allowed(EntryChecksScreen::can());

        return new EntryChecksScreen($r->user());
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->list($request->query()));
    }

    /** Check now: the last 7 days again (company-wide people, the owner and SyncLytics support). */
    public function run(Request $request, EntryChecks $checks): JsonResponse
    {
        $this->screen($request);
        abort_unless(EntryChecks::alwaysOn($request->user()) || $checks->branchIds($request->user()) === null, 403, 'Checking again needs company-wide access.');
        $r = $checks->run($request->user()->tenant_id);

        return response()->json(['message' => ($r['new'] ? Words::count($r['new'], 'new finding').'. ' : 'Nothing new. ').$r['open'].' to check.']);
    }

    /** checked (a real problem: say what was found or done) · fine (nothing wrong), with a note. */
    public function review(Request $request, string $id, EntryChecks $checks): JsonResponse
    {
        $f = $this->screen($request)->query()->findOrFail($id);
        $d = $request->validate(['status' => ['required', 'in:checked,fine'], 'note' => ['nullable', 'string', 'max:500']]);

        return $this->act(fn (Actor $actor) => ['message' => $checks->review($actor, $f, $d['status'], $d['note'] ?? null)->status === 'checked'
            ? 'Marked as checked.' : 'Marked as fine.']);
    }

    /** ZionEX Business Intelligence on the open findings this person sees: what first, and what belongs together. */
    public function explain(Request $request, EntryCheckAdvisor $advisor): JsonResponse
    {
        $screen = $this->screen($request);
        $user = $request->user();
        Progress::start('Asking '.Copilot::name(), 1, $user->id, quiet: 150, counted: false);
        try {
            $text = $advisor->explain(Actor::user($user, 'web'), $screen->query()->where('status', 'open')->get(),
                Tenant::find($user->tenant_id)?->currency_code ?: 'GHS');

            return response()->json(['text' => $text, 'notice' => null]);
        } catch (AiUnavailable $e) {
            return response()->json(['text' => '', 'notice' => Copilot::plain($e)->getMessage().' The findings are still there to check one by one.']);
        } finally {
            Progress::finish($user->id);
        }
    }

    public function people(Request $request): JsonResponse
    {
        $screen = $this->screen($request);
        abort_unless(EntryChecks::alwaysOn($request->user()), 403, 'Only the owner or SyncLytics support chooses who sees Check entries.');

        return response()->json(['people' => $screen->people()]);
    }

    public function setPerson(Request $request, string $id, EntryChecks $checks): JsonResponse
    {
        $this->screen($request);
        $u = User::findOrFail($id);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];

        return $this->act(fn (Actor $actor) => ['message' => $checks->setAccess($actor, $u, $on)->entry_checks_off
            ? "{$u->name} no longer sees Check entries." : "{$u->name} sees Check entries."]);
    }
}
