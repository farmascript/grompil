-- Preserve multiple language names and synonyms for one CNK in xt_prod.
-- Existing rows become the main name (volgcode 0).
BEGIN;

CREATE TABLE IF NOT EXISTS public.xt_prod (
    cnk             VARCHAR(7) NOT NULL,
    volgcode        INTEGER NOT NULL DEFAULT 0,
    description_nl  TEXT NOT NULL DEFAULT '',
    description_fr  TEXT NOT NULL DEFAULT '',
    source_code     VARCHAR(100) NOT NULL,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT xt_prod_pkey PRIMARY KEY (cnk, volgcode),
    CONSTRAINT xt_prod_cnk_nonempty_ck CHECK (btrim(cnk) <> ''),
    CONSTRAINT xt_prod_volgcode_nonnegative_ck CHECK (volgcode >= 0),
    CONSTRAINT xt_prod_source_code_nonempty_ck CHECK (btrim(source_code) <> '')
);

ALTER TABLE public.xt_prod
    ADD COLUMN IF NOT EXISTS volgcode INTEGER NOT NULL DEFAULT 0;

DO $$
DECLARE primary_key_name TEXT;
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.xt_prod'::regclass
          AND conname = 'xt_prod_volgcode_nonnegative_ck'
    ) THEN
        ALTER TABLE public.xt_prod
            ADD CONSTRAINT xt_prod_volgcode_nonnegative_ck CHECK (volgcode >= 0);
    END IF;

    SELECT conname INTO primary_key_name
    FROM pg_constraint
    WHERE conrelid = 'public.xt_prod'::regclass AND contype = 'p'
    LIMIT 1;

    IF primary_key_name IS NOT NULL THEN
        EXECUTE format('ALTER TABLE public.xt_prod DROP CONSTRAINT %I', primary_key_name);
    END IF;

    ALTER TABLE public.xt_prod
        ADD CONSTRAINT xt_prod_pkey PRIMARY KEY (cnk, volgcode);
END;
$$;

COMMENT ON TABLE public.xt_prod IS
    'Shared, company-independent product master. Each CNK can retain a main name and source-specific synonyms by sequence code.';
COMMENT ON COLUMN public.xt_prod.cnk IS
    'CNK stored as text so leading zeroes are preserved.';
COMMENT ON COLUMN public.xt_prod.volgcode IS
    'Source sequence within a CNK; sequence 0 is the main name and other values can retain synonyms.';

DO $$
DECLARE app_role NAME;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;
    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT SELECT ON TABLE public.xt_prod TO %I', app_role);
    END IF;
END;
$$;

COMMIT;
