# Poruko: rules for working in this repo

These rules apply to anyone changing Poruko, people and coding agents alike. `AGENTS.md` points here.

## Workflow

1. **No merge without the maintainer's approval.** Every pull request goes to @fkupper for review. Nothing is merged until the maintainer approves it.
2. **CI must pass on code changes.** Documentation-only changes, such as `roadmap.md` or a README, don't wait for CI once the merge is approved. If GitHub CI is unavailable, run the same checks locally (see rule 13).
3. **One branch from `master` for each pull request.** When `master` moves, merge it into the branch rather than rebasing or force-pushing a branch that is already under review. The exception is a feature big enough to need sub-branches: those branch from the feature branch and merge back into it, and the feature branch merges into `master`.
4. **Keep pull requests small and focused.** Split a large change into reviewable pieces. When the design changes, open a new pull request and close the old one with a note that links the new one.
5. **Explain tradeoffs before cutting scope.** If a feature is reduced, deferred or rescoped, say what is lost and why before doing it. Deferred work goes into `roadmap.md`.
6. **Discuss domain questions before coding.** For questions about what something *is* (a settlement or a transfer, who may confirm what), reason it through and agree on the design before changing code.

## Code

7. **Business rules live in one place.** Validation, permissions and money calculations belong in the Actions, Queries and Services under `api/app/Modules`. The REST controllers, the MCP server and the WebMCP tools only call into them, so the entry points cannot drift apart. Small repeats in display code are fine; don't over-engineer to remove them.
8. **Actions and Queries take their input as a Data object.** Every value an Action or Query needs (ids, amounts, dates, filters, flags, request payloads) arrives in a DTO from its module's `Data` folder, built with named arguments, never as loose scalars or arrays. Only the models it works on and the acting user are passed directly, for example `execute(Ledger $ledger, User $actor, RecordTransferData $data)`.
9. **Changes to money are safe to retry and free of races.** Anything that writes to the ledger:
   - locks the space (ledger row) while it writes;
   - accepts an idempotency key, so a retried request never records twice;
   - refuses dates in a settlement cycle that is already settled.
10. **Agents get no access by default.** A new endpoint is not reachable by agents until it has its own MCP or WebMCP tool, a space setting, a key scope and an entry in the MCP action log.
11. **Text written by members is untrusted.** Results returned to agents mark it as untrusted, and it never becomes instructions.
12. **New settings default to the cautious option**, for example transfer confirmation on and settlement auto-execute off. A new space setting appears in both the setup wizard and Space Settings.

## Checks

13. **Run the same checks as CI before opening a pull request.**
    - API: PHPUnit, PHPStan (`tools/Phpstan/phpstan.neon`) and PHP CS Fixer.
    - Web: Vitest, ESLint and the production build, on Node 22.
    Every rule gets a test, especially permissions, duplicate submissions and settled cycles.
14. **The web app must work over plain HTTP.** Self-hosted installs often run on a local IP address, so don't use HTTPS-only browser APIs (such as `crypto.randomUUID`) without a fallback. Show the server's error message to the user, not a generic one.
15. **Don't touch the developer's running stack.** Local checks run in separate containers with their own names, never in the `poruko` compose project.
