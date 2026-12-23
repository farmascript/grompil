-- Import-ready APB TAR product, name and current price tables.
BEGIN;

CREATE TABLE IF NOT EXISTS public.xt_apb_tar_product (
    cnk VARCHAR(7) PRIMARY KEY
        CHECK (cnk ~ '^[0-9]{7}$'),
    source_supplement_date DATE NOT NULL,
    change_type CHAR(1) NOT NULL CHECK (change_type IN ('1', '2')),
    source_record VARCHAR(180) NOT NULL CHECK (char_length(source_record) = 180),
    imported_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.xt_apb_tar_name (
    cnk VARCHAR(7) NOT NULL
        REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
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
    cnk VARCHAR(7) NOT NULL
        REFERENCES public.xt_apb_tar_product (cnk) ON DELETE CASCADE,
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
            'GRANT SELECT ON TABLE public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price TO %I',
            app_role
        );
        EXECUTE format(
            'REVOKE INSERT, UPDATE, DELETE ON TABLE public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price FROM %I',
            app_role
        );
    END IF;
END;
$$;

COMMIT;
