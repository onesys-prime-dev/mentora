# Runbook: drop `user_profiles.active_role` (Phase 7)

Not yet run anywhere. Since Phase 6 nothing reads or writes the column (it held the old role switcher's saved choice), so dropping it changes no behaviour. The order is: export, then migrate.

1. Back up the database first (`php spark backup:run`, or the usual dump).
2. Export the values (reads only, changes nothing):
   `php spark profiles:export-active-role`
   It writes `user_id,active_role` for every profile with a value to `active_role-YYYYMMDD.csv` in the backups folder (`backup.path` in .env, else `writable/backups`). `user_id` is the table's key; there is no `id` column. If that file exists it writes `-2`, `-3` and so on; it never overwrites. It prints `Exported N row(s) to <path>`. Check that N matches
   `SELECT COUNT(*) FROM user_profiles WHERE active_role IS NOT NULL;`
   If the column is already gone it refuses with "the user_profiles.active_role column is already gone" and writes nothing.
3. Migrate: `php spark migrate` (applies `2026-12-04-000006_DropActiveRoleFromUserProfiles`, which drops only that column).
4. Undo, if needed. **Never use `php spark migrate:rollback` for this.** On a server that takes the whole single-identity branch in one `migrate`, 000006 shares a batch with 2026-12-04-000001 to 000005, and a rollback undoes the whole batch: it drops `dashboard_layouts`, `monitor_snapshots`, `override_request_moves` and the self-review and child flag columns, with their data.
   1. Look first: `php spark migrate:status` must show 000006 as applied (and `SHOW COLUMNS FROM user_profiles LIKE 'active_role';` must return nothing). If the column is already there, skip to step 3.
   2. Re-add the column by hand, as the original migration made it:
      `ALTER TABLE user_profiles ADD COLUMN active_role VARCHAR(50) NULL AFTER program_id;`
      Leave the migrations table alone: 000006 stays "applied", so a later `migrate` does not drop the column again.
   3. Restore the values from the CSV. `LOAD DATA LOCAL INFILE` needs `local_infile` enabled on the server (`SET GLOBAL local_infile = 1;`, off by default on MySQL 8) and the client started with `mysql --local-infile=1 -u <user> -p <database>`; otherwise it stops with error 3948 or 2068 and changes nothing.
      ```sql
      CREATE TEMPORARY TABLE active_role_restore (user_id INT UNSIGNED PRIMARY KEY, active_role VARCHAR(50));
      LOAD DATA LOCAL INFILE '/path/to/backups/active_role-YYYYMMDD.csv'
        INTO TABLE active_role_restore
        FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"' ESCAPED BY ''
        LINES TERMINATED BY '\n' IGNORE 1 LINES;
      UPDATE user_profiles p JOIN active_role_restore r ON r.user_id = p.user_id SET p.active_role = r.active_role;
      ```
      (`ESCAPED BY ''` matches the export, which writes no escape character, so the values come back exactly.) If `local_infile` cannot be enabled, write one `UPDATE user_profiles SET active_role = '<value>' WHERE user_id = <id>;` per CSV line instead.
   Nothing reads the restored values unless the Phase 6 code is also rolled back.
5. Last resort: restore the backup from step 1, for example `gunzip -c mentora-YYYYMMDD-HHMMSS.sql.gz | mysql -u <user> -p <database>` (this also discards everything else written since the backup).
