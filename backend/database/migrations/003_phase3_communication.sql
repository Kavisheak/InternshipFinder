-- Phase 3: messages, disputes and problem reports (cases), announcements.
-- Reports are computed from existing tables, so they need no schema.

-- Two chat threads per internship: "mentor" (intern <-> mentor) and "hr" (intern <-> company HR).
-- Messages are never edited or deleted; they stay on the internship record.
CREATE TABLE messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  internship_id INT NOT NULL,
  thread ENUM('mentor','hr') NOT NULL,
  sender_id INT NOT NULL,
  sender_role VARCHAR(20) NOT NULL,
  body TEXT NULL,
  file_id INT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_msg_thread (internship_id, thread, id),
  CONSTRAINT fk_msg_internship FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES users(id),
  CONSTRAINT fk_msg_file FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE message_reads (
  internship_id INT NOT NULL,
  thread ENUM('mentor','hr') NOT NULL,
  user_id INT NOT NULL,
  last_read_id INT NOT NULL DEFAULT 0,
  PRIMARY KEY (internship_id, thread, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A case is either a dispute (an intern contests an evaluation, attendance or termination;
-- handled by company HR, escalates to the admin) or a confidential problem report
-- (misconduct, safety, a misleading posting...; handled by the admin only).
CREATE TABLE cases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('dispute','issue') NOT NULL,
  category VARCHAR(30) NOT NULL,
  internship_id INT NULL,
  company_id INT NULL,
  posting_id INT NULL,
  evaluation_id INT NULL,
  subject_date DATE NULL,
  raised_by INT NOT NULL,
  raised_role VARCHAR(20) NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  file_id INT NULL,
  status ENUM('open','responded','escalated','resolved','withdrawn') NOT NULL DEFAULT 'open',
  handler ENUM('company','admin') NOT NULL,
  respond_by DATE NULL,
  escalated_at DATETIME NULL,
  escalated_by INT NULL,
  escalation_reason TEXT NULL,
  outcome ENUM('upheld','partially_upheld','rejected','action_taken','no_action') NULL,
  decision TEXT NULL,
  resolved_by INT NULL,
  resolved_role VARCHAR(20) NULL,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_case_internship (internship_id, status),
  KEY idx_case_company (company_id, kind, status),
  KEY idx_case_status (kind, status, handler),
  CONSTRAINT fk_case_internship FOREIGN KEY (internship_id) REFERENCES internships(id),
  CONSTRAINT fk_case_company FOREIGN KEY (company_id) REFERENCES companies(id),
  CONSTRAINT fk_case_posting FOREIGN KEY (posting_id) REFERENCES postings(id),
  CONSTRAINT fk_case_user FOREIGN KEY (raised_by) REFERENCES users(id),
  CONSTRAINT fk_case_file FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The case timeline: comments plus system events (escalated, resolved...).
CREATE TABLE case_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  case_id INT NOT NULL,
  user_id INT NULL,
  role VARCHAR(20) NULL,
  type ENUM('comment','status') NOT NULL DEFAULT 'comment',
  body TEXT NOT NULL,
  file_id INT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_ce_case (case_id),
  CONSTRAINT fk_ce_case FOREIGN KEY (case_id) REFERENCES cases(id),
  CONSTRAINT fk_ce_file FOREIGN KEY (file_id) REFERENCES files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Banners (and optional email) from the admin to a role, from HR to the company's interns
-- and/or mentors, or from a mentor to their interns. Scheduled with a start and an expiry.
CREATE TABLE announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  scope ENUM('platform','company','mentor') NOT NULL,
  company_id INT NULL,
  staff_id INT NULL,
  posting_id INT NULL,
  audience VARCHAR(20) NOT NULL,
  title VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  level ENUM('info','important') NOT NULL DEFAULT 'info',
  starts_at DATETIME NOT NULL,
  expires_at DATETIME NULL,
  send_email TINYINT(1) NOT NULL DEFAULT 0,
  delivered TINYINT(1) NOT NULL DEFAULT 0,
  recipients INT NOT NULL DEFAULT 0,
  withdrawn_at DATETIME NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY idx_ann_live (starts_at, expires_at),
  CONSTRAINT fk_ann_company FOREIGN KEY (company_id) REFERENCES companies(id),
  CONSTRAINT fk_ann_staff FOREIGN KEY (staff_id) REFERENCES staff(id),
  CONSTRAINT fk_ann_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcement_dismissals (
  announcement_id INT NOT NULL,
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (announcement_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
