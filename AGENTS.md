# Linkmend: notes for coding agents

If this folder sits in a Teme workshop, read the workshop's own `AGENTS.md` first; its rules apply here. The design is in `docs/superpowers/specs`, and `FINDINGS.md` says what waits for Teme.

- `src/Store.php` writes Linkmend's tables and `src/Report.php` reads them for the page. Nothing else touches the database.
- `src/Links/LinkFinder.php` is the only place that knows how a document holds a link.
- A post's ID is kept in lower case everywhere.
- Never store or show a draft's title or words.
- What waits for Teme is marked "Soon" on the page, with a comment naming the issue (`Waits for temecms/teme#…`). Search for that when an issue lands.
- `dist/links.js` and `dist/links.css` are written by hand, not built. Use the kit's components and Teme's colour variables only.
- Tests: `powershell -File dev\test.ps1`, which uses the database `linkmend_test` and refuses any other. One run at a time.
