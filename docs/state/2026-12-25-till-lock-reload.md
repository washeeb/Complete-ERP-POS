# The till's idle lock survives a reload (2026-12-25)

- `pos/src/idle.ts` keeps who was signed in, the last touch, locked or not, and the wrong PINs in localStorage (`till.idle`). `IdleLock` starts from it; signing in clears it.
- Offline selling was tested in real Chrome 159 and Edge 159 with a real server stopped and started again: reload, browser closed and reopened, wrong and right PIN offline, network cut. Every sale reached the server once.
- Tests: `idle.test.ts`, and "a locked till stays locked…" in `e2e/offline-till.spec.ts`.
