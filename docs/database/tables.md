# Daftar tabel

Berkas ini dihasilkan oleh `docs/database/build.php` dari hasil migrasi. Penjelasan rancangannya ada di [README](README.md).

## ai_model_settings

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `task` | varchar(30) | tidak |
| `name` | varchar(80) | tidak |
| `label` | varchar(150) | tidak |
| `license` | varchar(80) | ya |
| `source` | varchar(255) | ya |
| `size_mb` | int(10) unsigned | ya |
| `is_enabled` | tinyint(1) | tidak |
| `is_default` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## analysis_jobs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `type` | varchar(30) | tidak |
| `status` | varchar(20) | tidak |
| `current_stage` | varchar(40) | ya |
| `progress` | decimal(5,4) | ya |
| `stages` | longtext | tidak |
| `options` | longtext | tidak |
| `remote_job_id` | char(36) | ya |
| `attempts` | smallint(5) unsigned | tidak |
| `error_code` | varchar(50) | ya |
| `error_message` | varchar(500) | ya |
| `requested_by` | bigint(20) unsigned | ya |
| `started_at` | timestamp | ya |
| `finished_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `evidence_id` ke `evidences` (saat dihapus: restrict); `requested_by` ke `users` (saat dihapus: restrict).

## analysis_parameters

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `analysis_job_id` | bigint(20) unsigned | tidak |
| `module` | varchar(40) | tidak |
| `parameters` | longtext | tidak |
| `versions` | longtext | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `analysis_job_id` ke `analysis_jobs` (saat dihapus: restrict).

## analysis_results

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `analysis_job_id` | bigint(20) unsigned | tidak |
| `module` | varchar(40) | tidak |
| `method` | text | ya |
| `limitations` | text | ya |
| `data` | longtext | tidak |
| `is_current` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `analysis_job_id` ke `analysis_jobs` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict).

## applicants

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `user_id` | bigint(20) unsigned | ya |
| `institution_id` | bigint(20) unsigned | ya |
| `full_name` | varchar(150) | tidak |
| `institution_name` | varchar(200) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `institution_id` ke `institutions` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## audio_annotations

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | tidak |
| `type` | varchar(40) | tidak |
| `start_time` | decimal(12,3) | tidak |
| `end_time` | decimal(12,3) | tidak |
| `description` | text | tidak |
| `attachment_path` | varchar(255) | ya |
| `attachment_name` | varchar(255) | ya |
| `status` | varchar(20) | tidak |
| `validated_by` | bigint(20) unsigned | ya |
| `validated_at` | timestamp | ya |
| `withdrawn_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `evidence_id` ke `evidences` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict); `validated_by` ke `users` (saat dihapus: restrict).

## audio_bookmarks

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | tidak |
| `time` | decimal(12,3) | tidak |
| `label` | varchar(150) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `evidence_id` ke `evidences` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## audio_metadata

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `container` | varchar(80) | ya |
| `codec` | varchar(40) | ya |
| `sample_rate` | int(10) unsigned | ya |
| `channels` | smallint(5) unsigned | ya |
| `bit_rate` | int(10) unsigned | ya |
| `bit_depth` | smallint(5) unsigned | ya |
| `duration` | decimal(12,3) | ya |
| `encoder` | varchar(255) | ya |
| `creation_time` | varchar(100) | ya |
| `modification_time` | varchar(100) | ya |
| `device` | longtext | ya |
| `application` | longtext | ya |
| `tags` | longtext | ya |
| `raw` | longtext | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `evidence_id` ke `evidences` (saat dihapus: restrict).

## audio_processing_logs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `analysis_job_id` | bigint(20) unsigned | tidak |
| `stage` | varchar(40) | tidak |
| `status` | varchar(20) | tidak |
| `message` | varchar(500) | ya |
| `elapsed_seconds` | decimal(12,3) | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `analysis_job_id` ke `analysis_jobs` (saat dihapus: restrict).

## audit_logs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | ya |
| `actor` | varchar(150) | tidak |
| `action` | varchar(60) | tidak |
| `subject_type` | varchar(60) | ya |
| `subject_id` | varchar(60) | ya |
| `before` | longtext | ya |
| `after` | longtext | ya |
| `ip_address` | varchar(45) | ya |
| `status` | varchar(20) | tidak |
| `previous_hash` | varchar(64) | ya |
| `row_hash` | varchar(64) | tidak |
| `created_at` | datetime | tidak |

Relasi: `user_id` ke `users` (saat dihapus: restrict).

## backup_logs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `operation` | varchar(20) | tidak |
| `status` | varchar(20) | tidak |
| `file_name` | varchar(255) | ya |
| `size` | bigint(20) unsigned | ya |
| `sha256` | varchar(64) | ya |
| `includes_evidence` | tinyint(1) | tidak |
| `details` | longtext | ya |
| `user_id` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `user_id` ke `users` (saat dihapus: restrict).

## case_assignments

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `case_id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | tidak |
| `role` | varchar(20) | tidak |
| `assigned_by` | bigint(20) unsigned | ya |
| `ended_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `assigned_by` ke `users` (saat dihapus: restrict); `case_id` ke `cases` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## case_status_histories

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `case_id` | bigint(20) unsigned | tidak |
| `from_status` | varchar(30) | ya |
| `to_status` | varchar(30) | tidak |
| `note` | varchar(500) | ya |
| `user_id` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `case_id` ke `cases` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## cases

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `case_number` | varchar(30) | tidak |
| `registration_id` | bigint(20) unsigned | tidak |
| `applicant_id` | bigint(20) unsigned | tidak |
| `title` | varchar(200) | tidak |
| `description` | text | ya |
| `purpose` | text | ya |
| `confidentiality` | varchar(20) | tidak |
| `priority` | varchar(20) | tidak |
| `status` | varchar(30) | tidak |
| `notes` | text | ya |
| `received_at` | timestamp | ya |
| `examined_at` | timestamp | ya |
| `results_released_at` | timestamp | ya |
| `completed_at` | timestamp | ya |
| `archived_at` | timestamp | ya |
| `created_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `applicant_id` ke `applicants` (saat dihapus: restrict); `created_by` ke `users` (saat dihapus: restrict); `registration_id` ke `user_registrations` (saat dihapus: restrict).

## evidence_custody_logs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `case_id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | ya |
| `user_id` | bigint(20) unsigned | ya |
| `actor_name` | varchar(150) | tidak |
| `actor_institution` | varchar(200) | ya |
| `activity` | varchar(40) | tidak |
| `purpose` | varchar(300) | ya |
| `handed_by` | varchar(150) | ya |
| `received_by` | varchar(150) | ya |
| `hash_before` | varchar(64) | ya |
| `hash_after` | varchar(64) | ya |
| `notes` | text | ya |
| `corrects_id` | bigint(20) unsigned | ya |
| `occurred_at` | datetime | tidak |
| `previous_hash` | varchar(64) | ya |
| `row_hash` | varchar(64) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `case_id` ke `cases` (saat dihapus: restrict); `corrects_id` ke `evidence_custody_logs` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## evidence_derivatives

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `type` | varchar(30) | tidak |
| `label` | varchar(200) | tidak |
| `stored_path` | varchar(255) | tidak |
| `mime_type` | varchar(100) | tidak |
| `size` | bigint(20) unsigned | tidak |
| `duration` | decimal(12,3) | ya |
| `sha256` | varchar(64) | tidak |
| `source_sha256` | varchar(64) | tidak |
| `method` | varchar(200) | ya |
| `parameters` | longtext | ya |
| `versions` | longtext | ya |
| `created_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `created_by` ke `users` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict).

## evidence_files

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `original_name` | varchar(255) | tidak |
| `stored_path` | varchar(255) | tidak |
| `extension` | varchar(10) | tidak |
| `mime_type` | varchar(100) | tidak |
| `size` | bigint(20) unsigned | tidak |
| `duration` | decimal(12,3) | tidak |
| `sample_rate` | int(10) unsigned | ya |
| `bit_depth` | smallint(5) unsigned | ya |
| `channels` | smallint(5) unsigned | ya |
| `codec` | varchar(40) | ya |
| `container` | varchar(80) | ya |
| `bitrate` | int(10) unsigned | ya |
| `sha256` | varchar(64) | tidak |
| `sha512` | varchar(128) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `evidence_id` ke `evidences` (saat dihapus: restrict).

## evidence_hashes

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `context` | varchar(30) | tidak |
| `sha256` | varchar(64) | ya |
| `sha512` | varchar(128) | ya |
| `matched` | tinyint(1) | tidak |
| `computed_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `computed_by` ke `users` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict).

## evidences

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `evidence_number` | varchar(30) | tidak |
| `case_id` | bigint(20) unsigned | tidak |
| `uploaded_by` | bigint(20) unsigned | ya |
| `uploader_name` | varchar(150) | tidak |
| `uploader_institution` | varchar(200) | tidak |
| `source` | varchar(300) | ya |
| `description` | text | ya |
| `condition` | varchar(300) | ya |
| `integrity_status` | varchar(20) | tidak |
| `last_verified_at` | timestamp | ya |
| `legal_hold` | tinyint(1) | tidak |
| `legal_hold_reason` | varchar(300) | ya |
| `retention_until` | date | ya |
| `purged_at` | timestamp | ya |
| `purged_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `case_id` ke `cases` (saat dihapus: restrict); `purged_by` ke `users` (saat dihapus: restrict); `uploaded_by` ke `users` (saat dihapus: restrict).

## failed_jobs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | varchar(255) | tidak |
| `connection` | text | tidak |
| `queue` | text | tidak |
| `payload` | longtext | tidak |
| `exception` | longtext | tidak |
| `failed_at` | timestamp | tidak |

## institution_settings

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `name` | varchar(200) | tidak |
| `address` | varchar(500) | ya |
| `email` | varchar(150) | ya |
| `phone` | varchar(50) | ya |
| `website` | varchar(150) | ya |
| `issue_place` | varchar(100) | ya |
| `leader_name` | varchar(150) | ya |
| `leader_position` | varchar(150) | ya |
| `logo_path` | varchar(255) | ya |
| `favicon_path` | varchar(255) | ya |
| `stamp_path` | varchar(255) | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## institutions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `name` | varchar(200) | tidak |
| `type` | varchar(40) | tidak |
| `address` | varchar(500) | ya |
| `is_active` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## jobs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `queue` | varchar(255) | tidak |
| `payload` | longtext | tidak |
| `attempts` | tinyint(3) unsigned | tidak |
| `reserved_at` | int(10) unsigned | ya |
| `available_at` | int(10) unsigned | tidak |
| `created_at` | int(10) unsigned | tidak |

## manipulation_findings

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `analysis_result_id` | bigint(20) unsigned | tidak |
| `type` | varchar(40) | tidak |
| `label` | varchar(150) | tidak |
| `start_time` | decimal(12,3) | ya |
| `end_time` | decimal(12,3) | ya |
| `category` | varchar(20) | tidak |
| `method` | text | tidak |
| `parameters` | longtext | ya |
| `evidence` | longtext | ya |
| `limitations` | text | tidak |
| `examiner_note` | text | ya |
| `examiner_category` | varchar(20) | ya |
| `reviewed_by` | bigint(20) unsigned | ya |
| `reviewed_at` | timestamp | ya |
| `is_current` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `analysis_result_id` ke `analysis_results` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict); `reviewed_by` ke `users` (saat dihapus: restrict).

## migrations

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | int(10) unsigned | tidak |
| `migration` | varchar(255) | tidak |
| `batch` | int(11) | tidak |

## model_evaluations

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `task` | varchar(30) | tidak |
| `evidence_id` | bigint(20) unsigned | ya |
| `model` | varchar(100) | tidak |
| `model_version` | varchar(100) | ya |
| `dataset` | varchar(150) | tidak |
| `dataset_version` | varchar(50) | tidak |
| `parameters` | longtext | ya |
| `metrics` | longtext | tidak |
| `created_by` | bigint(20) unsigned | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `created_by` ke `users` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict).

## notifications

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | char(36) | tidak |
| `type` | varchar(255) | tidak |
| `notifiable_type` | varchar(255) | tidak |
| `notifiable_id` | bigint(20) unsigned | tidak |
| `data` | text | tidak |
| `read_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## number_sequences

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `prefix` | varchar(10) | tidak |
| `year` | smallint(5) unsigned | tidak |
| `last_value` | int(10) unsigned | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## password_reset_tokens

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `email` | varchar(255) | tidak |
| `token` | varchar(255) | tidak |
| `created_at` | timestamp | ya |

## permissions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `name` | varchar(60) | tidak |
| `label` | varchar(120) | tidak |
| `group` | varchar(60) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## personal_access_tokens

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `tokenable_type` | varchar(255) | tidak |
| `tokenable_id` | bigint(20) unsigned | tidak |
| `name` | text | tidak |
| `token` | varchar(64) | tidak |
| `abilities` | text | ya |
| `last_used_at` | timestamp | ya |
| `expires_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## privacy_requests

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `registration_id` | bigint(20) unsigned | tidak |
| `type` | varchar(30) | tidak |
| `message` | text | tidak |
| `status` | varchar(20) | tidak |
| `response` | text | ya |
| `handled_by` | bigint(20) unsigned | ya |
| `handled_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `handled_by` ke `users` (saat dihapus: restrict); `registration_id` ke `user_registrations` (saat dihapus: restrict).

## registration_access_tokens

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `registration_id` | bigint(20) unsigned | tidak |
| `code_hash` | varchar(255) | tidak |
| `failed_attempts` | int(10) unsigned | tidak |
| `locked_until` | timestamp | ya |
| `last_used_at` | timestamp | ya |
| `revoked_at` | timestamp | ya |
| `issued_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `issued_by` ke `users` (saat dihapus: restrict); `registration_id` ke `user_registrations` (saat dihapus: restrict).

## registration_consents

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `registration_id` | bigint(20) unsigned | tidak |
| `type` | varchar(40) | tidak |
| `statement` | text | tidak |
| `policy_version` | varchar(20) | tidak |
| `ip_address` | varchar(45) | ya |
| `accepted_at` | datetime | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `registration_id` ke `user_registrations` (saat dihapus: restrict).

## report_approvals

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `report_id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | tidak |
| `version` | smallint(5) unsigned | tidak |
| `stage` | varchar(20) | tidak |
| `decision` | varchar(20) | tidak |
| `note` | text | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `report_id` ke `reports` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## report_signatures

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `report_id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | ya |
| `version` | smallint(5) unsigned | tidak |
| `role` | varchar(20) | tidak |
| `name` | varchar(150) | tidak |
| `position` | varchar(150) | ya |
| `method` | varchar(20) | tidak |
| `image_path` | varchar(255) | ya |
| `signed_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `report_id` ke `reports` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## report_templates

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `name` | varchar(150) | tidak |
| `content` | longtext | tidak |
| `is_default` | tinyint(1) | tidak |
| `created_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `created_by` ke `users` (saat dihapus: restrict).

## report_verifications

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `report_id` | bigint(20) unsigned | tidak |
| `report_version_id` | bigint(20) unsigned | ya |
| `status` | varchar(20) | tidak |
| `check_count` | int(10) unsigned | tidak |
| `last_checked_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `report_id` ke `reports` (saat dihapus: restrict); `report_version_id` ke `report_versions` (saat dihapus: restrict).

## report_versions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `report_id` | bigint(20) unsigned | tidak |
| `version` | smallint(5) unsigned | tidak |
| `stored_path` | varchar(255) | tidak |
| `sha256` | varchar(64) | tidak |
| `size` | bigint(20) unsigned | tidak |
| `content` | longtext | tidak |
| `created_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `created_by` ke `users` (saat dihapus: restrict); `report_id` ke `reports` (saat dihapus: restrict).

## reports

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `report_number` | varchar(30) | tidak |
| `case_id` | bigint(20) unsigned | tidak |
| `template_id` | bigint(20) unsigned | ya |
| `status` | varchar(20) | tidak |
| `version` | smallint(5) unsigned | tidak |
| `content` | longtext | tidak |
| `conclusion_confirmed_at` | timestamp | ya |
| `conclusion_confirmed_by` | bigint(20) unsigned | ya |
| `issue_place` | varchar(100) | ya |
| `issue_date` | date | ya |
| `signature_method` | varchar(20) | tidak |
| `created_by` | bigint(20) unsigned | tidak |
| `submitted_at` | timestamp | ya |
| `published_at` | timestamp | ya |
| `revoked_at` | timestamp | ya |
| `revoke_reason` | varchar(500) | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `case_id` ke `cases` (saat dihapus: restrict); `conclusion_confirmed_by` ke `users` (saat dihapus: restrict); `created_by` ke `users` (saat dihapus: restrict); `template_id` ke `report_templates` (saat dihapus: restrict).

## review_notes

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `case_id` | bigint(20) unsigned | tidak |
| `report_id` | bigint(20) unsigned | ya |
| `user_id` | bigint(20) unsigned | tidak |
| `note` | text | tidak |
| `resolved_at` | timestamp | ya |
| `resolved_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `case_id` ke `cases` (saat dihapus: restrict); `report_id` ke `reports` (saat dihapus: restrict); `resolved_by` ke `users` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## role_permissions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `role_id` | bigint(20) unsigned | tidak |
| `permission_id` | bigint(20) unsigned | tidak |

Relasi: `permission_id` ke `permissions` (saat dihapus: restrict); `role_id` ke `roles` (saat dihapus: restrict).

## roles

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `name` | varchar(50) | tidak |
| `label` | varchar(100) | tidak |
| `description` | varchar(300) | ya |
| `is_system` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## service_health_logs

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `service` | varchar(30) | tidak |
| `status` | varchar(20) | tidak |
| `latency_ms` | int(10) unsigned | ya |
| `message` | varchar(300) | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## speaker_segments

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `speaker_id` | bigint(20) unsigned | tidak |
| `start_time` | decimal(12,3) | tidak |
| `end_time` | decimal(12,3) | tidak |
| `is_overlap` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `speaker_id` ke `speakers` (saat dihapus: restrict).

## speakers

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `analysis_job_id` | bigint(20) unsigned | ya |
| `number` | smallint(5) unsigned | tidak |
| `original_label` | varchar(50) | tidak |
| `label` | varchar(100) | tidak |
| `color` | varchar(9) | tidak |
| `identity_basis` | varchar(500) | ya |
| `validated_by` | bigint(20) unsigned | ya |
| `merged_into_id` | bigint(20) unsigned | ya |
| `is_current` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `analysis_job_id` ke `analysis_jobs` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict); `merged_into_id` ke `speakers` (saat dihapus: restrict); `validated_by` ke `users` (saat dihapus: restrict).

## system_settings

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `key` | varchar(80) | tidak |
| `value` | text | ya |
| `is_encrypted` | tinyint(1) | tidak |
| `updated_by` | bigint(20) unsigned | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `updated_by` ke `users` (saat dihapus: restrict).

## transcription_revisions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `segment_id` | bigint(20) unsigned | tidak |
| `user_id` | bigint(20) unsigned | tidak |
| `field` | varchar(30) | tidak |
| `old_value` | text | ya |
| `new_value` | text | ya |
| `reason` | varchar(300) | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `segment_id` ke `transcription_segments` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## transcription_segments

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `transcription_id` | bigint(20) unsigned | tidak |
| `speaker_id` | bigint(20) unsigned | ya |
| `start_time` | decimal(12,3) | tidak |
| `end_time` | decimal(12,3) | tidak |
| `kind` | varchar(20) | tidak |
| `text` | text | tidak |
| `raw_text` | text | ya |
| `avg_logprob` | decimal(8,4) | ya |
| `no_speech_prob` | decimal(6,4) | ya |
| `is_edited` | tinyint(1) | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `speaker_id` ke `speakers` (saat dihapus: restrict); `transcription_id` ke `transcriptions` (saat dihapus: restrict).

## transcription_words

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `segment_id` | bigint(20) unsigned | tidak |
| `start_time` | decimal(12,3) | tidak |
| `end_time` | decimal(12,3) | tidak |
| `word` | varchar(150) | tidak |
| `probability` | decimal(5,4) | ya |

Relasi: `segment_id` ke `transcription_segments` (saat dihapus: restrict).

## transcriptions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `evidence_id` | bigint(20) unsigned | tidak |
| `analysis_job_id` | bigint(20) unsigned | ya |
| `engine` | varchar(50) | tidak |
| `model` | varchar(50) | tidak |
| `device` | varchar(20) | ya |
| `language` | varchar(10) | ya |
| `language_probability` | decimal(5,4) | ya |
| `processing_seconds` | decimal(12,2) | ya |
| `real_time_factor` | decimal(10,4) | ya |
| `parameters` | longtext | ya |
| `raw_result` | longtext | tidak |
| `is_current` | tinyint(1) | tidak |
| `validated_by` | bigint(20) unsigned | ya |
| `validated_at` | timestamp | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `analysis_job_id` ke `analysis_jobs` (saat dihapus: restrict); `evidence_id` ke `evidences` (saat dihapus: restrict); `validated_by` ke `users` (saat dihapus: restrict).

## upload_sessions

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `owner_hash` | varchar(64) | tidak |
| `original_name` | varchar(255) | tidak |
| `size` | bigint(20) unsigned | tidak |
| `chunk_count` | int(10) unsigned | tidak |
| `received_chunks` | int(10) unsigned | tidak |
| `status` | varchar(20) | tidak |
| `error` | varchar(300) | ya |
| `probe` | longtext | ya |
| `expires_at` | datetime | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

## user_registrations

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `registration_number` | varchar(30) | tidak |
| `applicant_id` | bigint(20) unsigned | tidak |
| `examination_type` | varchar(40) | tidak |
| `is_demo` | tinyint(1) | tidak |
| `ip_address` | varchar(45) | ya |
| `submitted_at` | datetime | tidak |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `applicant_id` ke `applicants` (saat dihapus: restrict).

## user_roles

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `user_id` | bigint(20) unsigned | tidak |
| `role_id` | bigint(20) unsigned | tidak |

Relasi: `role_id` ke `roles` (saat dihapus: restrict); `user_id` ke `users` (saat dihapus: restrict).

## users

| Kolom | Tipe | Boleh kosong |
| --- | --- | --- |
| `id` | bigint(20) unsigned | tidak |
| `uuid` | char(36) | tidak |
| `name` | varchar(150) | tidak |
| `email` | varchar(150) | tidak |
| `password` | varchar(255) | tidak |
| `position` | varchar(150) | ya |
| `institution_id` | bigint(20) unsigned | ya |
| `is_active` | tinyint(1) | tidak |
| `is_demo` | tinyint(1) | tidak |
| `two_factor_secret` | text | ya |
| `two_factor_confirmed_at` | timestamp | ya |
| `signature_path` | varchar(255) | ya |
| `last_login_at` | timestamp | ya |
| `last_login_ip` | varchar(45) | ya |
| `remember_token` | varchar(100) | ya |
| `created_at` | timestamp | ya |
| `updated_at` | timestamp | ya |

Relasi: `institution_id` ke `institutions` (saat dihapus: restrict).
