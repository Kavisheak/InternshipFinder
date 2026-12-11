-- Phase 4: the remaining Section 10 situations (timers, manual placements, start confirmation,
-- cancellations before start, termination review, interruption, warnings, account approval).

-- A. Students whose email is outside the allowed domains wait for admin approval.
ALTER TABLE users MODIFY status ENUM('active','disabled','pending') NOT NULL DEFAULT 'active';

-- B. Prohibited-content warnings on a company.
ALTER TABLE companies ADD COLUMN warnings INT NOT NULL DEFAULT 0 AFTER status_reason;

-- B/C. Free withdrawal after a material posting change; reminders for unopened applications.
ALTER TABLE applications
  ADD COLUMN free_withdrawal TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN stale_notice TINYINT NOT NULL DEFAULT 0;

-- D-H. Placement-level flags.
ALTER TABLE internships
  ADD COLUMN manual TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN carried_days DECIMAL(5,1) NOT NULL DEFAULT 0,
  ADD COLUMN carried_from INT NULL,
  ADD COLUMN interrupted TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN allocation_escalated TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN start_confirmed_at DATETIME NULL,
  ADD COLUMN start_notice TINYINT NOT NULL DEFAULT 0,
  ADD COLUMN start_change_pending TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN docs_notice_on DATE NULL,
  ADD COLUMN log_reminded_on DATE NULL,
  ADD COLUMN mid_eval_reminders TINYINT NOT NULL DEFAULT 0,
  ADD COLUMN final_eval_reminders TINYINT NOT NULL DEFAULT 0;

-- G. Mentor review reminders (48 hours).
ALTER TABLE daily_logs ADD COLUMN review_reminded TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE tasks ADD COLUMN review_reminded TINYINT(1) NOT NULL DEFAULT 0;

-- F. Student cancels before the start (admin approval).
ALTER TABLE internship_requests MODIFY type ENUM('extension','resignation','attendance_correction','document',
  'recommend_completion','recommend_extension','recommend_termination','cancellation') NOT NULL;

-- J. Per-IP rate limits (sign-in, password reset, registration).
CREATE TABLE rate_limits (
  k VARCHAR(190) NOT NULL PRIMARY KEY,
  hits INT NOT NULL DEFAULT 0,
  window_start DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
