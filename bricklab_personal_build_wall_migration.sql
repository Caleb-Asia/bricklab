-- BrickLab Personal Build Wall selection.
-- Run once after confirming `projects.is_showcased` and the index are absent.
-- This migration is prepared only; do not run it until the application is ready
-- to use the separate selection field.
--
-- Existing Public Builds retain their current Showcase membership. Private and
-- Unlisted Builds are unselected. A NULL visibility uses the existing
-- is_public compatibility fallback.

ALTER TABLE `projects`
    ADD COLUMN `is_showcased` TINYINT(1) NOT NULL DEFAULT 0
        AFTER `unlisted_token`;

UPDATE `projects`
SET `is_showcased` = CASE
    WHEN `visibility` = 'public' THEN 1
    WHEN `visibility` IN ('private', 'unlisted') THEN 0
    WHEN `visibility` IS NULL AND `is_public` = 1 THEN 1
    ELSE 0
END;

-- Personal wall queries filter by owner, selection, and Public visibility,
-- then order by created_at. Keep owner and selection first for the per-Builder
-- lookup; visibility still uses the legacy is_public fallback where needed.
ALTER TABLE `projects`
    ADD KEY `idx_projects_wall_owner_selected_created`
        (`user_id`, `is_showcased`, `created_at`);

-- Read-only verification: confirm the new column definition.
SELECT `COLUMN_NAME`, `COLUMN_TYPE`, `IS_NULLABLE`, `COLUMN_DEFAULT`
FROM `INFORMATION_SCHEMA`.`COLUMNS`
WHERE `TABLE_SCHEMA` = DATABASE()
  AND `TABLE_NAME` = 'projects'
  AND `COLUMN_NAME` = 'is_showcased';

-- Read-only verification: expected backfill totals by effective visibility
-- and selection value. Public rows should have is_showcased = 1; all others 0.
SELECT
    CASE
        WHEN `visibility` = 'public'
          OR (`visibility` IS NULL AND `is_public` = 1) THEN 'public'
        WHEN `visibility` = 'unlisted' THEN 'unlisted'
        ELSE 'private'
    END AS `effective_visibility`,
    `is_showcased`,
    COUNT(*) AS `build_count`
FROM `projects`
GROUP BY `effective_visibility`, `is_showcased`
ORDER BY `effective_visibility`, `is_showcased`;

-- Read-only verification: this query should return zero rows after backfill.
SELECT `id`, `user_id`, `visibility`, `is_public`, `is_showcased`
FROM `projects`
WHERE (
        (`visibility` = 'public' OR (`visibility` IS NULL AND `is_public` = 1))
        AND `is_showcased` <> 1
    )
    OR (
        (`visibility` IN ('private', 'unlisted')
            OR (`visibility` IS NULL AND COALESCE(`is_public`, 0) <> 1))
        AND `is_showcased` <> 0
    );

-- Read-only verification: confirm the owner-scoped wall index.
SELECT `INDEX_NAME`, `SEQ_IN_INDEX`, `COLUMN_NAME`
FROM `INFORMATION_SCHEMA`.`STATISTICS`
WHERE `TABLE_SCHEMA` = DATABASE()
  AND `TABLE_NAME` = 'projects'
  AND `INDEX_NAME` = 'idx_projects_wall_owner_selected_created'
ORDER BY `SEQ_IN_INDEX`;
