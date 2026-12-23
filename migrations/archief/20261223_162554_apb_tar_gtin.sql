-- Create the APB TAR19 CNK-to-GTIN relation.
-- TAR19 is a complete snapshot in the current APB delivery; load one row per GTIN.
BEGIN;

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
        EXECUTE format('GRANT SELECT ON TABLE public.xt_apb_tar_gtin TO %I', app_role);
        EXECUTE format('REVOKE INSERT, UPDATE, DELETE ON TABLE public.xt_apb_tar_gtin FROM %I', app_role);
    END IF;
END;
$$;

COMMIT;
