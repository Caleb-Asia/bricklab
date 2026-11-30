-- BrickLab Brick ID Stage 1 schema migration.
-- Run this SQL once, after confirming that full_name, brick_id, and
-- uq_users_brick_id do not already exist on users. This DDL is intentionally
-- not written as a rerunnable migration; do not run it a second time.
--
-- Execution order:
--   1. Run this ALTER TABLE once.
--   2. Run scripts/backfill_brick_ids.php from the CLI. It assigns IDs only
--      where brick_id IS NULL and can be rerun safely if interrupted.
--   3. Verify no rows remain without a Brick ID. A later stage may make the
--      column NOT NULL after application signup has been updated to populate it.
--
-- Existing full_name values remain NULL. Do not copy usernames or display names
-- into this private field. Existing Brick IDs are not overwritten by backfill.

ALTER TABLE `users`
    ADD COLUMN `full_name` VARCHAR(150) NULL AFTER `id`,
    ADD COLUMN `brick_id` CHAR(16)
        CHARACTER SET ascii COLLATE ascii_bin NULL AFTER `username`,
    ADD UNIQUE KEY `uq_users_brick_id` (`brick_id`);

