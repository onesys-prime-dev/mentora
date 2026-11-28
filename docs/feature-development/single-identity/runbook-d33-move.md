# Runbook: move open override requests back to their requester (D33)

Not yet run anywhere. Nothing is written unless `--apply` is given; no flag, or a mistyped one such as `--dryrun`, is a dry run.

1. Back up the database first (`php spark backup:run`, or the usual dump). Make sure `php spark migrate` has applied `2026-12-04-000003_CreateOverrideRequestMoves`.
2. Dry run (changes nothing, tells nobody):
   `php spark grades:move-self-skipped`
   One line per request: id, offering, requester name, why (chair of <department> / dean of <college>), previous -> new status, then a count.
3. The user reviews and approves that list. Only then:
   `php spark grades:move-self-skipped --apply`
   The "Moved N request(s)" count must equal the dry-run count; if it differs, someone acted on a request in between, so stop and look. Each move is recorded in `override_request_moves`, audited as `system`, and tells the requester and the queue it left. Running it again moves nothing.
4. Undo, if needed (all-or-nothing, no per-request revert):
   `php spark grades:move-self-skipped --revert`  (lists what would be restored)
   `php spark grades:move-self-skipped --revert --apply`  (restores every un-reverted move whose request is still at the status the move gave it; anything decided or withdrawn since is left alone; sets `reverted_at`, deletes nothing; notifications already sent are not recalled).
   A move run after a revert moves the same rows again, without telling anyone again.
5. Last resort: restore the backup from step 1, for example `gunzip -c mentora-YYYYMMDD-HHMMSS.sql.gz | mysql -u <user> -p <database>` (this also discards everything else written since the backup).

Note (Phase 2 review, ruling R21): dean and chair reassignments and permission saves never move a request into its own requester's step. Until this tool runs, such requests wait with the institution administrators.
