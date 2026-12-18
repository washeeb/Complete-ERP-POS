# Sales demo: ready to present (2026-12-18)

- **The demo counts as a practice company**, so everything that already keeps quiet for one does so here. One block on
  outside calls covers the rest, with a short list of exceptions: a new integration is then silent in the demo by itself.
- **A new demo is built beside the old one and renamed into place.** Wiping first would leave no demo for an hour, or none
  at all if the build failed.
- **Tried and dropped: moving the search extension to a schema of its own.** PostgreSQL lets only a superuser move pg_trgm,
  also when the database's user created it; a trial build showed it. The extension stays in `public`; the demo moves instead.
- **A hosted demo must have its own password.** The default is in the program's source, which is public on GitHub.
  On the internet the sign-in page does not list the people either, unless that is switched on.
- **Mobile money is played out, not switched off:** the refused payment is a strong moment in a presentation.
- **The bell holds the last day's notices only**, not six months of unread ones.
- **The old demo is deleted table by table.** Deleting its schema in one step takes more locks than PostgreSQL shares out
  between all its databases: a trial stopped itself and a build running in another database.
