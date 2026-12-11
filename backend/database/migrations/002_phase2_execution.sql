-- Phase 2: running internships (onboarding, attendance, leave, tasks, daily logs,
-- feedback, evaluations, final report, requests, completion, certificates).
-- Nothing here is ever hard-deleted: tasks are cancelled, certificates revoked or superseded.

ALTER TABLE internships
  ADD COLUMN original_end_date DATE NULL AFTER end_date,
  ADD COLUMN held_at DATETIME NULL,
  ADD COLUMN completed_at DATETIME NULL,
  ADD COLUMN final_score DECIMAL(5,2) NULL,
  ADD COLUMN outcome_reason TEXT NULL,
  ADD COLUMN mid_eval_notified TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN final_eval_notified TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE company_holidays (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  holiday_date DATE NOT NULL,
  name VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_holiday (company_id, holiday_date),
  CONSTRAINT fk_holiday_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Files attached to an internship (task work, leave documents, reports...) are readable by its parties.
CREATE TABLE internship_files (
  file_id INT PRIMARY KEY,
  internship_id INT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_if_internship (internship_id),
  CONSTRAINT fk_if_file FOREIGN KEY (file_id) REFERENCES files(id),
  CONSTRAINT fk_if_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE onboarding_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  kind ENUM('tick','upload') NOT NULL DEFAULT 'tick',
  owner ENUM('student','company') NOT NULL,
  file_id INT NULL,
  done_at DATETIME NULL,
  done_by INT NULL,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY idx_onb_internship (internship_id),
  CONSTRAINT fk_onb_internship FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_onb_file FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  att_date DATE NOT NULL,
  status ENUM('present','late','half_day','absent','on_leave','holiday','wfh') NOT NULL,
  check_in_at DATETIME NULL,
  check_out_at DATETIME NULL,
  note VARCHAR(255) NULL,
  location VARCHAR(255) NULL,
  source ENUM('checkin','leave','correction') NOT NULL DEFAULT 'checkin',
  corrected_by INT NULL,
  correction_reason TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_att_day (internship_id, att_date),
  CONSTRAINT fk_att_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leave_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  type ENUM('sick','personal','academic','emergency') NOT NULL,
  from_date DATE NOT NULL,
  to_date DATE NOT NULL,
  half_day TINYINT(1) NOT NULL DEFAULT 0,
  days DECIMAL(4,1) NOT NULL,
  reason TEXT NOT NULL,
  file_id INT NULL,
  status ENUM('pending','escalated','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decided_by INT NULL,
  decision_reason TEXT NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_leave_internship (internship_id, status),
  CONSTRAINT fk_leave_internship FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_leave_file FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  created_by INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  category ENUM('learning','development','research','documentation','meeting','review') NOT NULL DEFAULT 'development',
  priority ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  scheduled_date DATE NOT NULL,
  due_date DATE NOT NULL,
  est_hours DECIMAL(4,1) NULL,
  acceptance_criteria TEXT NULL,
  links TEXT NULL,
  mandatory TINYINT(1) NOT NULL DEFAULT 1,
  submission_type ENUM('none','file','link','text') NOT NULL DEFAULT 'none',
  status ENUM('scheduled','in_progress','submitted','revision_requested','approved','cancelled') NOT NULL DEFAULT 'scheduled',
  is_blocked TINYINT(1) NOT NULL DEFAULT 0,
  blocked_reason TEXT NULL,
  submission_text TEXT NULL,
  submission_link VARCHAR(500) NULL,
  submission_file_id INT NULL,
  submitted_at DATETIME NULL,
  is_late TINYINT(1) NOT NULL DEFAULT 0,
  rating TINYINT NULL,
  review_comment TEXT NULL,
  revision_count INT NOT NULL DEFAULT 0,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  cancel_reason TEXT NULL,
  overdue_notified TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_task_internship (internship_id, scheduled_date),
  KEY idx_task_status (status),
  CONSTRAINT fk_task_internship FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_task_file FOREIGN KEY (submission_file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  note TEXT NULL,
  changed_by INT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_th_task (task_id),
  CONSTRAINT fk_th_task FOREIGN KEY (task_id) REFERENCES tasks(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE daily_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  log_date DATE NOT NULL,
  entries TEXT NULL,
  summary TEXT NULL,
  blockers TEXT NULL,
  learnings TEXT NULL,
  plan_tomorrow TEXT NULL,
  total_hours DECIMAL(4,1) NOT NULL DEFAULT 0,
  status ENUM('draft','submitted','approved','returned') NOT NULL DEFAULT 'draft',
  is_late TINYINT(1) NOT NULL DEFAULT 0,
  auto_approved TINYINT(1) NOT NULL DEFAULT 0,
  review_comment TEXT NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  submitted_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_log_day (internship_id, log_date),
  KEY idx_log_status (status),
  CONSTRAINT fk_log_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE feedback_notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  author_id INT NOT NULL,
  kind ENUM('weekly','meeting','note') NOT NULL,
  week_start DATE NULL,
  meeting_date DATE NULL,
  strengths TEXT NULL,
  improvements TEXT NULL,
  goals TEXT NULL,
  notes TEXT NULL,
  action_items TEXT NULL,
  shared TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_fb_internship (internship_id),
  CONSTRAINT fk_fb_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evaluations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  type ENUM('mentor_mid','mentor_final','self_mid','self_final') NOT NULL,
  author_id INT NOT NULL,
  scores TEXT NOT NULL,
  overall_comment TEXT NULL,
  recommendation ENUM('pass_distinction','pass','not_satisfactory') NULL,
  metrics TEXT NULL,
  average DECIMAL(3,2) NULL,
  status ENUM('draft','submitted','approved','returned') NOT NULL DEFAULT 'draft',
  hr_comment TEXT NULL,
  submitted_at DATETIME NULL,
  approved_at DATETIME NULL,
  approved_by INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_eval (internship_id, type),
  CONSTRAINT fk_eval_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every submit / approve / return keeps a snapshot (evaluations are never edited silently).
CREATE TABLE evaluation_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  evaluation_id INT NOT NULL,
  status VARCHAR(20) NOT NULL,
  snapshot TEXT NOT NULL,
  note TEXT NULL,
  changed_by INT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_eh_eval (evaluation_id),
  CONSTRAINT fk_eh_eval FOREIGN KEY (evaluation_id) REFERENCES evaluations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE final_reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  file_id INT NOT NULL,
  presentation_file_id INT NULL,
  notes TEXT NULL,
  status ENUM('submitted','approved','returned') NOT NULL DEFAULT 'submitted',
  rating TINYINT NULL,
  review_comment TEXT NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  submitted_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_report (internship_id),
  CONSTRAINT fk_report_internship FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_report_file FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_surveys (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  company_rating TINYINT NOT NULL,
  mentor_rating TINYINT NOT NULL,
  learning_rating TINYINT NOT NULL,
  would_recommend TINYINT(1) NOT NULL,
  comments TEXT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_survey (internship_id),
  CONSTRAINT fk_survey_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Student requests (extension, resignation, attendance correction, documents) and
-- mentor recommendations (completion, extension, termination). Decided by HR or the mentor.
CREATE TABLE internship_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  type ENUM('extension','resignation','attendance_correction','document','recommend_completion','recommend_extension','recommend_termination') NOT NULL,
  requested_by INT NOT NULL,
  requested_role VARCHAR(20) NOT NULL,
  proposed_date DATE NULL,
  attendance_status VARCHAR(20) NULL,
  document_type VARCHAR(60) NULL,
  reason TEXT NOT NULL,
  status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decided_by INT NULL,
  decision_reason TEXT NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_req_internship (internship_id, status),
  CONSTRAINT fk_req_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE certificates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  kind ENUM('completion','participation') NOT NULL DEFAULT 'completion',
  number VARCHAR(20) NOT NULL,
  version INT NOT NULL DEFAULT 1,
  status ENUM('generated','issued','revoked','superseded') NOT NULL DEFAULT 'generated',
  data TEXT NOT NULL,
  generated_by INT NULL,
  issued_at DATETIME NULL,
  issued_by INT NULL,
  revoked_at DATETIME NULL,
  revoked_by INT NULL,
  revoke_reason TEXT NULL,
  supersedes_id INT NULL,
  reissue_reason TEXT NULL,
  verify_count INT NOT NULL DEFAULT 0,
  last_verified_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_cert_number (number),
  KEY idx_cert_internship (internship_id),
  CONSTRAINT fk_cert_internship FOREIGN KEY (internship_id) REFERENCES internships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
