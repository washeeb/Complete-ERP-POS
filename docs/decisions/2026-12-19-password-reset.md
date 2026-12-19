# Forgot username / password, 2026-12-19

**Owner decisions:**
- Back office only; till PINs stay reset by a manager.
- Also: new users set their own password at the first sign-in.
- The check: a code to the phone or e-mail is the default; asking an administrator is an option in settings.
- Owners and support may reset with the second step, and the others are told.
- Free for all clients.

**How we built it, and why:**
- **The code goes to both the phone and the e-mail on the account, never to an address typed on the page.** That way
  knowing a username is not enough.
- **The same answers for unknown accounts**, including on a one-company server where the "ask" setting is on. The page
  must not tell a stranger who works here.
- **The authenticator app as a second step** for anyone who has one. A stolen phone or a read mailbox alone then cannot
  take over an account that is otherwise protected by the app. Owners must have it: an owner account opens everything,
  so without the app it is reset only by another owner or support.
- **No automatic sign-in after a reset.** The person signs in with the new password as usual. The two-step check runs
  normally, and the "new computer" notice and audit entries stay as they are.
- **The first password works once** (`must_change_password`). This is on by default when someone sets another
  person's password, so passwords given out on paper or by phone stop working once used.
- **Not in the sales demo:** the demo shares fixed passwords, and one visitor must not lock out the next.
