-- ============================================================================
-- Somaliland National Examination Results Portal - database schema
-- Ministry of Education and Science, Republic of Somaliland
-- Engine: InnoDB, charset utf8mb4. Safe to import in phpMyAdmin or via install.php
-- NOTE: statements are separated by ";" at end of line (used by install.php).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------- geography
CREATE TABLE IF NOT EXISTS regions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(10)  NOT NULL,
  name        VARCHAR(100) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_regions_name (name),
  UNIQUE KEY uq_regions_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS districts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  region_id   INT UNSIGNED NOT NULL,
  name        VARCHAR(100) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_districts (region_id, name),
  CONSTRAINT fk_districts_region FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS schools (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  district_id INT UNSIGNED NOT NULL,
  code        VARCHAR(20)  NOT NULL,
  name        VARCHAR(200) NOT NULL,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_schools_code (code),
  KEY idx_schools_district (district_id),
  KEY idx_schools_name (name),
  CONSTRAINT fk_schools_district FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------------ students
CREATE TABLE IF NOT EXISTS students (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name     VARCHAR(200) NOT NULL,
  gender        ENUM('M','F') NOT NULL,
  date_of_birth DATE NULL,
  school_id     INT UNSIGNED NOT NULL,
  created_by    INT UNSIGNED NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_students_school (school_id),
  KEY idx_students_name (full_name),
  CONSTRAINT fk_students_school FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------- exam setup
CREATE TABLE IF NOT EXISTS exam_years (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  year       SMALLINT UNSIGNED NOT NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exam_years (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS exams (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_year_id    INT UNSIGNED NOT NULL,
  session_name    VARCHAR(80)  NOT NULL DEFAULT 'Main Session',
  exam_type       VARCHAR(120) NOT NULL DEFAULT 'National Secondary School Certificate Examination',
  pass_percentage DECIMAL(5,2) NOT NULL DEFAULT 50.00,
  is_published    TINYINT(1)   NOT NULL DEFAULT 0,
  published_at    DATETIME NULL,
  published_by    INT UNSIGNED NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exams (exam_year_id, session_name),
  KEY idx_exams_pub (is_published),
  CONSTRAINT fk_exams_year FOREIGN KEY (exam_year_id) REFERENCES exam_years(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subjects (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code      VARCHAR(20)  NOT NULL,
  name      VARCHAR(120) NOT NULL,
  is_active TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_subjects_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS exam_subjects (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_id    INT UNSIGNED NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  max_marks  DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exam_subjects (exam_id, subject_id),
  CONSTRAINT fk_es_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
  CONSTRAINT fk_es_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- exam_id NULL = default template copied into each new exam
CREATE TABLE IF NOT EXISTS grade_scales (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_id     INT UNSIGNED NULL,
  grade       VARCHAR(5)   NOT NULL,
  min_percent DECIMAL(5,2) NOT NULL,
  description VARCHAR(60)  NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY idx_grade_scales_exam (exam_id),
  CONSTRAINT fk_gs_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------- registrations and results
CREATE TABLE IF NOT EXISTS registrations (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_id     INT UNSIGNED NOT NULL,
  student_id  BIGINT UNSIGNED NOT NULL,
  roll_number VARCHAR(20) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reg_roll (exam_id, roll_number),
  UNIQUE KEY uq_reg_student (exam_id, student_id),
  KEY idx_reg_student (student_id),
  CONSTRAINT fk_reg_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
  CONSTRAINT fk_reg_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- entry_status: pending (not yet entered) | scored | absent | not_taken
CREATE TABLE IF NOT EXISTS marks (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  registration_id BIGINT UNSIGNED NOT NULL,
  exam_subject_id INT UNSIGNED NOT NULL,
  marks_obtained DECIMAL(6,2) NULL,
  entry_status   ENUM('pending','scored','absent','not_taken') NOT NULL DEFAULT 'pending',
  updated_by     INT UNSIGNED NULL,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_marks (registration_id, exam_subject_id),
  KEY idx_marks_es (exam_subject_id),
  CONSTRAINT fk_marks_reg FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE,
  CONSTRAINT fk_marks_es FOREIGN KEY (exam_subject_id) REFERENCES exam_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS result_summaries (
  registration_id BIGINT UNSIGNED NOT NULL,
  total_obtained  DECIMAL(8,2) NOT NULL DEFAULT 0,
  total_max       DECIMAL(8,2) NOT NULL DEFAULT 0,
  percentage      DECIMAL(5,2) NOT NULL DEFAULT 0,
  grade           VARCHAR(5) NOT NULL DEFAULT '-',
  status          ENUM('PASS','FAIL','INCOMPLETE') NOT NULL DEFAULT 'INCOMPLETE',
  subjects_count  SMALLINT NOT NULL DEFAULT 0,
  pending_count   SMALLINT NOT NULL DEFAULT 0,
  computed_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (registration_id),
  KEY idx_rs_status (status),
  KEY idx_rs_pct (percentage),
  CONSTRAINT fk_rs_reg FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------------------- users
CREATE TABLE IF NOT EXISTS users (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username        VARCHAR(50)  NOT NULL,
  full_name       VARCHAR(150) NOT NULL,
  email           VARCHAR(190) NULL,
  password_hash   VARCHAR(255) NOT NULL,
  role            ENUM('super_admin','ministry_admin','regional_officer','school_officer') NOT NULL,
  region_id       INT UNSIGNED NULL,
  school_id       INT UNSIGNED NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  must_change_pw  TINYINT(1) NOT NULL DEFAULT 0,
  failed_attempts SMALLINT NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,
  last_login_at   DATETIME NULL,
  last_login_ip   VARCHAR(45) NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  CONSTRAINT fk_users_region FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE SET NULL,
  CONSTRAINT fk_users_school FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------------- audit trail
CREATE TABLE IF NOT EXISTS audit_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  username   VARCHAR(50) NULL,
  action     VARCHAR(60) NOT NULL,
  entity     VARCHAR(60) NULL,
  entity_id  VARCHAR(40) NULL,
  details    TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_created (created_at),
  KEY idx_audit_action (action),
  KEY idx_audit_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- every change to a mark (insert, edit, status change) is recorded here
CREATE TABLE IF NOT EXISTS mark_audit (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  registration_id BIGINT UNSIGNED NOT NULL,
  exam_subject_id INT UNSIGNED NOT NULL,
  old_marks       DECIMAL(6,2) NULL,
  old_status      VARCHAR(12) NULL,
  new_marks       DECIMAL(6,2) NULL,
  new_status      VARCHAR(12) NOT NULL,
  source          VARCHAR(20) NOT NULL DEFAULT 'manual',
  reason          VARCHAR(255) NULL,
  user_id         INT UNSIGNED NULL,
  username        VARCHAR(50) NULL,
  ip_address      VARCHAR(45) NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ma_reg (registration_id),
  KEY idx_ma_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------ infrastructure
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       VARCHAR(40) NOT NULL,
  ident        VARCHAR(64) NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  window_start INT UNSIGNED NOT NULL,
  PRIMARY KEY (bucket, ident)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) NOT NULL,
  v TEXT NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- Reference data
-- ============================================================================
INSERT IGNORE INTO regions (id, code, name) VALUES
 (1,'MJ','Maroodi Jeex'),
 (2,'AW','Awdal'),
 (3,'SH','Sahil'),
 (4,'TG','Togdheer'),
 (5,'SN','Sanaag'),
 (6,'SL','Sool');

-- Starter list of districts. Verify against the official administrative list and
-- adjust under Administration > Geography.
INSERT IGNORE INTO districts (region_id, name) VALUES
 (1,'Hargeisa'),(1,'Gabiley'),(1,'Salahley'),(1,'Baligubadle'),
 (2,'Borama'),(2,'Zeila'),(2,'Baki'),(2,'Lughaya'),
 (3,'Berbera'),(3,'Sheikh'),
 (4,'Burao'),(4,'Oodweyne'),(4,'Buuhoodle'),
 (5,'Erigavo'),(5,'Badhan'),(5,'Dhahar'),(5,'Las Qoray'),
 (6,'Las Anod'),(6,'Aynabo'),(6,'Hudun'),(6,'Taleex');

INSERT IGNORE INTO subjects (code, name) VALUES
 ('SOM','Somali'),('ARB','Arabic'),('ENG','English'),('ISL','Islamic Studies'),
 ('MAT','Mathematics'),('PHY','Physics'),('CHE','Chemistry'),('BIO','Biology'),
 ('GEO','Geography'),('HIS','History'),('BUS','Business Studies'),('CMP','Computer Studies');

-- Default grading template. REPLACE with the Ministry's approved grading scheme
-- (Administration > Examinations > Grading) before publishing real results.
-- Inserted only if no default template exists yet (safe to re-import).
INSERT INTO grade_scales (exam_id, grade, min_percent, description)
SELECT t.exam_id, t.grade, t.min_percent, t.description FROM (
  SELECT NULL AS exam_id, 'A' AS grade, 80 AS min_percent, 'Excellent' AS description
  UNION ALL SELECT NULL, 'B', 70, 'Very Good'
  UNION ALL SELECT NULL, 'C', 60, 'Good'
  UNION ALL SELECT NULL, 'D', 50, 'Satisfactory'
  UNION ALL SELECT NULL, 'E', 40, 'Weak'
  UNION ALL SELECT NULL, 'F', 0,  'Fail'
) AS t
WHERE NOT EXISTS (SELECT 1 FROM grade_scales g WHERE g.exam_id IS NULL);

-- ============================================================================
-- Super Administrator account
--   Username: superadmin
--   Password: Admina3d73e5c2026   (bcrypt hash below; must be changed at first sign-in)
-- Re-importing resets this account's password and unlocks it.
-- ============================================================================
INSERT INTO users (username, full_name, password_hash, role, is_active, must_change_pw)
VALUES ('superadmin', 'Super Administrator',
        '$2y$10$PrBVo28tQpwCtA0ZBeolSuohrcw7vldb4yosQRaFo/4/pZNqfT8fW',
        'super_admin', 1, 1)
ON DUPLICATE KEY UPDATE
  password_hash   = VALUES(password_hash),
  role            = 'super_admin',
  is_active       = 1,
  must_change_pw  = 1,
  failed_attempts = 0,
  locked_until    = NULL;
