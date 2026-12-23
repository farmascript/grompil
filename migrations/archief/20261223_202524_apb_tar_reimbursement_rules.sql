-- Store fixed-length source records and date/CNK lookup fields from APB TAR23/30/31.
BEGIN;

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
        EXECUTE format(
            'GRANT SELECT ON TABLE public.xt_apb_tar23_rule, public.xt_apb_tar30_rule, public.xt_apb_tar31_rule TO %I',
            app_role
        );
        EXECUTE format(
            'REVOKE INSERT, UPDATE, DELETE ON TABLE public.xt_apb_tar23_rule, public.xt_apb_tar30_rule, public.xt_apb_tar31_rule FROM %I',
            app_role
        );
        EXECUTE format(
            'GRANT USAGE, SELECT ON SEQUENCE public.xt_apb_tar23_rule_id_seq, public.xt_apb_tar30_rule_id_seq, public.xt_apb_tar31_rule_id_seq TO %I',
            app_role
        );
    END IF;
END;
$$;

COMMIT;
