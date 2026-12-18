<?php

namespace App\Http\Controllers\Office;

use App\Domain\Access\OwnerSeparation;
use App\Domain\Branding\Branding;
use App\Domain\Demo\DemoMode;
use App\Domain\Launch\SupportReports;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Remote\RemoteAccess;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Erp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the classic back office showed around every page, for the new one (classic removal part 4): the notices across
 * the top (licence, practice company, SyncLytics support connected, the owner still doing IT's work), "Powered by" at
 * the bottom, and "Report a problem" in the person's menu.
 */
class FrameController extends Controller
{
    public function frame(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'banners' => self::banners($user),
            'powered_by' => self::poweredBy(),
            // Someone who may give support access can let SyncLytics support connect while reporting a problem.
            'can_let_support_connect' => Erp::can('support.access.grant'),
        ]);
    }

    /**
     * "Powered by …" with the product's lettermark, at the bottom of every page and of the sign-in page; null when
     * white-labelled.
     *
     * @return array{text: string, logo: string, logo_dark: string, website: ?string}|null
     */
    public static function poweredBy(): ?array
    {
        return ($text = Branding::poweredByShort()) ? ['text' => $text, 'product' => (string) config('brand.name'), 'logo' => (string) config('brand.logo'),
            'logo_dark' => (string) config('brand.logo_dark'), 'website' => config('brand.website') ?: null] : null;
    }

    /** @return list<array{kind: string, tone: string, text: string, link: ?string, link_label: ?string}> */
    public static function banners(User $user): array
    {
        $out = [];
        $s = app(LicenseManager::class)->status();
        if ($s['message']) {
            $out[] = ['kind' => 'licence', 'tone' => $s['read_only'] ? 'error' : 'warning', 'text' => ($s['read_only'] ? 'Read-only: ' : '').$s['message'],
                'link' => '/office/licence', 'link_label' => 'Licence'];
        }
        if (DemoMode::on()) {
            $out[] = ['kind' => 'demo', 'tone' => 'practice', 'link' => null, 'link_label' => null, 'text' => DemoMode::NOTICE];
        } elseif (Tenant::isPractice($user->tenant_id)) {
            $out[] = ['kind' => 'practice', 'tone' => 'practice', 'link' => null, 'link_label' => null,
                'text' => 'PRACTICE COMPANY — nothing here is real. Sales, stock and money are made up; nothing is sent to GRA, customers or online stores.'];
        }
        $grant = SupportAccessGrant::withoutGlobalScopes()->active()->where('tenant_id', $user->tenant_id)->with('branch', 'report')->latest('starts_at')->first();
        if ($grant) {
            $tz = Tenant::find($grant->tenant_id)?->timezone ?: 'UTC';
            $until = $grant->support_report_id ? 'until problem '.$grant->report?->number.' is closed' : 'until '.$grant->ends_at?->timezone($tz)->format('j M H:i');
            $may = Erp::can('support.access.grant');
            $out[] = ['kind' => 'support', 'tone' => 'info', 'link' => $may ? '/office/support-access' : null, 'link_label' => $may ? 'Withdraw or change' : null,
                'text' => 'SyncLytics support can '.($grant->level === 'control' ? 'see and control' : 'see').' '.($grant->branch?->name ?? 'all')." devices {$until} ({$grant->reason})."];
        }
        // The owner still holds technical access because nobody else can do that work yet (owner decision 2026-11-13).
        if (OwnerSeparation::isOwnerAccount($user) && OwnerSeparation::ownerStillTechnical($user->tenant_id)) {
            $out[] = ['kind' => 'owner_technical', 'tone' => 'warning', 'link' => null, 'link_label' => null,
                'text' => 'Your Owner account still looks after users, devices and system settings, because no IT administrator is set up. Ask SyncLytics support to take this over (or name an IT person), so that someone who gets your password cannot change them.'];
        }

        return $out;
    }

    /** "Report a problem": a few words, the page and browser, and a picture of the screen if there is one. Everyone signed in. */
    public function report(Request $request, SupportReports $reports, RemoteAccess $remote): JsonResponse
    {
        $v = $request->validate([
            'message' => ['nullable', 'string', 'max:5000'],
            'page' => ['nullable', 'string', 'max:2000'],
            'browser' => ['nullable', 'string', 'max:2000'],
            'screenshot' => ['nullable', 'image', 'max:5120'],
            'let_support_connect' => ['nullable', 'boolean'],
        ], ['screenshot.*' => 'The picture must be an image of at most 5 MB.']);
        $actor = Actor::user($request->user(), 'web');
        try {
            // As the classic page: the report is saved (its own transaction) and e-mailed; then support may connect.
            $file = $request->file('screenshot');
            $r = $reports->report($actor, 'back_office', (string) ($v['message'] ?? ''), mb_substr((string) ($v['page'] ?? ''), 0, 255),
                ['browser' => mb_substr((string) ($v['browser'] ?? ''), 0, 300)], screenshot: $file ? (file_get_contents($file->getRealPath()) ?: null) : null);
            if ($request->boolean('let_support_connect') && Erp::can('support.access.grant')) {
                $remote->grant($actor, ['level' => 'control', 'support_report_id' => $r->id, 'reason' => "Problem {$r->number}"]);
            }
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }

        return response()->json(['number' => $r->number, 'sent' => $r->fresh()->sent_at !== null,
            'message' => "Thank you — problem {$r->number} recorded. ".($r->fresh()->sent_at ? 'Support has been told by e-mail.' : 'It is saved; support will see it on the list of problem reports.')], 201);
    }
}
