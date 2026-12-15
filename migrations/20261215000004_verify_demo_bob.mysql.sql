UPDATE User
SET email_verified_at = COALESCE(email_verified_at, CURRENT_TIMESTAMP)
WHERE email = 'bob@exemple.com';