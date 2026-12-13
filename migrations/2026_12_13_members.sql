-- =====================================================================
--  Upgrade for an EXISTING install (fresh installs: just import database.sql)
--   * Church members (membership register with profile photo)
--   * Shareable member-registration links for staff
--  Run once:  mysql -u root kings_city < migrations/2026_12_13_members.sql
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS member_links (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token       CHAR(40) NOT NULL UNIQUE COMMENT 'Secret part of the shared URL',
  staff_name  VARCHAR(120) NOT NULL COMMENT 'Who the link was given to; recorded on every member they add',
  assigned_to INT UNSIGNED NULL COMMENT 'Staff account the link is assigned to, if any',
  expires_at  DATE NULL COMMENT 'Last valid day; NULL = no expiry',
  max_members INT UNSIGNED NULL COMMENT 'NULL = unlimited',
  status      ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_by  INT UNSIGNED NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Departments a link may register into; no rows = any department
CREATE TABLE IF NOT EXISTS member_link_departments (
  link_id       INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (link_id, department_id),
  FOREIGN KEY (link_id) REFERENCES member_links(id) ON DELETE CASCADE,
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS members (
  id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_no              VARCHAR(20) NULL UNIQUE COMMENT 'Membership ID, e.g. KCPM-0001',
  photo                  VARCHAR(255) NULL,
  first_name             VARCHAR(80) NOT NULL,
  middle_name            VARCHAR(80) NULL,
  last_name              VARCHAR(80) NOT NULL,
  gender                 ENUM('male','female') NOT NULL,
  date_of_birth          DATE NULL,
  marital_status         ENUM('single','married','widowed','divorced','separated') NULL,
  nationality            VARCHAR(80) NULL,
  occupation             VARCHAR(120) NULL,
  phone                  VARCHAR(40) NOT NULL,
  alt_phone              VARCHAR(40) NULL,
  email                  VARCHAR(190) NULL,
  address                VARCHAR(255) NOT NULL,
  city                   VARCHAR(120) NULL,
  emergency_name         VARCHAR(120) NULL,
  emergency_relationship VARCHAR(80) NULL,
  emergency_phone        VARCHAR(40) NULL,
  department_id          INT UNSIGNED NULL,
  parent_id              INT UNSIGNED NULL COMMENT 'Parent or guardian who is also a member',
  parent2_id             INT UNSIGNED NULL COMMENT 'Second parent, optional',
  date_joined            DATE NULL,
  previous_church        VARCHAR(160) NULL,
  is_born_again          TINYINT(1) NOT NULL DEFAULT 0,
  is_baptized            TINYINT(1) NOT NULL DEFAULT 0,
  baptism_date           DATE NULL,
  status                 ENUM('active','inactive','transferred','deceased') NOT NULL DEFAULT 'active',
  notes                  TEXT NULL COMMENT 'Internal, staff only',
  registered_by          VARCHAR(160) NULL COMMENT 'Name of the staff member who added this record',
  link_id                INT UNSIGNED NULL COMMENT 'Registration link used, if any',
  created_by             INT UNSIGNED NULL,
  created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  FOREIGN KEY (parent_id) REFERENCES members(id) ON DELETE SET NULL,
  FOREIGN KEY (parent2_id) REFERENCES members(id) ON DELETE SET NULL,
  FOREIGN KEY (link_id) REFERENCES member_links(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_members_name (last_name, first_name),
  INDEX idx_members_status (status)
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (name, label, module, is_critical) VALUES
 ('members.view','View & Search Members','Members',0),('members.create','Register Members','Members',0),
 ('members.edit','Edit Members','Members',0),('members.delete','Delete Members','Members',0),
 ('members.share','Create & Share Registration Links','Members',0),('members.export','Download Membership List','Members',0);

-- Administrator: everything. Senior Pastor: view. Admin Assistant: view, register, edit.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name LIKE 'members.%'
  WHERE r.slug = 'administrator'
     OR (r.slug = 'senior_pastor' AND p.name = 'members.view')
     OR (r.slug = 'admin_assistant' AND p.name IN ('members.view','members.create','members.edit'));
