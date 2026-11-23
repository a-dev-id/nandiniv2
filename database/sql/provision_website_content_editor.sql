-- MySQL / MariaDB: run in the application's database using phpMyAdmin.
-- Deploy the updated Laravel authorization files before using this account.
-- Safe to rerun. Existing Administrator accounts are never changed.
-- Sets the password for a new or existing non-Administrator target account.

START TRANSACTION;

SET @editor_email = 'visaible@nandinibali.com';
SET @user_model = CONCAT('App', CHAR(92), 'Models', CHAR(92), 'User');
SET @password_hash = '$2y$12$8jX.77KGbkk2MKLJyStGmecIy6yDCsdzbondCzkhIDGYkSVB7d48e';

SET @safe_to_provision = NOT EXISTS (
    SELECT 1
    FROM users u
    JOIN model_has_roles mr ON mr.model_id = u.id AND mr.model_type = @user_model
    JOIN roles r ON r.id = mr.role_id
    WHERE u.email = @editor_email AND r.slug = 'administrator'
);

INSERT INTO permissions (name, created_at, updated_at)
SELECT 'website-content.manage', NOW(), NOW()
WHERE @safe_to_provision = 1
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE name = 'website-content.manage');

INSERT INTO roles (name, slug, created_at, updated_at)
SELECT 'Website Content Editor', 'website-content-editor', NOW(), NOW()
WHERE @safe_to_provision = 1
  AND NOT EXISTS (SELECT 1 FROM roles WHERE slug = 'website-content-editor');

UPDATE roles
SET name = 'Website Content Editor', updated_at = NOW()
WHERE slug = 'website-content-editor' AND @safe_to_provision = 1;

SET @editor_role_id = (SELECT id FROM roles WHERE slug = 'website-content-editor');
SET @editor_permission_id = (SELECT id FROM permissions WHERE name = 'website-content.manage');

DELETE FROM role_has_permissions
WHERE role_id = @editor_role_id AND @safe_to_provision = 1;

INSERT INTO role_has_permissions (role_id, permission_id)
SELECT @editor_role_id, @editor_permission_id
WHERE @safe_to_provision = 1;

INSERT INTO users (name, email, password, created_at, updated_at)
SELECT 'Website Content Editor', @editor_email, @password_hash, NOW(), NOW()
WHERE @safe_to_provision = 1
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = @editor_email);

UPDATE users
SET name = 'Website Content Editor', password = @password_hash,
    remember_token = NULL, updated_at = NOW()
WHERE email = @editor_email AND @safe_to_provision = 1;

SET @editor_user_id = (SELECT id FROM users WHERE email = @editor_email);

DELETE FROM model_has_roles
WHERE model_type = @user_model AND model_id = @editor_user_id
  AND @safe_to_provision = 1;

INSERT INTO model_has_roles (role_id, model_type, model_id)
SELECT @editor_role_id, @user_model, @editor_user_id
WHERE @safe_to_provision = 1;

COMMIT;

SELECT CASE WHEN @safe_to_provision = 1
    THEN 'Website Content Editor account and permissions configured.'
    ELSE 'SKIPPED: target email belongs to an Administrator. No changes made.'
END AS result;

SELECT u.email, u.name, r.name AS role, p.name AS permission
FROM users u
JOIN model_has_roles mr ON mr.model_id = u.id AND mr.model_type = @user_model
JOIN roles r ON r.id = mr.role_id
LEFT JOIN role_has_permissions rp ON rp.role_id = r.id
LEFT JOIN permissions p ON p.id = rp.permission_id
WHERE u.email = @editor_email;
