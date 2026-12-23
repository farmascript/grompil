-- Store the APB TAR66 relation between CNKs and attestation class codes.
BEGIN;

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

DO $$
DECLARE app_role NAME;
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
        EXECUTE format('GRANT SELECT ON TABLE public.xt_apb_tar_attestation_class TO %I', app_role);
        EXECUTE format(
            'REVOKE INSERT, UPDATE, DELETE ON TABLE public.xt_apb_tar_attestation_class FROM %I',
            app_role
        );
    END IF;
END;
$$;

COMMIT;
