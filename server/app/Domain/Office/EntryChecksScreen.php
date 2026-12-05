<?php

namespace App\Domain\Office;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\Copilot;
use App\Domain\Analytics\EntryChecks;
use App\Models\EntryFinding;
use App\Models\Tenant;
use App\Models\User;
use App\Office\Rules\EntryFindingRules;
use App\Security\Authorizer;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Insights → Check entries in the back office: what the entry checks found, with filters, the open count per area,
 * marking a finding checked or fine, and (owner and SyncLytics support) who sees the page (EntryChecksController).
 */
final class EntryChecksScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const TONE = ['high' => 'danger', 'warning' => 'warning', 'info' => 'subtle'];

    public function __construct(private readonly User $user) {}

    public static function can(): bool
    {
        return EntryFindingRules::canViewAny();
    }

    public function query(): Builder
    {
        return EntryFindingRules::getEloquentQuery();
    }

    private static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => is_array($l) ? (string) $l[1] : (string) $l])->values()->all();
    }

    /** @param  array<string, mixed>  $p  q, status (open by default; all), area, check, severity, page, per */
    public function list(array $p): array
    {
        $tenant = Tenant::find($this->user->tenant_id);
        $tz = $tenant?->timezone ?: 'UTC';
        $cur = $tenant?->currency_code ?: 'GHS';
        $q = $this->query();
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where(fn ($w) => $w->where('title', 'ilike', "%{$s}%")->orWhere('user_name', 'ilike', "%{$s}%")->orWhere('detail', 'ilike', "%{$s}%"));
        }
        $status = (string) ($p['status'] ?? 'open');
        if (isset(EntryFinding::STATUSES[$status])) {
            $q->where('status', $status);
        } else {
            $status = 'all';
        }
        foreach (['area' => EntryChecks::AREAS, 'check' => EntryChecks::CHECKS, 'severity' => EntryChecks::SEVERITY] as $col => $map) {
            if (isset($map[$p[$col] ?? ''])) {
                $q->where($col, $p[$col]);
            }
        }
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        $total = (clone $q)->count();
        $open = $this->query()->where('status', 'open')->groupBy('area')->selectRaw('area, COUNT(*) AS n, COUNT(*) FILTER (WHERE severity = \'high\') AS high')->get()->keyBy('area');
        $checks = app(EntryChecks::class);
        $owner = EntryChecks::alwaysOn($this->user);

        return ['total' => $total, 'page' => $page, 'per' => $per, 'status' => $status,
            'statuses' => self::choices(EntryFinding::STATUSES), 'areas' => self::choices(EntryChecks::AREAS), 'checks' => self::choices(EntryChecks::CHECKS),
            'severities' => self::choices(EntryChecks::SEVERITY),
            'summary' => collect(EntryChecks::AREAS)->map(fn ($label, $a) => ['id' => $a, 'label' => $label, 'open' => (int) ($open[$a]->n ?? 0), 'high' => (int) ($open[$a]->high ?? 0)])->values()->all(),
            'can_run' => $owner || $checks->branchIds($this->user) === null, 'can_choose_people' => $owner,
            'ai' => app(AiGateway::class)->unavailableReason($this->user->tenant_id), 'name' => Copilot::name(),
            'rows' => $q->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")->orderByRaw("CASE severity WHEN 'high' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END")
                ->orderByDesc('occurred_at')->forPage($page, $per)->get()->map(fn (EntryFinding $f) => [
                    'id' => $f->id, 'severity' => EntryChecks::SEVERITY[$f->severity] ?? $f->severity, 'tone' => self::TONE[$f->severity] ?? 'subtle',
                    'area' => EntryChecks::AREAS[$f->area] ?? $f->area, 'check' => EntryChecks::CHECKS[$f->check][1] ?? $f->check, 'title' => $f->title, 'detail' => $f->detail,
                    'when' => CarbonImmutable::parse($f->occurred_at)->setTimezone($tz)->format('D j M Y, H:i'), 'who' => $f->user_name,
                    'amount' => $f->amount_minor ? Money::display($f->amount_minor, $cur) : null, 'status' => $f->status,
                    'status_label' => EntryFinding::STATUSES[$f->status] ?? $f->status, 'open' => $f->status === 'open',
                    'reviewed' => $f->reviewed_by_name ? trim($f->reviewed_by_name.' · '.$f->reviewed_at?->setTimezone($tz)->format('j M').($f->review_note ? ': '.$f->review_note : '')) : null,
                    'mine' => $f->user_id !== null && $f->user_id === $this->user->id && ! $owner])->all()];
    }

    /** Who holds the permission, and whether the owner switched them off (Owner and Superadmin are not listed: always on). */
    public function people(): array
    {
        $authz = app(Authorizer::class);

        return User::where('is_active', true)->whereNull('archived_at')->orderBy('name')->get()
            ->filter(fn (User $u) => ! EntryChecks::alwaysOn($u) && $authz->allowsAnywhere($u, 'insights.entry_checks'))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'on' => ! $u->entry_checks_off])->values()->all();
    }
}
