-- Download history/status for ksf_fa_downloader (FR-STAT-001, FR-HIST-001/002/003).
--
-- Hardcoded 0_ company prefix is REQUIRED: FA db_import does not resolve
-- @TB_PREF@ (see AGENTS_ARCH.md §4 / §12).

CREATE TABLE IF NOT EXISTS `0_fa_downloads` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `target_id` INT(11) NULL DEFAULT NULL COMMENT 'null when downloaded outside a named target',
  `module_name` VARCHAR(128) NOT NULL,
  `source_url` VARCHAR(512) NOT NULL,
  `ref_type` VARCHAR(10) NULL DEFAULT NULL COMMENT 'branch|tag|commit',
  `ref_value` VARCHAR(255) NULL DEFAULT NULL,
  `extraction_path` VARCHAR(512) NULL DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'downloaded' COMMENT 'downloaded|failed',
  `downloaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_error` VARCHAR(512) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fa_downloads_module` (`module_name`),
  KEY `idx_fa_downloads_target` (`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;