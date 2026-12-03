## Signing in counts as use for the idle sign-out
- **Found:** on a client server, the support account entered the authenticator code, saw "Opening the back office…" and was back on the sign-in page; in a private window it worked.
  - The back office keeps the last click or key in the browser (`zx-last-input`) and sends its age with every request.
  - The server takes the newer of that and its own session time, and signs IT and support out after 15 minutes.
  - A new sign-in had no session time, and the sign-in page recorded no click. So the first request carried the age of a click hours old, and the account was signed out as idle at once.
  - Reproduced in a test before fixing.
- **Decided:** fix it on the server, so it holds for every browser and for passkey sign-in: signing in sets the session's activity time. The sign-in page also records typing as use, so the browser's value is fresh too.
- **Why not stop sending the age on the first request:** the server must not trust the browser to decide when someone was last active. Its own clock, started at sign-in, is the floor.
