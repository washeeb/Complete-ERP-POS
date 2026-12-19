# Forgot username / password and first-sign-in password (2026-12-19)

- **`App\Security\PasswordReset`:**
  - `mode` (setting `security.password_reset`: code|admin), `find`, `sendUsername`, `start`, `checkCode`,
    `checkSecond`, `choose`.
  - Session key `office.reset`, holding id, hash, until, tries and step code|second|new.
  - Refused in DemoMode.
- **`Office\PasswordResetController`:** `POST office-auth/forgot-username`, `forgot-password`, `forgot-password/code`,
  `forgot-password/second`, `forgot-password/new`.
- **`users.must_change_password`** (migration `2027_02_07_100001_password_reset`, which also seeds the templates
  `password_reset_code` and `signin_username`).
  - `SignInController::start` stops at `{change_password}` while the flag is set. `POST office-auth/new-password` saves
    the password, then signs the person in. `state` returns `change_password`.
  - `AccessService::setOwnPassword(user, password, action)` refuses the same password, clears the flag and rotates the
    remember token. Actions: `user.password_reset` / `user.password_chosen`.
  - `createUser` / `updateUser` take `must_change_password`. It is set only when someone else sets the password, and
    it travels with access-request approvals.
- **UI:** `pos/office/src/auth/SignIn.tsx` (the `Forgot` and `NewPassword` parts; the links are hidden in the demo);
  the toggle in `pages/UserForm.tsx`.
- **Tests:** `tests/Feature/PasswordResetTest.php` (6).
