BEGIN;

ALTER TABLE bt_companies ALTER COLUMN store_theme SET DEFAULT 'kern';

UPDATE bt_companies
SET store_theme = 'kern', updated_at = now()
WHERE slug = 'helder'
   OR regexp_replace(lower(btrim(name)), '^apotheek[[:space:]]+', '') = 'helder farma';

UPDATE dt_company_contacts
SET is_public = TRUE, updated_at = now()
FROM bt_companies
WHERE dt_company_contacts.company_id = bt_companies.id
  AND (
      bt_companies.slug = 'helder'
      OR regexp_replace(lower(btrim(bt_companies.name)), '^apotheek[[:space:]]+', '') = 'helder farma'
  )
  AND dt_company_contacts.contact_type_key = 'phone'
  AND dt_company_contacts.purpose_key = 'main'
  AND dt_company_contacts.is_active;

COMMIT;
