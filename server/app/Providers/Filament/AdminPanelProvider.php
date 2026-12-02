<?php

namespace App\Providers\Filament;

use App\Domain\Branding\Branding;
use App\Domain\Licensing\Watermark;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Support\LocalAvatars;
use App\Filament\Support\PanelBrand;
use App\Http\Middleware\BlockSiteCopiers;
use App\Http\Middleware\ClassicOff;
use App\Http\Middleware\EnforceLicense;
use App\Http\Middleware\RedirectToSetupWizard;
use App\Http\Middleware\SignOutWhenIdle;
use App\Http\Middleware\TrackComputer;
use App\Security\SignInCode;
use App\Support\Dashboard\Panels;
use App\Support\Look;
use App\Support\UserPrefs;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Client brand first (Setup → Branding), the product's until a company has its own.
            ->brandName(fn () => PanelBrand::name())
            ->brandLogo(fn () => PanelBrand::logo())
            ->darkModeBrandLogo(fn () => PanelBrand::darkLogo())
            ->brandLogoHeight('2.25rem')
            ->favicon(fn () => PanelBrand::favicon())
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            // Authenticator app with recovery codes. Who must use it is decided per person by
            // the erp.mfa middleware (security level ≥ the configured threshold), not panel-wide.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable(), SignInCode::make()])
            ->requiresMultiFactorAuthentication()
            ->multiFactorAuthenticationRequiredMiddlewareName('erp.mfa')
            ->colors(fn () => PanelBrand::colors())
            ->darkMode()
            ->defaultAvatarProvider(LocalAvatars::class) // initials drawn here, not fetched from ui-avatars.com
            // The new look (Setup → Settings → Appearance, or each person's profile): tabs across the top.
            ->topNavigation(fn () => Look::hasTopTabs())
            ->homeUrl(fn () => UserPrefs::homeUrl(auth()->user())) // the logo opens the person's own home page
            // Back to the new back office (where signing in now lands), from the classic one.
            ->userMenuItems(['office' => Action::make('office')->label('New back office')->icon(Heroicon::OutlinedWindow)->url('/office/')])
            ->sidebarCollapsibleOnDesktop(fn () => Look::current() === 'side') // the dark rail folds to icons
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->databaseNotifications()->databaseNotificationsPolling('30s')
            // Failed requests are explained by layout.connection-notices (a background refresh missing once on a shaky line is not news).
            ->errorNotifications(false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->navigationGroups(['Insights', 'Reports', 'Sales', 'Cash', 'Online', 'Purchasing', 'Finance', 'HR & payroll', 'Stock', 'Grocery', 'Restaurant', 'Pharmacy', 'Electronics', 'Fashion', 'Catalog', 'Pricing & tax', 'Company', 'People & access', 'Messages', 'System'])
            ->widgets(Panels::classes()) // the dashboard's panels (App\Support\Dashboard\Panels); each person arranges their own
            ->unsavedChangesAlerts() // leaving a form with changes not saved asks first (owner request 2026-10-24)
            ->middleware([
                ClassicOff::class, // switched off: its pages open the new back office's (part 43)
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                BlockSiteCopiers::class, // website copiers refused, crawling slowed (after the session, to know who is signed in)
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Passkeys (spatie/laravel-passkeys): browser library vendored in public/, sign-in button on
            // the login page, management on the profile page.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<script src="'.asset('vendor/simplewebauthn/browser-13.3.0.umd.min.js').'"></script>'
                .'<script>window.startRegistration=SimpleWebAuthnBrowser.startRegistration;'
                .'window.startAuthentication=SimpleWebAuthnBrowser.startAuthentication;</script>'))
            // The product's tagline on the sign-in page (not with a white-label licence).
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => Branding::poweredBy() ? new HtmlString('<p style="text-align:center;font-size:.85rem;opacity:.7;margin:-.5rem 0 .5rem">'
                .e(config('brand.tagline')).'</p>') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => Blade::render(
                '<x-authenticate-passkey><x-filament::button color="gray" icon="heroicon-o-finger-print" class="w-full mt-2">Sign in with a passkey</x-filament::button></x-authenticate-passkey>'))
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('license.banner'))
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('launch.practice-banner'))
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('remote.support-banner'))
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('access.owner-technical-banner')) // the owner still holds technical access: hand it over
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('layout.page-loader')) // the ZionEX loader while the next page opens
            ->renderHook(PanelsRenderHook::BODY_END, fn () => auth()->check() ? view('progress.overlay') : '') // "Importing 150 of 2,000" for long work (not on the sign-in page, where it can only be refused)
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('layout.look-head'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('layout.embedded')) // opened inside the new back office: its menus hidden
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('layout.connection-notices'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => auth()->check() ? view('layout.push') : '') // notifications on this phone, once the person turns them on
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('access.idle')) // IT and support: the page signs itself out when idle
            // Who supports this installation: the desktop app keeps it, to show on its reconnect screen when the server is out of reach.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<meta name="zx-support" content="'.e(json_encode([
                'name' => config('brand.vendor').' support', 'phone' => (string) config('brand.support_phone'), 'email' => (string) config('brand.support_email')])).'">'))
            ->renderHook(PanelsRenderHook::TOPBAR_AFTER, fn () => Look::hasTopTabs() ? view('layout.tabbar', ['tabs' => Look::classicTabs()]) : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('layout.sidebar-focus')) // the current menu section at the top
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('layout.menu-search')) // type to find a page in the menu
            ->renderHook(PanelsRenderHook::SIDEBAR_START, fn () => Look::current() === 'side' ? view('layout.sidebar-brand') : '') // side look: the company at the top of the dark menu
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => Look::current() === 'side' ? view('layout.sidenav') : '') // side look: areas that open to their pages
            ->renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE, fn () => Look::isNew() ? view('layout.page-icon') : '') // new look: the round icon on each page's banner
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('branding.powered-by'))
            // "Report a problem" for everyone signed in (pilot support, Phase 14).
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => Blade::render('@livewire(\'report-problem\')'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => Look::isNew() ? view('layout.who') : '') // name and role beside the photo
            // Industries: show one industry (its branches, catalogue, stock, sales, reports) or all.
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => Blade::render('@livewire(\'industry-switcher\')'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => Look::isNew() ? view('layout.look-actions', ['tabs' => Look::classicTabs(), 'create' => Look::classicQuickCreate()]) : '') // find a page, + New
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => view('filament.calculator')) // calculator for everyone in the top bar
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(Watermark::meta()))
            // Where am I (current menu item, group and tab stand out) and file pickers that look like buttons.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<link rel="stylesheet" href="'.asset('css/seslabs/admin.css').'?v='.@filemtime(public_path('css/seslabs/admin.css')).'">'))
            // Wide lists: a side-to-side scrollbar pinned to the window while the list's own is out of sight (one scroll up and down).
            ->renderHook(PanelsRenderHook::BODY_END, fn () => new HtmlString('<script src="'.asset('js/seslabs/hscroll.js').'?v='.@filemtime(public_path('js/seslabs/hscroll.js')).'" defer></script>'))
            // "Add to Home screen" on a phone opens Today (the owner's phone view) like an app.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<link rel="manifest" href="'.asset('admin.webmanifest').'"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><link rel="apple-touch-icon" href="'.asset('pos/icon-192.png').'">'))
            ->middleware([TrackComputer::class], isPersistent: true) // which computer: Setup → Computers, the audit log
            ->authMiddleware([
                Authenticate::class,
                EnforceLicense::class,
                RedirectToSetupWizard::class,
            ])
            ->authMiddleware([SignOutWhenIdle::class], isPersistent: true); // IT and support: signed out after 15 idle minutes
    }
}
