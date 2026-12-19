BEGIN;

ALTER TABLE bt_companies ALTER COLUMN store_theme SET DEFAULT 'default';

UPDATE bt_companies
SET store_theme = 'default', updated_at = now()
WHERE store_theme = 'kern';

COMMIT;
