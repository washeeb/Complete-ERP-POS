## Signing in starts the idle clock (branch `support-signin-idle`)
- `SignOutWhenIdle::started($request)` puts `erp.active_at` = now. `Office\SignInController::start()` (password and code) and `PasskeyLoginController` call it after `session()->regenerate()`.
- `pos/office/src/auth/SignIn.tsx` calls `trackInput()`, so typing on the sign-in page refreshes `zx-last-input`.
- Test: SignInProtectionTest "starts the idle clock at signing in…": an IT account signs in with the app code, and the first `/office-api/me` carries an input age of 3 hours. It failed (401) before the fix.
