<?php

namespace App\Domain\Licensing\Vendor;

use App\Models\Vendor\VendorLicense;
use App\Office\Rules\SupportConsoleRules;
use App\Support\Words;
use Illuminate\Support\Collection;

/**
 * The support console (owner 2026-10-23, restored 2026-12-03): every client installation from its hourly health report —
 * the server's checks (backups, restore check, disk, scheduler…), tills with problems, open problem reports and whether
 * the owner has let support in. Worst first, so the client who needs a call is at the top. Read on the licence server
 * (Licences → Support console) and, as a summary, in the SES Licensing app through sync.
 */
final class SupportConsole
{
    public const LABELS = ['fail' => 'Needs attention', 'silent' => 'Not reporting', 'warning' => 'Warning', 'ok' => 'OK', 'none' => 'No reports'];

    private const RANK = ['fail' => 0, 'silent' => 1, 'warning' => 2, 'none' => 3, 'ok' => 4];

    /** The licences in force (not revoked, not replaced), worst first, then longest silent. @return Collection<int, VendorLicense> */
    public static function licences(): Collection
    {
        return VendorLicense::query()->with('client')->whereNull('revoked_at')->whereNull('superseded_by')->get()
            ->sortBy(fn (VendorLicense $l) => [self::RANK[SupportConsoleRules::state($l)], $l->health_at?->getTimestamp() ?? 0])->values();
    }

    /** One line of the console. */
    public static function row(VendorLicense $l): array
    {
        $h = $l->health ?? [];
        $state = SupportConsoleRules::state($l);
        $problems = collect($h['checks'] ?? [])->where('status', '!=', 'ok')->sortBy(fn ($c) => $c['status'] === 'fail' ? 0 : 1)
            ->map(fn ($c) => $c['check'].': '.$c['detail'])->take(3)->values()->all();
        if ($n = (int) ($h['devices']['with_problems'] ?? 0)) {
            $problems[] = Words::count($n, 'till').' with problems';
        }
        $access = $h['support']['access_open'] ?? [];

        return [
            'license_id' => $l->id, 'reference' => $l->short(), 'client' => $l->client?->name ?? ($l->payload['customer'] ?? '?'),
            'state' => $state, 'label' => self::LABELS[$state], 'problems' => $problems,
            'backups' => collect($h['checks'] ?? [])->firstWhere('check', 'Backups')['detail'] ?? null,
            'open_reports' => count($h['support']['open_reports'] ?? []),
            'access' => in_array('control', $access, true) ? 'See and control' : (in_array('view', $access, true) ? 'See only' : null),
            'version' => $h['version'] ?? null, 'last_report' => $l->health_at?->toIso8601String(),
        ];
    }

    /** The whole report of one installation: every check, the tills with problems, the open problem reports. */
    public static function detail(VendorLicense $l): array
    {
        $h = $l->health ?? [];

        return self::row($l) + [
            'checks' => collect($h['checks'] ?? [])->map(fn ($c) => ['check' => (string) $c['check'], 'status' => (string) $c['status'], 'detail' => (string) ($c['detail'] ?? '')])->values()->all(),
            'devices' => ['active' => (int) ($h['devices']['active'] ?? 0), 'with_problems' => (int) ($h['devices']['with_problems'] ?? 0),
                'problems' => array_values(array_map('strval', $h['devices']['problems'] ?? []))],
            'reports' => collect($h['support']['open_reports'] ?? [])->map(fn ($r) => ['number' => (string) ($r['number'] ?? ''), 'summary' => (string) ($r['summary'] ?? ''),
                'opened_at' => $r['opened_at'] ?? null])->values()->all(),
            'sent_at' => $h['sent_at'] ?? null,
        ];
    }

    /** For the SES Licensing app (sync meta): counts and every line, with links to the details on this server. */
    public static function summary(): array
    {
        $base = rtrim((string) (config('license.server.url') ?: config('app.url')), '/');
        $rows = self::licences()->map(fn (VendorLicense $l) => array_intersect_key(self::row($l), array_flip(
            ['license_id', 'client', 'state', 'label', 'problems', 'open_reports', 'access', 'version', 'last_report'])) + ['details_url' => "{$base}/office/support-console?licence={$l->id}"]);

        return ['at' => now()->toIso8601String(), 'counts' => $rows->countBy('state')->all(), 'rows' => $rows->values()->all(), 'console_url' => "{$base}/office/support-console"];
    }
}
