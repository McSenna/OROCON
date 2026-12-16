-- =============================================================================
-- OroConnect: complete database schema (fresh installation)
-- Generated 2026-12-16 from the authoritative worktree development/defense2/unified:
--   backend/schema.sql, backend/migrations/*.sql and the MySQL output of
--   backend/migrations/{UnifiedDocumentSchema,UnifiedServicePolicySchema,DocumentPdfSchema}.php
-- Target: MariaDB 10.4+ (XAMPP's bundled version). Uses CHECK constraints,
-- JSON_VALID and CREATE ... IF NOT EXISTS; not compatible with MySQL 8.
--
-- FRESH INSTALLATIONS ONLY. Never import this over an existing database such as
-- the production oro_live_v2: that database is upgraded only through its
-- reviewed migration packet (see README.md). Statements use IF NOT EXISTS, so a
-- table that already exists with a different shape is skipped, not corrected.
--
-- Import: mariadb -u <user> -p < oroconnect_complete_schema.sql
--         (or phpMyAdmin > Import; the file switches DELIMITER for triggers)
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `oroconnect_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `oroconnect_db`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 1;


-- =============================================================================
-- PART 1. Core: accounts, residents, documents, appointments, complaints, notifications, verification
-- =============================================================================

-- -----------------------------------------------------------------------------
-- Table: users
-- Stores system accounts (admin, resident)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone_number` VARCHAR(20) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `auth_version` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `profile_photo` VARCHAR(255) NULL,
  `role` ENUM('admin', 'resident') NOT NULL DEFAULT 'resident',
  `verification_status` ENUM('unverified', 'pending', 'verified', 'rejected', 'suspended') NOT NULL DEFAULT 'unverified',
  `verification_updated_at` TIMESTAMP NULL DEFAULT NULL,
  `verification_notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `idx_users_verification_status` (`verification_status`),
  KEY `idx_users_verification_updated_at` (`verification_updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Password recovery challenges and privacy-preserving audit (shared account model)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_reset_otps` (
  `id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `email_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `otp_hash` VARCHAR(255) NOT NULL,
  `reset_token_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `expires_at` DATETIME NOT NULL,
  `reset_expires_at` DATETIME NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `verified_at` DATETIME NULL,
  `consumed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_password_reset_email_created` (`email_key`, `created_at`),
  KEY `idx_password_reset_user_created` (`user_id`, `created_at`),
  KEY `idx_password_reset_expiry` (`expires_at`),
  CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_recovery_audit` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `email_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_type` ENUM('requested','completed') NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_password_recovery_audit_user_created` (`user_id`, `created_at`),
  KEY `idx_password_recovery_audit_email_created` (`email_key`, `created_at`),
  CONSTRAINT `fk_password_recovery_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: admin_action_audit_logs
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_action_audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `action_type` VARCHAR(120) NOT NULL,
  `actor_user_id` INT NOT NULL,
  `target_user_id` INT NULL,
  `metadata_json` JSON NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_action_created` (`action_type`, `created_at`),
  KEY `idx_actor_created` (`actor_user_id`, `created_at`),
  KEY `idx_target_created` (`target_user_id`, `created_at`),
  KEY `idx_admin_audit_created_id` (`created_at`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: rate_limit_events
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limit_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(120) NOT NULL,
  `subject_key` VARCHAR(191) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_scope_subject_created` (`scope`, `subject_key`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: residents
-- Extended profile for residents linked to users
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `residents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `first_name` VARCHAR(100) NULL,
  `middle_name` VARCHAR(100) NULL,
  `last_name` VARCHAR(100) NULL,
  `suffix` VARCHAR(20) NULL,
  `birthdate` DATE NULL,
  `place_of_birth` VARCHAR(150) NULL,
  `gender` VARCHAR(20) NULL,
  `civil_status` VARCHAR(30) NULL,
  `nationality` VARCHAR(50) NULL,
  `occupation` VARCHAR(100) NULL,
  `educational_attainment` VARCHAR(100) NULL,
  `masterlist_status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `resident_code` VARCHAR(50) NULL,
  `height` VARCHAR(20) NULL,
  `weight` DECIMAL(6,2) NULL,
  `weight_unit` VARCHAR(10) NULL,
  `record_source` VARCHAR(30) NOT NULL DEFAULT 'existing_system',
  `address` TEXT NULL,
  `house_no` VARCHAR(50) NULL,
  `purok` VARCHAR(100) NULL,
  `contact_number` VARCHAR(50) NULL,
  `face_image` VARCHAR(500) NULL,
  `verification_status` ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_residents_user_id` (`user_id`),
  CONSTRAINT `residents_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: document_requests
-- Resident requests for barangay documents
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `document_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `resident_id` INT UNSIGNED NULL,
  `request_source` ENUM('online', 'walk_in') NOT NULL DEFAULT 'online',
  `created_by` INT UNSIGNED NULL,
  `document_type` VARCHAR(255) NOT NULL,
  `purpose` TEXT NOT NULL,
  `status` ENUM('pending', 'approved', 'rejected', 'in_progress', 'ready_for_pickup', 'released') NOT NULL DEFAULT 'pending',
  `admin_notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `processed_at` TIMESTAMP NULL DEFAULT NULL,
  `approved_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `document_requests_user_id_fk` (`user_id`),
  KEY `document_requests_approved_by_fk` (`approved_by`),
  KEY `idx_document_requests_status` (`status`),
  KEY `idx_document_requests_resident_id` (`resident_id`),
  KEY `idx_document_requests_request_source` (`request_source`),
  KEY `idx_document_requests_created_by` (`created_by`),
  CONSTRAINT `document_requests_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `document_requests_approved_by_fk` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_document_requests_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_document_requests_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: document_request_status_log
-- Immutable lifecycle history for document requests
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `document_request_status_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `document_request_id` INT UNSIGNED NOT NULL,
  `previous_status` VARCHAR(50) NULL,
  `new_status` VARCHAR(50) NOT NULL,
  `actor_id` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_document_status_log_request` (`document_request_id`),
  KEY `idx_document_status_log_status` (`new_status`),
  CONSTRAINT `fk_document_status_log_request` FOREIGN KEY (`document_request_id`) REFERENCES `document_requests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_document_status_log_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: document_types
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `document_types` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_document_types_name` (`name`),
  KEY `idx_document_types_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: business_clearance_details
-- Transaction-specific data for Business Clearance requests
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `business_clearance_details` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `document_request_id` INT UNSIGNED NOT NULL,
  `application_type` ENUM('new', 'renewal') NOT NULL,
  `business_name` VARCHAR(255) NOT NULL,
  `business_location` VARCHAR(500) NOT NULL,
  `owner_manager` VARCHAR(255) NOT NULL,
  `postal_address` VARCHAR(500) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_business_clearance_request` (`document_request_id`),
  CONSTRAINT `fk_business_clearance_request`
    FOREIGN KEY (`document_request_id`) REFERENCES `document_requests` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: barangay_officials (stable appointment directory; IDs are generated)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `barangay_officials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(200) NOT NULL,
  `position` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `appointment_eligible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_barangay_officials_full_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: appointments (30-minute slots; times assigned by backend)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `resident_id` INT UNSIGNED NULL,
  `request_source` ENUM('online', 'walk_in') NOT NULL DEFAULT 'online',
  `created_by` INT UNSIGNED NULL,
  `reason` TEXT NOT NULL,
  `appointment_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `status` ENUM('pending', 'approved', 'completed', 'cancelled', 'rejected', 'no_show') NOT NULL DEFAULT 'pending',
  `official_id` INT UNSIGNED NULL,
  `official_name_snapshot` VARCHAR(200) NULL,
  `official_position_snapshot` VARCHAR(100) NULL,
  `rejection_reason` VARCHAR(1000) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `appointments_user_id_fk` (`user_id`),
  KEY `idx_appointments_date` (`appointment_date`),
  KEY `idx_appointments_date_start` (`appointment_date`, `start_time`),
  KEY `idx_appointments_resident_id` (`resident_id`),
  KEY `idx_appointments_request_source` (`request_source`),
  KEY `idx_appointments_created_by` (`created_by`),
  CONSTRAINT `appointments_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_appointments_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_appointments_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_appointments_official` FOREIGN KEY (`official_id`) REFERENCES `barangay_officials` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: appointment_settings (per-day working hours override)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointment_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `date` DATE NOT NULL,
  `start_working_time` TIME NOT NULL DEFAULT '08:00:00',
  `end_working_time` TIME NOT NULL DEFAULT '17:00:00',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appointment_settings_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: appointment_announcements (daily notices; type unavailable blocks booking)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointment_announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `date` DATE NOT NULL,
  `message` TEXT NOT NULL,
  `type` ENUM('info', 'warning', 'unavailable') NOT NULL DEFAULT 'info',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_appointment_announcements_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: complaints
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `complaints` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `resident_id` INT UNSIGNED NULL,
  `request_source` ENUM('online', 'walk_in') NOT NULL DEFAULT 'online',
  `created_by` INT UNSIGNED NULL,
  `category` VARCHAR(100) NOT NULL DEFAULT 'General',
  `subject` VARCHAR(180) NULL,
  `complaint_text` TEXT NOT NULL,
  `image` VARCHAR(255) NULL,
  `status` ENUM('received','under_review','in_progress','resolved','closed','pending','rejected') NOT NULL DEFAULT 'received',
  `response` TEXT NULL,
  `resolution` TEXT NULL,
  `closure_reason` VARCHAR(32) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `complaints_user_id_fk` (`user_id`),
  KEY `idx_complaints_status` (`status`),
  KEY `idx_complaints_resident_id` (`resident_id`),
  KEY `idx_complaints_request_source` (`request_source`),
  KEY `idx_complaints_created_by` (`created_by`),
  CONSTRAINT `complaints_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_complaints_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_complaints_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: notification_logs (email/SMS delivery audit trail & analytics)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notification_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `retry_of_id` INT UNSIGNED NULL,
  `type` ENUM('email', 'sms') NOT NULL,
  `recipient` VARCHAR(255) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('success', 'failed') NOT NULL DEFAULT 'success',
  `provider_response` TEXT NULL,
  `payload_json` JSON NULL,
  `template_type` VARCHAR(100) NULL,
  `retry_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `max_retries` INT UNSIGNED NOT NULL DEFAULT 3,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notification_user_id` (`user_id`),
  KEY `idx_notification_retry_of` (`retry_of_id`),
  KEY `idx_notification_template` (`template_type`),
  KEY `idx_notification_type` (`type`),
  KEY `idx_notification_status` (`status`),
  KEY `idx_notification_created_at` (`created_at`),
  CONSTRAINT `fk_notification_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_retry_notification`
    FOREIGN KEY (`retry_of_id`)
    REFERENCES `notification_logs` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_notifications_user_created` (`user_id`, `created_at`),
  CONSTRAINT `fk_user_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: announcements (general resident-facing barangay notices)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `message` TEXT NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_announcements_active_updated` (`is_active`, `updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: scheduled_notifications (foundation for cron / delayed sends)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `scheduled_notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `type` ENUM('email', 'sms') NOT NULL,
  `recipient` VARCHAR(255) NOT NULL,
  `payload_json` JSON NOT NULL,
  `template_type` VARCHAR(100) NULL,
  `scheduled_for` DATETIME NOT NULL,
  `status` ENUM('pending', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_scheduled_for` (`scheduled_for`),
  KEY `idx_scheduled_status` (`status`),
  KEY `idx_scheduled_user` (`user_id`),
  CONSTRAINT `fk_scheduled_notification_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: face_verification_logs (AI-assisted identity verification audit trail)
-- Operational lifecycle: pending → under_review → manual decision (or auto verified/failed).
-- `auto_approved` is the terminal automatic-masterlist-approval outcome: account
-- access approved by unique four-field name match only; never ID, biometric or
-- liveness verification.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `face_verification_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `selfie_path` VARCHAR(255) NULL,
  `government_id_type` VARCHAR(50) NULL,
  `government_id_path` VARCHAR(255) NULL,
  `ocr_data_json` TEXT NULL,
  `liveness_passed` TINYINT(1) NOT NULL DEFAULT 0,
  `face_detected` TINYINT(1) NOT NULL DEFAULT 0,
  `match_confidence` INT NOT NULL DEFAULT 0,
  `verification_status` ENUM(
    'pending',
    'under_review',
    'verified',
    'failed',
    'manually_approved',
    'manually_rejected',
    'auto_approved'
  ) NOT NULL DEFAULT 'pending',
  `masterlist_match_status` VARCHAR(32) NULL,
  `matched_resident_id` INT UNSIGNED NULL,
  `masterlist_match_reason` VARCHAR(100) NULL,
  `verification_notes` TEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `review_notes` TEXT NULL,
  `failure_reason` VARCHAR(100) NULL,
  `risk_level` VARCHAR(20) NOT NULL DEFAULT 'medium_risk',
  `approval_turnaround_minutes` INT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_face_verification_status` (`verification_status`),
  KEY `idx_face_verification_risk_level` (`risk_level`),
  KEY `idx_face_verification_created_at` (`created_at`),
  KEY `idx_face_verification_match_confidence` (`match_confidence`),
  KEY `idx_face_verification_masterlist_match_status` (`masterlist_match_status`),
  KEY `idx_face_verification_matched_resident` (`matched_resident_id`),
  KEY `idx_face_verification_reviewed_at` (`reviewed_at`),
  KEY `idx_face_verification_failure_reason` (`failure_reason`),
  CONSTRAINT `fk_face_verification_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_face_verification_matched_resident`
    FOREIGN KEY (`matched_resident_id`)
    REFERENCES `residents` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_face_verification_reviewed_by`
    FOREIGN KEY (`reviewed_by`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: registration_submissions (applicant-provided registration snapshot)
-- Kept separate from official resident masterlist records.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `registration_submissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `verification_log_id` INT UNSIGNED NULL,
  `submitted_name` VARCHAR(120) NOT NULL,
  `first_name` VARCHAR(100) NULL,
  `middle_name` VARCHAR(100) NULL,
  `last_name` VARCHAR(100) NULL,
  `suffix` VARCHAR(20) NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone_number` VARCHAR(20) NOT NULL,
  `birthdate` DATE NULL,
  `place_of_birth` VARCHAR(150) NULL,
  `gender` VARCHAR(20) NULL,
  `house_no` VARCHAR(50) NULL,
  `address` TEXT NULL,
  `purok` VARCHAR(100) NULL,
  `submitted_id_number` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_registration_submissions_user_id` (`user_id`),
  UNIQUE KEY `uq_registration_submissions_verification_log_id` (`verification_log_id`),
  CONSTRAINT `fk_registration_submissions_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_registration_submissions_verification_log`
    FOREIGN KEY (`verification_log_id`) REFERENCES `face_verification_logs` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: admin_login_otps (short-lived admin login verification codes)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_login_otps` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `otp_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `used_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_login_otps_user_created` (`user_id`, `created_at`),
  KEY `idx_admin_login_otps_expires` (`expires_at`),
  CONSTRAINT `fk_admin_login_otps_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: ocr_logs (ID scan / Tesseract extraction audit trail)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ocr_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `id_type` VARCHAR(50) NOT NULL,
  `extracted_name` VARCHAR(255) NULL,
  `extracted_address` TEXT NULL,
  `extracted_birthdate` DATE NULL,
  `extracted_id_number` VARCHAR(100) NULL,
  `confidence` ENUM('high', 'medium', 'low') NOT NULL,
  `raw_text` LONGTEXT NULL,
  `image_path` VARCHAR(255) NULL,
  `processing_time_ms` INT NULL,
  `status` ENUM('success', 'failed') NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ocr_logs_confidence` (`confidence`),
  KEY `idx_ocr_logs_status` (`status`),
  KEY `idx_ocr_logs_created_at` (`created_at`),
  CONSTRAINT `fk_ocr_logs_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: verification_timelines (resident verification lifecycle events)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `verification_timelines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `verification_log_id` INT UNSIGNED NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `event_title` VARCHAR(255) NOT NULL,
  `event_description` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vt_user_id` (`user_id`),
  KEY `idx_vt_log_id` (`verification_log_id`),
  KEY `idx_vt_event_type` (`event_type`),
  KEY `idx_vt_created_at` (`created_at`),
  CONSTRAINT `fk_vt_user`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_vt_log`
    FOREIGN KEY (`verification_log_id`)
    REFERENCES `face_verification_logs` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: verification_review_logs (admin review governance audit)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `verification_review_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `verification_log_id` INT UNSIGNED NOT NULL,
  `admin_id` INT UNSIGNED NULL,
  `action` VARCHAR(64) NOT NULL,
  `previous_status` VARCHAR(32) NULL,
  `new_status` VARCHAR(32) NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vrl_log_id` (`verification_log_id`),
  KEY `idx_vrl_admin_id` (`admin_id`),
  KEY `idx_vrl_action` (`action`),
  KEY `idx_vrl_created_at` (`created_at`),
  CONSTRAINT `fk_vrl_log`
    FOREIGN KEY (`verification_log_id`)
    REFERENCES `face_verification_logs` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_vrl_admin`
    FOREIGN KEY (`admin_id`)
    REFERENCES `users` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: registration_email_otps (registration email-ownership challenges)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `registration_email_otps` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(191) NOT NULL,
  `otp_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `verified_at` DATETIME NULL,
  `consumed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reo_email_created` (`email`, `created_at`),
  KEY `idx_reo_email_consumed` (`email`, `consumed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table: resident_field_history (masterlist enrichment provenance)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resident_field_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `resident_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `verification_log_id` INT UNSIGNED NULL,
  `field_name` VARCHAR(50) NOT NULL,
  `previous_value` TEXT NULL,
  `proposed_value` TEXT NULL,
  `applied` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('applied','pending','conflict','rejected','superseded') NOT NULL DEFAULT 'pending',
  `source` VARCHAR(32) NOT NULL DEFAULT 'registration_snapshot',
  `approval_method` VARCHAR(32) NOT NULL DEFAULT 'manual',
  `admin_id` INT UNSIGNED NULL,
  `decided_by` INT UNSIGNED NULL,
  `decided_at` DATETIME NULL,
  `decision_reason` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rfh_resident_log_field` (`resident_id`, `verification_log_id`, `field_name`),
  KEY `idx_rfh_resident` (`resident_id`),
  KEY `idx_rfh_status` (`status`),
  KEY `idx_rfh_log` (`verification_log_id`),
  CONSTRAINT `fk_rfh_resident`
    FOREIGN KEY (`resident_id`) REFERENCES `residents` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rfh_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_rfh_log`
    FOREIGN KEY (`verification_log_id`) REFERENCES `face_verification_logs` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rfh_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- PART 2. Admin alert read-state and scheduled email dispatch queue
-- =============================================================================

CREATE TABLE IF NOT EXISTS admin_alert_reads (
    admin_id INT UNSIGNED NOT NULL,
    source_type VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_id INT UNSIGNED NOT NULL,
    read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (admin_id, source_type, source_id),
    CONSTRAINT fk_admin_alert_reads_admin FOREIGN KEY (admin_id)
        REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_admin_alert_reads_type CHECK (source_type IN ('appointment','document','complaint','verification'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scheduled_email_dispatches (
    schedule_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    due_at_utc DATETIME NOT NULL,
    state ENUM('pending','dispatching','accepted','rejected','unknown','cancelled') NOT NULL,
    claim_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    started_at_utc DATETIME NULL,
    updated_at_utc DATETIME NOT NULL,
    completed_at_utc DATETIME NULL,
    PRIMARY KEY (schedule_id),
    UNIQUE KEY uq_scheduled_email_request (requested_by,request_key),
    KEY idx_scheduled_email_due (state,due_at_utc),
    CONSTRAINT fk_scheduled_email_source FOREIGN KEY (schedule_id) REFERENCES scheduled_notifications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_scheduled_email_actor FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- PART 3. Document fees, receipts, requester checks, eligibility and retained PDFs
-- =============================================================================

CREATE TABLE IF NOT EXISTS document_fee_versions (sequence_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,id CHAR(32) NOT NULL UNIQUE,
                document_type VARCHAR(255) NOT NULL,amount_centavos INTEGER NOT NULL CHECK(amount_centavos BETWEEN 0 AND 2147483647),
                currency CHAR(3) NOT NULL CHECK(currency='PHP'),policy_ref VARCHAR(120) NOT NULL,actor_id INT UNSIGNED NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(actor_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_request_fees (request_id INT UNSIGNED PRIMARY KEY,fee_version_id CHAR(32) NULL,
                amount_centavos INTEGER NULL CHECK(amount_centavos IS NULL OR amount_centavos BETWEEN 0 AND 2147483647),
                currency CHAR(3) NOT NULL CHECK(currency='PHP'),created_at DATETIME NOT NULL,
                CHECK((fee_version_id IS NULL AND amount_centavos IS NULL) OR (fee_version_id IS NOT NULL AND amount_centavos IS NOT NULL)),
                FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(fee_version_id) REFERENCES document_fee_versions(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_requester_checks (sequence_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,id CHAR(32) NOT NULL UNIQUE,request_id INT UNSIGNED NOT NULL,
                owner_user_id INT UNSIGNED NULL,resident_id INT UNSIGNED NULL,actor_id INT UNSIGNED NOT NULL,
                outcome VARCHAR(20) NOT NULL CHECK(outcome IN ('verified','mismatch','manual_review')),
                reason_code VARCHAR(40) NOT NULL,policy_ref VARCHAR(120) NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(owner_user_id) REFERENCES users(id),
                FOREIGN KEY(resident_id) REFERENCES residents(id),FOREIGN KEY(actor_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_receipts (id CHAR(32) PRIMARY KEY,receipt_number VARCHAR(48) NOT NULL UNIQUE,
                request_id INT UNSIGNED NOT NULL UNIQUE,owner_user_id INT UNSIGNED NULL,resident_id INT UNSIGNED NULL,
                amount_centavos INTEGER NOT NULL CHECK(amount_centavos BETWEEN 0 AND 2147483647),currency CHAR(3) NOT NULL CHECK(currency='PHP'),
                payment_ref VARCHAR(120) NOT NULL UNIQUE,evidence_sha256 CHAR(64) NOT NULL,actor_id INT UNSIGNED NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(owner_user_id) REFERENCES users(id),
                FOREIGN KEY(resident_id) REFERENCES residents(id),FOREIGN KEY(actor_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_receipt_events (id CHAR(32) PRIMARY KEY,receipt_id CHAR(32) NOT NULL UNIQUE,
                kind VARCHAR(12) NOT NULL CHECK(kind IN ('refund','void')),ledger_ref VARCHAR(120) NOT NULL UNIQUE,
                evidence_sha256 CHAR(64) NOT NULL,actor_id INT UNSIGNED NOT NULL,reason_code VARCHAR(40) NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(receipt_id) REFERENCES document_receipts(id),FOREIGN KEY(actor_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_finance_audit (id CHAR(32) PRIMARY KEY,actor_id INT UNSIGNED NOT NULL,request_id INT UNSIGNED NOT NULL,
                event_type VARCHAR(48) NOT NULL,metadata_json TEXT NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(actor_id) REFERENCES users(id),FOREIGN KEY(request_id) REFERENCES document_requests(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE INDEX IF NOT EXISTS idx_requester_current ON document_requester_checks(request_id,sequence_id);

CREATE INDEX IF NOT EXISTS idx_fee_current ON document_fee_versions(document_type,sequence_id);

CREATE INDEX IF NOT EXISTS idx_receipt_created ON document_receipts(created_at);

CREATE TABLE IF NOT EXISTS document_request_policy_snapshots(request_id INT UNSIGNED PRIMARY KEY,policy_version VARCHAR(80) NOT NULL,policy_sha256 CHAR(64) NOT NULL,schema_json TEXT NOT NULL,created_at DATETIME NOT NULL,FOREIGN KEY(request_id) REFERENCES document_requests(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_requester_contexts(check_id CHAR(32) PRIMARY KEY,stage VARCHAR(20) NOT NULL CHECK(stage IN ('processing','pickup')),attendee_type VARCHAR(20) NOT NULL CHECK(attendee_type IN ('resident','representative')),proof_codes_json TEXT NOT NULL,requirements_json TEXT NOT NULL,request_context_sha256 CHAR(64) NOT NULL,policy_sha256 CHAR(64) NOT NULL,review_payload_sha256 CHAR(64) NOT NULL,previous_check_id CHAR(32) NULL,FOREIGN KEY(check_id) REFERENCES document_requester_checks(id),FOREIGN KEY(previous_check_id) REFERENCES document_requester_checks(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_eligibility_decisions(sequence_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,id CHAR(32) NOT NULL UNIQUE,request_id INT UNSIGNED NOT NULL,actor_id INT UNSIGNED NOT NULL,request_context_sha256 CHAR(64) NOT NULL,policy_sha256 CHAR(64) NOT NULL,outcome VARCHAR(20) NOT NULL CHECK(outcome IN ('eligible','ineligible','manual_review')),reason_code VARCHAR(60) NOT NULL,source_evidence_sha256 CHAR(64) NOT NULL,operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(actor_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE INDEX IF NOT EXISTS idx_document_eligibility_current ON document_eligibility_decisions(request_id,sequence_id);

CREATE TABLE IF NOT EXISTS document_pdf_artifacts(id CHAR(32) PRIMARY KEY,request_id INT UNSIGNED NOT NULL,revision INTEGER NOT NULL,operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,context_sha256 CHAR(64) NOT NULL,pdf_sha256 CHAR(64) NOT NULL,draft_sha256 CHAR(64) NOT NULL,pdf_content MEDIUMBLOB NOT NULL,draft_content MEDIUMBLOB NOT NULL,metadata_json TEXT NOT NULL,generated_by INT UNSIGNED NOT NULL,generated_at DATETIME NOT NULL,UNIQUE(request_id,revision),FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(generated_by) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_pdf_heads(request_id INT UNSIGNED PRIMARY KEY,current_artifact_id CHAR(32) NULL,approved_artifact_id CHAR(32) NULL,last_revision INTEGER NOT NULL DEFAULT 0,FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(current_artifact_id) REFERENCES document_pdf_artifacts(id),FOREIGN KEY(approved_artifact_id) REFERENCES document_pdf_artifacts(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS document_pdf_events(id CHAR(32) PRIMARY KEY,request_id INT UNSIGNED NOT NULL,artifact_id CHAR(32) NOT NULL,actor_id INT UNSIGNED NOT NULL,event_type VARCHAR(48) NOT NULL,operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,metadata_json TEXT NOT NULL,created_at DATETIME NOT NULL,FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(artifact_id) REFERENCES document_pdf_artifacts(id),FOREIGN KEY(actor_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;


-- =============================================================================
-- PART 4. Registration intake, manual photos and KYC attempts (append-only; triggers enforce immutability)
-- =============================================================================

CREATE TABLE IF NOT EXISTS registration_intakes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 owner_session_hash BINARY(32) NULL,
 user_id INT UNSIGNED NULL,
 verification_log_id INT UNSIGNED NULL,
 workflow_state VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'draft',
 current_revision INT UNSIGNED NOT NULL,
 created_at DATETIME(6) NOT NULL,
 updated_at DATETIME(6) NOT NULL,
 initial_draft_expires_at DATETIME(6) NOT NULL,
 field_policy_version VARCHAR(64) NOT NULL,
 profile_policy_version VARCHAR(64) NOT NULL,
 create_request_key_hash BINARY(32) NOT NULL,
 create_payload_hash BINARY(32) NOT NULL,
 open_correction_json TEXT NULL,
 correction_event_id INT UNSIGNED NULL,
 PRIMARY KEY (id),
 UNIQUE KEY uq_ri_public (public_id),
 UNIQUE KEY uq_ri_user (user_id),
 UNIQUE KEY uq_ri_log (verification_log_id),
 UNIQUE KEY uq_ri_create (owner_session_hash,create_request_key_hash),
 KEY ix_ri_owner (owner_session_hash,workflow_state,initial_draft_expires_at),
 KEY ix_ri_state (workflow_state,updated_at),
 KEY fk_ri_event (correction_event_id),
 CONSTRAINT fk_ri_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_ri_log FOREIGN KEY (verification_log_id) REFERENCES face_verification_logs(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_ri_event FOREIGN KEY (correction_event_id) REFERENCES verification_review_logs(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_ri_state CHECK (workflow_state IN ('draft','needs_input','awaiting_biometrics','admin_review','correction_requested','rejected','expired')),
 CONSTRAINT ck_ri_revision CHECK (current_revision BETWEEN 1 AND 2147483647),
 CONSTRAINT ck_ri_owner CHECK ((user_id IS NULL AND verification_log_id IS NULL AND owner_session_hash IS NOT NULL) OR (user_id IS NOT NULL AND verification_log_id IS NOT NULL AND owner_session_hash IS NULL)),
 CONSTRAINT ck_ri_public CHECK (public_id REGEXP '^[a-f0-9]{32}$'),
 CONSTRAINT ck_ri_correction CHECK (open_correction_json IS NULL OR JSON_VALID(open_correction_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_intake_revisions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 intake_id BIGINT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 parent_revision INT UNSIGNED NULL,
 profile_id VARCHAR(64) NOT NULL,
 id_type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 draft_expires_at DATETIME(6) NOT NULL,
 created_at DATETIME(6) NOT NULL,
 sealed_at DATETIME(6) NULL,
 evidence_set_sha256 BINARY(32) NULL,
 extraction_result_sha256 BINARY(32) NULL,
 parser_version VARCHAR(64) NOT NULL,
 field_policy_version VARCHAR(64) NOT NULL,
 submitted_details_json TEXT NULL,
 extraction_summary_json TEXT NULL,
 corrections_json TEXT NULL,
 upload_consent_json TEXT NOT NULL,
 submission_consent_json TEXT NULL,
 information_confirmed_at DATETIME(6) NULL,
 correction_request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 correction_scope_json TEXT NULL,
 submitted_at DATETIME(6) NULL,
 PRIMARY KEY (id),
 UNIQUE KEY uq_rir_revision (intake_id,revision),
 KEY fk_rir_parent (intake_id,parent_revision),
 CONSTRAINT fk_rir_intake FOREIGN KEY (intake_id) REFERENCES registration_intakes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_rir_parent FOREIGN KEY (intake_id,parent_revision) REFERENCES registration_intake_revisions(intake_id,revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_rir_revision CHECK (revision BETWEEN 1 AND 2147483647 AND ((revision=1 AND parent_revision IS NULL) OR (revision>1 AND parent_revision=revision-1))),
 CONSTRAINT ck_rir_type CHECK (id_type IN ('national_id','postal_id','drivers_license')),
 CONSTRAINT ck_rir_json CHECK (JSON_VALID(upload_consent_json) AND (submission_consent_json IS NULL OR JSON_VALID(submission_consent_json)) AND (submitted_details_json IS NULL OR JSON_VALID(submitted_details_json)) AND (extraction_summary_json IS NULL OR JSON_VALID(extraction_summary_json)) AND (corrections_json IS NULL OR JSON_VALID(corrections_json)) AND (correction_scope_json IS NULL OR JSON_VALID(correction_scope_json))),
 CONSTRAINT ck_rir_sealed CHECK (sealed_at IS NULL OR (submitted_at IS NOT NULL AND information_confirmed_at IS NOT NULL AND submitted_details_json IS NOT NULL AND submission_consent_json IS NOT NULL AND extraction_summary_json IS NOT NULL AND corrections_json IS NOT NULL AND evidence_set_sha256 IS NOT NULL AND extraction_result_sha256 IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_intake_evidence (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision_id BIGINT UNSIGNED NOT NULL,
 side VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 storage_reference VARCHAR(255) NOT NULL,
 mime VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 byte_count INT UNSIGNED NOT NULL,
 content_sha256 BINARY(32) NOT NULL,
 declared_capture_source VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME(6) NOT NULL,
 extraction_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 extraction_outcome VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 observed_fields_json TEXT NULL,
 recognized_type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 issues_json TEXT NULL,
 parser_version VARCHAR(64) NULL,
 completeness_label VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NULL,
 processing_ms INT UNSIGNED NULL,
 processed_at DATETIME(6) NULL,
 retention_state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'retained',
 purge_after DATETIME(6) NULL,
 purged_at DATETIME(6) NULL,
 PRIMARY KEY (id),
 UNIQUE KEY uq_rie_public (public_id),
 UNIQUE KEY uq_rie_side (revision_id,side),
 UNIQUE KEY uq_rie_extraction (extraction_id),
 CONSTRAINT fk_rie_revision FOREIGN KEY (revision_id) REFERENCES registration_intake_revisions(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_rie_public CHECK (public_id REGEXP '^[a-f0-9]{32}$'),
 CONSTRAINT ck_rie_envelope CHECK (side IN ('front','back') AND mime IN ('image/jpeg','image/png') AND byte_count BETWEEN 1 AND 4000000 AND declared_capture_source IN ('camera','gallery','unverified')),
 CONSTRAINT ck_rie_retention CHECK (retention_state IN ('retained','held','purged')),
 CONSTRAINT ck_rie_result CHECK ((processed_at IS NULL AND extraction_id IS NULL AND extraction_outcome IS NULL AND observed_fields_json IS NULL AND recognized_type IS NULL AND issues_json IS NULL AND parser_version IS NULL AND completeness_label IS NULL AND processing_ms IS NULL) OR (processed_at IS NOT NULL AND extraction_id IS NOT NULL AND extraction_outcome IS NOT NULL AND completeness_label IS NOT NULL AND extraction_id REGEXP '^[a-f0-9]{32}$' AND extraction_outcome IN ('content_recognized','review_required') AND observed_fields_json IS NOT NULL AND issues_json IS NOT NULL AND parser_version IS NOT NULL AND completeness_label IN ('high','medium','low') AND processing_ms IS NOT NULL AND (recognized_type IS NULL OR recognized_type IN ('national_id','postal_id','drivers_license')))),
 CONSTRAINT ck_rie_json CHECK ((observed_fields_json IS NULL OR JSON_VALID(observed_fields_json)) AND (issues_json IS NULL OR JSON_VALID(issues_json)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_intake_operations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 intake_id BIGINT UNSIGNED NOT NULL,
 revision INT UNSIGNED NULL,
 action VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_key_hash BINARY(32) NOT NULL,
 payload_hash BINARY(32) NOT NULL,
 status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 started_at DATETIME(6) NULL,
 completed_at DATETIME(6) NULL,
 reservation_token_hash BINARY(32) NULL,
 lease_expires_at DATETIME(6) NULL,
 result_code VARCHAR(64) NULL,
 response_schema_json TEXT NULL,
 PRIMARY KEY (id),
 UNIQUE KEY uq_rio_request (intake_id,action,request_key_hash),
 KEY fk_rio_revision (intake_id,revision),
 CONSTRAINT fk_rio_intake FOREIGN KEY (intake_id) REFERENCES registration_intakes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_rio_revision FOREIGN KEY (intake_id,revision) REFERENCES registration_intake_revisions(intake_id,revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_rio_state CHECK (status IN ('reserved','running','succeeded','failed','uncertain')),
 CONSTRAINT ck_rio_json CHECK (response_schema_json IS NULL OR JSON_VALID(response_schema_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_intake_manual_photos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  revision_id BIGINT UNSIGNED NOT NULL,
  storage_reference VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  mime VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  byte_count INT UNSIGNED NOT NULL,
  content_sha256 BINARY(32) NOT NULL,
  notice_version VARCHAR(80) NOT NULL,
  notice_sha256 BINARY(32) NOT NULL,
  capture_source VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  created_at DATETIME(6) NOT NULL,
  retention_state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'retained',
  PRIMARY KEY (id), UNIQUE KEY uq_manual_photo_public (public_id),
  UNIQUE KEY uq_manual_photo_revision (revision_id),
  CONSTRAINT fk_manual_photo_revision FOREIGN KEY (revision_id) REFERENCES registration_intake_revisions(id),
  CONSTRAINT ck_manual_photo_type CHECK (mime IN ('image/jpeg','image/png')),
  CONSTRAINT ck_manual_photo_size CHECK (byte_count BETWEEN 1 AND 4000000),
  CONSTRAINT ck_manual_photo_source CHECK (capture_source='camera'),
  CONSTRAINT ck_manual_photo_retention CHECK (retention_state IN ('retained','held','purged'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_kyc_attempts (
 attempt_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 intake_id BIGINT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 evidence_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 version INT UNSIGNED NOT NULL,
 state VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 expires_at BIGINT UNSIGNED NOT NULL,
 provider_session_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
 payload_envelope MEDIUMTEXT NOT NULL,
 PRIMARY KEY(attempt_id),
 UNIQUE KEY uq_rka_intake_revision(intake_id,revision),
 UNIQUE KEY uq_rka_provider(provider_session_id),
 KEY fk_rka_owner(user_id),
 KEY fk_rka_revision(intake_id,revision),
 KEY fk_rka_evidence(evidence_id),
 CONSTRAINT fk_rka_intake FOREIGN KEY (intake_id) REFERENCES registration_intakes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_rka_owner FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_rka_revision FOREIGN KEY (intake_id,revision) REFERENCES registration_intake_revisions(intake_id,revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_rka_evidence FOREIGN KEY (evidence_id) REFERENCES registration_intake_evidence(public_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_rka_id CHECK(attempt_id REGEXP '^[a-f0-9]{32}$' AND evidence_id REGEXP '^[a-f0-9]{32}$'),
 CONSTRAINT ck_rka_version CHECK(version>0 AND expires_at>0),
 CONSTRAINT ck_rka_state CHECK(state IN('capture_pending','provider_creating','provider_capture_pending','provider_processing','manual_review_required','manual_review_pending','expired','cancelled','assessment_complete')),
 CONSTRAINT ck_rka_payload CHECK(JSON_VALID(payload_envelope))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_kyc_audit (
 attempt_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sequence_number INT UNSIGNED NOT NULL,
 event_code VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 recorded_at BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(attempt_id,sequence_number),
 CONSTRAINT fk_rkaudit_attempt FOREIGN KEY (attempt_id) REFERENCES registration_kyc_attempts(attempt_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_rkaudit_event CHECK(sequence_number>0 AND event_code REGEXP '^[a-z][a-z0-9_]{0,79}$' AND actor_id>0 AND recorded_at>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_kyc_deletions (
 request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 attempt_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 policy_version VARCHAR(64) NOT NULL,
 reason_code VARCHAR(32) NOT NULL,
 state VARCHAR(16) NOT NULL,
 requested_at BIGINT UNSIGNED NOT NULL,
 completed_at BIGINT UNSIGNED NULL,
 PRIMARY KEY(request_id),
 UNIQUE KEY uq_rkd_evidence(attempt_id,evidence_id),
 CONSTRAINT fk_rkd_attempt FOREIGN KEY (attempt_id) REFERENCES registration_kyc_attempts(attempt_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT ck_rkd_id CHECK(request_id REGEXP '^[a-f0-9]{32}$' AND evidence_id REGEXP '^[a-f0-9]{32}$'),
 CONSTRAINT ck_rkd_state CHECK(state IN('requested','deleting','deleted','uncertain','held')),
 CONSTRAINT ck_rkd_completion CHECK((state='deleted' AND completed_at IS NOT NULL) OR (state<>'deleted' AND completed_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$

CREATE TRIGGER IF NOT EXISTS ri_revision_immutable BEFORE UPDATE ON registration_intake_revisions FOR EACH ROW
metadata_guard: BEGIN
 IF (OLD.id <=> NEW.id) AND (OLD.intake_id <=> NEW.intake_id) AND (OLD.revision <=> NEW.revision) AND (OLD.parent_revision <=> NEW.parent_revision) AND (OLD.profile_id <=> NEW.profile_id) AND (OLD.id_type <=> NEW.id_type) AND (OLD.draft_expires_at <=> NEW.draft_expires_at) AND (OLD.created_at <=> NEW.created_at) AND (OLD.sealed_at <=> NEW.sealed_at) AND (OLD.evidence_set_sha256 <=> NEW.evidence_set_sha256) AND (OLD.extraction_result_sha256 <=> NEW.extraction_result_sha256) AND (OLD.parser_version <=> NEW.parser_version) AND (OLD.field_policy_version <=> NEW.field_policy_version) AND (OLD.upload_consent_json <=> NEW.upload_consent_json) AND (OLD.submission_consent_json <=> NEW.submission_consent_json) AND (OLD.information_confirmed_at <=> NEW.information_confirmed_at) AND (OLD.correction_request_id <=> NEW.correction_request_id) AND (OLD.correction_scope_json <=> NEW.correction_scope_json) AND (OLD.submitted_at <=> NEW.submitted_at) AND NEW.submitted_details_json=NEW.extraction_summary_json AND NEW.submitted_details_json=NEW.corrections_json AND JSON_UNQUOTE(JSON_EXTRACT(NEW.submitted_details_json,'$.retained'))='false' AND EXISTS(SELECT 1 FROM registration_intake_operations permission_row WHERE permission_row.intake_id=OLD.intake_id AND permission_row.revision=OLD.revision AND permission_row.action='retention_reserved' AND permission_row.status='succeeded' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.category'))='intake_metadata' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.revision_id'))=CAST(OLD.id AS CHAR) AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.privacy_nonce'))=JSON_UNQUOTE(JSON_EXTRACT(NEW.submitted_details_json,'$.privacy_nonce'))) THEN
  LEAVE metadata_guard;
 END IF;

 IF NOT (OLD.id <=> NEW.id) OR OLD.sealed_at IS NOT NULL OR NOT (OLD.intake_id <=> NEW.intake_id) OR NOT (OLD.revision <=> NEW.revision) OR NOT (OLD.parent_revision <=> NEW.parent_revision) OR NOT (OLD.profile_id <=> NEW.profile_id) OR NOT (OLD.id_type <=> NEW.id_type) OR NOT (OLD.created_at <=> NEW.created_at) OR NOT (OLD.draft_expires_at <=> NEW.draft_expires_at) OR NOT (OLD.upload_consent_json <=> NEW.upload_consent_json) OR NOT (OLD.correction_request_id <=> NEW.correction_request_id) OR NOT (OLD.correction_scope_json <=> NEW.correction_scope_json) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_REVISION_IMMUTABLE';
 END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS ri_revision_preserve BEFORE DELETE ON registration_intake_revisions FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_HISTORY_PRESERVED'
$$

CREATE TRIGGER IF NOT EXISTS ri_evidence_immutable BEFORE UPDATE ON registration_intake_evidence FOR EACH ROW
retention_guard: BEGIN
 DECLARE sealed DATETIME(6);
 IF (OLD.id <=> NEW.id) AND (OLD.public_id <=> NEW.public_id) AND (OLD.revision_id <=> NEW.revision_id) AND (OLD.side <=> NEW.side) AND (OLD.storage_reference <=> NEW.storage_reference) AND (OLD.mime <=> NEW.mime) AND (OLD.byte_count <=> NEW.byte_count) AND (OLD.content_sha256 <=> NEW.content_sha256) AND (OLD.declared_capture_source <=> NEW.declared_capture_source) AND (OLD.created_at <=> NEW.created_at) AND (OLD.extraction_id <=> NEW.extraction_id) AND (OLD.extraction_outcome <=> NEW.extraction_outcome) AND (OLD.recognized_type <=> NEW.recognized_type) AND (OLD.parser_version <=> NEW.parser_version) AND (OLD.completeness_label <=> NEW.completeness_label) AND (OLD.processing_ms <=> NEW.processing_ms) AND (OLD.processed_at <=> NEW.processed_at) AND (OLD.retention_state <=> NEW.retention_state) AND (OLD.purge_after <=> NEW.purge_after) AND (OLD.purged_at <=> NEW.purged_at) AND OLD.processed_at IS NOT NULL AND NEW.issues_json='[]' AND JSON_UNQUOTE(JSON_EXTRACT(NEW.observed_fields_json,'$.retained'))='false' AND EXISTS(SELECT 1 FROM registration_intake_operations permission_row WHERE permission_row.intake_id=(SELECT intake_id FROM registration_intake_revisions WHERE id=OLD.revision_id) AND permission_row.revision=(SELECT revision FROM registration_intake_revisions WHERE id=OLD.revision_id) AND permission_row.action='retention_reserved' AND permission_row.status='succeeded' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.category'))='intake_metadata' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.revision_id'))=CAST(OLD.revision_id AS CHAR) AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.privacy_nonce'))=JSON_UNQUOTE(JSON_EXTRACT(NEW.observed_fields_json,'$.privacy_nonce'))) THEN
  LEAVE retention_guard;
 END IF;

 IF NOT (OLD.retention_state <=> NEW.retention_state) OR NOT (OLD.purged_at <=> NEW.purged_at) THEN
  IF OLD.retention_state='retained' AND NEW.retention_state='purged' AND OLD.purged_at IS NULL AND NEW.purged_at IS NOT NULL
   AND (OLD.id <=> NEW.id) AND (OLD.public_id <=> NEW.public_id) AND (OLD.revision_id <=> NEW.revision_id) AND (OLD.side <=> NEW.side) AND (OLD.storage_reference <=> NEW.storage_reference) AND (OLD.mime <=> NEW.mime) AND (OLD.byte_count <=> NEW.byte_count) AND (OLD.content_sha256 <=> NEW.content_sha256) AND (OLD.declared_capture_source <=> NEW.declared_capture_source) AND (OLD.created_at <=> NEW.created_at) AND (OLD.extraction_id <=> NEW.extraction_id) AND (OLD.extraction_outcome <=> NEW.extraction_outcome) AND (OLD.observed_fields_json <=> NEW.observed_fields_json) AND (OLD.recognized_type <=> NEW.recognized_type) AND (OLD.issues_json <=> NEW.issues_json) AND (OLD.parser_version <=> NEW.parser_version) AND (OLD.completeness_label <=> NEW.completeness_label) AND (OLD.processing_ms <=> NEW.processing_ms) AND (OLD.processed_at <=> NEW.processed_at) AND (OLD.purge_after <=> NEW.purge_after)
   AND EXISTS(SELECT 1 FROM registration_intake_operations o WHERE o.revision=(SELECT r.revision FROM registration_intake_revisions r WHERE r.id=OLD.revision_id)
    AND o.intake_id=(SELECT r.intake_id FROM registration_intake_revisions r WHERE r.id=OLD.revision_id) AND o.action='retention_deleted' AND o.status='succeeded' AND JSON_UNQUOTE(JSON_EXTRACT(o.response_schema_json,'$.category'))='source_images'
    AND JSON_UNQUOTE(JSON_EXTRACT(o.response_schema_json,'$.evidence_id'))=OLD.public_id) THEN
   LEAVE retention_guard;
  END IF;
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_RETENTION_AUTHORIZATION_REQUIRED';
 END IF;
 SELECT sealed_at INTO sealed FROM registration_intake_revisions WHERE id=OLD.revision_id;
IF NOT (OLD.id <=> NEW.id) OR sealed IS NOT NULL OR OLD.processed_at IS NOT NULL OR NOT (OLD.public_id <=> NEW.public_id) OR NOT (OLD.revision_id <=> NEW.revision_id) OR NOT (OLD.side <=> NEW.side) OR NOT (OLD.storage_reference <=> NEW.storage_reference) OR NOT (OLD.mime <=> NEW.mime) OR NOT (OLD.byte_count <=> NEW.byte_count) OR NOT (OLD.content_sha256 <=> NEW.content_sha256) OR NOT (OLD.declared_capture_source <=> NEW.declared_capture_source) OR NOT (OLD.created_at <=> NEW.created_at) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_EVIDENCE_IMMUTABLE';
 END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS ri_evidence_insert BEFORE INSERT ON registration_intake_evidence FOR EACH ROW
BEGIN
 DECLARE sealed DATETIME(6);
 SELECT sealed_at INTO sealed FROM registration_intake_revisions WHERE id=NEW.revision_id;
 IF sealed IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_REVISION_IMMUTABLE'; END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS ri_evidence_preserve BEFORE DELETE ON registration_intake_evidence FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_HISTORY_PRESERVED'
$$

CREATE TRIGGER IF NOT EXISTS ri_operation_immutable BEFORE UPDATE ON registration_intake_operations FOR EACH ROW
metadata_guard: BEGIN
 IF (OLD.id <=> NEW.id) AND (OLD.intake_id <=> NEW.intake_id) AND (OLD.revision <=> NEW.revision) AND (OLD.action <=> NEW.action) AND (OLD.request_key_hash <=> NEW.request_key_hash) AND (OLD.payload_hash <=> NEW.payload_hash) AND (OLD.status <=> NEW.status) AND (OLD.started_at <=> NEW.started_at) AND (OLD.completed_at <=> NEW.completed_at) AND (OLD.reservation_token_hash <=> NEW.reservation_token_hash) AND (OLD.lease_expires_at <=> NEW.lease_expires_at) AND (OLD.result_code <=> NEW.result_code) AND OLD.action='review' AND JSON_UNQUOTE(JSON_EXTRACT(NEW.response_schema_json,'$.retained'))='false' AND EXISTS(SELECT 1 FROM registration_intake_operations permission_row WHERE permission_row.intake_id=OLD.intake_id AND permission_row.revision=OLD.revision AND permission_row.action='retention_reserved' AND permission_row.status='succeeded' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.category'))='intake_metadata' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.revision_id'))=CAST((SELECT id FROM registration_intake_revisions WHERE intake_id=OLD.intake_id AND revision=OLD.revision) AS CHAR) AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.privacy_nonce'))=JSON_UNQUOTE(JSON_EXTRACT(NEW.response_schema_json,'$.privacy_nonce'))) THEN
  LEAVE metadata_guard;
 END IF;

 IF NOT (OLD.id <=> NEW.id) OR OLD.status IN ('succeeded','failed','uncertain') OR NOT (OLD.intake_id <=> NEW.intake_id) OR NOT (OLD.action <=> NEW.action) OR NOT (OLD.revision <=> NEW.revision) OR NOT (OLD.request_key_hash <=> NEW.request_key_hash) OR NOT (OLD.payload_hash <=> NEW.payload_hash) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_OPERATION_IMMUTABLE';
 END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS ri_operation_preserve BEFORE DELETE ON registration_intake_operations FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_HISTORY_PRESERVED'
$$

CREATE TRIGGER IF NOT EXISTS ri_case_association BEFORE UPDATE ON registration_intakes FOR EACH ROW
BEGIN
 DECLARE matched INT;
 IF NOT (OLD.id <=> NEW.id) OR NOT (OLD.public_id <=> NEW.public_id) OR (OLD.user_id IS NOT NULL AND (NOT (OLD.user_id <=> NEW.user_id) OR NOT (OLD.verification_log_id <=> NEW.verification_log_id) OR NEW.owner_session_hash IS NOT NULL)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_ACCOUNT_ASSOCIATION_IMMUTABLE';
 END IF;
 IF OLD.user_id IS NULL AND NEW.user_id IS NOT NULL THEN
  SELECT COUNT(*) INTO matched FROM users u JOIN face_verification_logs l ON l.user_id=u.id WHERE u.id=NEW.user_id AND l.id=NEW.verification_log_id AND u.role='resident' AND u.verification_status='pending' AND l.verification_status IN ('pending','under_review');
  IF matched<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_PENDING_ASSOCIATION_REQUIRED'; END IF;
 END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS ri_case_insert BEFORE INSERT ON registration_intakes FOR EACH ROW
BEGIN
 DECLARE matched INT;
 IF NEW.user_id IS NOT NULL THEN
  SELECT COUNT(*) INTO matched FROM users u JOIN face_verification_logs l ON l.user_id=u.id WHERE u.id=NEW.user_id AND l.id=NEW.verification_log_id AND u.role='resident' AND u.verification_status='pending' AND l.verification_status IN ('pending','under_review');
  IF matched<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_PENDING_ASSOCIATION_REQUIRED'; END IF;
 END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS manual_photo_no_delete BEFORE DELETE ON registration_intake_manual_photos
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='MANUAL_PHOTO_IMMUTABLE'
$$

CREATE TRIGGER IF NOT EXISTS manual_photo_no_update BEFORE UPDATE ON registration_intake_manual_photos
FOR EACH ROW
BEGIN
  IF NOT (NEW.id <=> OLD.id) OR NOT (NEW.public_id <=> OLD.public_id)
    OR NOT (NEW.revision_id <=> OLD.revision_id) OR NOT (NEW.storage_reference <=> OLD.storage_reference)
    OR NOT (NEW.mime <=> OLD.mime) OR NOT (NEW.byte_count <=> OLD.byte_count)
    OR NOT (NEW.content_sha256 <=> OLD.content_sha256) OR NOT (NEW.notice_version <=> OLD.notice_version)
    OR NOT (NEW.notice_sha256 <=> OLD.notice_sha256) OR NOT (NEW.capture_source <=> OLD.capture_source)
    OR NOT (NEW.created_at <=> OLD.created_at) OR OLD.retention_state <> 'retained' OR NEW.retention_state <> 'purged'
    OR NOT EXISTS (
      SELECT 1 FROM registration_intake_operations o JOIN registration_intake_revisions r ON r.intake_id=o.intake_id AND r.revision=o.revision
      WHERE r.id=OLD.revision_id AND o.action='retention_deleted' AND o.status='succeeded'
        AND JSON_UNQUOTE(JSON_EXTRACT(o.response_schema_json,'$.evidence_id'))=OLD.public_id
        AND JSON_UNQUOTE(JSON_EXTRACT(o.response_schema_json,'$.category'))='manual_face_photos'
        AND JSON_EXTRACT(o.response_schema_json,'$.asset_absence_verified')=true
        AND JSON_EXTRACT(o.response_schema_json,'$.source_file_absent')=true
    ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='MANUAL_PHOTO_IMMUTABLE'; END IF;
END
$$

CREATE TRIGGER IF NOT EXISTS rkyc_audit_no_update BEFORE UPDATE ON registration_kyc_audit FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='KYC_AUDIT_IMMUTABLE'
$$

CREATE TRIGGER IF NOT EXISTS rkyc_audit_no_delete BEFORE DELETE ON registration_kyc_audit FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='KYC_AUDIT_PRESERVED'
$$

CREATE TRIGGER IF NOT EXISTS rkyc_attempt_no_delete BEFORE DELETE ON registration_kyc_attempts FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='KYC_ATTEMPT_PRESERVED'
$$

DELIMITER ;


-- =============================================================================
-- PART 5. Synthetic and demo records (development only; never linked to real residents)
-- =============================================================================

CREATE TABLE IF NOT EXISTS synthetic_demo_batches (
  batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  status ENUM('complete','rolled_back') NOT NULL,
  actor_user_id INT UNSIGNED NOT NULL,
  masterlist_count INT UNSIGNED NOT NULL,
  selection_sha256 CHAR(64) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  rolled_back_at TIMESTAMP NULL,
  FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS synthetic_demo_accounts (
  batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  resident_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  id_type ENUM('national_id','drivers_license','postal_id') NOT NULL,
  resident_sha256 CHAR(64) NOT NULL,
  user_sha256 CHAR(64) NOT NULL,
  activity_sha256 CHAR(64) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (batch_id,resident_id),
  UNIQUE KEY uq_demo_resident (resident_id),
  UNIQUE KEY uq_demo_user (user_id),
  FOREIGN KEY (batch_id) REFERENCES synthetic_demo_batches(batch_id),
  FOREIGN KEY (resident_id) REFERENCES residents(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS synthetic_demo_operations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  resident_id INT UNSIGNED NOT NULL,
  kind ENUM('document','appointment') NOT NULL,
  details_json JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_demo_operation (batch_id,resident_id,kind),
  FOREIGN KEY (batch_id,resident_id) REFERENCES synthetic_demo_accounts(batch_id,resident_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS synthetic_demo_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  resident_id INT UNSIGNED NOT NULL,
  action ENUM('registration_simulated','masterlist_link_simulated','document_request_simulated','appointment_simulated') NOT NULL,
  operation_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_demo_event (batch_id,resident_id,action),
  FOREIGN KEY (batch_id,resident_id) REFERENCES synthetic_demo_accounts(batch_id,resident_id),
  FOREIGN KEY (operation_id) REFERENCES synthetic_demo_operations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE synthetic_demo_batches
  ADD COLUMN IF NOT EXISTS relationship_mode ENUM('legacy_owner_link','isolated_association') NOT NULL DEFAULT 'legacy_owner_link',
  ADD COLUMN IF NOT EXISTS provenance_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN IF NOT EXISTS provenance_target VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL;

CREATE TABLE IF NOT EXISTS demo_identity_batches (
 batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 status ENUM('complete','rolled_back') NOT NULL,
 actor_user_id INT UNSIGNED NOT NULL,
 anchor_date DATE NOT NULL,
 generator_version VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 fixture_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 target_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 rolled_back_at TIMESTAMP NULL,
 FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS demo_identity_residents (
 demo_resident_id CHAR(50) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 ordinal SMALLINT UNSIGNED NOT NULL,
 display_name VARCHAR(64) NOT NULL,
 UNIQUE KEY uq_demo_identity_ordinal(batch_id,ordinal),
 UNIQUE KEY uq_demo_identity_resident(batch_id,demo_resident_id),
 FOREIGN KEY(batch_id) REFERENCES demo_identity_batches(batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS demo_identity_accounts (
 demo_account_id CHAR(49) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 demo_resident_id CHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 account_label VARCHAR(64) NOT NULL,
 id_type ENUM('national_id','drivers_license','postal_id') NOT NULL,
 login_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
 CHECK(login_enabled=0),
 UNIQUE KEY uq_demo_identity_account(batch_id,demo_account_id),
 UNIQUE KEY uq_demo_identity_association(batch_id,demo_resident_id),
 FOREIGN KEY(batch_id,demo_resident_id) REFERENCES demo_identity_residents(batch_id,demo_resident_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS demo_identity_operations (
 operation_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 demo_account_id CHAR(49) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 kind ENUM('document','appointment') NOT NULL,
 details_json JSON NOT NULL,
 UNIQUE KEY uq_demo_identity_operation(batch_id,demo_account_id,kind),
 UNIQUE KEY uq_demo_identity_operation_ref(batch_id,operation_id),
 FOREIGN KEY(batch_id,demo_account_id) REFERENCES demo_identity_accounts(batch_id,demo_account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS demo_identity_events (
 event_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 batch_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 demo_account_id CHAR(49) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 action ENUM('registration_simulated','demo_association_simulated','document_request_simulated','appointment_simulated') NOT NULL,
 operation_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 UNIQUE KEY uq_demo_identity_event(batch_id,demo_account_id,action),
 FOREIGN KEY(batch_id,demo_account_id) REFERENCES demo_identity_accounts(batch_id,demo_account_id),
 FOREIGN KEY(batch_id,operation_id) REFERENCES demo_identity_operations(batch_id,operation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =============================================================================
-- PART 6. Reference data
-- =============================================================================

-- Document types the application currently offers (DocumentRequestCatalog).
INSERT INTO `document_types` (`name`, `description`, `is_active`)
VALUES
  ('Barangay Business Clearance', 'Business permit and compliance clearance.', 1),
  ('Barangay Certification', 'Barangay certification for an approved purpose.', 1),
  ('Certificate of Indigency', 'Certificate of indigency for an approved purpose.', 1)
ON DUPLICATE KEY UPDATE `is_active` = 1;

-- Appointment officials directory.
INSERT INTO `barangay_officials` (`full_name`,`position`,`is_active`,`appointment_eligible`)
SELECT seed.`full_name`,seed.`position`,1,1
FROM (
  SELECT 'Hon. Mariano Oriel A. Maddela' AS `full_name`, 'Punong Barangay' AS `position`
  UNION ALL SELECT 'Hon. Jose Howard S. Guan','SK Chairman'
  UNION ALL SELECT 'Hon. Josephine A. Bandola','Barangay Kagawad'
  UNION ALL SELECT 'Hon. Joanne Marie Lee-Buban','Barangay Kagawad'
  UNION ALL SELECT 'Hon. Eliza F. Cas','Barangay Kagawad'
  UNION ALL SELECT 'Hon. Jalaloden D. Cawasatig','Barangay Kagawad'
  UNION ALL SELECT 'Hon. Manuel L. Deladia','Barangay Kagawad'
  UNION ALL SELECT 'Hon. Jose L. Lumbes','Barangay Kagawad'
  UNION ALL SELECT 'Hon. Analiza B. Sultan','Barangay Kagawad'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `barangay_officials` existing WHERE existing.`full_name`=seed.`full_name`);

-- Initial administrator: deliberately NOT created here. The legacy seed in
-- backend/schema.sql inserts an account with a fixed, shared password hash.
-- Create your own administrator with a password you choose, for example:
--   php -r "echo password_hash('<your password>', PASSWORD_DEFAULT), PHP_EOL;"
-- then:
--   INSERT INTO `users` (`name`,`email`,`phone_number`,`password`,`role`,`verification_status`)
--   VALUES ('<name>','<email>','<phone>','<hash from above>','admin','verified');
-- Admin sign-in also needs working email for the login OTP.

-- Official fee schedule (owner-directed 2026-12-13). Idempotent; inserts only
-- when an administrator already exists (it is recorded as the actor).
INSERT INTO document_fee_versions
    (id, document_type, amount_centavos, currency, policy_ref, actor_id, operation_key, payload_sha256, created_at)
SELECT MD5(CONCAT('official-fee-schedule-2026:', s.document_type)),
       s.document_type,
       s.amount_centavos,
       'PHP',
       'OFFICIAL-SCHEDULE-2026',
       a.id,
       SHA2(CONCAT('official-fee-schedule-2026:operation:', s.document_type), 256),
       SHA2(CONCAT('official-fee-schedule-2026:', s.document_type, ':', s.amount_centavos), 256),
       UTC_TIMESTAMP()
FROM (
    SELECT 'Barangay Business Clearance' AS document_type, 15000 AS amount_centavos
    UNION ALL SELECT 'Barangay Certification', 7000
    UNION ALL SELECT 'Certificate of Indigency', 0
) s
JOIN (SELECT MIN(id) AS id FROM users WHERE role = 'admin') a ON a.id IS NOT NULL
WHERE NOT EXISTS (
    SELECT 1 FROM document_fee_versions f WHERE f.document_type = s.document_type
);
