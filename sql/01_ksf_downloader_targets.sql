-- Search target configuration for ksf_fa_downloader (FR-TGT-001/002/003).
--
-- Hardcoded 0_ company prefix is REQUIRED: FA db_import does not resolve
-- @TB_PREF@ (see AGENTS_ARCH.md §4 / §12).

-- Legacy table name retired (AGENTS_ARCH.md section 12): `0_` is the COMPANY
-- prefix, so a table whose second segment is `fa` lands in FrontAccounting
-- core's own namespace. FA 2.4.3 core uses no 0_fa_* name at all.
-- ALTER TABLE ... RENAME TO is the form db_import() accepts; IF EXISTS makes
-- the statement a no-op once the table has been migrated.
ALTER TABLE IF EXISTS `0_ksf_downloader_targets` RENAME TO `0_ksf_downloader_targets`;

CREATE TABLE IF NOT EXISTS `0_ksf_downloader_targets` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(64) NOT NULL COMMENT 'admin label, unique',
  `source_type` VARCHAR(20) NOT NULL DEFAULT 'github_user' COMMENT 'github_user|github_search|generic_listing|direct_repo',
  `base_url` VARCHAR(512) NOT NULL COMMENT 'API or listing endpoint',
  `search_pattern` VARCHAR(128) NULL DEFAULT NULL COMMENT 'fnmatch-style name pattern, e.g. ksf_FA* or FA_*',
  `auth_type` VARCHAR(10) NOT NULL DEFAULT 'none' COMMENT 'none|bearer|basic',
  `auth_value` VARCHAR(255) NULL DEFAULT NULL COMMENT 'token/user:pass; env override when empty',
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ksf_downloader_targets_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;