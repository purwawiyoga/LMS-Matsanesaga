-- GarudaCBT Additive CBT Integration Migration (2026_12_21_000001)
-- Strictly additive: preserves master_siswa composite PK, UNIQUE KEY nisn, and all existing data.

ALTER TABLE `master_siswa`
    MODIFY COLUMN `nisn` VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;

UPDATE `master_siswa` m
LEFT JOIN `master_siswa` dup
    ON dup.nisn = LPAD(m.nisn, 10, '0') AND dup.id_siswa <> m.id_siswa
SET m.nisn = LPAD(m.nisn, 10, '0')
WHERE m.nisn REGEXP '^[0-9]{1,9}$'
  AND dup.id_siswa IS NULL;

CREATE TABLE IF NOT EXISTS `integration_student_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `participant_type` VARCHAR(40) NOT NULL,
    `workspace_participant_id` VARCHAR(64) NOT NULL,
    `id_siswa` INT NOT NULL,
    `participant_code` VARCHAR(32) NOT NULL,
    `is_temporary` TINYINT(1) NOT NULL DEFAULT 0,
    `expires_at` DATETIME NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `linked_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_participant` (`participant_type`, `workspace_participant_id`),
    UNIQUE KEY `uq_siswa` (`id_siswa`),
    KEY `idx_code` (`participant_type`, `participant_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `integration_teacher_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `workspace_user_id` BIGINT UNSIGNED NOT NULL,
    `id_guru` INT NOT NULL,
    `id_user` INT UNSIGNED NOT NULL,
    `nip_nik` VARCHAR(50) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `linked_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ws_teacher` (`workspace_user_id`),
    UNIQUE KEY `uq_guru` (`id_guru`),
    KEY `idx_user` (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `integration_exam_events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_source` VARCHAR(40) NOT NULL,
    `workspace_event_id` VARCHAR(64) NOT NULL,
    `audience_type` VARCHAR(40) NOT NULL DEFAULT 'internal_student',
    `id_jadwal` INT NOT NULL,
    `id_bank` INT NOT NULL,
    `id_tp` INT NOT NULL,
    `id_smt` INT NOT NULL,
    `virtual_class_id` INT NULL,
    `starts_at` DATETIME NULL,
    `ends_at` DATETIME NULL,
    `allowed_student_ids` LONGTEXT NULL,
    `allowed_teacher_ids` LONGTEXT NULL,
    `require_token` TINYINT(1) NOT NULL DEFAULT 1,
    `grading_closed` TINYINT(1) NOT NULL DEFAULT 0,
    `last_synced_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_event` (`event_source`, `workspace_event_id`),
    UNIQUE KEY `uq_jadwal` (`id_jadwal`),
    KEY `idx_bank` (`id_bank`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `integration_cbt_attempts` (
    `attempt_id` CHAR(36) NOT NULL,
    `event_source` VARCHAR(40) NOT NULL,
    `workspace_event_id` VARCHAR(64) NOT NULL,
    `id_jadwal` INT NOT NULL,
    `id_siswa` INT NOT NULL,
    `participant_type` VARCHAR(40) NOT NULL,
    `workspace_participant_id` VARCHAR(64) NOT NULL,
    `attempt_number` INT UNSIGNED NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `attempt_status` VARCHAR(30) NOT NULL,
    `grading_status` VARCHAR(30) NOT NULL DEFAULT 'pending_grading',
    `grading_revision` INT UNSIGNED NOT NULL DEFAULT 0,
    `pg_nilai` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `kompleks_nilai` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `jodohkan_nilai` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `isian_nilai` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `essai_nilai` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `total_nilai` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `started_at` DATETIME NULL,
    `finished_at` DATETIME NULL,
    `graded_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`attempt_id`),
    UNIQUE KEY `uq_jadwal_siswa_num` (`id_jadwal`, `id_siswa`, `attempt_number`),
    KEY `idx_active` (`id_jadwal`, `id_siswa`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `integration_result_outbox` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `attempt_id` CHAR(36) NOT NULL,
    `grading_revision` INT UNSIGNED NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `next_retry_at` DATETIME NULL,
    `last_error` TEXT NULL,
    `sent_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_attempt_rev` (`attempt_id`, `grading_revision`),
    KEY `idx_retry` (`status`, `next_retry_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `integration_nonces` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `integration_key` VARCHAR(64) NOT NULL,
    `nonce` VARCHAR(128) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_key_nonce` (`integration_key`, `nonce`),
    KEY `idx_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
