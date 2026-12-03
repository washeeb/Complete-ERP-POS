<?php

namespace App\Providers\Filament;

use App\Domain\Branding\Branding;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Pages\ConfirmItsYou;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LicensePage;
use App\Filament\Pages\SetupWizard;
use App\Filament\Support\LocalAvatars;
use App\Filament\Support\PanelBrand;
use App\Http\Middleware\BlockSiteCopiers;
use App\Http\Middleware\ClassicOff;
use App\Http\Middleware\EnforceLicense;
use App\Http\Middleware\RedirectToSetupWizard;
use App\Http\Middleware\SignOutWhenIdle;
use App\Http\Middleware\TrackComputer;
use App\Security\SignInCode;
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
            ->homeUrl('/office/') // the new back office: the classic screens are gone (classic removal part 4)
            // Back to the new back office (where signing in now lands), from the classic one.
            ->userMenuItems(['office' => Action::make('office')->label('New back office')->icon(Heroicon::OutlinedWindow)->url('/office/')])
            ->databaseNotifications()->databaseNotificationsPolling('30s')
            // The sign-in steps and the pages the new back office's own replace in part 5 (sign-in, setup, licence, confirm it's you).
            ->pages([Dashboard::class, LicensePage::class, SetupWizard::class, ConfirmItsYou::class])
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
            // The brand colour and the product's look on the pages left here until part 5 (sign-in, setup, licence).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<link rel="stylesheet" href="'.asset('css/seslabs/admin.css').'?v='.@filemtime(public_path('css/seslabs/admin.css')).'">'))
            // The product's tagline on the sign-in page (not with a white-label licence).
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => Branding::poweredBy() ? new HtmlString('<p style="text-align:center;font-size:.85rem;opacity:.7;margin:-.5rem 0 .5rem">'
                .e(config('brand.tagline')).'</p>') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => Blade::render(
                '<x-authenticate-passkey><x-filament::button color="gray" icon="heroicon-o-finger-print" class="w-full mt-2">Sign in with a passkey</x-filament::button></x-authenticate-passkey>'))
            ->middleware([TrackComputer::class], isPersistent: true) // which computer: Setup → Computers, the audit log
            ->authMiddleware([
                Authenticate::class,
                EnforceLicense::class,
                RedirectToSetupWizard::class,
            ])
            ->authMiddleware([SignOutWhenIdle::class], isPersistent: true); // IT and support: signed out after 15 idle minutes
    }
}
