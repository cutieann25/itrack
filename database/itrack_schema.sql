-- In InfinityFree phpMyAdmin, select if0_43487124_itrack_db before importing this file.

CREATE TABLE IF NOT EXISTS users (
  id INT NOT NULL AUTO_INCREMENT,
  username VARCHAR(80) NOT NULL,
  display_name VARCHAR(150) NOT NULL,
  role ENUM('coordinator', 'supervisor') NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  gender VARCHAR(20) DEFAULT NULL,
  phone VARCHAR(50) DEFAULT NULL,
  email VARCHAR(100) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  profile_image VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS agencies (
  agency_id INT NOT NULL AUTO_INCREMENT,
  agency_name VARCHAR(150) NOT NULL,
  address VARCHAR(255) DEFAULT NULL,
  contact_info VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (agency_id),
  UNIQUE KEY uq_agency_name (agency_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS offices (
  office_id INT NOT NULL AUTO_INCREMENT,
  agency_id INT NOT NULL,
  office_name VARCHAR(150) NOT NULL,
  latitude DOUBLE DEFAULT NULL,
  longitude DOUBLE DEFAULT NULL,
  radius_meters INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (office_id),
  UNIQUE KEY uq_office_per_agency (agency_id, office_name),
  CONSTRAINT fk_offices_agency
    FOREIGN KEY (agency_id) REFERENCES agencies(agency_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS students (
  id INT NOT NULL AUTO_INCREMENT,
  student_name VARCHAR(255) NOT NULL,
  strand VARCHAR(255) NOT NULL,
  dob DATE DEFAULT NULL,
  gender VARCHAR(20) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  phone VARCHAR(50) DEFAULT NULL,
  email VARCHAR(100) DEFAULT NULL,
  parents TEXT DEFAULT NULL,
  password_hash VARCHAR(255) DEFAULT NULL,
  activation_code_hash CHAR(64) DEFAULT NULL,
  activation_expires_at DATETIME DEFAULT NULL,
  device_id VARCHAR(100) NOT NULL,
  status ENUM('PENDING', 'APPROVED', 'REJECTED') DEFAULT 'PENDING',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY unique_student_device (student_name, device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS student_api_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_student_api_token_hash (token_hash),
  KEY idx_student_api_tokens_student (student_id),
  KEY idx_student_api_tokens_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS attendance_logs (
  id INT NOT NULL AUTO_INCREMENT,
  student_id VARCHAR(50) NOT NULL,
  latitude DOUBLE NOT NULL,
  longitude DOUBLE NOT NULL,
  status VARCHAR(20) DEFAULT NULL,
  log_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  device_id VARCHAR(100) DEFAULT NULL,
  strand VARCHAR(16) DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS performance_evaluations (
  id INT NOT NULL AUTO_INCREMENT,
  student_id VARCHAR(50) NOT NULL,
  evaluator_id INT NOT NULL,
  evaluation_date DATE NOT NULL,
  partner_institution VARCHAR(180) DEFAULT NULL,
  appraisal_address VARCHAR(255) DEFAULT NULL,
  contact_number VARCHAR(60) DEFAULT NULL,
  immersion_supervisor VARCHAR(150) DEFAULT NULL,
  supervisor_position VARCHAR(120) DEFAULT NULL,
  training_start_date DATE DEFAULT NULL,
  training_end_date DATE DEFAULT NULL,
  total_hours_rendered DECIMAL(7,2) DEFAULT NULL,
  strand VARCHAR(150) DEFAULT NULL,
  punctuality DECIMAL(2,1) NOT NULL,
  work_quality DECIMAL(2,1) NOT NULL,
  attitude DECIMAL(2,1) NOT NULL,
  teamwork DECIMAL(2,1) NOT NULL,
  rubric_scores JSON DEFAULT NULL,
  overall_performance_rating DECIMAL(2,1) NOT NULL,
  weighted_average DECIMAL(4,2) DEFAULT NULL,
  equivalent_grade DECIMAL(5,2) DEFAULT NULL,
  comments TEXT DEFAULT NULL,
  student_signature MEDIUMTEXT DEFAULT NULL,
  supervisor_signature MEDIUMTEXT DEFAULT NULL,
  status ENUM('draft', 'submitted') NOT NULL DEFAULT 'submitted',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_evaluations_student (student_id),
  KEY idx_evaluations_evaluator (evaluator_id),
  CONSTRAINT fk_evaluations_evaluator
    FOREIGN KEY (evaluator_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS student_supervisor_assignments (
  assignment_id INT NOT NULL AUTO_INCREMENT,
  student_id VARCHAR(50) NOT NULL,
  supervisor_id INT NOT NULL,
  agency_id INT DEFAULT NULL,
  office_id INT DEFAULT NULL,
  assigned_by INT NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (assignment_id),
  UNIQUE KEY uq_student_assignment (student_id),
  KEY idx_assignment_supervisor (supervisor_id),
  CONSTRAINT fk_assignment_supervisor
    FOREIGN KEY (supervisor_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_assignment_agency
    FOREIGN KEY (agency_id) REFERENCES agencies(agency_id) ON DELETE SET NULL,
  CONSTRAINT fk_assignment_office
    FOREIGN KEY (office_id) REFERENCES offices(office_id) ON DELETE SET NULL,
  CONSTRAINT fk_assignment_coordinator
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO users (username, display_name, role, password_hash) VALUES
  ('coordinator', 'Attendance Coordinator', 'coordinator', '$2y$10$oDW1gn8K4O7K3r1Pwg2EQ.0k8WFl1yqReo19StNV26sSBHe7vVEgq'),
  ('supervisor', 'Work Immersion Supervisor', 'supervisor', '$2y$10$fGtPGsReNniThsnoMRLyteZWbFk7XpnbrQ/DdAQgJ46dL7HFoRfWS');