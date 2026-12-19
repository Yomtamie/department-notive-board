CREATE TABLE IF NOT EXISTS notices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  department_id INT UNSIGNED NULL,
  priority VARCHAR(10) NOT NULL DEFAULT 'normal',
  pinned TINYINT NOT NULL DEFAULT 0,
  expires_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  deleted TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_notices_list ON notices (deleted, pinned, created_at);

CREATE TABLE IF NOT EXISTS notice_audience (
  notice_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (notice_id, department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
