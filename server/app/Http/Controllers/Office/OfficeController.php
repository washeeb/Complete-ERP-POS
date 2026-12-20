<?php

namespace App\Http\Controllers\Office;

use App\Domain\Access\AccessService;
use App\Domain\Access\SignInGuard;
use App\Domain\Branding\Branding;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Licensing\Watermark;
use App\Domain\Office\HomeData;
use App\Domain\Office\TodoData;
use App\Domain\Pos\TillApprovals;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\SendsReportDetail;
use App\Models\Tenant;
use App\Models\TillApproval;
use App\Models\User;
use App\Office\Rules\SetupWizardRules;
use App\Office\Search;
use App\Security\ReconfirmNeeded;
use App\Support\BranchContext;
use App\Support\Exports\Exporter;
use App\Support\IndustryContext;
use App\Support\Look;
use App\Support\OfficeUrl;
use App\Support\UserPrefs;
use App\Support\WorkScope;
use BackedEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The new back office (owner decision 2026-11-15: a Windows-style app in React + Fluent UI, two looks: menu across the
 * top, or a slim side menu). It is a page served at /office; what it shows comes from here, built from exactly what the
 * current back office offers this person (its menu, permissions, modules and licence), so both always agree. Screens not
 * yet rebuilt open inside it.
 */
class OfficeController extends Controller
{
    use SendsReportDetail;

    /**
     * The app itself, for addresses inside it (/office/a/…); the web server hands out /office/ directly. Signed out: the
     * sign-in page first, then back here.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        if (! $request->user()) {
            return $this->signIn($request->merge(['to' => $request->getRequestUri()]));
        }
        // Not licensed yet: the licence page first (part 43, as the current back office's EnforceLicense).
        if (! $request->is('office/licence', 'office/two-factor-setup') && app(LicenseManager::class)->status()['state'] === 'unlicensed') {
            return redirect('/office/licence');
        }
        $index = public_path('office/index.html');

        return is_file($index) ? self::page($index)
            : response('The new back office is not installed on this server yet. In the pos folder run: npm run build:office', 404);
    }

    /** Sign in, then come back to this page of the new back office (an address of /office only, never another site). */
    public function signIn(Request $request): RedirectResponse
    {
        $to = (string) $request->query('to', $request->input('to', '/office/'));
        $to = preg_match('#^/office(/[^\s\\\\]*)?$#', $to) && ! str_starts_with($to, '//') ? $to : '/office/';
        if ($request->user()) {
            return redirect()->away(rtrim(url('/'), '/').$to); // exactly this address: redirect() drops a final / (/office/ → /office → back here)
        }
        $request->session()->put('url.intended', rtrim(url('/'), '/').$to); // exactly this address (url() would drop the final /)

        return redirect('/office/sign-in');
    }

    /** The sign-in page of the new back office (part 41): open signed out; someone signed in goes on to the back office. */
    public function signInPage(Request $request): Response|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->away(rtrim(url('/'), '/').'/office/');
        }
        $index = public_path('office/index.html');

        return is_file($index) ? self::page($index)
            : response('The new back office is not installed on this server yet. In the pos folder run: npm run build:office', 404);
    }

    /** Who is signed in, their company's colours and logo, and their choices. */
    public function me(Request $request): JsonResponse
    {
        $user = $this->panel($request);
        $tenant = Tenant::find($user->tenant_id);
        // One branch or industry chosen at the top: its brand and its name (trading name, else the legal entity's).
        $brand = Branding::forTenant($tenant, IndustryContext::selected(), BranchContext::selected());

        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name, 'role' => Look::roleLine(), 'photo' => $user->avatarUrl(),
                'initials' => collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('')],
            'company' => ['name' => $brand['company'], 'color' => $brand['color'], 'on_color' => $brand['on_color'], 'menu_color' => ($brand['industry_id'] || $brand['branch_id'] ? $brand['menu_color'] : null) ?? Look::menuColor(),
                'logo' => $brand['logo_url'], 'logo_dark' => $brand['logo_dark_url'], 'icon' => $brand['icon_url']],
            'prefs' => UserPrefs::for($user),
            'favourites' => Look::favourites(),
            // Not set up yet, and this person may set it up: the setup wizard first, as the current back office does.
            'setup' => $tenant && ! $tenant->isSetUp() && SetupWizardRules::canAccess() ? '/office/setup-wizard' : null,
            // Not licensed yet: the licence page first, as the current back office does (part 43).
            'licence' => app(LicenseManager::class)->status()['state'] === 'unlicensed' ? '/office/licence' : null,
            // Which industry and branch the back office shows, and what the person may choose (null: nothing to choose).
            'scope' => WorkScope::picker($user),
            // IT and support: minutes without a click or key before the page signs itself out (SignOutWhenIdle); null for everyone else.
            'idle_minutes' => SignInGuard::isStrict($user) ? SignInGuard::IDLE_MINUTES : null,
        ]);
    }

    /** Look at another industry and/or branch ('' = all), and remember it for the person (WorkScope). */
    public function scope(Request $request): JsonResponse
    {
        $user = $this->panel($request);
        $industry = (string) $request->input('industry', '');
        $branch = (string) $request->input('branch', '');
        $picker = WorkScope::picker($user);
        abort_if($picker === null || ! WorkScope::allows($picker, $industry, $branch), 422, 'Choose one of your industries and branches.');
        WorkScope::choose($user, $industry, $branch);

        return response()->json(['scope' => WorkScope::picker($user->fresh())]);
    }

    /** The menu: areas → sections → (headed) groups → pages, as the current back office has it for this person. */
    public function menu(Request $request): JsonResponse
    {
        $this->panel($request);
        $icon = fn ($i) => $i instanceof BackedEnum ? (string) $i->value : (is_string($i) ? $i : null);
        $tabs = array_map(fn ($t) => ['label' => $t['label'], 'icon' => Look::tabIcon($t['label']),
            'sections' => array_map(fn ($s) => ['label' => $s['label'], 'groups' => array_map(fn ($g) => ['label' => $g['label'],
                'items' => array_map(fn ($i) => ['label' => $i['label'], 'url' => $this->path($i['url']), 'icon' => $icon($i['icon']),
                    'badge' => $i['badge'] === null ? null : (string) $i['badge']], $g['items'])], $s['groups'])], $t['sections'])], Look::tabs());

        $create = [];
        foreach (Look::quickCreate() as $group => $items) {
            $create[] = ['label' => $group, 'items' => array_map(fn ($i) => ['label' => $i['label'], 'url' => $this->path($i['url'])], $items)];
        }

        return response()->json(['home' => $this->path(Look::homeUrl()), 'tabs' => $tabs, 'create' => $create]);
    }

    /** Search records (customers, products, invoices…) the way the current back office's search does. */
    public function search(Request $request): JsonResponse
    {
        $this->panel($request);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        try {
            $out = Search::run($q); // the new back office's own search (classic removal part 4)
        } catch (Throwable) {
            $out = []; // the menu matches still show (done in the app)
        }

        return response()->json(['results' => $out]);
    }

    /** The person's own choices for the new back office (look: menu across the top, or side menu). */
    public function prefs(Request $request, AccessService $access): JsonResponse
    {
        $user = $this->panel($request);
        $data = $request->validate(['office_look' => ['required', 'string', 'in:'.implode(',', array_keys(UserPrefs::OFFICE_LOOKS))]]);
        try {
            DB::transaction(fn () => $access->updateOwnProfile(Actor::user($user), $user, ['ui_prefs' => ['office_look' => $data['office_look']] + UserPrefs::for($user)]));
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }

        return response()->json(['prefs' => UserPrefs::for($user->fresh())]);
    }

    /** Home: reminders, KPIs for the period chosen (and the one before), top items, the monthly trend (App\Domain\Office\HomeData). */
    public function home(Request $request): JsonResponse
    {
        $user = $this->panel($request);
        $period = (string) $request->query('period', 'month');
        $top = (string) $request->query('top', 'month');
        $ok = array_keys(HomeData::PERIODS);

        return response()->json((new HomeData($user))->build(in_array($period, $ok, true) ? $period : 'month', in_array($top, $ok, true) ? $top : 'month')
            + ['layout' => UserPrefs::for($user)['office_home'] ?? null]);
    }

    /** A month of the Home trend opened: ?detail=month:2026-08. */
    public function homeDetail(Request $request): JsonResponse
    {
        return $this->detail((new HomeData($this->panel($request)))->detail($request->query('detail')));
    }

    public function homeDetailExport(Request $request, Exporter $exporter): StreamedResponse|JsonResponse
    {
        return $this->detailFile($request, $exporter, 'Sales and purchases', (new HomeData($this->panel($request)))->detail($request->query('detail')));
    }

    /** To-do: everything waiting for this person's decision (App\Domain\Office\TodoData). */
    public function todo(Request $request): JsonResponse
    {
        return response()->json((new TodoData($this->panel($request)))->build());
    }

    /** The number on the To-do icon. */
    public function todoCount(Request $request): JsonResponse
    {
        return response()->json(['count' => (new TodoData($this->panel($request)))->count()]);
    }

    /**
     * A till request answered from To-do. Approving asks the person to confirm it is them first (as on the Till requests
     * page): the answer then says where to confirm, and the app opens it.
     */
    public function decideTillRequest(Request $request, string $id, TillApprovals $approvals): JsonResponse
    {
        $user = $this->panel($request);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $r = TillApproval::findOrFail($id);
        try {
            $r = $approvals->decide(Actor::user($user, 'web'), $r, (bool) $data['yes'], $data['note'] ?? null);
        } catch (ReconfirmNeeded $e) {
            return response()->json(['error' => 'reconfirm', 'detail' => $e->getMessage(), 'url' => '/office/confirm-its-you'], 428);
        } catch (AccessDenied $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 403);
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }

        return response()->json(['status' => $r->status, 'decided_by' => $r->decided_by_name]);
    }

    /** The person arranged their Home (Personalize, Layout): kept with their other choices. */
    public function homeLayout(Request $request, AccessService $access): JsonResponse
    {
        $user = $this->panel($request);
        $layout = UserPrefs::cleanHome($request->input('layout'));
        try {
            DB::transaction(fn () => $access->updateOwnProfile(Actor::user($user), $user, ['ui_prefs' => ['office_home' => $layout] + UserPrefs::for($user)]));
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
        }

        return response()->json(['layout' => UserPrefs::for($user->fresh())['office_home'] ?? null]);
    }

    /** The answers above are the back office's own: same panel, same person, same rules. */
    private function panel(Request $request): User
    {

        return $request->user();
    }

    /** A page of the current back office, as a path on this site (never another site). */
    private function path(string $url): string
    {
        $office = (string) OfficeUrl::from($url);
        $parts = parse_url($office);
        $path = '/'.ltrim((string) ($parts['path'] ?? ''), '/');

        return str_starts_with($path, '/office') ? $path.(isset($parts['query']) ? '?'.$parts['query'] : '') : '/office/'; // the new back office's address
    }

    /**
     * The new back office's page, with what the classic one put in every page's head: who supports this installation (the
     * desktop app keeps it, for its reconnect screen when the server is out of reach) and the licence's reference.
     */
    private static function page(string $index): Response
    {
        $support = '<meta name="zx-support" content="'.e(json_encode(['name' => config('brand.vendor').' support',
            'phone' => (string) config('brand.support_phone'), 'email' => (string) config('brand.support_email')])).'">';
        $html = preg_replace('#</head>#i', $support.Watermark::meta().'</head>', (string) file_get_contents($index), 1);
        // The ZionEX loader while the page's program loads, as the classic pages showed it (owner 2026-11-08): only after
        // half a second, so a quick start never flashes it. The program replaces it when it starts.
        $loader = '<div id="zx-page-loader" role="status" aria-live="polite"><div class="zx-pl-card">'.view('branding.loader', ['size' => 44])->render()
            .'<span>Opening…</span></div></div><style>:root{--zx-ink:#031E4C;--zx-mist:#BFEDEA;--zx-teal:#06AAAA}'
            .'@media (prefers-color-scheme:dark){:root{--zx-ink:#e5e7eb;--zx-mist:#1e4e5a}#zx-page-loader .zx-pl-card{color:#cbd5e1}}'
            .'#zx-page-loader{position:fixed;inset:0;display:grid;place-items:center;animation:zx-pl-in .2s ease .5s both}'
            .'#zx-page-loader .zx-pl-card{display:grid;justify-items:center;gap:10px;color:#334155;font:14px system-ui,sans-serif}'
            .'@keyframes zx-pl-in{from{opacity:0}to{opacity:1}}@media (prefers-reduced-motion:reduce){#zx-page-loader{animation-duration:0s}}</style>';
        $html = preg_replace('#<div id="root"></div>#', '<div id="root">'.$loader.'</div>', (string) $html, 1);

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-cache']);
    }
}
