-- InternFinder Phase 1 schema: accounts, companies, staff/mentors, postings,
-- applications, interviews, offers, internships, mentor allocation,
-- notifications, audit log, settings, files.
-- All DATETIME columns are UTC. DATE columns are local (Asia/Colombo) calendar dates.

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','company','mentor','student') NOT NULL,
  name VARCHAR(150) NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL,
  verify_token VARCHAR(64) NULL,
  verify_expires DATETIME NULL,
  reset_token VARCHAR(64) NULL,
  reset_expires DATETIME NULL,
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  password_changed_at DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE files (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_user_id INT NOT NULL,
  purpose VARCHAR(40) NOT NULL,
  original_name VARCHAR(200) NOT NULL,
  stored_name VARCHAR(200) NOT NULL,
  mime VARCHAR(120) NOT NULL,
  size INT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_files_owner (owner_user_id),
  CONSTRAINT fk_files_owner FOREIGN KEY (owner_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
  user_id INT PRIMARY KEY,
  first_name VARCHAR(80) NULL,
  last_name VARCHAR(80) NULL,
  phone VARCHAR(30) NULL,
  university VARCHAR(150) NULL,
  degree VARCHAR(150) NULL,
  year_of_study TINYINT NULL,
  gpa DECIMAL(3,2) NULL,
  skills TEXT NULL,
  bio TEXT NULL,
  projects TEXT NULL,
  github VARCHAR(255) NULL,
  linkedin VARCHAR(255) NULL,
  portfolio VARCHAR(255) NULL,
  cv_file_id INT NULL,
  photo_file_id INT NULL,
  no_show_count INT NOT NULL DEFAULT 0,
  updated_at DATETIME NULL,
  CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_sp_cv FOREIGN KEY (cv_file_id) REFERENCES files(id),
  CONSTRAINT fk_sp_photo FOREIGN KEY (photo_file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_user_id INT NOT NULL,
  name VARCHAR(190) NOT NULL,
  registration_no VARCHAR(80) NULL,
  industry VARCHAR(120) NULL,
  company_size VARCHAR(40) NULL,
  address VARCHAR(255) NULL,
  city VARCHAR(120) NULL,
  website VARCHAR(255) NULL,
  phone VARCHAR(30) NULL,
  about TEXT NULL,
  logo_file_id INT NULL,
  registration_doc_file_id INT NULL,
  status ENUM('pending','verified','rejected','suspended','deactivated') NOT NULL DEFAULT 'pending',
  status_reason TEXT NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_company_owner (owner_user_id),
  UNIQUE KEY uq_company_regno (registration_no),
  KEY idx_company_status (status),
  CONSTRAINT fk_company_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
  CONSTRAINT fk_company_logo FOREIGN KEY (logo_file_id) REFERENCES files(id),
  CONSTRAINT fk_company_doc FOREIGN KEY (registration_doc_file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_dept (company_id, name),
  CONSTRAINT fk_dept_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_id INT NULL,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  designation VARCHAR(120) NULL,
  department_id INT NULL,
  skills TEXT NULL,
  can_mentor TINYINT(1) NOT NULL DEFAULT 1,
  max_interns INT NOT NULL DEFAULT 3,
  availability ENUM('available','on_leave','unavailable') NOT NULL DEFAULT 'available',
  unavailable_until DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_staff_email (company_id, email),
  CONSTRAINT fk_staff_company FOREIGN KEY (company_id) REFERENCES companies(id),
  CONSTRAINT fk_staff_dept FOREIGN KEY (department_id) REFERENCES departments(id),
  CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE postings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  department_id INT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  responsibilities TEXT NULL,
  required_skills TEXT NULL,
  preferred_skills TEXT NULL,
  eligibility_degree VARCHAR(150) NULL,
  eligibility_min_year TINYINT NULL,
  eligibility_min_gpa DECIMAL(3,2) NULL,
  seats INT NOT NULL DEFAULT 1,
  mode ENUM('onsite','remote','hybrid') NOT NULL DEFAULT 'onsite',
  location VARCHAR(190) NULL,
  duration_weeks INT NULL,
  start_date DATE NULL,
  stipend_amount DECIMAL(10,2) NULL,
  working_hours VARCHAR(60) NULL,
  deadline DATE NOT NULL,
  screening_questions TEXT NULL,
  status ENUM('draft','pending_review','returned','published','paused','closed','filled','expired','archived','deleted') NOT NULL DEFAULT 'draft',
  review_comment TEXT NULL,
  expiry_reminded TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  deleted_at DATETIME NULL,
  KEY idx_post_status (status, deadline),
  KEY idx_post_company (company_id, status),
  CONSTRAINT fk_post_company FOREIGN KEY (company_id) REFERENCES companies(id),
  CONSTRAINT fk_post_dept FOREIGN KEY (department_id) REFERENCES departments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bookmarks (
  student_id INT NOT NULL,
  posting_id INT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (student_id, posting_id),
  CONSTRAINT fk_bm_student FOREIGN KEY (student_id) REFERENCES users(id),
  CONSTRAINT fk_bm_posting FOREIGN KEY (posting_id) REFERENCES postings(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  posting_id INT NOT NULL,
  student_id INT NOT NULL,
  status ENUM('submitted','under_review','shortlisted','interview_scheduled','no_show','interviewed','waitlisted','selected',
              'offer_issued','offer_accepted','offer_declined','offer_expired','offer_withdrawn','offer_revoked',
              'rejected','withdrawn','auto_closed') NOT NULL DEFAULT 'submitted',
  cover_letter TEXT NULL,
  answers TEXT NULL,
  cv_file_id INT NULL,
  rejection_reason TEXT NULL,
  hr_notes TEXT NULL,
  rating TINYINT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_app (posting_id, student_id),
  KEY idx_app_student (student_id, status),
  KEY idx_app_status (posting_id, status),
  CONSTRAINT fk_app_posting FOREIGN KEY (posting_id) REFERENCES postings(id),
  CONSTRAINT fk_app_student FOREIGN KEY (student_id) REFERENCES users(id),
  CONSTRAINT fk_app_cv FOREIGN KEY (cv_file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE application_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  application_id INT NOT NULL,
  from_status VARCHAR(40) NULL,
  to_status VARCHAR(40) NOT NULL,
  reason TEXT NULL,
  changed_by INT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_ash_app (application_id),
  CONSTRAINT fk_ash_app FOREIGN KEY (application_id) REFERENCES applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE interviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  application_id INT NOT NULL,
  scheduled_at DATETIME NOT NULL,
  duration_minutes INT NOT NULL DEFAULT 45,
  mode ENUM('online','onsite','phone') NOT NULL,
  meeting_link VARCHAR(255) NULL,
  venue VARCHAR(255) NULL,
  panel TEXT NULL,
  status ENUM('scheduled','completed','no_show','cancelled') NOT NULL DEFAULT 'scheduled',
  student_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  reschedule_status ENUM('none','requested','accepted','declined') NOT NULL DEFAULT 'none',
  reschedule_reason TEXT NULL,
  reschedule_slots TEXT NULL,
  reschedule_count INT NOT NULL DEFAULT 0,
  result ENUM('pass','fail','hold') NULL,
  score TINYINT NULL,
  notes TEXT NULL,
  cancel_reason TEXT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_iv_app (application_id),
  KEY idx_iv_time (scheduled_at, status),
  CONSTRAINT fk_iv_app FOREIGN KEY (application_id) REFERENCES applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE offers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  application_id INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  stipend_amount DECIMAL(10,2) NULL,
  reporting_person VARCHAR(150) NULL,
  location VARCHAR(190) NULL,
  acceptance_deadline DATETIME NOT NULL,
  terms TEXT NULL,
  status ENUM('issued','accepted','declined','expired','withdrawn','revoked') NOT NULL DEFAULT 'issued',
  response_reason TEXT NULL,
  responded_at DATETIME NULL,
  accept_ip VARCHAR(45) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_offer_app (application_id),
  KEY idx_offer_status (status, acceptance_deadline),
  CONSTRAINT fk_offer_app FOREIGN KEY (application_id) REFERENCES applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE internships (
  id INT AUTO_INCREMENT PRIMARY KEY,
  offer_id INT NOT NULL,
  application_id INT NOT NULL,
  student_id INT NOT NULL,
  company_id INT NOT NULL,
  posting_id INT NOT NULL,
  mentor_staff_id INT NULL,
  backup_mentor_staff_id INT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status ENUM('awaiting_mentor','onboarding','active','on_hold','extended','pending_completion','completed','certified',
              'incomplete','resigned','terminated','cancelled') NOT NULL DEFAULT 'awaiting_mentor',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_int_offer (offer_id),
  KEY idx_int_student (student_id, status),
  KEY idx_int_company (company_id, status),
  KEY idx_int_mentor (mentor_staff_id, status),
  CONSTRAINT fk_int_offer FOREIGN KEY (offer_id) REFERENCES offers(id),
  CONSTRAINT fk_int_student FOREIGN KEY (student_id) REFERENCES users(id),
  CONSTRAINT fk_int_company FOREIGN KEY (company_id) REFERENCES companies(id),
  CONSTRAINT fk_int_posting FOREIGN KEY (posting_id) REFERENCES postings(id),
  CONSTRAINT fk_int_mentor FOREIGN KEY (mentor_staff_id) REFERENCES staff(id),
  CONSTRAINT fk_int_backup FOREIGN KEY (backup_mentor_staff_id) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE internship_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  from_status VARCHAR(40) NULL,
  to_status VARCHAR(40) NOT NULL,
  reason TEXT NULL,
  changed_by INT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_ish_int (internship_id),
  CONSTRAINT fk_ish_int FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mentor_assignments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  staff_id INT NOT NULL,
  is_backup TINYINT(1) NOT NULL DEFAULT 0,
  reason TEXT NULL,
  capacity_override TINYINT(1) NOT NULL DEFAULT 0,
  assigned_by INT NULL,
  created_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  KEY idx_ma_int (internship_id),
  KEY idx_ma_staff (staff_id),
  CONSTRAINT fk_ma_int FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_ma_staff FOREIGN KEY (staff_id) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body TEXT NULL,
  link VARCHAR(255) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY idx_notif_user (user_id, read_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  role VARCHAR(20) NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NOT NULL,
  entity_id VARCHAR(40) NULL,
  old_value TEXT NULL,
  new_value TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_audit_user (user_id),
  KEY idx_audit_entity (entity, entity_id),
  KEY idx_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  `key` VARCHAR(60) PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  to_email VARCHAR(190) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  status VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
