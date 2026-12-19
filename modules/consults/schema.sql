CREATE TABLE IF NOT EXISTS consults (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  from_department_id INT UNSIGNED NOT NULL,
  to_department_id INT UNSIGNED NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  urgency VARCHAR(10) NOT NULL DEFAULT 'routine',
  question TEXT NOT NULL,
  patient_initials VARCHAR(12) NULL,
  patient_mrn_last VARCHAR(4) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'sent',
  created_at DATETIME NOT NULL,
  seen_at DATETIME NULL,
  first_reply_at DATETIME NULL,
  closed_at DATETIME NULL,
  closed_by INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_consults_to ON consults (to_department_id, status);
CREATE INDEX idx_consults_from ON consults (from_department_id, status);
CREATE INDEX idx_consults_closed ON consults (status, closed_at);

CREATE TABLE IF NOT EXISTS consult_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consult_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_cmsg_consult ON consult_messages (consult_id);
