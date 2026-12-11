-- ============================================================
-- TABLE: profiles
-- Lookup table of domain-specific roles (e.g. 'site_engineer',
-- 'inspector'). This is DATA, not schema — cloning the template
-- for a new domain is just a matter of replacing these rows.
--
-- profile_key is the stable identifier used in code.
-- profile_label is the human-readable name shown in the UI.
--
-- profile_is_active controls whether new assignments may use it.
-- Existing assignments keep working even if the profile is later
-- deactivated; the FK in user_profiles uses RESTRICT, so a
-- profile still in use cannot be deleted outright.
-- ============================================================

CREATE TABLE IF NOT EXISTS profiles (
    profile_id          INT AUTO_INCREMENT PRIMARY KEY,
    profile_key         VARCHAR(50)  UNIQUE NOT NULL,
    profile_label       VARCHAR(100) NOT NULL,
    profile_description VARCHAR(255) NULL,
    profile_is_active   TINYINT(1) NOT NULL DEFAULT 1,
    profile_created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: user_profiles
-- Joins users to profiles. Managers assign profiles to plain
-- users (role = 'user') from the manager panel.
--
-- assignment_status + revoked_at implement a SOFT REVOKE:
-- rows are never deleted, so audit history is preserved.
-- Reactivating a previously revoked profile uses
-- ON DUPLICATE KEY UPDATE on the unique key below.
--
-- The unique key allows multiple historical rows for the
-- same (user, profile) pair but only one ACTIVE row at a time.
--
-- Foreign keys:
--   user_id     -> users    (CASCADE  : deleting a user removes their rows)
--   profile_id  -> profiles (RESTRICT : cannot delete a profile still in use)
--   assigned_by -> users    (RESTRICT : cannot delete the assigning manager)
-- ============================================================

CREATE TABLE IF NOT EXISTS user_profiles (
    user_profile_id   INT AUTO_INCREMENT PRIMARY KEY,
    user_id           INT NOT NULL,
    profile_id        INT NOT NULL,
    assigned_by       INT NOT NULL,
    assigned_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    revoked_at        TIMESTAMP NULL,
    assignment_status ENUM('active','revoked') NOT NULL DEFAULT 'active',

    CONSTRAINT fk_user_profiles_user
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_user_profiles_profile
        FOREIGN KEY (profile_id) REFERENCES profiles(profile_id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_profiles_assigned_by
        FOREIGN KEY (assigned_by) REFERENCES users(user_id) ON DELETE RESTRICT,

    UNIQUE KEY uniq_active_user_profile (user_id, profile_id, assignment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- SEED DATA: profiles
-- Domain-specific roles managers can assign to team members.
--
-- profile_key   : stable identifier used in code (never rename)
-- profile_label : human-readable name shown in the UI
-- profile_description : short explanation for the manager
--
-- INSERT IGNORE makes this file safe to re-run — existing
-- keys are skipped, new ones are added.
--
-- To clone this template for a different domain (e.g. clinic,
-- school), delete these rows and insert the new set. The
-- schema does not change.
-- ============================================================

INSERT IGNORE INTO profiles
(
    profile_key,
    profile_label,
    profile_description
)
VALUES
(
    'registrar_office',
    'Registrar Office',
    'Verifies and seeds alumni data with board resolution code'
),
(
    'alumni_affairs_staff',
    'Alumni Affairs staff',
    'Data processor for the verified and seed alumni data from the registrar'
),
(
    'alumni',
    'alumni',
    'Primary stakeholder of the alumni office.'
);