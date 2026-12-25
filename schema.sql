/**
 *
 * @date_cre: Wed 2026-10-14 19:27:16
 * @date_mut: Sun 2026-11-29 20:21:49
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Creates and updates PostgreSQL tables, constraints, policies, and grants.
 *
 */

-- Voer dit bestand in Adminer uit nadat je de database [ grompil  | grompilc | grompilc_test ] hebt geselecteerd.
-- Maak de PostgreSQL-rol [ grompil_app | grompilc_app | grompilc_test_app ] vooraf aan in Adminer.
BEGIN;

CREATE TABLE IF NOT EXISTS ft_roles (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(240) NOT NULL DEFAULT '',
    level INTEGER NOT NULL DEFAULT 200 CHECK (level >= 0),
    permissions JSONB NOT NULL DEFAULT '[]'::jsonb
        CHECK (jsonb_typeof(permissions) = 'array'),
    is_system BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS bt_users (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    -- Nullable during schema migration so legacy membership copies can be backfilled.
    user_code VARCHAR(6),
    display_name VARCHAR(255) NOT NULL,
    name_first VARCHAR(120) NOT NULL DEFAULT '',
    name_last VARCHAR(120) NOT NULL DEFAULT '',
    acronym VARCHAR(80),
    password_hash VARCHAR(255) NOT NULL,
    role_id BIGINT NOT NULL REFERENCES ft_roles(id) ON DELETE RESTRICT,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    approval_status VARCHAR(12) NOT NULL DEFAULT 'approved'
        CHECK (approval_status IN ('pending', 'approved', 'rejected')),
    approved_at TIMESTAMPTZ,
    approved_by_user_code VARCHAR(6),
    last_login_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT users_user_code_format_check CHECK (
        user_code ~ '^[A-Z0-9]{6}$'
        AND length(regexp_replace(user_code, '[A-Z]', '', 'g')) = 3
        AND length(regexp_replace(user_code, '[0-9]', '', 'g')) = 3
    )
);

CREATE TABLE IF NOT EXISTS bt_companies (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE
        CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    name VARCHAR(160) NOT NULL,
    legal_name VARCHAR(255) NOT NULL DEFAULT '',
    enterprise_number VARCHAR(32) NOT NULL DEFAULT '',
    vat_number VARCHAR(32) NOT NULL DEFAULT '',
    apb_number VARCHAR(32) NOT NULL DEFAULT '',
    bank_account_number VARCHAR(34) NOT NULL DEFAULT '',
    default_language VARCHAR(2) NOT NULL DEFAULT 'NL'
        CHECK (default_language IN ('NL', 'FR', 'EN', 'DE')),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- A company may have an external permit number; keep the tenant field generic.
DROP INDEX IF EXISTS companies_enterprise_number_unique_idx;
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'bt_companies' AND column_name = 'pharmacy_permit_number'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'bt_companies' AND column_name = 'company_permit_number'
    ) THEN
        ALTER TABLE bt_companies RENAME COLUMN pharmacy_permit_number TO company_permit_number;
    ELSIF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'bt_companies' AND column_name = 'pharmacy_permit_number'
    ) THEN
        UPDATE bt_companies
        SET company_permit_number = pharmacy_permit_number
        WHERE company_permit_number = '' AND pharmacy_permit_number <> '';
        ALTER TABLE bt_companies DROP COLUMN pharmacy_permit_number;
    END IF;
END;
$$;
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS company_permit_number VARCHAR(32) NOT NULL DEFAULT '';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS enterprise_number_status VARCHAR(80) NOT NULL DEFAULT 'unknown';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS vat_number_status VARCHAR(80) NOT NULL DEFAULT 'unknown';
UPDATE bt_companies SET enterprise_number_status = 'known'
WHERE enterprise_number <> '' AND enterprise_number_status = 'unknown';
UPDATE bt_companies SET vat_number_status = 'known'
WHERE vat_number <> '' AND vat_number_status = 'unknown';
DROP INDEX IF EXISTS companies_pharmacy_permit_number_unique_idx;
CREATE UNIQUE INDEX IF NOT EXISTS companies_company_permit_number_unique_idx
    ON bt_companies (company_permit_number)
    WHERE company_permit_number <> '';

ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS is_public BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS legal_name VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS store_theme VARCHAR(64) NOT NULL DEFAULT 'default';
ALTER TABLE bt_companies ALTER COLUMN store_theme SET DEFAULT 'default';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS store_logo_file VARCHAR(128) NOT NULL DEFAULT '';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS store_hero_image_file VARCHAR(128) NOT NULL DEFAULT '';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS apb_number VARCHAR(32) NOT NULL DEFAULT '';
ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS bank_account_number VARCHAR(34) NOT NULL DEFAULT '';

ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS company_id BIGINT
    REFERENCES bt_companies(id) ON DELETE RESTRICT;
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS user_code VARCHAR(6);
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS must_change_password BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE bt_users DROP CONSTRAINT IF EXISTS users_email_key;
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'bt_users' AND column_name = 'email'
    ) THEN
        ALTER TABLE bt_users ALTER COLUMN email DROP NOT NULL;
    END IF;
END;
$$;
CREATE UNIQUE INDEX IF NOT EXISTS users_user_code_uidx ON bt_users (user_code);
ALTER TABLE bt_users DROP CONSTRAINT IF EXISTS users_approved_by_user_code_fkey;
ALTER TABLE bt_users ADD CONSTRAINT users_approved_by_user_code_fkey
    FOREIGN KEY (approved_by_user_code) REFERENCES bt_users(user_code) ON DELETE SET NULL;
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'bt_users'::regclass AND conname = 'users_user_code_format_check'
    ) THEN
        ALTER TABLE bt_users ADD CONSTRAINT users_user_code_format_check CHECK (
            user_code ~ '^[A-Z0-9]{6}$'
            AND length(regexp_replace(user_code, '[A-Z]', '', 'g')) = 3
            AND length(regexp_replace(user_code, '[0-9]', '', 'g')) = 3
        ) NOT VALID;
    END IF;
END;
$$;
CREATE UNIQUE INDEX IF NOT EXISTS users_company_user_code_uidx
    ON bt_users (company_id, user_code);

CREATE TABLE IF NOT EXISTS ct_company_domains (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    domain VARCHAR(253) NOT NULL UNIQUE,
    is_verified BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    verified_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (domain = lower(domain)),
    CHECK (domain !~ '[/@: ]')
);
CREATE INDEX IF NOT EXISTS company_domains_company_lookup_idx
    ON ct_company_domains (company_id, is_active, is_verified);

CREATE UNIQUE INDEX IF NOT EXISTS company_domains_one_primary_idx
    ON ct_company_domains (company_id) WHERE is_primary AND is_active AND is_verified;

CREATE TABLE IF NOT EXISTS ct_company_pages (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    page_key VARCHAR(32) NOT NULL CHECK (page_key IN ('home', 'services', 'about_us', 'contact')),
    language_code VARCHAR(2) NOT NULL CHECK (language_code IN ('NL', 'FR', 'EN', 'DE')),
    title VARCHAR(200) NOT NULL DEFAULT '',
    body TEXT NOT NULL DEFAULT '',
    is_published BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, page_key, language_code)
);
CREATE INDEX IF NOT EXISTS company_pages_public_lookup_idx
    ON ct_company_pages (company_id, page_key, language_code) WHERE is_published;

CREATE TABLE IF NOT EXISTS ct_company_roles (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(240) NOT NULL DEFAULT '',
    level INTEGER NOT NULL DEFAULT 200 CHECK (level >= 0),
    permissions JSONB NOT NULL DEFAULT '[]'::jsonb
        CHECK (jsonb_typeof(permissions) = 'array'),
    is_system BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, name),
    UNIQUE (company_id, id)
);

CREATE TABLE IF NOT EXISTS ct_company_users (
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    user_code VARCHAR(6) NOT NULL,
    company_role_id BIGINT NOT NULL REFERENCES ct_company_roles(id) ON DELETE RESTRICT,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    approval_status VARCHAR(12) NOT NULL DEFAULT 'approved'
        CHECK (approval_status IN ('pending', 'approved', 'rejected')),
    approved_at TIMESTAMPTZ,
    approved_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, user_code)
);
CREATE INDEX IF NOT EXISTS company_users_user_lookup_idx
    ON ct_company_users (user_code, company_id);

ALTER TABLE ct_company_users ADD COLUMN IF NOT EXISTS company_role_id BIGINT
    REFERENCES ct_company_roles(id) ON DELETE RESTRICT;

ALTER TABLE ct_company_users DROP CONSTRAINT IF EXISTS company_users_company_role_same_company_fk;
ALTER TABLE ct_company_users ADD CONSTRAINT company_users_company_role_same_company_fk
    FOREIGN KEY (company_id, company_role_id)
    REFERENCES ct_company_roles (company_id, id) ON DELETE RESTRICT;

ALTER TABLE ft_roles ADD COLUMN IF NOT EXISTS level INTEGER NOT NULL DEFAULT 200;
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS approval_status VARCHAR(12) NOT NULL DEFAULT 'approved';
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS approved_at TIMESTAMPTZ;
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS approved_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL;
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS name_first VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS name_last VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS acronym VARCHAR(80);
ALTER TABLE bt_users ALTER COLUMN display_name TYPE VARCHAR(255);

CREATE TABLE IF NOT EXISTS ct_company_navigation_preferences (
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    application VARCHAR(80) NOT NULL
        CHECK (application ~ '^[a-z0-9][a-z0-9._-]{0,79}$'),
    configuration JSONB NOT NULL DEFAULT '{}'::jsonb
        CHECK (jsonb_typeof(configuration) = 'object'),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, application)
);

CREATE TABLE IF NOT EXISTS ft_platform_navigation_preferences (
    application VARCHAR(80) PRIMARY KEY
        CHECK (application ~ '^[a-z0-9][a-z0-9._-]{0,79}$'),
    configuration JSONB NOT NULL DEFAULT '{"groups": [], "assignments": {}}'::jsonb
        CHECK (jsonb_typeof(configuration) = 'object'),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS ft_platform_system_settings (
    "key" VARCHAR(80) PRIMARY KEY CHECK ("key" ~ '^[a-z][a-z0-9_]{0,79}$'),
    value_integer INTEGER NOT NULL CHECK (value_integer > 0),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
COMMENT ON TABLE ft_platform_system_settings IS 'Non-secret platform runtime parameters; do not store credentials or private keys here.';
INSERT INTO ft_platform_system_settings ("key", value_integer)
VALUES ('password_reset_max_requests', 3), ('password_reset_window_minutes', 15)
ON CONFLICT ("key") DO NOTHING;

CREATE TABLE IF NOT EXISTS ft_dd_varia (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    list_key VARCHAR(80) NOT NULL
        CHECK (list_key ~ '^[a-z][a-z0-9_-]{0,79}$'),
    "key" VARCHAR(80) NOT NULL
        CHECK ("key" ~ '^(_root|[a-z][a-z0-9_-]{0,79})$'),
    content VARCHAR(130) NOT NULL
        CHECK (content ~ '^@[A-Za-z0-9_.-]{1,120}@$'),
    parent_id BIGINT,
    info TEXT NOT NULL DEFAULT '',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    is_mutable BOOLEAN NOT NULL DEFAULT TRUE,
    short_codes JSONB NOT NULL DEFAULT '{}'::JSONB,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (list_key, id),
    UNIQUE (list_key, "key"),
    CONSTRAINT dd_varia_parent_same_list_fk
        FOREIGN KEY (list_key, parent_id) REFERENCES ft_dd_varia (list_key, id) ON DELETE RESTRICT,
    CONSTRAINT dd_varia_not_own_parent CHECK (parent_id IS NULL OR parent_id <> id)
);
COMMENT ON TABLE ft_dd_varia IS 'Platform-managed hierarchical lookup values. content stores an @translation_key@ token.';
CREATE INDEX IF NOT EXISTS dd_varia_lookup_idx
    ON ft_dd_varia (list_key, parent_id, is_active, sort_order, id);

INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT DISTINCT item.list_key, '_root', '@dd_varia_root_' || item.list_key || '@', NULL::BIGINT,
       'Root entry for this lookup list.', 0
FROM ft_dd_varia AS item
ON CONFLICT (list_key, "key") DO NOTHING;

INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES ('company_classification', '_root', '@dd_varia_root_company_classification@', NULL,
        'Root for company classifications.', 0)
ON CONFLICT (list_key, "key") DO NOTHING;
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES ('dispensing_templates', '_root', '@dd_varia_root_dispensing_templates@', NULL,
        'Root for available dispensing screen templates.', 0)
ON CONFLICT (list_key, "key") DO NOTHING;
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES ('compounding_units', '_root', '@dd_varia_root_compounding_units@', NULL,
        'Units used for prescribed, protocol and actual ingredient quantities.', 0)
ON CONFLICT (list_key, "key") DO NOTHING;
CREATE TABLE IF NOT EXISTS ct_company_preferences (
    company_id BIGINT PRIMARY KEY REFERENCES bt_companies(id) ON DELETE CASCADE,
    dispensing_template_list_key VARCHAR(80) NOT NULL DEFAULT 'dispensing_templates'
        CHECK (dispensing_template_list_key = 'dispensing_templates'),
    dispensing_template_key VARCHAR(80) NOT NULL DEFAULT 'standard',
    dispensing_receipt_thank_you TEXT NOT NULL DEFAULT '',
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (dispensing_template_list_key, dispensing_template_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT
);
ALTER TABLE ct_company_preferences
    ADD COLUMN IF NOT EXISTS dispensing_receipt_thank_you TEXT NOT NULL DEFAULT '';

WITH root AS (
    SELECT id FROM ft_dd_varia WHERE list_key = 'dispensing_templates' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'dispensing_templates', seed.item_key, '@' || seed.translation_key || '@', root.id,
       seed.info, seed.sort_order
FROM root
CROSS JOIN (VALUES
    ('standard', 'dispensing_template_standard', 'Centered default dispensing layout.', 10),
    ('wide', 'dispensing_template_wide', 'Wide dispensing layout.', 20)
) AS seed(item_key, translation_key, info, sort_order)
ON CONFLICT (list_key, "key") DO NOTHING;
WITH root AS (
    SELECT id FROM ft_dd_varia WHERE list_key = 'compounding_units' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'compounding_units', seed.item_key, '@' || seed.translation_key || '@', root.id,
       'Magistral ingredient quantity unit.', seed.sort_order
FROM root
CROSS JOIN (VALUES
    ('gr', 'compounding_unit_gr', 10),
    ('mg', 'compounding_unit_mg', 20),
    ('cc', 'compounding_unit_cc', 30),
    ('ml', 'compounding_unit_ml', 40),
    ('kg', 'compounding_unit_kg', 50),
    ('ie', 'compounding_unit_ie', 60),
    ('kie', 'compounding_unit_kie', 70)
) AS seed(item_key, translation_key, sort_order)
ON CONFLICT (list_key, "key") DO NOTHING;
WITH root AS (
    SELECT id FROM ft_dd_varia WHERE list_key = 'company_classification' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'company_classification', seed.item_key, '@' || seed.translation_key || '@', root.id,
       seed.info, seed.sort_order
FROM root
CROSS JOIN (VALUES
    ('unassigned', 'company_classification_unassigned', 'Company classification not yet assigned by platform administration.', 5),
    ('pharmacy', 'company_classification_pharmacy', 'Pharmacy; customers are patients.', 10),
    ('business', 'company_classification_business', 'Business; customers are clients.', 20),
    ('wholesaler', 'company_classification_wholesaler', 'Supplier company used for pharmacy purchasing.', 30)
) AS seed(item_key, translation_key, info, sort_order)
ON CONFLICT (list_key, "key") DO NOTHING;

ALTER TABLE bt_companies ADD COLUMN IF NOT EXISTS company_classification_id BIGINT;
UPDATE bt_companies
SET company_classification_id = (
    SELECT id FROM ft_dd_varia
    WHERE list_key = 'company_classification' AND "key" = 'pharmacy'
)
WHERE company_classification_id IS NULL;
ALTER TABLE bt_companies ALTER COLUMN company_classification_id SET NOT NULL;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'bt_companies_classification_fk') THEN
        ALTER TABLE bt_companies ADD CONSTRAINT bt_companies_classification_fk
            FOREIGN KEY (company_classification_id) REFERENCES ft_dd_varia(id) ON DELETE RESTRICT;
    END IF;
END;
$$;
CREATE OR REPLACE FUNCTION grompil_validate_company_classification()
RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM ft_dd_varia
        WHERE id = NEW.company_classification_id
          AND list_key = 'company_classification'
          AND parent_id IS NOT NULL
          AND is_active
    ) THEN
        RAISE EXCEPTION 'Company classification must be an active child in company_classification.' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS bt_companies_classification_guard ON bt_companies;
CREATE TRIGGER bt_companies_classification_guard
    BEFORE INSERT OR UPDATE ON bt_companies
    FOR EACH ROW EXECUTE FUNCTION grompil_validate_company_classification();

UPDATE ft_dd_varia AS item
SET parent_id = root.id, updated_at = now()
FROM ft_dd_varia AS root
WHERE item.list_key = root.list_key
  AND root."key" = '_root'
  AND root.parent_id IS NULL
  AND item.id <> root.id
  AND item.parent_id IS NULL;

INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES (
    'company_number_status', '_root', '@dd_varia_root_company_number_status@', NULL,
    'Shared status choices for enterprise and VAT numbers.', 0
)
ON CONFLICT (list_key, "key") DO NOTHING;

WITH root AS (
    SELECT id FROM ft_dd_varia WHERE list_key = 'company_number_status' AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT 'company_number_status', item.status_key, '@' || item.translation_key || '@', root.id,
       'Shared status choice for company identification numbers.', item.sort_order
FROM root
CROSS JOIN (VALUES
    ('known', 'company_number_status_known', 10),
    ('pending', 'company_number_status_pending', 20),
    ('not_applicable', 'company_number_status_not_applicable', 30),
    ('unknown', 'company_number_status_unknown', 40)
) AS item(status_key, translation_key, sort_order)
ON CONFLICT (list_key, "key") DO NOTHING;

INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
VALUES
    ('contact_types', '_root', '@dd_varia_root_contact_types@', NULL, 'Root for contact channels.', 0),
    ('address_types', '_root', '@dd_varia_root_address_types@', NULL, 'Root for address purposes.', 0)
ON CONFLICT (list_key, "key") DO NOTHING;
WITH root AS (
    SELECT list_key, id FROM ft_dd_varia
    WHERE list_key IN ('contact_types', 'address_types') AND "key" = '_root'
)
INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order)
SELECT seed.list_key, seed.item_key, '@' || seed.translation_key || '@', root.id,
       seed.info, seed.sort_order
FROM (VALUES
    ('contact_types', 'email', 'contact_type_email', 'Email address', 10),
    ('contact_types', 'phone', 'contact_type_phone', 'Telephone number', 20),
    ('contact_types', 'mobile', 'contact_type_mobile', 'Mobile telephone number', 30),
    ('contact_types', 'fax', 'contact_type_fax', 'Fax number', 40),
    ('contact_types', 'website', 'contact_type_website', 'Website URL', 50),
    ('contact_types', 'facebook', 'contact_type_facebook', 'Facebook profile URL', 60),
    ('contact_types', 'linkedin', 'contact_type_linkedin', 'LinkedIn profile URL', 70),
    ('contact_types', 'whatsapp', 'contact_type_whatsapp', 'WhatsApp contact', 80),
    ('contact_types', 'other', 'contact_type_other', 'Other contact channel', 90),
    ('address_types', 'residential', 'address_type_residential', 'Residential address', 10),
    ('address_types', 'postal', 'address_type_postal', 'Postal address', 20),
    ('address_types', 'headquarters', 'address_type_headquarters', 'Head office address', 30),
    ('address_types', 'branch', 'address_type_branch', 'Branch address', 40),
    ('address_types', 'delivery', 'address_type_delivery', 'Delivery address', 50),
    ('address_types', 'billing', 'address_type_billing', 'Billing address', 60),
    ('address_types', 'other', 'address_type_other', 'Other address', 90)
) AS seed(list_key, item_key, translation_key, info, sort_order)
JOIN root ON root.list_key = seed.list_key
ON CONFLICT (list_key, "key") DO NOTHING;

CREATE TABLE IF NOT EXISTS dt_user_contacts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE CASCADE,
    customer_code VARCHAR(6),
    company_id BIGINT,
    contact_type_list_key VARCHAR(80) NOT NULL DEFAULT 'contact_types'
        CHECK (contact_type_list_key = 'contact_types'),
    contact_type_key VARCHAR(80) NOT NULL,
    purpose_key VARCHAR(80) NOT NULL DEFAULT '',
    contact_value VARCHAR(1024) NOT NULL,
    label VARCHAR(160) NOT NULL DEFAULT '',
    is_login_email BOOLEAN NOT NULL DEFAULT FALSE,
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, user_code) REFERENCES bt_users(company_id, user_code)
        ON DELETE CASCADE DEFERRABLE INITIALLY DEFERRED,
    FOREIGN KEY (contact_type_list_key, contact_type_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT,
    CHECK (NOT is_login_email OR contact_type_key = 'email'),
    CONSTRAINT dt_user_contacts_owner_check CHECK (
        (user_code IS NOT NULL AND customer_code IS NULL)
        OR (user_code IS NULL AND customer_code IS NOT NULL AND company_id IS NOT NULL AND NOT is_login_email)
    ),
    UNIQUE (user_code, contact_type_key, purpose_key)
);
ALTER TABLE dt_user_contacts ALTER COLUMN user_code DROP NOT NULL;
ALTER TABLE dt_user_contacts ADD COLUMN IF NOT EXISTS customer_code VARCHAR(6);
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'dt_user_contacts_owner_check'
            AND conrelid = 'dt_user_contacts'::regclass
    ) THEN
        ALTER TABLE dt_user_contacts ADD CONSTRAINT dt_user_contacts_owner_check CHECK (
            (user_code IS NOT NULL AND customer_code IS NULL)
            OR (user_code IS NULL AND customer_code IS NOT NULL AND company_id IS NOT NULL AND NOT is_login_email)
        );
    END IF;
END;
$$;

CREATE UNIQUE INDEX IF NOT EXISTS dt_user_contacts_one_login_email_per_user_idx
    ON dt_user_contacts(user_code) WHERE is_login_email;
CREATE UNIQUE INDEX IF NOT EXISTS dt_user_contacts_global_login_email_idx
    ON dt_user_contacts(lower(contact_value)) WHERE is_login_email AND company_id IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS dt_user_contacts_company_login_email_idx
    ON dt_user_contacts(company_id, lower(contact_value)) WHERE is_login_email AND company_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS dt_user_contacts_user_lookup_idx
    ON dt_user_contacts(user_code, is_active, sort_order, id) WHERE user_code IS NOT NULL;
CREATE INDEX IF NOT EXISTS dt_user_contacts_customer_lookup_idx
    ON dt_user_contacts(company_id, customer_code, is_active, sort_order, id) WHERE customer_code IS NOT NULL;

CREATE TABLE IF NOT EXISTS dt_company_contacts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    contact_type_list_key VARCHAR(80) NOT NULL DEFAULT 'contact_types'
        CHECK (contact_type_list_key = 'contact_types'),
    contact_type_key VARCHAR(80) NOT NULL,
    purpose_key VARCHAR(80) NOT NULL DEFAULT '',
    contact_value VARCHAR(1024) NOT NULL,
    label VARCHAR(160) NOT NULL DEFAULT '',
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (contact_type_list_key, contact_type_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT,
    UNIQUE (company_id, contact_type_key, purpose_key)
);
CREATE INDEX IF NOT EXISTS dt_company_contacts_lookup_idx
    ON dt_company_contacts(company_id, is_active, sort_order, id);

CREATE TABLE IF NOT EXISTS dt_user_locations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE CASCADE,
    customer_code VARCHAR(6),
    company_id BIGINT,
    address_type_list_key VARCHAR(80) NOT NULL DEFAULT 'address_types'
        CHECK (address_type_list_key = 'address_types'),
    address_type_key VARCHAR(80) NOT NULL,
    label VARCHAR(160) NOT NULL DEFAULT '',
    street VARCHAR(160) NOT NULL DEFAULT '',
    house_number VARCHAR(32) NOT NULL DEFAULT '',
    box_number VARCHAR(32) NOT NULL DEFAULT '',
    postal_code VARCHAR(20) NOT NULL DEFAULT '',
    city VARCHAR(100) NOT NULL DEFAULT '',
    country_code CHAR(2) NOT NULL DEFAULT 'BE' CHECK (country_code ~ '^[A-Z]{2}$'),
    address_reference_id TEXT NOT NULL DEFAULT '',
    lambert72_x NUMERIC(12,3),
    lambert72_y NUMERIC(12,3),
    wgs84_latitude NUMERIC(10,7) CONSTRAINT dt_user_locations_wgs84_latitude_range_check
        CHECK (wgs84_latitude IS NULL OR wgs84_latitude BETWEEN -90 AND 90),
    wgs84_longitude NUMERIC(10,7) CONSTRAINT dt_user_locations_wgs84_longitude_range_check
        CHECK (wgs84_longitude IS NULL OR wgs84_longitude BETWEEN -180 AND 180),
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, user_code) REFERENCES bt_users(company_id, user_code)
        ON DELETE CASCADE DEFERRABLE INITIALLY DEFERRED,
    FOREIGN KEY (address_type_list_key, address_type_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_user_locations_one_primary_per_type_idx
    ON dt_user_locations(user_code, address_type_key) WHERE is_primary AND is_active;
CREATE INDEX IF NOT EXISTS dt_user_locations_lookup_idx
    ON dt_user_locations(user_code, is_active, sort_order, id);

-- Company-scoped patient master records for pharmacy workflows.
CREATE TABLE IF NOT EXISTS bt_customers (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    customer_code VARCHAR(6) NOT NULL UNIQUE
        CHECK (customer_code ~ '^[A-Z0-9]{6}$'
           AND length(regexp_replace(customer_code, '[A-Z]', '', 'g')) = 3
           AND length(regexp_replace(customer_code, '[0-9]', '', 'g')) = 3),
    name_first VARCHAR(120) NOT NULL,
    name_last VARCHAR(120) NOT NULL,
    date_of_birth DATE,
    date_of_death DATE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, customer_code),
    CHECK (date_of_death IS NULL OR date_of_birth IS NULL OR date_of_death >= date_of_birth)
);
CREATE INDEX IF NOT EXISTS bt_customers_company_name_idx
    ON bt_customers (company_id, lower(name_last), lower(name_first)) WHERE is_active;
CREATE INDEX IF NOT EXISTS bt_customers_company_last_name_prefix_idx
    ON bt_customers (company_id, lower(name_last) text_pattern_ops) WHERE is_active;
CREATE INDEX IF NOT EXISTS bt_customers_company_first_name_prefix_idx
    ON bt_customers (company_id, lower(name_first) text_pattern_ops) WHERE is_active;
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'dt_user_contacts_customer_owner_fk'
            AND conrelid = 'dt_user_contacts'::regclass
    ) THEN
        ALTER TABLE dt_user_contacts
            ADD CONSTRAINT dt_user_contacts_customer_owner_fk
            FOREIGN KEY (company_id, customer_code)
            REFERENCES bt_customers(company_id, customer_code) ON DELETE CASCADE;
    END IF;
END;
$$;

CREATE TABLE IF NOT EXISTS dt_customer_locations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    address_type_key VARCHAR(80) NOT NULL DEFAULT 'residential',
    label VARCHAR(160) NOT NULL DEFAULT '',
    street VARCHAR(160) NOT NULL DEFAULT '',
    house_number VARCHAR(32) NOT NULL DEFAULT '',
    box_number VARCHAR(32) NOT NULL DEFAULT '',
    postal_code VARCHAR(20) NOT NULL DEFAULT '',
    city VARCHAR(100) NOT NULL DEFAULT '',
    country_code CHAR(2) NOT NULL DEFAULT 'BE' CHECK (country_code ~ '^[A-Z]{2}$'),
    address_reference_id TEXT NOT NULL DEFAULT '',
    lambert72_x NUMERIC(12,3),
    lambert72_y NUMERIC(12,3),
    wgs84_latitude NUMERIC(10,7) CHECK (wgs84_latitude IS NULL OR wgs84_latitude BETWEEN -90 AND 90),
    wgs84_longitude NUMERIC(10,7) CHECK (wgs84_longitude IS NULL OR wgs84_longitude BETWEEN -180 AND 180),
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, customer_code) REFERENCES bt_customers(company_id, customer_code) ON DELETE RESTRICT
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_customer_locations_one_primary_idx
    ON dt_customer_locations (company_id, customer_code) WHERE is_primary AND is_active;
CREATE INDEX IF NOT EXISTS dt_customer_locations_lookup_idx
    ON dt_customer_locations (company_id, customer_code, is_active, sort_order, id);

CREATE TABLE IF NOT EXISTS dt_customer_identifiers (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    identifier_type_key VARCHAR(80) NOT NULL
        CHECK (identifier_type_key ~ '^[a-z][a-z0-9_-]{0,79}$'),
    encrypted_value TEXT NOT NULL,
    lookup_hash CHAR(64) NOT NULL CHECK (lookup_hash ~ '^[0-9a-f]{64}$'),
    eid_last_updated_at TIMESTAMPTZ NULL,
    eid_valid_until DATE NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, customer_code) REFERENCES bt_customers(company_id, customer_code)
        ON DELETE RESTRICT
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_customer_identifiers_customer_type_active_idx
    ON dt_customer_identifiers (company_id, customer_code, identifier_type_key) WHERE is_active;
CREATE UNIQUE INDEX IF NOT EXISTS dt_customer_identifiers_company_type_hash_active_idx
    ON dt_customer_identifiers (company_id, identifier_type_key, lookup_hash) WHERE is_active;
CREATE INDEX IF NOT EXISTS dt_customer_identifiers_lookup_idx
    ON dt_customer_identifiers (company_id, customer_code, is_active);

-- Minimal patient-linked inputs for APB reimbursement and attestation rules.
CREATE TABLE IF NOT EXISTS xt_apb_reimbursement_categories (
    code VARCHAR(3) PRIMARY KEY CHECK (code ~ '^[A-Z0-9]{3}$'),
    label_nl VARCHAR(120) NOT NULL,
    label_fr VARCHAR(120) NOT NULL,
    label_en VARCHAR(120) NOT NULL,
    label_de VARCHAR(120) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
);
INSERT INTO xt_apb_reimbursement_categories
    (code, label_nl, label_fr, label_en, label_de, sort_order)
VALUES
    ('OXX', 'Geen terugbetaling', 'Aucun remboursement', 'No reimbursement', 'Keine Erstattung', 10),
    ('110', 'Gewone terugbetaling', 'Remboursement ordinaire', 'Standard reimbursement', 'Ordentliche Erstattung', 20),
    ('111', 'Verhoogde terugbetaling', 'Remboursement majoré', 'Increased reimbursement', 'Erhöhte Erstattung', 30)
ON CONFLICT (code) DO NOTHING;

CREATE TABLE IF NOT EXISTS dt_customer_reimbursement_profiles (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    reimbursement_category_code VARCHAR(3) NOT NULL REFERENCES xt_apb_reimbursement_categories (code) ON DELETE RESTRICT,
    mutuality_code VARCHAR(40) CHECK (mutuality_code IS NULL OR (btrim(mutuality_code) <> '' AND mutuality_code = upper(mutuality_code))),
    mutuality_category_code VARCHAR(40),
    cg1_code VARCHAR(40),
    cg2_code VARCHAR(40),
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE,
    source_checked_at TIMESTAMPTZ,
    source_key VARCHAR(32) NOT NULL DEFAULT 'manual' CHECK (source_key ~ '^[a-z][a-z0-9_-]{0,31}$'),
    source_reference VARCHAR(120),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users (user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users (user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, customer_code) REFERENCES bt_customers (company_id, customer_code) ON DELETE RESTRICT,
    CHECK (valid_until IS NULL OR valid_until >= valid_from)
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_customer_reimbursement_profiles_open_idx
    ON dt_customer_reimbursement_profiles (company_id, customer_code) WHERE valid_until IS NULL AND is_active;
CREATE INDEX IF NOT EXISTS dt_customer_reimbursement_profiles_effective_idx
    ON dt_customer_reimbursement_profiles (company_id, customer_code, valid_from DESC, valid_until);

CREATE TABLE IF NOT EXISTS dt_customer_tariff_attestations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    attestation_type_code VARCHAR(80) NOT NULL CHECK (btrim(attestation_type_code) <> ''),
    attestation_number VARCHAR(120),
    is_hospitalized BOOLEAN,
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE,
    source_checked_at TIMESTAMPTZ,
    source_key VARCHAR(32) NOT NULL DEFAULT 'manual' CHECK (source_key ~ '^[a-z][a-z0-9_-]{0,31}$'),
    source_reference VARCHAR(120),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users (user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users (user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, customer_code) REFERENCES bt_customers (company_id, customer_code) ON DELETE RESTRICT,
    CHECK (valid_until IS NULL OR valid_until >= valid_from)
);
CREATE INDEX IF NOT EXISTS dt_customer_tariff_attestations_effective_idx
    ON dt_customer_tariff_attestations (company_id, customer_code, attestation_type_code, valid_from DESC, valid_until);
CREATE INDEX IF NOT EXISTS dt_customer_reimbursement_profiles_active_idx
    ON dt_customer_reimbursement_profiles (company_id, customer_code, valid_from DESC) WHERE is_active;
CREATE INDEX IF NOT EXISTS dt_customer_tariff_attestations_active_idx
    ON dt_customer_tariff_attestations (company_id, customer_code, valid_from DESC) WHERE is_active;

CREATE TABLE IF NOT EXISTS dt_dispensing_sessions (
    id UUID PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    status_list_key VARCHAR(80) NOT NULL DEFAULT 'dispensing_statuses'
        CHECK (status_list_key = 'dispensing_statuses'),
    status_key VARCHAR(80) NOT NULL DEFAULT 'prescription',
    state VARCHAR(16) NOT NULL DEFAULT 'open' CHECK (state IN ('open', 'completed', 'cancelled')),
    prescription_number BIGINT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    completed_at TIMESTAMPTZ,
    source_history_id BIGINT,
    lock_cleared_at TIMESTAMPTZ,
    lock_cleared_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    UNIQUE (company_id, id),
    FOREIGN KEY (status_list_key, status_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS dt_dispensing_sessions_open_idx
    ON dt_dispensing_sessions (company_id, created_by_user_code, updated_at DESC)
    WHERE state = 'open';
CREATE UNIQUE INDEX IF NOT EXISTS dt_dispensing_sessions_prescription_number_uidx
    ON dt_dispensing_sessions (company_id, prescription_number)
    WHERE prescription_number IS NOT NULL;

CREATE TABLE IF NOT EXISTS dt_dispensing_parties (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    dispensing_session_id UUID NOT NULL,
    party_type VARCHAR(16) NOT NULL CHECK (party_type IN ('customer', 'anonymous')),
    customer_code VARCHAR(6),
    display_name VARCHAR(260) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, dispensing_session_id, id),
    FOREIGN KEY (company_id, dispensing_session_id)
        REFERENCES dt_dispensing_sessions(company_id, id) ON DELETE CASCADE,
    FOREIGN KEY (company_id, customer_code)
        REFERENCES bt_customers(company_id, customer_code) ON DELETE RESTRICT,
    CHECK (
        (party_type = 'customer' AND customer_code IS NOT NULL)
        OR (party_type = 'anonymous' AND customer_code IS NULL)
    )
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_dispensing_parties_customer_uidx
    ON dt_dispensing_parties (company_id, dispensing_session_id, customer_code)
    WHERE customer_code IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS dt_dispensing_parties_anonymous_uidx
    ON dt_dispensing_parties (company_id, dispensing_session_id)
    WHERE party_type = 'anonymous';

CREATE TABLE IF NOT EXISTS dt_dispensing_lines (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    dispensing_session_id UUID NOT NULL,
    party_id BIGINT NOT NULL,
    status_list_key VARCHAR(80) NOT NULL DEFAULT 'dispensing_statuses'
        CHECK (status_list_key = 'dispensing_statuses'),
    status_key VARCHAR(80) NOT NULL,
    caregiver_code VARCHAR(6),
    posology_text VARCHAR(1000) NOT NULL DEFAULT '',
    posology_language_code VARCHAR(2) NOT NULL DEFAULT 'NL' CHECK (posology_language_code IN ('NL', 'FR', 'EN', 'DE')),
    cnk VARCHAR(7) NOT NULL,
    amp_code VARCHAR(80) NOT NULL DEFAULT '',
    ampp_code VARCHAR(80) NOT NULL DEFAULT '',
    product_name_nl VARCHAR(500) NOT NULL,
    product_name_fr VARCHAR(500) NOT NULL DEFAULT '',
    package_display_nl VARCHAR(250) NOT NULL DEFAULT '',
    package_display_fr VARCHAR(250) NOT NULL DEFAULT '',
    quantity INTEGER NOT NULL DEFAULT 1 CHECK (quantity BETWEEN 1 AND 999),
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, dispensing_session_id)
        REFERENCES dt_dispensing_sessions(company_id, id) ON DELETE CASCADE,
    FOREIGN KEY (company_id, dispensing_session_id, party_id)
        REFERENCES dt_dispensing_parties(company_id, dispensing_session_id, id) ON DELETE CASCADE,
    FOREIGN KEY (status_list_key, status_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_dispensing_lines_product_uidx
    ON dt_dispensing_lines (
        company_id, dispensing_session_id, party_id, cnk, amp_code, ampp_code, status_key,
        (md5(posology_text)), posology_language_code
    );
CREATE INDEX IF NOT EXISTS dt_dispensing_lines_session_idx
    ON dt_dispensing_lines (company_id, dispensing_session_id, party_id, sort_order, id);

CREATE TABLE IF NOT EXISTS dt_dispensing_line_scans (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    dispensing_session_id UUID NOT NULL,
    dispensing_line_id BIGINT NOT NULL REFERENCES dt_dispensing_lines(id) ON DELETE CASCADE,
    gtin VARCHAR(14) NOT NULL CHECK (gtin ~ '^[0-9]{14}$'),
    lot_number VARCHAR(20) NOT NULL DEFAULT '',
    expires_on DATE,
    serial_number VARCHAR(20) NOT NULL DEFAULT '',
    raw_scan VARCHAR(250) NOT NULL,
    scanned_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, dispensing_session_id)
        REFERENCES dt_dispensing_sessions(company_id, id) ON DELETE CASCADE,
    CHECK (lot_number <> '' OR expires_on IS NOT NULL OR serial_number <> '')
);
CREATE INDEX IF NOT EXISTS dt_dispensing_line_scans_line_idx
    ON dt_dispensing_line_scans (company_id, dispensing_session_id, dispensing_line_id, scanned_at, id);
CREATE INDEX IF NOT EXISTS dt_dispensing_line_scans_serial_idx
    ON dt_dispensing_line_scans (company_id, gtin, serial_number) WHERE serial_number <> '';
CREATE INDEX IF NOT EXISTS dt_dispensing_line_scans_raw_idx
    ON dt_dispensing_line_scans (company_id, gtin, raw_scan) WHERE serial_number = '';

CREATE TABLE IF NOT EXISTS st_dispensing_history (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    dispensing_session_id UUID NOT NULL,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    status_key VARCHAR(80) NOT NULL,
    prescription_number BIGINT,
    receipt_thank_you TEXT NOT NULL DEFAULT '',
    receipt_snapshot JSONB NOT NULL CHECK (jsonb_typeof(receipt_snapshot) = 'object'),
    completed_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    corrected_at TIMESTAMPTZ,
    corrected_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    UNIQUE (company_id, dispensing_session_id),
    UNIQUE (company_id, id),
    FOREIGN KEY (company_id, dispensing_session_id)
        REFERENCES dt_dispensing_sessions(company_id, id) ON DELETE RESTRICT
);
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'dt_dispensing_sessions_source_history_fk'
          AND conrelid = 'dt_dispensing_sessions'::regclass
    ) THEN
        ALTER TABLE dt_dispensing_sessions
            ADD CONSTRAINT dt_dispensing_sessions_source_history_fk
            FOREIGN KEY (company_id, source_history_id)
            REFERENCES st_dispensing_history(company_id, id)
            ON DELETE RESTRICT;
    END IF;
END;
$$;
CREATE UNIQUE INDEX IF NOT EXISTS dt_dispensing_sessions_open_history_correction_uidx
    ON dt_dispensing_sessions (company_id, source_history_id)
    WHERE source_history_id IS NOT NULL AND state = 'open';
COMMENT ON COLUMN dt_dispensing_sessions.source_history_id IS
    'History record being corrected in this open dispensing session.';
COMMENT ON COLUMN dt_dispensing_sessions.lock_cleared_at IS
    'Time a company administrator cleared a stale prescription correction lock.';
COMMENT ON COLUMN dt_dispensing_sessions.lock_cleared_by_user_code IS
    'Company administrator who cleared a stale prescription correction lock.';
COMMENT ON COLUMN st_dispensing_history.corrected_at IS
    'Most recent time the prescription history content was corrected.';
COMMENT ON COLUMN st_dispensing_history.corrected_by_user_code IS
    'User who most recently corrected the prescription history content.';

CREATE UNIQUE INDEX IF NOT EXISTS st_dispensing_history_prescription_number_uidx
    ON st_dispensing_history (company_id, prescription_number)
    WHERE prescription_number IS NOT NULL;

CREATE TABLE IF NOT EXISTS dt_company_prescription_counters (
    company_id BIGINT PRIMARY KEY REFERENCES bt_companies(id) ON DELETE CASCADE,
    last_number BIGINT NOT NULL DEFAULT 0 CHECK (last_number >= 0)
);

CREATE TABLE IF NOT EXISTS st_dispensing_history_lines (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    history_id BIGINT NOT NULL REFERENCES st_dispensing_history(id) ON DELETE CASCADE,
    party_type VARCHAR(16) NOT NULL CHECK (party_type IN ('customer', 'anonymous')),
    customer_code VARCHAR(6),
    party_name VARCHAR(260) NOT NULL,
    status_key VARCHAR(80) NOT NULL,
    caregiver_code VARCHAR(6),
    caregiver_name VARCHAR(280) NOT NULL DEFAULT '',
    posology_text VARCHAR(1000) NOT NULL DEFAULT '',
    posology_language_code VARCHAR(2) NOT NULL DEFAULT 'NL' CHECK (posology_language_code IN ('NL', 'FR', 'EN', 'DE')),
    cnk VARCHAR(7) NOT NULL,
    amp_code VARCHAR(80) NOT NULL DEFAULT '',
    ampp_code VARCHAR(80) NOT NULL DEFAULT '',
    product_name_nl VARCHAR(500) NOT NULL,
    product_name_fr VARCHAR(500) NOT NULL DEFAULT '',
    package_display_nl VARCHAR(250) NOT NULL DEFAULT '',
    package_display_fr VARCHAR(250) NOT NULL DEFAULT '',
    quantity INTEGER NOT NULL CHECK (quantity BETWEEN 1 AND 999),
    sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS st_dispensing_history_company_date_idx
    ON st_dispensing_history (company_id, completed_at DESC);
CREATE INDEX IF NOT EXISTS st_dispensing_history_lines_order_idx
    ON st_dispensing_history_lines (history_id, sort_order, id);
CREATE INDEX IF NOT EXISTS st_dispensing_history_lines_customer_idx
    ON st_dispensing_history_lines (customer_code, history_id)
    WHERE customer_code IS NOT NULL;

CREATE TABLE IF NOT EXISTS st_dispensing_history_scans (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    history_id BIGINT NOT NULL,
    party_type VARCHAR(16) NOT NULL CHECK (party_type IN ('customer', 'anonymous')),
    customer_code VARCHAR(6),
    party_name VARCHAR(260) NOT NULL,
    status_key VARCHAR(80) NOT NULL,
    session_prescription_number INTEGER NOT NULL DEFAULT 1,
    prescription_number BIGINT,
    dispensing_line_id BIGINT NOT NULL,
    cnk VARCHAR(7) NOT NULL CHECK (cnk ~ '^[0-9]{7}$'),
    gtin VARCHAR(14) NOT NULL CHECK (gtin ~ '^[0-9]{14}$'),
    lot_number VARCHAR(20) NOT NULL DEFAULT '',
    expires_on DATE,
    serial_number VARCHAR(20) NOT NULL DEFAULT '',
    raw_scan VARCHAR(250) NOT NULL,
    scanned_at TIMESTAMPTZ NOT NULL,
    archived_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, history_id)
        REFERENCES st_dispensing_history(company_id, id) ON DELETE CASCADE,
    CHECK (lot_number <> '' OR expires_on IS NOT NULL OR serial_number <> '')
);
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_history_idx
    ON st_dispensing_history_scans (company_id, history_id, cnk, id);
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_line_idx
    ON st_dispensing_history_scans (company_id, history_id, dispensing_line_id);
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_serial_idx
    ON st_dispensing_history_scans (company_id, gtin, serial_number) WHERE serial_number <> '';
CREATE INDEX IF NOT EXISTS st_dispensing_history_scans_raw_idx
    ON st_dispensing_history_scans (company_id, gtin, raw_scan) WHERE serial_number = '';

CREATE TABLE IF NOT EXISTS dt_posology_templates (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    context_key VARCHAR(16) NOT NULL DEFAULT 'specialty' CHECK (context_key IN ('specialty', 'compounding')),
    cnk VARCHAR(7) CHECK (cnk IS NULL OR cnk ~ '^[0-9]{7}$'),
    language_code VARCHAR(2) NOT NULL CHECK (language_code IN ('NL', 'FR', 'EN', 'DE')),
    posology_text VARCHAR(1000) NOT NULL CHECK (btrim(posology_text) <> ''),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS dt_posology_templates_company_language_idx
    ON dt_posology_templates (company_id, context_key, language_code, id DESC)
    WHERE is_active;
CREATE UNIQUE INDEX IF NOT EXISTS dt_posology_templates_favorite_uidx
    ON dt_posology_templates (company_id, context_key, language_code, posology_text)
    WHERE cnk IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS dt_posology_templates_cnk_language_uidx
    ON dt_posology_templates (company_id, context_key, cnk, language_code)
    WHERE cnk IS NOT NULL;

CREATE TABLE IF NOT EXISTS st_customer_audit_log (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    customer_code VARCHAR(6) NOT NULL,
    entity_type VARCHAR(24) NOT NULL CHECK (entity_type IN ('customer', 'location')),
    action VARCHAR(12) NOT NULL CHECK (action IN ('insert', 'update')),
    changed_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    changed_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    before_data JSONB,
    after_data JSONB NOT NULL,
    FOREIGN KEY (company_id, customer_code) REFERENCES bt_customers(company_id, customer_code) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS st_customer_audit_log_customer_idx
    ON st_customer_audit_log (company_id, customer_code, changed_at DESC);

CREATE TABLE IF NOT EXISTS st_login_history (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT REFERENCES bt_companies(id) ON DELETE RESTRICT,
    user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    session_audit_id UUID NOT NULL,
    event_key VARCHAR(16) NOT NULL CHECK (event_key IN ('login', 'logout')),
    ip_address VARCHAR(64) NOT NULL,
    event_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS st_login_history_company_time_idx
    ON st_login_history (company_id, event_at DESC);
CREATE INDEX IF NOT EXISTS st_login_history_company_user_time_idx
    ON st_login_history (company_id, user_code, event_at DESC);

CREATE TABLE IF NOT EXISTS dt_company_locations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    address_type_list_key VARCHAR(80) NOT NULL DEFAULT 'address_types'
        CHECK (address_type_list_key = 'address_types'),
    address_type_key VARCHAR(80) NOT NULL,
    label VARCHAR(160) NOT NULL DEFAULT '',
    street VARCHAR(160) NOT NULL DEFAULT '',
    house_number VARCHAR(32) NOT NULL DEFAULT '',
    box_number VARCHAR(32) NOT NULL DEFAULT '',
    postal_code VARCHAR(20) NOT NULL DEFAULT '',
    city VARCHAR(100) NOT NULL DEFAULT '',
    country_code CHAR(2) NOT NULL DEFAULT 'BE' CHECK (country_code ~ '^[A-Z]{2}$'),
    address_reference_id TEXT NOT NULL DEFAULT '',
    lambert72_x NUMERIC(12,3),
    lambert72_y NUMERIC(12,3),
    wgs84_latitude NUMERIC(10,7) CONSTRAINT dt_company_locations_wgs84_latitude_range_check
        CHECK (wgs84_latitude IS NULL OR wgs84_latitude BETWEEN -90 AND 90),
    wgs84_longitude NUMERIC(10,7) CONSTRAINT dt_company_locations_wgs84_longitude_range_check
        CHECK (wgs84_longitude IS NULL OR wgs84_longitude BETWEEN -180 AND 180),
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (address_type_list_key, address_type_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_locations_one_primary_per_type_idx
    ON dt_company_locations(company_id, address_type_key) WHERE is_primary AND is_active;
CREATE INDEX IF NOT EXISTS dt_company_locations_lookup_idx
    ON dt_company_locations(company_id, is_active, sort_order, id);

UPDATE ft_roles SET level = 10 WHERE lower(name) = 'beheerder' AND level = 200;
UPDATE ft_roles SET level = 110 WHERE lower(name) = 'apotheker' AND level = 200;
UPDATE ft_roles SET level = 120 WHERE lower(name) = 'medewerker' AND level = 200;
ALTER TABLE bt_users DROP CONSTRAINT IF EXISTS users_approval_status_check;
ALTER TABLE bt_users ADD CONSTRAINT users_approval_status_check
    CHECK (approval_status IN ('pending', 'approved', 'rejected'));

CREATE TABLE IF NOT EXISTS ft_access_ip_allowlist (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT REFERENCES bt_companies(id) ON DELETE CASCADE,
    scope VARCHAR(12) NOT NULL CHECK (scope IN ('admin', 'staff')),
    network INET NOT NULL,
    description VARCHAR(160) NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (scope, network)
);

ALTER TABLE ft_access_ip_allowlist ADD COLUMN IF NOT EXISTS company_id BIGINT
    REFERENCES bt_companies(id) ON DELETE CASCADE;
ALTER TABLE ft_access_ip_allowlist DROP CONSTRAINT IF EXISTS access_ip_allowlist_scope_network_key;
CREATE UNIQUE INDEX IF NOT EXISTS access_ip_allowlist_global_scope_network_idx
    ON ft_access_ip_allowlist (scope, network) WHERE company_id IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS access_ip_allowlist_company_scope_network_idx
    ON ft_access_ip_allowlist (company_id, scope, network) WHERE company_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS st_registration_attempts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    ip_address VARCHAR(64) NOT NULL,
    attempted_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS registration_attempts_lookup_idx
    ON st_registration_attempts (ip_address, attempted_at DESC);

CREATE TABLE IF NOT EXISTS st_login_attempts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL DEFAULT 0 CHECK (company_id >= 0),
    email VARCHAR(254) NOT NULL,
    ip_address VARCHAR(64) NOT NULL,
    attempted_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

ALTER TABLE st_login_attempts ADD COLUMN IF NOT EXISTS company_id BIGINT NOT NULL DEFAULT 0;
ALTER TABLE st_login_attempts DROP CONSTRAINT IF EXISTS login_attempts_company_id_check;
ALTER TABLE st_login_attempts ADD CONSTRAINT login_attempts_company_id_check CHECK (company_id >= 0);

CREATE TABLE IF NOT EXISTS ft_substitutions (
    "key" VARCHAR(120) NOT NULL,
    "value" TEXT NOT NULL,
    code VARCHAR(8) NOT NULL,
    company_id BIGINT NOT NULL DEFAULT 0 CHECK (company_id >= 0),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY ("key", code)
);

ALTER TABLE ft_substitutions ADD COLUMN IF NOT EXISTS company_id BIGINT NOT NULL DEFAULT 0;
ALTER TABLE ft_substitutions DROP CONSTRAINT IF EXISTS substitutions_pkey;
ALTER TABLE ft_substitutions ADD CONSTRAINT substitutions_pkey PRIMARY KEY (company_id, "key", code);
ALTER TABLE ft_substitutions DROP CONSTRAINT IF EXISTS substitutions_company_id_check;
ALTER TABLE ft_substitutions ADD CONSTRAINT substitutions_company_id_check CHECK (company_id >= 0);

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'dd_varia_root_compounding_units', 'Eenheden voor magistrale bereidingen', 'NL'),
    (0, 'dd_varia_root_compounding_units', 'Unités pour préparations magistrales', 'FR'),
    (0, 'dd_varia_root_compounding_units', 'Units for magistral preparations', 'EN'),
    (0, 'dd_varia_root_compounding_units', 'Einheiten für magistrale Zubereitungen', 'DE'),
    (0, 'compounding_unit_gr', 'gr', 'NL'),
    (0, 'compounding_unit_gr', 'gr', 'FR'),
    (0, 'compounding_unit_gr', 'gr', 'EN'),
    (0, 'compounding_unit_gr', 'gr', 'DE'),
    (0, 'compounding_unit_mg', 'mg', 'NL'),
    (0, 'compounding_unit_mg', 'mg', 'FR'),
    (0, 'compounding_unit_mg', 'mg', 'EN'),
    (0, 'compounding_unit_mg', 'mg', 'DE'),
    (0, 'compounding_unit_cc', 'cc', 'NL'),
    (0, 'compounding_unit_cc', 'cc', 'FR'),
    (0, 'compounding_unit_cc', 'cc', 'EN'),
    (0, 'compounding_unit_cc', 'cc', 'DE'),
    (0, 'compounding_unit_ml', 'ml', 'NL'),
    (0, 'compounding_unit_ml', 'ml', 'FR'),
    (0, 'compounding_unit_ml', 'ml', 'EN'),
    (0, 'compounding_unit_ml', 'ml', 'DE'),
    (0, 'compounding_unit_kg', 'kg', 'NL'),
    (0, 'compounding_unit_kg', 'kg', 'FR'),
    (0, 'compounding_unit_kg', 'kg', 'EN'),
    (0, 'compounding_unit_kg', 'kg', 'DE'),
    (0, 'compounding_unit_ie', 'IE', 'NL'),
    (0, 'compounding_unit_ie', 'IE', 'FR'),
    (0, 'compounding_unit_ie', 'IE', 'EN'),
    (0, 'compounding_unit_ie', 'IE', 'DE'),
    (0, 'compounding_unit_kie', 'kIE', 'NL'),
    (0, 'compounding_unit_kie', 'kIE', 'FR'),
    (0, 'compounding_unit_kie', 'kIE', 'EN'),
    (0, 'compounding_unit_kie', 'kIE', 'DE'),
    (0, 'dd_varia_root_contact_types', 'Contactkanalen', 'NL'),
    (0, 'dd_varia_root_contact_types', 'Canaux de contact', 'FR'),
    (0, 'dd_varia_root_contact_types', 'Contact channels', 'EN'),
    (0, 'dd_varia_root_contact_types', 'Kontaktkanäle', 'DE'),
    (0, 'dd_varia_root_address_types', 'Adressoorten', 'NL'),
    (0, 'dd_varia_root_address_types', 'Types d’adresse', 'FR'),
    (0, 'dd_varia_root_address_types', 'Address types', 'EN'),
    (0, 'dd_varia_root_address_types', 'Adressarten', 'DE'),
    (0, 'contact_type_email', 'E-mail', 'NL'),
    (0, 'contact_type_email', 'E-mail', 'FR'),
    (0, 'contact_type_email', 'Email', 'EN'),
    (0, 'contact_type_email', 'E-Mail', 'DE'),
    (0, 'contact_type_phone', 'Telefoon', 'NL'),
    (0, 'contact_type_phone', 'Téléphone', 'FR'),
    (0, 'contact_type_phone', 'Telephone', 'EN'),
    (0, 'contact_type_phone', 'Telefon', 'DE'),
    (0, 'contact_type_mobile', 'Gsm', 'NL'),
    (0, 'contact_type_mobile', 'Mobile', 'FR'),
    (0, 'contact_type_mobile', 'Mobile', 'EN'),
    (0, 'contact_type_mobile', 'Mobiltelefon', 'DE'),
    (0, 'contact_type_fax', 'Fax', 'NL'),
    (0, 'contact_type_fax', 'Fax', 'FR'),
    (0, 'contact_type_fax', 'Fax', 'EN'),
    (0, 'contact_type_fax', 'Fax', 'DE'),
    (0, 'contact_type_website', 'Website', 'NL'),
    (0, 'contact_type_website', 'Site web', 'FR'),
    (0, 'contact_type_website', 'Website', 'EN'),
    (0, 'contact_type_website', 'Webseite', 'DE'),
    (0, 'contact_type_facebook', 'Facebook', 'NL'),
    (0, 'contact_type_facebook', 'Facebook', 'FR'),
    (0, 'contact_type_facebook', 'Facebook', 'EN'),
    (0, 'contact_type_facebook', 'Facebook', 'DE'),
    (0, 'contact_type_linkedin', 'LinkedIn', 'NL'),
    (0, 'contact_type_linkedin', 'LinkedIn', 'FR'),
    (0, 'contact_type_linkedin', 'LinkedIn', 'EN'),
    (0, 'contact_type_linkedin', 'LinkedIn', 'DE'),
    (0, 'contact_type_whatsapp', 'WhatsApp', 'NL'),
    (0, 'contact_type_whatsapp', 'WhatsApp', 'FR'),
    (0, 'contact_type_whatsapp', 'WhatsApp', 'EN'),
    (0, 'contact_type_whatsapp', 'WhatsApp', 'DE'),
    (0, 'contact_type_other', 'Overig contact', 'NL'),
    (0, 'contact_type_other', 'Autre contact', 'FR'),
    (0, 'contact_type_other', 'Other contact', 'EN'),
    (0, 'contact_type_other', 'Sonstiger Kontakt', 'DE'),
    (0, 'address_type_residential', 'Woonadres', 'NL'),
    (0, 'address_type_residential', 'Adresse résidentielle', 'FR'),
    (0, 'address_type_residential', 'Residential address', 'EN'),
    (0, 'address_type_residential', 'Wohnadresse', 'DE'),
    (0, 'address_type_postal', 'Postadres', 'NL'),
    (0, 'address_type_postal', 'Adresse postale', 'FR'),
    (0, 'address_type_postal', 'Postal address', 'EN'),
    (0, 'address_type_postal', 'Postanschrift', 'DE'),
    (0, 'address_type_headquarters', 'Hoofdzetel', 'NL'),
    (0, 'address_type_headquarters', 'Siège social', 'FR'),
    (0, 'address_type_headquarters', 'Head office', 'EN'),
    (0, 'address_type_headquarters', 'Hauptsitz', 'DE'),
    (0, 'address_type_branch', 'Vestiging', 'NL'),
    (0, 'address_type_branch', 'Établissement', 'FR'),
    (0, 'address_type_branch', 'Branch', 'EN'),
    (0, 'address_type_branch', 'Niederlassung', 'DE'),
    (0, 'address_type_delivery', 'Afleveradres', 'NL'),
    (0, 'address_type_delivery', 'Adresse de livraison', 'FR'),
    (0, 'address_type_delivery', 'Delivery address', 'EN'),
    (0, 'address_type_delivery', 'Lieferadresse', 'DE'),
    (0, 'address_type_billing', 'Facturatieadres', 'NL'),
    (0, 'address_type_billing', 'Adresse de facturation', 'FR'),
    (0, 'address_type_billing', 'Billing address', 'EN'),
    (0, 'address_type_billing', 'Rechnungsadresse', 'DE'),
    (0, 'address_type_other', 'Ander adres', 'NL'),
    (0, 'address_type_other', 'Autre adresse', 'FR'),
    (0, 'address_type_other', 'Other address', 'EN'),
    (0, 'address_type_other', 'Sonstige Adresse', 'DE')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'dispense_stock', 'Bestelrol', 'NL'),
    (0, 'dispense_stock', 'Stock', 'FR'),
    (0, 'dispense_stock', 'Stock', 'EN'),
    (0, 'dispense_stock', 'Lagerbestand', 'DE')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

INSERT INTO ft_substitutions (company_id, "key", "value", code, updated_at)
SELECT company_id, "key", "value", upper(code), updated_at
FROM ft_substitutions
WHERE code <> upper(code)
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = EXCLUDED.updated_at;
DELETE FROM ft_substitutions WHERE code <> upper(code);

DROP INDEX IF EXISTS login_attempts_lookup_idx;
CREATE INDEX IF NOT EXISTS login_attempts_company_lookup_idx
    ON st_login_attempts (company_id, email, ip_address, attempted_at DESC);

CREATE TABLE IF NOT EXISTS st_kbo_lookup_attempts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    enterprise_number VARCHAR(16) NOT NULL,
    request_type VARCHAR(40) NOT NULL DEFAULT 'read_enterprise',
    requested_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    requested_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS kbo_lookup_attempts_requested_at_idx
    ON st_kbo_lookup_attempts (requested_at DESC);
ALTER TABLE st_kbo_lookup_attempts ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS kbo_lookup_attempts_platform_only ON st_kbo_lookup_attempts;
CREATE POLICY kbo_lookup_attempts_platform_only ON st_kbo_lookup_attempts
    FOR ALL USING (current_setting('grompil.platform_operator', true) = 'true')
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true');

INSERT INTO ft_roles (name, description, permissions, is_system)
SELECT seed.name, seed.description, seed.permissions::jsonb, seed.is_system
FROM (VALUES
    (
        'Beheerder',
        'Gebruikers en rollen beheren.',
        '["users.manage", "roles.manage", "translations.manage"]',
        TRUE
    ),
    ('Apotheker', 'Apotheker.', '["pharmacy.dispense"]', TRUE),
    ('Medewerker', 'Medewerker.', '[]', TRUE),
    ('Publiek', 'Publieke klant.', '[]', TRUE)
 ) AS seed(name, description, permissions, is_system)
WHERE NOT EXISTS (
    SELECT 1 FROM ft_roles AS existing WHERE lower(existing.name) = lower(seed.name)
)
ON CONFLICT (name) DO NOTHING;

UPDATE ft_roles
SET is_system = TRUE, updated_at = now()
WHERE lower(name) IN ('beheerder', 'apotheker', 'medewerker', 'publiek')
  AND is_system = FALSE;

UPDATE ft_roles SET level = 10 WHERE lower(name) = 'beheerder' AND level = 200;
UPDATE ft_roles SET level = 110 WHERE lower(name) = 'apotheker' AND level = 200;
UPDATE ft_roles SET level = 120 WHERE lower(name) = 'medewerker' AND level = 200;
UPDATE ft_roles
SET permissions = permissions || '["translations.manage"]'::jsonb
WHERE lower(name) = 'beheerder' AND NOT (permissions ? 'translations.manage');
UPDATE ft_roles
SET permissions = permissions || '["companies.manage"]'::jsonb
WHERE lower(name) = 'beheerder' AND NOT (permissions ? 'companies.manage');
UPDATE ft_roles
SET permissions = permissions || '["pharmacy.dispense"]'::jsonb
WHERE lower(name) = 'apotheker' AND NOT (permissions ? 'pharmacy.dispense');
UPDATE ct_company_roles
SET permissions = '["company.users.manage", "company.roles.manage", "company.settings.manage", "company.products.manage", "company.translations.manage", "pharmacy.dispense", "pharmacy.compounding"]'::jsonb,
    is_system = TRUE,
    updated_at = now()
WHERE lower(name) = 'beheerder';

INSERT INTO ct_company_roles (company_id, name, description, level, permissions, is_system)
SELECT c.id, r.name, r.description, r.level,
       CASE WHEN lower(r.name) = 'beheerder'
            THEN '["company.users.manage", "company.roles.manage", "company.settings.manage", "company.products.manage", "company.translations.manage", "pharmacy.dispense", "pharmacy.compounding"]'::jsonb
            ELSE '[]'::jsonb
       END,
       lower(r.name) = 'beheerder'
FROM bt_companies AS c
JOIN ft_roles AS r ON lower(r.name) IN ('beheerder', 'medewerker', 'publiek')
ON CONFLICT (company_id, name) DO NOTHING;

UPDATE ct_company_roles
SET permissions = '["company.users.manage", "company.roles.manage", "company.settings.manage", "company.products.manage", "company.translations.manage", "pharmacy.dispense", "pharmacy.compounding"]'::jsonb,
    is_system = TRUE,
    updated_at = now()
WHERE lower(name) = 'beheerder';

-- The one-time conversion of legacy global company memberships is handled by
-- its historical migration before this user_code-based schema is applied.

CREATE INDEX IF NOT EXISTS users_customer_name_prefix_idx
    ON bt_users (company_id, lower(display_name) text_pattern_ops) WHERE company_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS users_customer_acronym_prefix_idx
    ON bt_users (company_id, lower(acronym) text_pattern_ops)
    WHERE company_id IS NOT NULL AND acronym IS NOT NULL AND acronym <> '';
CREATE UNIQUE INDEX IF NOT EXISTS users_company_acronym_unique_idx
    ON bt_users (company_id, lower(acronym))
    WHERE company_id IS NOT NULL AND acronym IS NOT NULL AND acronym <> '';
CREATE UNIQUE INDEX IF NOT EXISTS users_global_acronym_unique_idx
    ON bt_users (lower(acronym))
    WHERE company_id IS NULL AND acronym IS NOT NULL AND acronym <> '';

ALTER TABLE ct_company_users DROP CONSTRAINT IF EXISTS company_users_user_same_company_fk;
ALTER TABLE ct_company_users ADD CONSTRAINT company_users_user_same_company_fk
    FOREIGN KEY (company_id, user_code) REFERENCES bt_users (company_id, user_code) ON DELETE CASCADE;

-- Migrate the previous global role link once, then remove that legacy column.
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public'
          AND table_name = 'ct_company_users'
          AND column_name = 'role_id'
    ) THEN
        EXECUTE $migration$
            UPDATE ct_company_users AS cu
            SET company_role_id = cr.id
            FROM ft_roles AS r, company_roles AS cr
            WHERE cu.company_role_id IS NULL
              AND cu.role_id = r.id
              AND cr.company_id = cu.company_id
              AND cr.name = r.name
        $migration$;
    END IF;
END
$$;

ALTER TABLE ct_company_users ALTER COLUMN company_role_id SET NOT NULL;
ALTER TABLE ct_company_users DROP COLUMN IF EXISTS role_id;
CREATE INDEX IF NOT EXISTS company_roles_company_level_idx
    ON ct_company_roles (company_id, level);

ALTER TABLE bt_companies ENABLE ROW LEVEL SECURITY;
ALTER TABLE ct_company_domains ENABLE ROW LEVEL SECURITY;
ALTER TABLE ct_company_roles ENABLE ROW LEVEL SECURITY;
ALTER TABLE ct_company_users ENABLE ROW LEVEL SECURITY;
ALTER TABLE ct_company_navigation_preferences ENABLE ROW LEVEL SECURITY;
ALTER TABLE ct_company_preferences ENABLE ROW LEVEL SECURITY;
ALTER TABLE ft_platform_navigation_preferences ENABLE ROW LEVEL SECURITY;
ALTER TABLE ft_platform_system_settings ENABLE ROW LEVEL SECURITY;
ALTER TABLE ft_dd_varia ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_company_contacts ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_company_locations ENABLE ROW LEVEL SECURITY;
ALTER TABLE ft_access_ip_allowlist ENABLE ROW LEVEL SECURITY;
ALTER TABLE ct_company_pages ENABLE ROW LEVEL SECURITY;
ALTER TABLE ft_substitutions ENABLE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS substitutions_visible_to_scope ON ft_substitutions;
CREATE POLICY substitutions_visible_to_scope ON ft_substitutions
    FOR SELECT USING (
        company_id = 0
        OR company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS substitutions_write_to_scope ON ft_substitutions;
CREATE POLICY substitutions_write_to_scope ON ft_substitutions
    FOR ALL USING (
        (company_id = 0 AND current_setting('grompil.platform_operator', true) = 'true')
        OR company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        (company_id = 0 AND current_setting('grompil.platform_operator', true) = 'true')
        OR company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );

DROP POLICY IF EXISTS companies_visible_to_public_members_or_platform ON bt_companies;
CREATE POLICY companies_visible_to_public_members_or_platform ON bt_companies
    FOR SELECT USING (
        (is_active AND is_public)
        OR id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR id IN (
            SELECT cu.company_id FROM ct_company_users AS cu
            WHERE cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        )
        OR (is_active AND current_setting('grompil.company_login_lookup', true) = 'true')
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS companies_platform_write ON bt_companies;
CREATE POLICY companies_platform_write ON bt_companies
    FOR ALL USING (current_setting('grompil.platform_operator', true) = 'true')
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true');
DROP POLICY IF EXISTS companies_company_settings_update ON bt_companies;
CREATE POLICY companies_company_settings_update ON bt_companies
    FOR UPDATE USING (
        id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM ct_company_users AS cu
            JOIN ct_company_roles AS cr ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
            WHERE cu.company_id = bt_companies.id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
              AND cr.level > 0 AND cr.level < 100
              AND cr.permissions ? 'company.settings.manage'
        )
    )
    WITH CHECK (
        id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM ct_company_users AS cu
            JOIN ct_company_roles AS cr ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
            WHERE cu.company_id = bt_companies.id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
              AND cr.level > 0 AND cr.level < 100
              AND cr.permissions ? 'company.settings.manage'
        )
    );

DROP POLICY IF EXISTS company_domains_verified_read ON ct_company_domains;
CREATE POLICY company_domains_verified_read ON ct_company_domains
    FOR SELECT USING (
        (is_active AND is_verified)
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS company_domains_platform_write ON ct_company_domains;
CREATE POLICY company_domains_platform_write ON ct_company_domains
    FOR ALL USING (current_setting('grompil.platform_operator', true) = 'true')
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true');

DROP POLICY IF EXISTS company_pages_public_read ON ct_company_pages;
CREATE POLICY company_pages_public_read ON ct_company_pages
    FOR SELECT USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR company_id IN (SELECT id FROM bt_companies WHERE is_active AND is_public)
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS company_pages_tenant_or_platform_write ON ct_company_pages;
CREATE POLICY company_pages_tenant_or_platform_write ON ct_company_pages
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );

DROP POLICY IF EXISTS company_roles_visible_to_member_or_platform ON ct_company_roles;
CREATE POLICY company_roles_visible_to_member_or_platform ON ct_company_roles
    FOR SELECT USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR company_id IN (
            SELECT cu.company_id FROM ct_company_users AS cu
            WHERE cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        )
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS company_roles_member_or_platform_write ON ct_company_roles;
CREATE POLICY company_roles_member_or_platform_write ON ct_company_roles
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );

DROP POLICY IF EXISTS company_users_self_read ON ct_company_users;
CREATE POLICY company_users_self_read ON ct_company_users
    FOR SELECT USING (
        user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );
DROP POLICY IF EXISTS company_users_tenant_or_platform ON ct_company_users;
CREATE POLICY company_users_tenant_or_platform ON ct_company_users
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );

DROP POLICY IF EXISTS company_navigation_preferences_read ON ct_company_navigation_preferences;
CREATE POLICY company_navigation_preferences_read ON ct_company_navigation_preferences
    FOR SELECT USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (
            current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (
                SELECT 1 FROM ct_company_users AS cu
                WHERE cu.company_id = ct_company_navigation_preferences.company_id
                  AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  AND cu.is_active AND cu.approval_status = 'approved'
            )
        )
    );

DROP POLICY IF EXISTS company_preferences_read ON ct_company_preferences;
CREATE POLICY company_preferences_read ON ct_company_preferences
    FOR SELECT USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS company_preferences_admin_write ON ct_company_preferences;
CREATE POLICY company_preferences_admin_write ON ct_company_preferences
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (
            current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (
                SELECT 1 FROM ct_company_users AS cu
                JOIN ct_company_roles AS cr
                  ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
                WHERE cu.company_id = ct_company_preferences.company_id
                  AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  AND cu.is_active AND cu.approval_status = 'approved'
                  AND cr.level > 0 AND cr.level < 100
                  AND cr.permissions ? 'company.settings.manage'
            )
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (
            current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (
                SELECT 1 FROM ct_company_users AS cu
                JOIN ct_company_roles AS cr
                  ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
                WHERE cu.company_id = ct_company_preferences.company_id
                  AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  AND cu.is_active AND cu.approval_status = 'approved'
                  AND cr.level > 0 AND cr.level < 100
                  AND cr.permissions ? 'company.settings.manage'
            )
        )
    );

DROP POLICY IF EXISTS platform_navigation_preferences_read ON ft_platform_navigation_preferences;
CREATE POLICY platform_navigation_preferences_read ON ft_platform_navigation_preferences
    FOR SELECT USING (true);
DROP POLICY IF EXISTS platform_navigation_preferences_admin_write ON ft_platform_navigation_preferences;
CREATE POLICY platform_navigation_preferences_admin_write ON ft_platform_navigation_preferences
    FOR ALL USING (current_setting('grompil.platform_operator', true) = 'true')
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true');
DROP POLICY IF EXISTS platform_system_settings_read ON ft_platform_system_settings;
CREATE POLICY platform_system_settings_read ON ft_platform_system_settings
    FOR SELECT USING (true);
DROP POLICY IF EXISTS platform_system_settings_admin_write ON ft_platform_system_settings;
CREATE POLICY platform_system_settings_admin_write ON ft_platform_system_settings
    FOR ALL USING (current_setting('grompil.platform_operator', true) = 'true')
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true');
DROP POLICY IF EXISTS dd_varia_visible_active_or_platform ON ft_dd_varia;
CREATE POLICY dd_varia_visible_active_or_platform ON ft_dd_varia
    FOR SELECT USING (
        is_active OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS dd_varia_platform_write ON ft_dd_varia;
CREATE POLICY dd_varia_platform_write ON ft_dd_varia
    FOR ALL USING (current_setting('grompil.platform_operator', true) = 'true')
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true');

DROP POLICY IF EXISTS dt_company_contacts_scope ON dt_company_contacts;
CREATE POLICY dt_company_contacts_scope ON dt_company_contacts
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR (is_public AND company_id IN (SELECT id FROM bt_companies WHERE is_active AND is_public))
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );

DROP POLICY IF EXISTS dt_company_locations_scope ON dt_company_locations;
CREATE POLICY dt_company_locations_scope ON dt_company_locations
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR (is_public AND company_id IN (SELECT id FROM bt_companies WHERE is_active AND is_public))
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR current_setting('grompil.platform_operator', true) = 'true'
    );
DROP POLICY IF EXISTS company_navigation_preferences_admin_write ON ct_company_navigation_preferences;
CREATE POLICY company_navigation_preferences_admin_write ON ct_company_navigation_preferences
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (
            current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (
                SELECT 1 FROM ct_company_users AS cu
                JOIN ct_company_roles AS cr
                  ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
                WHERE cu.company_id = ct_company_navigation_preferences.company_id
                  AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  AND cu.is_active AND cu.approval_status = 'approved'
                  AND cr.level > 0 AND cr.level < 100
                  AND cr.permissions ? 'company.settings.manage'
            )
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (
            current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (
                SELECT 1 FROM ct_company_users AS cu
                JOIN ct_company_roles AS cr
                  ON cr.company_id = cu.company_id AND cr.id = cu.company_role_id
                WHERE cu.company_id = ct_company_navigation_preferences.company_id
                  AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  AND cu.is_active AND cu.approval_status = 'approved'
                  AND cr.level > 0 AND cr.level < 100
                  AND cr.permissions ? 'company.settings.manage'
            )
        )
    );

DROP POLICY IF EXISTS access_ip_allowlist_tenant_or_platform ON ft_access_ip_allowlist;
CREATE POLICY access_ip_allowlist_tenant_or_platform ON ft_access_ip_allowlist
    FOR ALL USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR current_setting('grompil.platform_operator', true) = 'true'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        OR (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR current_setting('grompil.platform_operator', true) = 'true'
    );

-- Platform MFA credentials and one-time recovery codes.
CREATE TABLE IF NOT EXISTS st_platform_totp_credentials (
    user_code VARCHAR(6) PRIMARY KEY REFERENCES bt_users(user_code) ON DELETE CASCADE,
    secret_ciphertext TEXT NOT NULL,
    enabled_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (secret_ciphertext <> '')
);

CREATE TABLE IF NOT EXISTS st_platform_totp_recovery_codes (
    user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE CASCADE,
    customer_code VARCHAR(6),
    code_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    used_at TIMESTAMPTZ,
    PRIMARY KEY (user_code, code_hash)
);

ALTER TABLE st_platform_totp_credentials ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS platform_totp_credentials_platform_only ON st_platform_totp_credentials;
CREATE POLICY platform_totp_credentials_platform_only ON st_platform_totp_credentials
    FOR ALL
    USING (
        current_setting('grompil.platform_operator', true) = 'true'
        OR user_code = NULLIF(current_setting('grompil.user_code', true), '')
    )
    WITH CHECK (
        current_setting('grompil.platform_operator', true) = 'true'
        OR user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );

ALTER TABLE st_platform_totp_recovery_codes ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS platform_totp_recovery_codes_platform_only ON st_platform_totp_recovery_codes;
CREATE POLICY platform_totp_recovery_codes_platform_only ON st_platform_totp_recovery_codes
    FOR ALL
    USING (
        current_setting('grompil.platform_operator', true) = 'true'
        OR user_code = NULLIF(current_setting('grompil.user_code', true), '')
    )
    WITH CHECK (
        current_setting('grompil.platform_operator', true) = 'true'
        OR user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );

-- Password reset support.
ALTER TABLE bt_users ADD COLUMN IF NOT EXISTS auth_version BIGINT NOT NULL DEFAULT 0 CHECK (auth_version >= 0);

CREATE TABLE IF NOT EXISTS st_password_reset_tokens (
---    token_hash CHAR(64) PRIMARY KEY CHECK (token_hash ~ '^[a-f0-9]{64}),
	token_hash CHAR(64) PRIMARY KEY CHECK (token_hash ~ '^[a-f0-9]{64}$'),
    user_code VARCHAR(6) NOT NULL UNIQUE REFERENCES bt_users(user_code) ON DELETE CASCADE,
    company_id BIGINT REFERENCES bt_companies(id) ON DELETE CASCADE,
    password_hash_at_issue VARCHAR(255) NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS password_reset_tokens_expiry_idx ON st_password_reset_tokens (expires_at);

CREATE TABLE IF NOT EXISTS st_remember_me_tokens (
    selector CHAR(32) PRIMARY KEY CHECK (selector ~ '^[a-f0-9]{32}$'),
    token_hash CHAR(64) NOT NULL CHECK (token_hash ~ '^[a-f0-9]{64}$'),
    user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE CASCADE,
    auth_version BIGINT NOT NULL CHECK (auth_version >= 0),
    active_company_id BIGINT REFERENCES bt_companies(id) ON DELETE CASCADE,
    platform_mfa_verified BOOLEAN NOT NULL DEFAULT FALSE,
    company_mfa_verified BOOLEAN NOT NULL DEFAULT FALSE,
    company_mfa_company_id BIGINT REFERENCES bt_companies(id) ON DELETE CASCADE,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS st_remember_me_tokens_user_idx ON st_remember_me_tokens (user_code);
CREATE INDEX IF NOT EXISTS st_remember_me_tokens_expiry_idx ON st_remember_me_tokens (expires_at);

DO $$
DECLARE
    app_role TEXT;
BEGIN
    FOR app_role IN
        SELECT rolname FROM pg_roles
        WHERE rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    LOOP
        EXECUTE format('GRANT SELECT, INSERT, DELETE ON st_remember_me_tokens TO %I', app_role);
    END LOOP;
END;
$$;

CREATE TABLE IF NOT EXISTS st_password_reset_attempts (
    company_id BIGINT NOT NULL DEFAULT 0 CHECK (company_id >= 0),
    identifier_hash CHAR(64) NOT NULL,
    ip_address VARCHAR(64) NOT NULL,
    attempted_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS password_reset_attempts_ip_idx ON st_password_reset_attempts (ip_address, attempted_at);
CREATE INDEX IF NOT EXISTS password_reset_attempts_identifier_idx ON st_password_reset_attempts (company_id, identifier_hash, attempted_at);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM bt_users WHERE user_code IS NULL) THEN
        ALTER TABLE bt_users ALTER COLUMN user_code SET NOT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM bt_users
        WHERE user_code IS NOT NULL
          AND (user_code !~ '^[A-Z0-9]{6}$'
               OR length(regexp_replace(user_code, '[A-Z]', '', 'g')) <> 3
               OR length(regexp_replace(user_code, '[0-9]', '', 'g')) <> 3)
    ) THEN
        ALTER TABLE bt_users VALIDATE CONSTRAINT users_user_code_format_check;
    END IF;
END;
$$;

-- Once every existing account has its final user_code, prevent changing the
-- relational identity or physically deleting the account. Deactivate instead.
CREATE OR REPLACE FUNCTION grompil_protect_user_identity()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'User accounts cannot be deleted; set is_active = false instead.'
            USING ERRCODE = '55000';
    END IF;
    IF NEW.user_code IS DISTINCT FROM OLD.user_code THEN
        RAISE EXCEPTION 'users.user_code is immutable after account creation.'
            USING ERRCODE = '55000';
    END IF;
    RETURN NEW;
END;
$$;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM bt_users
        WHERE user_code IS NULL
           OR user_code !~ '^[A-Z0-9]{6}$'
           OR length(regexp_replace(user_code, '[A-Z]', '', 'g')) <> 3
           OR length(regexp_replace(user_code, '[0-9]', '', 'g')) <> 3
    ) THEN
        EXECUTE 'DROP TRIGGER IF EXISTS users_user_code_immutable ON bt_users';
        EXECUTE 'CREATE TRIGGER users_user_code_immutable BEFORE UPDATE OF user_code ON bt_users '
             || 'FOR EACH ROW EXECUTE FUNCTION grompil_protect_user_identity()';
        EXECUTE 'DROP TRIGGER IF EXISTS users_delete_forbidden ON bt_users';
        EXECUTE 'CREATE TRIGGER users_delete_forbidden BEFORE DELETE ON bt_users '
             || 'FOR EACH ROW EXECUTE FUNCTION grompil_protect_user_identity()';
    END IF;
END;
$$;

CREATE OR REPLACE FUNCTION grompil_protect_customer_identity()
RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Customer records cannot be deleted; set is_active = false instead.' USING ERRCODE = '55000';
    END IF;
    IF NEW.customer_code IS DISTINCT FROM OLD.customer_code OR NEW.company_id IS DISTINCT FROM OLD.company_id THEN
        RAISE EXCEPTION 'Customer code and company are immutable after creation.' USING ERRCODE = '55000';
    END IF;
    RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS bt_customers_identity_guard ON bt_customers;
CREATE TRIGGER bt_customers_identity_guard BEFORE UPDATE OR DELETE ON bt_customers
    FOR EACH ROW EXECUTE FUNCTION grompil_protect_customer_identity();

CREATE OR REPLACE FUNCTION grompil_audit_customer_change()
RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    actor_code VARCHAR(6);
    row_data JSONB;
BEGIN
    actor_code := NULLIF(current_setting('grompil.user_code', true), '');
    IF actor_code IS NULL THEN
        RAISE EXCEPTION 'Customer changes require an authenticated user context.' USING ERRCODE = '42501';
    END IF;
    row_data := CASE WHEN TG_OP = 'DELETE' THEN to_jsonb(OLD) ELSE to_jsonb(NEW) END;
    INSERT INTO st_customer_audit_log (
        company_id, customer_code, entity_type, action, changed_by_user_code, before_data, after_data
    ) VALUES (
        (row_data->>'company_id')::BIGINT,
        row_data->>'customer_code',
        CASE WHEN TG_TABLE_NAME = 'bt_customers' THEN 'customer' ELSE 'location' END,
        lower(TG_OP), actor_code,
        CASE WHEN TG_OP = 'UPDATE' THEN to_jsonb(OLD) ELSE NULL END,
        row_data
    );
    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS bt_customers_audit ON bt_customers;
CREATE TRIGGER bt_customers_audit AFTER INSERT OR UPDATE ON bt_customers
    FOR EACH ROW EXECUTE FUNCTION grompil_audit_customer_change();
DROP TRIGGER IF EXISTS dt_customer_locations_audit ON dt_customer_locations;
CREATE TRIGGER dt_customer_locations_audit AFTER INSERT OR UPDATE ON dt_customer_locations
    FOR EACH ROW EXECUTE FUNCTION grompil_audit_customer_change();

ALTER TABLE bt_customers ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_customer_locations ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_customer_identifiers ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_customer_reimbursement_profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_customer_tariff_attestations ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_dispensing_sessions ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_dispensing_parties ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_dispensing_lines ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_dispensing_line_scans ENABLE ROW LEVEL SECURITY;
ALTER TABLE st_dispensing_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE st_dispensing_history_lines ENABLE ROW LEVEL SECURITY;
ALTER TABLE st_dispensing_history_scans ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_posology_templates ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_company_prescription_counters ENABLE ROW LEVEL SECURITY;
ALTER TABLE st_customer_audit_log ENABLE ROW LEVEL SECURITY;
ALTER TABLE st_login_history ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS bt_customers_company_scope ON bt_customers;
CREATE POLICY bt_customers_company_scope ON bt_customers FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = bt_customers.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = bt_customers.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS dt_customer_locations_company_scope ON dt_customer_locations;
CREATE POLICY dt_customer_locations_company_scope ON dt_customer_locations FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_locations.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_locations.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS dt_customer_identifiers_company_scope ON dt_customer_identifiers;
CREATE POLICY dt_customer_identifiers_company_scope ON dt_customer_identifiers FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_identifiers.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_identifiers.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS dt_customer_reimbursement_profiles_company_scope ON dt_customer_reimbursement_profiles;
CREATE POLICY dt_customer_reimbursement_profiles_company_scope ON dt_customer_reimbursement_profiles FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_reimbursement_profiles.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_reimbursement_profiles.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS dt_customer_tariff_attestations_company_scope ON dt_customer_tariff_attestations;
CREATE POLICY dt_customer_tariff_attestations_company_scope ON dt_customer_tariff_attestations FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_tariff_attestations.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_customer_tariff_attestations.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS dt_dispensing_sessions_owner_scope ON dt_dispensing_sessions;
CREATE POLICY dt_dispensing_sessions_owner_scope ON dt_dispensing_sessions FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
        AND state = 'open'
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );

DROP POLICY IF EXISTS dt_dispensing_sessions_company_lock_admin_read ON dt_dispensing_sessions;
CREATE POLICY dt_dispensing_sessions_company_lock_admin_read ON dt_dispensing_sessions
    FOR SELECT
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND state = 'open'
        AND source_history_id IS NOT NULL
        AND EXISTS (
            SELECT 1
            FROM ct_company_users cu
            JOIN ct_company_roles cr
              ON cr.company_id = cu.company_id
             AND cr.id = cu.company_role_id
            WHERE cu.company_id = dt_dispensing_sessions.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active
              AND cu.approval_status = 'approved'
              AND cr.permissions ? 'company.settings.manage'
        )
    );

DROP POLICY IF EXISTS dt_dispensing_sessions_company_lock_admin_clear ON dt_dispensing_sessions;
CREATE POLICY dt_dispensing_sessions_company_lock_admin_clear ON dt_dispensing_sessions
    FOR UPDATE
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND state = 'open'
        AND source_history_id IS NOT NULL
        AND updated_at <= now() - interval '15 minutes'
        AND EXISTS (
            SELECT 1
            FROM ct_company_users cu
            JOIN ct_company_roles cr
              ON cr.company_id = cu.company_id
             AND cr.id = cu.company_role_id
            WHERE cu.company_id = dt_dispensing_sessions.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active
              AND cu.approval_status = 'approved'
              AND cr.permissions ? 'company.settings.manage'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND state = 'cancelled'
        AND source_history_id IS NOT NULL
        AND lock_cleared_at IS NOT NULL
        AND lock_cleared_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );

DROP POLICY IF EXISTS dt_dispensing_parties_owner_scope ON dt_dispensing_parties;
CREATE POLICY dt_dispensing_parties_owner_scope ON dt_dispensing_parties FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_parties.dispensing_session_id
              AND session.company_id = dt_dispensing_parties.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_parties.dispensing_session_id
              AND session.company_id = dt_dispensing_parties.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    );

DROP POLICY IF EXISTS dt_dispensing_lines_owner_scope ON dt_dispensing_lines;
CREATE POLICY dt_dispensing_lines_owner_scope ON dt_dispensing_lines FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_lines.dispensing_session_id
              AND session.company_id = dt_dispensing_lines.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_lines.dispensing_session_id
              AND session.company_id = dt_dispensing_lines.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    );
DROP POLICY IF EXISTS dt_dispensing_line_scans_owner_scope ON dt_dispensing_line_scans;
DROP POLICY IF EXISTS dt_dispensing_line_scans_company_duplicate_read ON dt_dispensing_line_scans;
CREATE POLICY dt_dispensing_line_scans_owner_scope ON dt_dispensing_line_scans FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_line_scans.dispensing_session_id
              AND session.company_id = dt_dispensing_line_scans.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM dt_dispensing_sessions session
            WHERE session.id = dt_dispensing_line_scans.dispensing_session_id
              AND session.company_id = dt_dispensing_line_scans.company_id
              AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND session.state = 'open'
        )
    );
CREATE POLICY dt_dispensing_line_scans_company_duplicate_read ON dt_dispensing_line_scans FOR SELECT
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
DROP POLICY IF EXISTS st_dispensing_history_company_scope ON st_dispensing_history;
DROP POLICY IF EXISTS st_dispensing_history_company_read ON st_dispensing_history;
DROP POLICY IF EXISTS st_dispensing_history_actor_insert ON st_dispensing_history;
CREATE POLICY st_dispensing_history_company_read ON st_dispensing_history FOR SELECT
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
CREATE POLICY st_dispensing_history_actor_insert ON st_dispensing_history FOR INSERT
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );
DROP POLICY IF EXISTS st_dispensing_history_lines_company_scope ON st_dispensing_history_lines;
DROP POLICY IF EXISTS st_dispensing_history_lines_company_read ON st_dispensing_history_lines;
DROP POLICY IF EXISTS st_dispensing_history_lines_company_insert ON st_dispensing_history_lines;
CREATE POLICY st_dispensing_history_lines_company_read ON st_dispensing_history_lines FOR SELECT
    USING (EXISTS (
        SELECT 1 FROM st_dispensing_history history
        WHERE history.id = st_dispensing_history_lines.history_id
          AND history.company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
    ));
CREATE POLICY st_dispensing_history_lines_company_insert ON st_dispensing_history_lines FOR INSERT
    WITH CHECK (EXISTS (
        SELECT 1 FROM st_dispensing_history history
        WHERE history.id = st_dispensing_history_lines.history_id
          AND history.company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
          AND history.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
    ));
DROP POLICY IF EXISTS st_dispensing_history_scans_company_read ON st_dispensing_history_scans;
DROP POLICY IF EXISTS st_dispensing_history_scans_company_insert ON st_dispensing_history_scans;
CREATE POLICY st_dispensing_history_scans_company_read ON st_dispensing_history_scans FOR SELECT
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
CREATE POLICY st_dispensing_history_scans_company_insert ON st_dispensing_history_scans FOR INSERT
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND EXISTS (
            SELECT 1 FROM st_dispensing_history history
            WHERE history.id = st_dispensing_history_scans.history_id
              AND history.company_id = st_dispensing_history_scans.company_id
              AND (
                  history.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  OR EXISTS (
                      SELECT 1 FROM dt_dispensing_sessions session
                      WHERE session.company_id = history.company_id
                        AND session.source_history_id = history.id
                        AND session.created_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
                        AND session.state = 'open'
                  )
              )
        )
    );
DROP POLICY IF EXISTS dt_posology_templates_company_scope ON dt_posology_templates;
CREATE POLICY dt_posology_templates_company_scope ON dt_posology_templates FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_posology_templates.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_posology_templates.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS dt_company_prescription_counters_read ON dt_company_prescription_counters;
DROP POLICY IF EXISTS dt_company_prescription_counters_insert ON dt_company_prescription_counters;
DROP POLICY IF EXISTS dt_company_prescription_counters_update ON dt_company_prescription_counters;
CREATE POLICY dt_company_prescription_counters_read ON dt_company_prescription_counters FOR SELECT
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
CREATE POLICY dt_company_prescription_counters_insert ON dt_company_prescription_counters FOR INSERT
    WITH CHECK (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
CREATE POLICY dt_company_prescription_counters_update ON dt_company_prescription_counters FOR UPDATE
    USING (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT)
    WITH CHECK (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT);
DROP POLICY IF EXISTS st_customer_audit_log_company_scope ON st_customer_audit_log;
CREATE POLICY st_customer_audit_log_company_scope ON st_customer_audit_log FOR SELECT
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = st_customer_audit_log.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
DROP POLICY IF EXISTS st_customer_audit_log_insert ON st_customer_audit_log;
CREATE POLICY st_customer_audit_log_insert ON st_customer_audit_log FOR INSERT
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND changed_by_user_code = NULLIF(current_setting('grompil.user_code', true), '')
    );
DROP POLICY IF EXISTS st_login_history_select ON st_login_history;
CREATE POLICY st_login_history_select ON st_login_history FOR SELECT
    USING (
        current_setting('grompil.platform_operator', true) = 'true'
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (
                SELECT 1
                FROM ct_company_users cu
                JOIN ct_company_roles cr ON cr.id = cu.company_role_id AND cr.company_id = cu.company_id
                WHERE cu.company_id = st_login_history.company_id
                  AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                  AND cu.is_active AND cu.approval_status = 'approved'
                  AND cr.permissions ? 'company.users.manage'
            )
        )
    );
DROP POLICY IF EXISTS st_login_history_insert ON st_login_history;
CREATE POLICY st_login_history_insert ON st_login_history FOR INSERT
    WITH CHECK (
        company_id IS NOT DISTINCT FROM NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND user_code = NULLIF(current_setting('grompil.user_code', true), '')
        AND (
            current_setting('grompil.platform_operator', true) = 'true'
            OR (
                company_id IS NOT NULL
                AND EXISTS (
                    SELECT 1 FROM ct_company_users cu
                    WHERE cu.company_id = st_login_history.company_id
                      AND cu.user_code = st_login_history.user_code
                      AND cu.is_active AND cu.approval_status = 'approved'
                )
            )
        )
    );

DO $$
DECLARE
    app_role TEXT;
BEGIN
    FOR app_role IN
        SELECT rolname FROM pg_roles
        WHERE rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    LOOP
        EXECUTE format('GRANT SELECT, INSERT, DELETE ON dt_dispensing_line_scans TO %I', app_role);
        EXECUTE format('GRANT SELECT, INSERT ON st_dispensing_history_scans TO %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dt_dispensing_line_scans_id_seq, st_dispensing_history_scans_id_seq TO %I', app_role);
        EXECUTE format(
            'GRANT SELECT, INSERT, UPDATE, DELETE ON st_dispensing_history, st_dispensing_history_lines TO %I',
            app_role
        );
        EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dt_posology_templates TO %I', app_role);
        EXECUTE format(
            'GRANT SELECT, INSERT, UPDATE ON dt_company_prescription_counters TO %I',
            app_role
        );
        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON dt_customer_identifiers TO %I', app_role);
        EXECUTE format('GRANT SELECT ON xt_apb_reimbursement_categories TO %I', app_role);
        EXECUTE format(
            'GRANT SELECT, INSERT, UPDATE ON dt_customer_reimbursement_profiles, dt_customer_tariff_attestations TO %I',
            app_role
        );
        EXECUTE format(
            'REVOKE DELETE ON dt_customer_reimbursement_profiles, dt_customer_tariff_attestations FROM %I',
            app_role
        );
        EXECUTE format('GRANT SELECT, INSERT ON st_login_history TO %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE st_login_history_id_seq TO %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dt_customer_identifiers_id_seq TO %I', app_role);
        EXECUTE format(
            'GRANT USAGE, SELECT ON SEQUENCE dt_customer_reimbursement_profiles_id_seq, dt_customer_tariff_attestations_id_seq TO %I',
            app_role
        );
        EXECUTE format(
            'GRANT USAGE, SELECT ON SEQUENCE st_dispensing_history_id_seq, st_dispensing_history_lines_id_seq TO %I',
            app_role
        );
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dt_posology_templates_id_seq TO %I', app_role);
    END LOOP;
END;
$$;

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'contact_manager_add', 'Contact toevoegen', 'NL'),
    (0, 'contact_manager_add_title', 'Nieuw contactgegeven', 'NL'),
    (0, 'contact_manager_choose_type', 'Kies een contactsoort', 'NL'),
    (0, 'contact_manager_count', 'Contactgegevens', 'NL'),
    (0, 'contact_manager_customer_title', 'Contactgegevens van de patiënt', 'NL'),
    (0, 'contact_manager_deleted', 'Contactgegeven verwijderd.', 'NL'),
    (0, 'contact_manager_empty', 'Er zijn nog geen contactgegevens opgeslagen.', 'NL'),
    (0, 'contact_manager_intro', 'Voeg contactgegevens toe, pas ze aan of verwijder ze. Verwijderen deactiveert het contactgegeven.', 'NL'),
    (0, 'contact_manager_invalid', 'Controleer de contactsoort en de ingevulde gegevens.', 'NL'),
    (0, 'contact_manager_label', 'Herkenningsnaam', 'NL'),
    (0, 'contact_manager_not_found', 'De patiënt of het contactgegeven werd niet gevonden.', 'NL'),
    (0, 'contact_manager_primary', 'Primair contactgegeven', 'NL'),
    (0, 'contact_manager_public', 'Publiek tonen', 'NL'),
    (0, 'contact_manager_saved', 'Contactgegeven opgeslagen.', 'NL'),
    (0, 'contact_manager_type', 'Contactsoort', 'NL'),
    (0, 'contact_manager_unavailable', 'Het contactgegeven kon niet worden opgeslagen. Probeer het later opnieuw.', 'NL'),
    (0, 'contact_manager_user_title', 'Contactgegevens van de gebruiker', 'NL'),
    (0, 'contact_manager_value', 'Contactgegeven', 'NL'),
    (0, 'user_code_label', 'Gebruikerscode', 'NL'),
    (0, 'contact_manager_add', 'Ajouter un contact', 'FR'),
    (0, 'contact_manager_add_title', 'Nouveau moyen de contact', 'FR'),
    (0, 'contact_manager_choose_type', 'Choisissez un type de contact', 'FR'),
    (0, 'contact_manager_count', 'Coordonnées', 'FR'),
    (0, 'contact_manager_customer_title', 'Coordonnées du patient', 'FR'),
    (0, 'contact_manager_deleted', 'Le contact a été supprimé.', 'FR'),
    (0, 'contact_manager_empty', 'Aucune coordonnée n’est encore enregistrée.', 'FR'),
    (0, 'contact_manager_intro', 'Ajoutez, modifiez ou supprimez des coordonnées. La suppression désactive la coordonnée.', 'FR'),
    (0, 'contact_manager_invalid', 'Vérifiez le type de contact et les informations saisies.', 'FR'),
    (0, 'contact_manager_label', 'Libellé', 'FR'),
    (0, 'contact_manager_not_found', 'Le patient ou le contact est introuvable.', 'FR'),
    (0, 'contact_manager_primary', 'Contact principal', 'FR'),
    (0, 'contact_manager_public', 'Afficher publiquement', 'FR'),
    (0, 'contact_manager_saved', 'Le contact a été enregistré.', 'FR'),
    (0, 'contact_manager_type', 'Type de contact', 'FR'),
    (0, 'contact_manager_unavailable', 'Impossible d’enregistrer le contact. Veuillez réessayer plus tard.', 'FR'),
    (0, 'contact_manager_user_title', 'Coordonnées de l’utilisateur', 'FR'),
    (0, 'contact_manager_value', 'Coordonnée', 'FR'),
    (0, 'user_code_label', 'Code utilisateur', 'FR'),
    (0, 'contact_manager_add', 'Add contact', 'EN'),
    (0, 'contact_manager_add_title', 'New contact detail', 'EN'),
    (0, 'contact_manager_choose_type', 'Choose a contact type', 'EN'),
    (0, 'contact_manager_count', 'Contact details', 'EN'),
    (0, 'contact_manager_customer_title', 'Patient contact details', 'EN'),
    (0, 'contact_manager_deleted', 'Contact detail removed.', 'EN'),
    (0, 'contact_manager_empty', 'No contact details have been saved yet.', 'EN'),
    (0, 'contact_manager_intro', 'Add, edit, or remove contact details. Removing a detail deactivates it.', 'EN'),
    (0, 'contact_manager_invalid', 'Check the contact type and entered information.', 'EN'),
    (0, 'contact_manager_label', 'Label', 'EN'),
    (0, 'contact_manager_not_found', 'The patient or contact detail could not be found.', 'EN'),
    (0, 'contact_manager_primary', 'Primary contact detail', 'EN'),
    (0, 'contact_manager_public', 'Show publicly', 'EN'),
    (0, 'contact_manager_saved', 'Contact detail saved.', 'EN'),
    (0, 'contact_manager_type', 'Contact type', 'EN'),
    (0, 'contact_manager_unavailable', 'The contact detail could not be saved. Please try again later.', 'EN'),
    (0, 'contact_manager_user_title', 'User contact details', 'EN'),
    (0, 'contact_manager_value', 'Contact detail', 'EN'),
    (0, 'user_code_label', 'User code', 'EN'),
    (0, 'contact_manager_add', 'Kontakt hinzufügen', 'DE'),
    (0, 'contact_manager_add_title', 'Neuer Kontakteintrag', 'DE'),
    (0, 'contact_manager_choose_type', 'Kontaktart auswählen', 'DE'),
    (0, 'contact_manager_count', 'Kontaktdaten', 'DE'),
    (0, 'contact_manager_customer_title', 'Kontaktdaten des Patienten', 'DE'),
    (0, 'contact_manager_deleted', 'Kontakteintrag entfernt.', 'DE'),
    (0, 'contact_manager_empty', 'Es wurden noch keine Kontaktdaten gespeichert.', 'DE'),
    (0, 'contact_manager_intro', 'Kontaktdaten hinzufügen, ändern oder entfernen. Beim Entfernen wird der Eintrag deaktiviert.', 'DE'),
    (0, 'contact_manager_invalid', 'Kontaktart und eingegebene Daten prüfen.', 'DE'),
    (0, 'contact_manager_label', 'Bezeichnung', 'DE'),
    (0, 'contact_manager_not_found', 'Patient oder Kontakteintrag nicht gefunden.', 'DE'),
    (0, 'contact_manager_primary', 'Primärer Kontakt', 'DE'),
    (0, 'contact_manager_public', 'Öffentlich anzeigen', 'DE'),
    (0, 'contact_manager_saved', 'Kontakteintrag gespeichert.', 'DE'),
    (0, 'contact_manager_type', 'Kontaktart', 'DE'),
    (0, 'contact_manager_unavailable', 'Der Kontakteintrag konnte nicht gespeichert werden. Bitte später erneut versuchen.', 'DE'),
    (0, 'contact_manager_user_title', 'Kontaktdaten des Benutzers', 'DE'),
    (0, 'contact_manager_value', 'Kontaktdaten', 'DE'),
    (0, 'user_code_label', 'Benutzercode', 'DE')
ON CONFLICT (company_id, "key", code) DO NOTHING;

-- Company-specific product management.
CREATE TABLE IF NOT EXISTS ct_company_products (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    cnk VARCHAR(7) NOT NULL CHECK (cnk ~ '^[0-9]{7}$'),
    description TEXT NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, cnk),
    UNIQUE (company_id, id)
);

CREATE TABLE IF NOT EXISTS dt_company_product_stock_settings (
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    minimum_stock BIGINT NOT NULL DEFAULT 0 CHECK (minimum_stock >= 0),
    reorder_threshold BIGINT NOT NULL DEFAULT 0 CHECK (reorder_threshold >= 0),
    order_quantity BIGINT NOT NULL DEFAULT 0 CHECK (order_quantity >= 0),
    preferred_supplier VARCHAR(160) NOT NULL DEFAULT '',
    preferred_wholesaler_company_id BIGINT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, company_product_id),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS ct_company_wholesalers (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE CASCADE,
    wholesaler_company_id BIGINT NOT NULL REFERENCES bt_companies(id) ON DELETE RESTRICT,
    supplier_account_reference VARCHAR(120) NOT NULL DEFAULT '',
    order_method VARCHAR(24) NOT NULL DEFAULT 'manual'
        CHECK (order_method IN ('manual', 'electronic', 'other')),
    ordering_settings JSONB NOT NULL DEFAULT '{}'::JSONB
        CHECK (jsonb_typeof(ordering_settings) = 'object'),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, wholesaler_company_id),
    UNIQUE (company_id, id),
    CHECK (company_id <> wholesaler_company_id)
);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'ct_company_products_company_id_id_cnk_key') THEN
        ALTER TABLE ct_company_products
            ADD CONSTRAINT ct_company_products_company_id_id_cnk_key UNIQUE (company_id, id, cnk);
    END IF;
END;
$$;

ALTER TABLE dt_company_product_stock_settings
    ADD COLUMN IF NOT EXISTS preferred_wholesaler_company_id BIGINT;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'dt_company_product_stock_settings_wholesaler_fk') THEN
        ALTER TABLE dt_company_product_stock_settings
            ADD CONSTRAINT dt_company_product_stock_settings_wholesaler_fk
            FOREIGN KEY (company_id, preferred_wholesaler_company_id)
            REFERENCES ct_company_wholesalers(company_id, wholesaler_company_id) ON DELETE RESTRICT;
    END IF;
END;
$$;

CREATE TABLE IF NOT EXISTS ct_purchase_orders (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    wholesaler_company_id BIGINT NOT NULL,
    order_number VARCHAR(80) NOT NULL,
    supplier_reference VARCHAR(120) NOT NULL DEFAULT '',
    order_status VARCHAR(24) NOT NULL DEFAULT 'draft'
        CHECK (order_status IN ('draft', 'sent', 'partially_received', 'completed', 'cancelled')),
    order_method VARCHAR(24) NOT NULL DEFAULT 'manual'
        CHECK (order_method IN ('manual', 'electronic', 'other')),
    currency_code CHAR(3) NOT NULL DEFAULT 'EUR',
    note TEXT NOT NULL DEFAULT '',
    ordered_at TIMESTAMPTZ,
    sent_at TIMESTAMPTZ,
    completed_at TIMESTAMPTZ,
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, order_number),
    UNIQUE (company_id, id),
    FOREIGN KEY (company_id, wholesaler_company_id)
        REFERENCES ct_company_wholesalers(company_id, wholesaler_company_id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS ct_purchase_orders_supplier_history_idx
    ON ct_purchase_orders (company_id, wholesaler_company_id, created_at DESC, id DESC);

CREATE TABLE IF NOT EXISTS dt_purchase_order_lines (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    purchase_order_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    product_cnk VARCHAR(7) NOT NULL CHECK (product_cnk ~ '^[0-9]{7}$'),
    product_description TEXT NOT NULL DEFAULT '',
    package_display VARCHAR(160) NOT NULL DEFAULT '',
    supplier_item_reference VARCHAR(120) NOT NULL DEFAULT '',
    quantity_ordered BIGINT NOT NULL CHECK (quantity_ordered > 0),
    quantity_received BIGINT NOT NULL DEFAULT 0 CHECK (quantity_received >= 0),
    unit_purchase_price NUMERIC(12,4) CHECK (unit_purchase_price IS NULL OR unit_purchase_price >= 0),
    vat_category VARCHAR(40) NOT NULL DEFAULT '',
    vat_rate NUMERIC(5,2) CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100)),
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, purchase_order_id)
        REFERENCES ct_purchase_orders(company_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, company_product_id, product_cnk)
        REFERENCES ct_company_products(company_id, id, cnk) ON DELETE RESTRICT,
    UNIQUE (company_id, id),
    UNIQUE (company_id, company_product_id, id)
);
CREATE INDEX IF NOT EXISTS dt_purchase_order_lines_order_idx
    ON dt_purchase_order_lines (company_id, purchase_order_id, id);
CREATE INDEX IF NOT EXISTS dt_purchase_order_lines_product_idx
    ON dt_purchase_order_lines (company_id, company_product_id, created_at DESC);

CREATE TABLE IF NOT EXISTS dt_company_product_locations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    location_code VARCHAR(80) NOT NULL CHECK (btrim(location_code) <> ''),
    description VARCHAR(160) NOT NULL DEFAULT '',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (company_id, company_product_id, id),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_locations_active_code_uidx
    ON dt_company_product_locations (company_id, company_product_id, lower(location_code))
    WHERE is_active;
CREATE INDEX IF NOT EXISTS dt_company_product_locations_product_idx
    ON dt_company_product_locations (company_id, company_product_id, sort_order, id);
CREATE INDEX IF NOT EXISTS dt_company_product_locations_active_code_idx
    ON dt_company_product_locations (company_id, lower(location_code), company_product_id, id)
    WHERE is_active;

CREATE TABLE IF NOT EXISTS st_company_product_stock_movements (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    company_product_id BIGINT NOT NULL,
    location_id BIGINT,
    purchase_order_line_id BIGINT,
    dispensing_history_id BIGINT,
    movement_type VARCHAR(20) NOT NULL
        CHECK (movement_type IN ('opening', 'receipt', 'dispense', 'return', 'correction')),
    quantity_delta BIGINT NOT NULL CHECK (quantity_delta <> 0),
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, company_product_id, location_id)
        REFERENCES dt_company_product_locations(company_id, company_product_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, company_product_id, purchase_order_line_id)
        REFERENCES dt_purchase_order_lines(company_id, company_product_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (company_id, dispensing_history_id)
        REFERENCES st_dispensing_history(company_id, id) ON DELETE RESTRICT,
    CHECK (purchase_order_line_id IS NULL OR movement_type IN ('receipt', 'correction')),
    CHECK (dispensing_history_id IS NULL OR movement_type IN ('dispense', 'correction')),
    CHECK (purchase_order_line_id IS NULL OR dispensing_history_id IS NULL),
    CHECK (
        (movement_type IN ('opening', 'receipt', 'return') AND quantity_delta > 0)
        OR (movement_type = 'dispense' AND quantity_delta < 0)
        OR movement_type = 'correction'
    )
);
CREATE INDEX IF NOT EXISTS st_company_product_stock_movements_balance_idx
    ON st_company_product_stock_movements (company_id, company_product_id, created_at, id);
CREATE INDEX IF NOT EXISTS st_company_product_stock_movements_location_balance_idx
    ON st_company_product_stock_movements (company_id, company_product_id, location_id)
    WHERE location_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS dt_company_product_prices (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT,
    company_product_id BIGINT,
    cnk VARCHAR(7) NOT NULL CHECK (cnk ~ '^[0-9]{7}$'),
    price_type VARCHAR(32) NOT NULL
        CHECK (price_type IN ('base_purchase', 'public', 'public_maximum', 'other', 'catalog_info')),
    amount NUMERIC(12,4) CHECK (amount IS NULL OR amount >= 0),
    pp NUMERIC(12,4) CHECK (pp IS NULL OR pp >= 0),
    ap NUMERIC(12,4) CHECK (ap IS NULL OR ap >= 0),
    btw_code TEXT,
    code_vvd TEXT,
    code_type TEXT,
    code_wett TEXT,
    pp_type TEXT,
    verkoops_vorm TEXT,
    bewaarcode TEXT,
    recept_nodig TEXT,
    stup_nr TEXT,
    catalogue_source VARCHAR(100) NOT NULL DEFAULT '',
    currency_code CHAR(3) NOT NULL DEFAULT 'EUR',
    vat_category VARCHAR(40) NOT NULL DEFAULT '',
    price_origin VARCHAR(24) NOT NULL DEFAULT 'company'
        CHECK (price_origin IN ('legal', 'catalogue', 'supplier', 'company', 'other')),
    supplier_name VARCHAR(160) NOT NULL DEFAULT '',
    legal_restrictions TEXT NOT NULL DEFAULT '',
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, company_product_id)
        REFERENCES ct_company_products(company_id, id) ON DELETE RESTRICT,
    CHECK (valid_until IS NULL OR valid_until >= valid_from),
    CHECK (price_type = 'base_purchase' OR supplier_name = ''),
    CHECK ((price_type = 'catalog_info' AND amount IS NULL)
        OR (price_type <> 'catalog_info' AND amount IS NOT NULL)),
    CHECK (price_type = 'catalog_info' OR (company_id IS NOT NULL AND company_product_id IS NOT NULL)),
    CHECK (price_type <> 'catalog_info' OR company_product_id IS NULL),
    CHECK (price_type <> 'catalog_info' OR created_by_user_code IS NULL OR company_id IS NOT NULL),
    CHECK (price_type = 'catalog_info' OR created_by_user_code IS NOT NULL)
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_prices_active_uidx
    ON dt_company_product_prices (
        company_id, company_product_id, price_type, lower(supplier_name)
    ) WHERE is_active;
CREATE INDEX IF NOT EXISTS dt_company_product_prices_history_idx
    ON dt_company_product_prices (company_id, company_product_id, price_type, valid_from DESC, id DESC);
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_prices_shared_catalog_uidx
    ON dt_company_product_prices (cnk)
    WHERE price_type = 'catalog_info' AND company_id IS NULL AND is_active;
CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_prices_company_catalog_uidx
    ON dt_company_product_prices (company_id, cnk)
    WHERE price_type = 'catalog_info' AND company_id IS NOT NULL AND is_active;
CREATE INDEX IF NOT EXISTS dt_company_product_prices_catalog_lookup_idx
    ON dt_company_product_prices (cnk, company_id)
    WHERE price_type = 'catalog_info' AND is_active;

COMMENT ON TABLE ct_company_products IS
    'Sparse company-specific product associations. A row is created only when a company manages the CNK.';
COMMENT ON TABLE dt_company_product_locations IS
    'One company product may be stored at multiple company-defined location codes.';
COMMENT ON TABLE st_company_product_stock_movements IS
    'Append-only stock ledger with signed whole-unit counts; current stock is the sum of quantity_delta.';
COMMENT ON TABLE ct_company_wholesalers IS
    'Company-specific wholesaler relationship and extensible non-secret ordering settings. Reuses bt_companies and company contact/address tables.';
COMMENT ON COLUMN ct_company_wholesalers.ordering_settings IS
    'Non-secret extensible ordering configuration only; credentials and secrets must use a dedicated protected secret store.';
COMMENT ON TABLE ct_purchase_orders IS
    'Company-scoped purchase order header. Delivery receipts are recorded as stock ledger movements linked to order lines.';
COMMENT ON TABLE dt_purchase_order_lines IS
    'Purchase order line snapshots preserve product/package and purchase price context for later reconciliation.';
COMMENT ON COLUMN dt_purchase_order_lines.quantity_ordered IS
    'Whole-unit quantity ordered for this product line.';
COMMENT ON COLUMN st_company_product_stock_movements.purchase_order_line_id IS
    'Optional purchase line reference for receipt/correction movements; received quantity remains traceable in the append-only stock ledger.';
COMMENT ON COLUMN st_company_product_stock_movements.quantity_delta IS
    'Signed whole-unit stock change. Decimal quantities are not stored.';
COMMENT ON COLUMN st_company_product_stock_movements.dispensing_history_id IS
    'Completed dispensing history whose sale or correction caused this stock movement.';
COMMENT ON COLUMN dt_company_product_stock_settings.minimum_stock IS
    'Whole-unit minimum stock count.';
COMMENT ON COLUMN dt_company_product_stock_settings.reorder_threshold IS
    'Whole-unit reorder threshold.';
COMMENT ON COLUMN dt_company_product_stock_settings.order_quantity IS
    'Whole-unit default quantity to order.';
COMMENT ON TABLE dt_company_product_prices IS
    'Versioned company price overrides and shared CNK price/catalog information in one table. Shared rows use company_id NULL; company rows take precedence.';
COMMENT ON COLUMN dt_company_product_prices.pp IS
    'Public price imported from prod_cnk_info.csv; 0.0000 is a real zero price, not missing data.';
COMMENT ON COLUMN dt_company_product_prices.ap IS
    'Purchase price imported from prod_cnk_info.csv; 0.0000 is a real zero price, not missing data.';
COMMENT ON COLUMN dt_company_product_prices.btw_code IS
    'Original btw field from prod_cnk_info.csv, preserved as source data.';
COMMENT ON COLUMN dt_company_product_prices.catalogue_source IS
    'Source identifier for imported catalog information, for example prod_cnk_info.csv.';

DO $$
DECLARE table_name TEXT;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'ct_company_products',
        'dt_company_product_stock_settings',
        'ct_company_wholesalers',
        'ct_purchase_orders',
        'dt_purchase_order_lines',
        'dt_company_product_locations',
        'st_company_product_stock_movements'
    ] LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', table_name);
        EXECUTE format('DROP POLICY IF EXISTS %I ON %I', table_name || '_company_scope', table_name);
        EXECUTE format(
            'CREATE POLICY %I ON %I FOR ALL USING (
                company_id = NULLIF(current_setting(''grompil.company_id'', true), '''')::BIGINT
                AND (current_setting(''grompil.platform_operator'', true) = ''true'' OR EXISTS (
                    SELECT 1 FROM ct_company_users cu
                    WHERE cu.company_id = %I.company_id
                      AND cu.user_code = NULLIF(current_setting(''grompil.user_code'', true), '''')
                      AND cu.is_active AND cu.approval_status = ''approved''
                ))
            ) WITH CHECK (
                company_id = NULLIF(current_setting(''grompil.company_id'', true), '''')::BIGINT
                AND (current_setting(''grompil.platform_operator'', true) = ''true'' OR EXISTS (
                    SELECT 1 FROM ct_company_users cu
                    WHERE cu.company_id = %I.company_id
                      AND cu.user_code = NULLIF(current_setting(''grompil.user_code'', true), '''')
                      AND cu.is_active AND cu.approval_status = ''approved''
                ))
            )',
            table_name || '_company_scope', table_name, table_name, table_name
        );
    END LOOP;
END;
$$;

ALTER TABLE dt_company_product_prices ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS dt_company_product_prices_company_scope ON dt_company_product_prices;
DROP POLICY IF EXISTS dt_company_product_prices_select ON dt_company_product_prices;
DROP POLICY IF EXISTS dt_company_product_prices_insert ON dt_company_product_prices;
DROP POLICY IF EXISTS dt_company_product_prices_update ON dt_company_product_prices;
CREATE POLICY dt_company_product_prices_select ON dt_company_product_prices
    FOR SELECT
    USING (
        company_id IS NULL
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    );
CREATE POLICY dt_company_product_prices_insert ON dt_company_product_prices
    FOR INSERT
    WITH CHECK (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    );
CREATE POLICY dt_company_product_prices_update ON dt_company_product_prices
    FOR UPDATE
    USING (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    )
    WITH CHECK (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    );

CREATE TABLE IF NOT EXISTS public.xt_apb_tar_gtin (
    gtin VARCHAR(14) PRIMARY KEY
        CHECK (gtin ~ '^[0-9]{14}$'),
    cnk VARCHAR(7) NOT NULL
        CHECK (cnk ~ '^[0-9]{7}$'),
    source_supplement_date DATE NOT NULL,
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS xt_apb_tar_gtin_cnk_idx
    ON public.xt_apb_tar_gtin (cnk);

CREATE TABLE IF NOT EXISTS public.xt_apb_tar_product (
    cnk VARCHAR(7) PRIMARY KEY CHECK (cnk ~ '^[0-9]{7}$'),
    source_supplement_date DATE NOT NULL,
    change_type CHAR(1) NOT NULL CHECK (change_type IN ('1', '2', '5', '7', '8')),
    source_record VARCHAR(180) NOT NULL CHECK (char_length(source_record) = 180),
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS public.xt_apb_tar_attestation_class (
    cnk VARCHAR(7) NOT NULL
        REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
    source_supplement_date DATE NOT NULL,
    attestation_class_code VARCHAR(3) NOT NULL
        CHECK (attestation_class_code ~ '^[0-9]{3}$'),
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (cnk, source_supplement_date, attestation_class_code)
);
CREATE INDEX IF NOT EXISTS xt_apb_tar_attestation_class_lookup_idx
    ON public.xt_apb_tar_attestation_class
        (attestation_class_code, cnk, source_supplement_date DESC);
CREATE TABLE IF NOT EXISTS public.xt_apb_tar23_rule (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    cnk VARCHAR(7) NOT NULL REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
    source_supplement_date DATE NOT NULL,
    valid_from DATE,
    valid_until DATE,
    source_record CHAR(90) NOT NULL UNIQUE,
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from)
);
CREATE INDEX IF NOT EXISTS xt_apb_tar23_rule_effective_idx
    ON public.xt_apb_tar23_rule (cnk, valid_from DESC, valid_until);

CREATE TABLE IF NOT EXISTS public.xt_apb_tar30_rule (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    cnk VARCHAR(7) NOT NULL REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
    source_supplement_date DATE NOT NULL,
    change_type CHAR(1) NOT NULL CHECK (change_type IN ('1', '2')),
    effective_date DATE,
    source_record CHAR(62) NOT NULL UNIQUE,
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS xt_apb_tar30_rule_effective_idx
    ON public.xt_apb_tar30_rule (cnk, effective_date DESC);

CREATE TABLE IF NOT EXISTS public.xt_apb_tar31_rule (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    cnk VARCHAR(7) NOT NULL REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
    source_supplement_date DATE NOT NULL,
    effective_date DATE,
    source_record CHAR(35) NOT NULL UNIQUE,
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS xt_apb_tar31_rule_effective_idx
    ON public.xt_apb_tar31_rule (cnk, effective_date DESC);

CREATE TABLE IF NOT EXISTS public.xt_apb_tar_name (
    cnk VARCHAR(7) NOT NULL REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
    synonym_no SMALLINT NOT NULL CHECK (synonym_no BETWEEN 1 AND 9),
    name_fr VARCHAR(50) NOT NULL,
    name_nl VARCHAR(50) NOT NULL,
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (cnk, synonym_no)
);
CREATE INDEX IF NOT EXISTS xt_apb_tar_name_nl_prefix_idx
    ON public.xt_apb_tar_name (lower(name_nl) text_pattern_ops);
CREATE INDEX IF NOT EXISTS xt_apb_tar_name_fr_prefix_idx
    ON public.xt_apb_tar_name (lower(name_fr) text_pattern_ops);
CREATE TABLE IF NOT EXISTS public.xt_apb_tar_price (
    cnk VARCHAR(7) NOT NULL REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
    price_effective_date DATE NOT NULL,
    vat_percent NUMERIC(4, 2) NOT NULL,
    public_price NUMERIC(9, 2) NOT NULL,
    reimbursement_basis NUMERIC(9, 2) NOT NULL,
    ex_factory_price NUMERIC(9, 2) NOT NULL,
    risk_reimbursement_basis NUMERIC(9, 2) NOT NULL,
    pharmacy_price NUMERIC(9, 2) NOT NULL,
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (cnk, price_effective_date)
);

DO $$
DECLARE app_role NAME;
DECLARE catalog_table TEXT;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE
        WHEN current_database() = 'grompil_test' AND rolname = 'grompilc_test_app' THEN 0
        WHEN current_database() = 'grompil' AND rolname = 'grompil_app' THEN 0
        WHEN current_database() = 'grompilc' AND rolname = 'grompilc_app' THEN 0
        WHEN rolname::text = current_user THEN 1
        WHEN rolname::text = current_database() || '_app' THEN 2
        ELSE 3
    END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT SELECT, INSERT, UPDATE ON ct_company_products, dt_company_product_stock_settings, ct_company_wholesalers, ct_purchase_orders, dt_purchase_order_lines, dt_company_product_locations, dt_company_product_prices TO %I', app_role);
        EXECUTE format('REVOKE DELETE ON ct_company_products, dt_company_product_stock_settings, ct_company_wholesalers, ct_purchase_orders, dt_purchase_order_lines, dt_company_product_locations, dt_company_product_prices FROM %I', app_role);
        EXECUTE format('GRANT SELECT, INSERT ON st_company_product_stock_movements TO %I', app_role);
        EXECUTE format('REVOKE UPDATE, DELETE ON st_company_product_stock_movements FROM %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE ct_company_products_id_seq, ct_company_wholesalers_id_seq, ct_purchase_orders_id_seq, dt_purchase_order_lines_id_seq, dt_company_product_locations_id_seq, st_company_product_stock_movements_id_seq, dt_company_product_prices_id_seq TO %I', app_role);
        FOREACH catalog_table IN ARRAY ARRAY['xt_prod', 'xt_sam_public_products', 'xt_chem', 'xt_apb_tar_gtin', 'xt_apb_tar_product', 'xt_apb_tar_attestation_class', 'xt_apb_tar23_rule', 'xt_apb_tar30_rule', 'xt_apb_tar31_rule', 'xt_apb_tar_name', 'xt_apb_tar_price'] LOOP
            IF to_regclass('public.' || catalog_table) IS NOT NULL THEN
                EXECUTE format('GRANT SELECT ON TABLE public.%I TO %I', catalog_table, app_role);
            END IF;
        END LOOP;
    END IF;
END;
$$;

COMMIT;

-- Caregiver registry tables and company-scope policies.

CREATE TABLE IF NOT EXISTS bt_caregivers (
    caregiver_code VARCHAR(6) PRIMARY KEY
        CHECK (caregiver_code ~ '^[A-Z0-9]{6}$'
           AND length(regexp_replace(caregiver_code, '[A-Z]', '', 'g')) = 3
           AND length(regexp_replace(caregiver_code, '[0-9]', '', 'g')) = 3),
    owner_company_id BIGINT REFERENCES bt_companies(id) ON DELETE RESTRICT,
    caregiver_type_key VARCHAR(32) NOT NULL
        CHECK (caregiver_type_key IN ('physician', 'dentist', 'veterinarian', 'midwife', 'other')),
    name_first VARCHAR(120) NOT NULL DEFAULT '',
    name_last VARCHAR(160) NOT NULL,
    title VARCHAR(120) NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    source_key VARCHAR(80) NOT NULL DEFAULT 'manual',
    source_reference TEXT NOT NULL DEFAULT '',
    created_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (btrim(name_last) <> '')
);
CREATE TABLE IF NOT EXISTS dt_company_customer_profiles (
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    fixed_caregiver_code VARCHAR(6) REFERENCES bt_caregivers(caregiver_code) ON DELETE RESTRICT,
    is_home_pharmacist BOOLEAN NOT NULL DEFAULT FALSE,
    print_bvac BOOLEAN NOT NULL DEFAULT FALSE,
    invoice_group VARCHAR(80),
    vat_number VARCHAR(32),
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES bt_users(user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (company_id, customer_code),
    FOREIGN KEY (company_id, customer_code)
        REFERENCES bt_customers(company_id, customer_code) ON DELETE RESTRICT,
    CHECK (invoice_group IS NULL OR btrim(invoice_group) <> ''),
    CHECK (vat_number IS NULL OR btrim(vat_number) <> '')
);
CREATE INDEX IF NOT EXISTS dt_company_customer_profiles_caregiver_idx
    ON dt_company_customer_profiles (company_id, fixed_caregiver_code)
    WHERE fixed_caregiver_code IS NOT NULL;
ALTER TABLE dt_company_customer_profiles ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS dt_company_customer_profiles_company_scope ON dt_company_customer_profiles;
CREATE POLICY dt_company_customer_profiles_company_scope ON dt_company_customer_profiles FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_company_customer_profiles.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu
            WHERE cu.company_id = dt_company_customer_profiles.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );
ALTER TABLE dt_dispensing_lines
    ADD COLUMN IF NOT EXISTS caregiver_code VARCHAR(6);
ALTER TABLE dt_dispensing_lines
    DROP CONSTRAINT IF EXISTS dt_dispensing_lines_caregiver_code_fkey;
ALTER TABLE dt_dispensing_lines
    ADD CONSTRAINT dt_dispensing_lines_caregiver_code_fkey
    FOREIGN KEY (caregiver_code) REFERENCES bt_caregivers(caregiver_code) ON DELETE RESTRICT;
DROP INDEX IF EXISTS dt_dispensing_lines_product_uidx;
DROP INDEX IF EXISTS dt_dispensing_lines_product_no_caregiver_uidx;
DROP INDEX IF EXISTS dt_dispensing_lines_product_caregiver_uidx;
CREATE UNIQUE INDEX IF NOT EXISTS dt_dispensing_lines_product_caregiver_uidx
    ON dt_dispensing_lines (
        company_id, dispensing_session_id, party_id, cnk, amp_code, ampp_code, status_key,
        (md5(posology_text)), posology_language_code, (COALESCE(caregiver_code, ''::VARCHAR))
    );
ALTER TABLE st_dispensing_history_lines
    ADD COLUMN IF NOT EXISTS caregiver_code VARCHAR(6);
ALTER TABLE st_dispensing_history_lines
    ADD COLUMN IF NOT EXISTS caregiver_name VARCHAR(280) NOT NULL DEFAULT '';
CREATE INDEX IF NOT EXISTS bt_caregivers_shared_name_idx
    ON bt_caregivers (lower(name_last), lower(name_first))
    WHERE owner_company_id IS NULL AND is_active;
CREATE INDEX IF NOT EXISTS bt_caregivers_company_name_idx
    ON bt_caregivers (owner_company_id, lower(name_last), lower(name_first))
    WHERE owner_company_id IS NOT NULL AND is_active;

CREATE TABLE IF NOT EXISTS dt_caregiver_identifiers (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    caregiver_code VARCHAR(6) NOT NULL REFERENCES bt_caregivers(caregiver_code) ON DELETE RESTRICT,
    company_id BIGINT REFERENCES bt_companies(id) ON DELETE RESTRICT,
    identifier_type_key VARCHAR(40) NOT NULL
        CHECK (identifier_type_key IN ('riziv', 'veterinary', 'professional', 'other')),
    identifier_value VARCHAR(100) NOT NULL,
    issuer VARCHAR(160) NOT NULL DEFAULT '',
    source_key VARCHAR(80) NOT NULL DEFAULT 'manual',
    source_reference TEXT NOT NULL DEFAULT '',
    valid_from DATE,
    valid_until DATE,
    verified_at TIMESTAMPTZ,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (btrim(identifier_value) <> ''),
    CHECK (identifier_type_key <> 'riziv' OR identifier_value ~ '^[0-9]{11}$'),
    CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from)
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_caregiver_identifiers_shared_unique_idx
    ON dt_caregiver_identifiers (identifier_type_key, identifier_value)
    WHERE company_id IS NULL AND is_active;
CREATE UNIQUE INDEX IF NOT EXISTS dt_caregiver_identifiers_company_unique_idx
    ON dt_caregiver_identifiers (company_id, identifier_type_key, identifier_value)
    WHERE company_id IS NOT NULL AND is_active;
CREATE INDEX IF NOT EXISTS dt_caregiver_identifiers_caregiver_idx
    ON dt_caregiver_identifiers (caregiver_code, company_id, is_active);

CREATE TABLE IF NOT EXISTS dt_caregiver_contacts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    caregiver_code VARCHAR(6) NOT NULL REFERENCES bt_caregivers(caregiver_code) ON DELETE RESTRICT,
    company_id BIGINT REFERENCES bt_companies(id) ON DELETE RESTRICT,
    contact_type_list_key VARCHAR(80) NOT NULL DEFAULT 'contact_types'
        CHECK (contact_type_list_key = 'contact_types'),
    contact_type_key VARCHAR(80) NOT NULL,
    purpose_key VARCHAR(80) NOT NULL DEFAULT '',
    contact_value VARCHAR(1024) NOT NULL,
    label VARCHAR(160) NOT NULL DEFAULT '',
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_public BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    source_key VARCHAR(80) NOT NULL DEFAULT 'manual',
    source_reference TEXT NOT NULL DEFAULT '',
    verified_at TIMESTAMPTZ,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (contact_type_list_key, contact_type_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT,
    CHECK (btrim(contact_value) <> '')
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_caregiver_contacts_shared_unique_idx
    ON dt_caregiver_contacts (caregiver_code, contact_type_key, purpose_key)
    WHERE company_id IS NULL AND is_active;
CREATE UNIQUE INDEX IF NOT EXISTS dt_caregiver_contacts_company_unique_idx
    ON dt_caregiver_contacts (company_id, caregiver_code, contact_type_key, purpose_key)
    WHERE company_id IS NOT NULL AND is_active;
CREATE INDEX IF NOT EXISTS dt_caregiver_contacts_lookup_idx
    ON dt_caregiver_contacts (caregiver_code, company_id, is_active, sort_order, id);

CREATE TABLE IF NOT EXISTS dt_caregiver_locations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    caregiver_code VARCHAR(6) NOT NULL REFERENCES bt_caregivers(caregiver_code) ON DELETE RESTRICT,
    company_id BIGINT REFERENCES bt_companies(id) ON DELETE RESTRICT,
    address_type_list_key VARCHAR(80) NOT NULL DEFAULT 'address_types'
        CHECK (address_type_list_key = 'address_types'),
    address_type_key VARCHAR(80) NOT NULL,
    label VARCHAR(160) NOT NULL DEFAULT '',
    street VARCHAR(160) NOT NULL DEFAULT '',
    house_number VARCHAR(32) NOT NULL DEFAULT '',
    box_number VARCHAR(32) NOT NULL DEFAULT '',
    postal_code VARCHAR(20) NOT NULL DEFAULT '',
    city VARCHAR(100) NOT NULL DEFAULT '',
    country_code CHAR(2) NOT NULL DEFAULT 'BE' CHECK (country_code ~ '^[A-Z]{2}$'),
    address_reference_id TEXT NOT NULL DEFAULT '',
    lambert72_x NUMERIC(12,3),
    lambert72_y NUMERIC(12,3),
    wgs84_latitude NUMERIC(10,7) CHECK (wgs84_latitude IS NULL OR wgs84_latitude BETWEEN -90 AND 90),
    wgs84_longitude NUMERIC(10,7) CHECK (wgs84_longitude IS NULL OR wgs84_longitude BETWEEN -180 AND 180),
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    source_key VARCHAR(80) NOT NULL DEFAULT 'manual',
    source_reference TEXT NOT NULL DEFAULT '',
    verified_at TIMESTAMPTZ,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    updated_by_user_code VARCHAR(6) REFERENCES bt_users(user_code) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (address_type_list_key, address_type_key)
        REFERENCES ft_dd_varia(list_key, "key") ON DELETE RESTRICT
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_caregiver_locations_shared_primary_idx
    ON dt_caregiver_locations (caregiver_code, address_type_key)
    WHERE company_id IS NULL AND is_primary AND is_active;
CREATE UNIQUE INDEX IF NOT EXISTS dt_caregiver_locations_company_primary_idx
    ON dt_caregiver_locations (company_id, caregiver_code, address_type_key)
    WHERE company_id IS NOT NULL AND is_primary AND is_active;
CREATE INDEX IF NOT EXISTS dt_caregiver_locations_lookup_idx
    ON dt_caregiver_locations (caregiver_code, company_id, is_active, sort_order, id);

ALTER TABLE bt_caregivers ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_caregiver_identifiers ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_caregiver_contacts ENABLE ROW LEVEL SECURITY;
ALTER TABLE dt_caregiver_locations ENABLE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS bt_caregivers_scope ON bt_caregivers;
DROP POLICY IF EXISTS bt_caregivers_select ON bt_caregivers;
DROP POLICY IF EXISTS bt_caregivers_write ON bt_caregivers;
CREATE POLICY bt_caregivers_select ON bt_caregivers FOR SELECT
    USING (owner_company_id IS NULL OR owner_company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM ct_company_users cu WHERE cu.company_id=bt_caregivers.owner_company_id
              AND cu.user_code=NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status='approved')));
CREATE POLICY bt_caregivers_write ON bt_caregivers FOR ALL
    USING (current_setting('grompil.platform_operator', true) = 'true'
        OR (owner_company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT AND EXISTS (
            SELECT 1 FROM ct_company_users cu WHERE cu.company_id=bt_caregivers.owner_company_id
              AND cu.user_code=NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status='approved')))
    WITH CHECK (current_setting('grompil.platform_operator', true) = 'true'
        OR (owner_company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT AND EXISTS (
            SELECT 1 FROM ct_company_users cu WHERE cu.company_id=bt_caregivers.owner_company_id
              AND cu.user_code=NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status='approved')));

DROP POLICY IF EXISTS dt_caregiver_identifiers_scope ON dt_caregiver_identifiers;
DROP POLICY IF EXISTS dt_caregiver_identifiers_select ON dt_caregiver_identifiers;
DROP POLICY IF EXISTS dt_caregiver_identifiers_write ON dt_caregiver_identifiers;
CREATE POLICY dt_caregiver_identifiers_select ON dt_caregiver_identifiers FOR SELECT
    USING (
        (company_id IS NULL AND (current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_identifiers.caregiver_code AND bc.owner_company_id IS NULL)))
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_identifiers.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_identifiers.company_id)))
    );
CREATE POLICY dt_caregiver_identifiers_write ON dt_caregiver_identifiers FOR ALL
    USING (current_setting('grompil.platform_operator', true) = 'true'
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_identifiers.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_identifiers.company_id))))
    WITH CHECK (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_identifiers.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_identifiers.company_id)))
    );

DROP POLICY IF EXISTS dt_caregiver_contacts_scope ON dt_caregiver_contacts;
DROP POLICY IF EXISTS dt_caregiver_contacts_select ON dt_caregiver_contacts;
DROP POLICY IF EXISTS dt_caregiver_contacts_write ON dt_caregiver_contacts;
CREATE POLICY dt_caregiver_contacts_select ON dt_caregiver_contacts FOR SELECT
    USING (
        (company_id IS NULL AND (current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_contacts.caregiver_code AND bc.owner_company_id IS NULL)))
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_contacts.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_contacts.company_id)))
    );
CREATE POLICY dt_caregiver_contacts_write ON dt_caregiver_contacts FOR ALL
    USING (current_setting('grompil.platform_operator', true) = 'true'
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_contacts.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_contacts.company_id))))
    WITH CHECK (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_contacts.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_contacts.company_id)))
    );

DROP POLICY IF EXISTS dt_caregiver_locations_scope ON dt_caregiver_locations;
DROP POLICY IF EXISTS dt_caregiver_locations_select ON dt_caregiver_locations;
DROP POLICY IF EXISTS dt_caregiver_locations_write ON dt_caregiver_locations;
CREATE POLICY dt_caregiver_locations_select ON dt_caregiver_locations FOR SELECT
    USING (
        (company_id IS NULL AND (current_setting('grompil.platform_operator', true) = 'true'
            OR EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_locations.caregiver_code AND bc.owner_company_id IS NULL)))
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_locations.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_locations.company_id)))
    );
CREATE POLICY dt_caregiver_locations_write ON dt_caregiver_locations FOR ALL
    USING (current_setting('grompil.platform_operator', true) = 'true'
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_locations.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_locations.company_id))))
    WITH CHECK (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND EXISTS (SELECT 1 FROM bt_caregivers bc WHERE bc.caregiver_code = dt_caregiver_locations.caregiver_code
                AND (bc.owner_company_id IS NULL OR bc.owner_company_id = dt_caregiver_locations.company_id)))
    );

INSERT INTO ft_substitutions (company_id, "key", "value", code)
VALUES
    (0, 'dispensing_locks_title', 'Open prescription corrections', 'EN'),
    (0, 'dispensing_locks_intro', 'Review open correction sessions for this company. A lock can only be released after at least 15 minutes without activity.', 'EN'),
    (0, 'dispensing_locks_empty', 'There are no open prescription corrections.', 'EN'),
    (0, 'dispensing_locks_prescription', 'Prescription', 'EN'),
    (0, 'dispensing_locks_session', 'Dispensing session', 'EN'),
    (0, 'dispensing_locks_opened_by', 'Opened by', 'EN'),
    (0, 'dispensing_locks_last_activity', 'Last activity', 'EN'),
    (0, 'dispensing_locks_inactive_duration', 'Inactive for', 'EN'),
    (0, 'dispensing_locks_inactive_duration_unit', 'minutes', 'EN'),
    (0, 'dispensing_locks_status', 'Status', 'EN'),
    (0, 'dispensing_locks_actions', 'Actions', 'EN'),
    (0, 'dispensing_locks_inactive_minutes', '{minutes} min inactive', 'EN'),
    (0, 'dispensing_locks_active', 'Active', 'EN'),
    (0, 'dispensing_locks_stale', 'Stale', 'EN'),
    (0, 'dispensing_locks_clear', 'Release lock', 'EN'),
    (0, 'dispensing_locks_confirm', 'Release this stale lock? The correction session will be cancelled. The dispensing history will be preserved.', 'EN'),
    (0, 'dispensing_locks_cleared', 'The lock was released. The correction session was cancelled and its history preserved.', 'EN'),
    (0, 'dispensing_locks_not_stale', 'This session was recently active or has already been released.', 'EN'),
    (0, 'dispensing_locks_failed', 'The lock could not be released. Please try again later.', 'EN'),
    (0, 'dispensing_locks_title', 'Corrections de prescription ouvertes', 'FR'),
    (0, 'dispensing_locks_intro', 'Consultez les sessions de correction ouvertes pour cette entreprise. Un verrou ne peut être libéré qu’après au moins 15 minutes d’inactivité.', 'FR'),
    (0, 'dispensing_locks_empty', 'Aucune correction de prescription n’est ouverte.', 'FR'),
    (0, 'dispensing_locks_prescription', 'Prescription', 'FR'),
    (0, 'dispensing_locks_session', 'Session de délivrance', 'FR'),
    (0, 'dispensing_locks_opened_by', 'Ouverte par', 'FR'),
    (0, 'dispensing_locks_last_activity', 'Dernière activité', 'FR'),
    (0, 'dispensing_locks_inactive_duration', 'Inactive depuis', 'FR'),
    (0, 'dispensing_locks_inactive_duration_unit', 'minutes', 'FR'),
    (0, 'dispensing_locks_status', 'Statut', 'FR'),
    (0, 'dispensing_locks_actions', 'Actions', 'FR'),
    (0, 'dispensing_locks_inactive_minutes', 'Inactive depuis {minutes} min', 'FR'),
    (0, 'dispensing_locks_active', 'Active', 'FR'),
    (0, 'dispensing_locks_stale', 'En attente', 'FR'),
    (0, 'dispensing_locks_clear', 'Libérer le verrou', 'FR'),
    (0, 'dispensing_locks_confirm', 'Libérer ce verrou inactif ? La session de correction sera annulée. L’historique de délivrance sera conservé.', 'FR'),
    (0, 'dispensing_locks_cleared', 'Le verrou a été libéré. La session a été annulée et son historique est conservé.', 'FR'),
    (0, 'dispensing_locks_not_stale', 'Cette session a été active récemment ou a déjà été libérée.', 'FR'),
    (0, 'dispensing_locks_failed', 'Impossible de libérer le verrou. Veuillez réessayer plus tard.', 'FR'),
    (0, 'dispensing_locks_title', 'Offene Rezeptkorrekturen', 'DE'),
    (0, 'dispensing_locks_intro', 'Offene Korrektursitzungen dieses Unternehmens anzeigen. Eine Sperre kann erst nach mindestens 15 Minuten ohne Aktivität freigegeben werden.', 'DE'),
    (0, 'dispensing_locks_empty', 'Es sind keine offenen Rezeptkorrekturen vorhanden.', 'DE'),
    (0, 'dispensing_locks_prescription', 'Rezept', 'DE'),
    (0, 'dispensing_locks_session', 'Abgabesitzung', 'DE'),
    (0, 'dispensing_locks_opened_by', 'Geöffnet von', 'DE'),
    (0, 'dispensing_locks_last_activity', 'Letzte Aktivität', 'DE'),
    (0, 'dispensing_locks_inactive_duration', 'Inaktiv seit', 'DE'),
    (0, 'dispensing_locks_inactive_duration_unit', 'Minuten', 'DE'),
    (0, 'dispensing_locks_status', 'Status', 'DE'),
    (0, 'dispensing_locks_actions', 'Aktionen', 'DE'),
    (0, 'dispensing_locks_inactive_minutes', 'Seit {minutes} Min. inaktiv', 'DE'),
    (0, 'dispensing_locks_active', 'Aktiv', 'DE'),
    (0, 'dispensing_locks_stale', 'Verwaist', 'DE'),
    (0, 'dispensing_locks_clear', 'Sperre freigeben', 'DE'),
    (0, 'dispensing_locks_confirm', 'Diese verwaiste Sperre freigeben? Die Korrektursitzung wird abgebrochen. Der Abgabeverlauf bleibt erhalten.', 'DE'),
    (0, 'dispensing_locks_cleared', 'Die Sperre wurde freigegeben. Die Korrektursitzung wurde abgebrochen und der Verlauf bleibt erhalten.', 'DE'),
    (0, 'dispensing_locks_not_stale', 'Diese Sitzung war kürzlich aktiv oder wurde bereits freigegeben.', 'DE'),
    (0, 'dispensing_locks_failed', 'Die Sperre konnte nicht freigegeben werden. Bitte versuchen Sie es später erneut.', 'DE'),
    (0, 'dispensing_locks_title', 'Open receptcorrecties', 'NL'),
    (0, 'dispensing_locks_intro', 'Bekijk open correctiesessies van dit bedrijf. Een lock kan pas worden vrijgegeven na minstens 15 minuten zonder activiteit.', 'NL'),
    (0, 'dispensing_locks_empty', 'Er zijn geen open receptcorrecties.', 'NL'),
    (0, 'dispensing_locks_prescription', 'Recept', 'NL'),
    (0, 'dispensing_locks_session', 'Afleversessie', 'NL'),
    (0, 'dispensing_locks_opened_by', 'Geopend door', 'NL'),
    (0, 'dispensing_locks_last_activity', 'Laatste activiteit', 'NL'),
    (0, 'dispensing_locks_inactive_duration', 'Inactiefgrens', 'NL'),
    (0, 'dispensing_locks_inactive_duration_unit', 'minuten', 'NL'),
    (0, 'dispensing_locks_status', 'Status', 'NL'),
    (0, 'dispensing_locks_actions', 'Acties', 'NL'),
    (0, 'dispensing_locks_inactive_minutes', '{minutes} min inactief', 'NL'),
    (0, 'dispensing_locks_active', 'Actief', 'NL'),
    (0, 'dispensing_locks_stale', 'Hangend', 'NL'),
    (0, 'dispensing_locks_clear', 'Lock vrijgeven', 'NL'),
    (0, 'dispensing_locks_confirm', 'Deze hangende lock vrijgeven? De correctiesessie wordt geannuleerd. De afleverhistoriek blijft bewaard.', 'NL'),
    (0, 'dispensing_locks_cleared', 'De lock is vrijgegeven. De correctiesessie is geannuleerd en de historiek bleef bewaard.', 'NL'),
    (0, 'dispensing_locks_not_stale', 'Deze sessie is recent actief geweest of werd al vrijgegeven.', 'NL'),
    (0, 'dispensing_locks_failed', 'De lock kon niet worden vrijgegeven. Probeer later opnieuw.', 'NL')
ON CONFLICT (company_id, "key", code) DO UPDATE
SET "value" = EXCLUDED."value", updated_at = now();

DO $$
DECLARE
    app_role NAME;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON bt_caregivers, dt_caregiver_identifiers, dt_caregiver_contacts, dt_caregiver_locations TO %I', app_role);
        EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dt_caregiver_identifiers_id_seq, dt_caregiver_contacts_id_seq, dt_caregiver_locations_id_seq TO %I', app_role);
    END IF;
END;
$$;
