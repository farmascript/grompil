BEGIN;

UPDATE bt_companies
SET store_theme = 'kern', updated_at = now()
WHERE slug = 'helder';

UPDATE dt_company_contacts
SET is_public = TRUE, updated_at = now()
WHERE company_id = (SELECT id FROM bt_companies WHERE slug = 'helder')
  AND contact_type_key = 'phone'
  AND purpose_key = 'main'
  AND is_active;

COMMIT;
