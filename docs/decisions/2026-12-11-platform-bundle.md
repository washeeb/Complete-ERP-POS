# The Suite keeps ZionEX Platform's files in its own repository, 2026-12-11

**Asked.** Share the counted-wording helper between the Suite and Zoe through the platform (owner: yes). The platform
repository is private, and every Suite install builds on the client's server.

**Options.** A token on every client server (a leaked one exposes the platform's source); making the platform public
(its licensing and sign-in code visible to all); keeping the Suite's own copy; or keeping the platform's released
package files in the Suite. **Owner chose the last.**

**Costs and how they were removed (owner approved the plan).**
- Updating by hand → the weekly Platform update job opens the pull request; merging is the only step.
- Files in two places → only released, reproducible files (the same commit gives the same file), and the job keeps
  them in step.
- The platform's tables would clash with the Suite's → platform 0.6.0 lets an app switch them off.

**Why.** Client servers, installers and CI need no GitHub access or secret; installs stay offline-capable (see
2026-12-11-offline-install). The only secret is a read-only token used by the update job, kept in GitHub.
