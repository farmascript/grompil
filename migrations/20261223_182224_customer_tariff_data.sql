-- Minimal, time-aware patient tariff inputs. Store tariff-relevant facts only.
BEGIN;

CREATE TABLE IF NOT EXISTS public.xt_apb_reimbursement_categories (
    code VARCHAR(3) PRIMARY KEY
        CHECK (code ~ '^[A-Z0-9]{3}$'),
    label_nl VARCHAR(120) NOT NULL,
    label_fr VARCHAR(120) NOT NULL,
    label_en VARCHAR(120) NOT NULL,
    label_de VARCHAR(120) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
);

INSERT INTO public.xt_apb_reimbursement_categories
    (code, label_nl, label_fr, label_en, label_de, sort_order)
VALUES
    ('OXX', 'Geen terugbetaling', 'Aucun remboursement', 'No reimbursement', 'Keine Erstattung', 10),
    ('110', 'Gewone terugbetaling', 'Remboursement ordinaire', 'Standard reimbursement', 'Ordentliche Erstattung', 20),
    ('111', 'Verhoogde terugbetaling', 'Remboursement majoré', 'Increased reimbursement', 'Erhöhte Erstattung', 30)
ON CONFLICT (code) DO NOTHING;

CREATE TABLE IF NOT EXISTS public.dt_customer_reimbursement_profiles (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    reimbursement_category_code VARCHAR(3) NOT NULL
        REFERENCES public.xt_apb_reimbursement_categories (code) ON DELETE RESTRICT,
    mutuality_code VARCHAR(40)
        CHECK (mutuality_code IS NULL OR (btrim(mutuality_code) <> '' AND mutuality_code = upper(mutuality_code))),
    mutuality_category_code VARCHAR(40),
    cg1_code VARCHAR(40),
    cg2_code VARCHAR(40),
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE,
    source_checked_at TIMESTAMPTZ,
    source_key VARCHAR(32) NOT NULL DEFAULT 'manual'
        CHECK (source_key ~ '^[a-z][a-z0-9_-]{0,31}$'),
    source_reference VARCHAR(120),
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES public.bt_users (user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES public.bt_users (user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, customer_code)
        REFERENCES public.bt_customers (company_id, customer_code) ON DELETE RESTRICT,
    CHECK (valid_until IS NULL OR valid_until >= valid_from)
);
CREATE UNIQUE INDEX IF NOT EXISTS dt_customer_reimbursement_profiles_open_idx
    ON public.dt_customer_reimbursement_profiles (company_id, customer_code)
    WHERE valid_until IS NULL;
CREATE INDEX IF NOT EXISTS dt_customer_reimbursement_profiles_effective_idx
    ON public.dt_customer_reimbursement_profiles (company_id, customer_code, valid_from DESC, valid_until);

CREATE TABLE IF NOT EXISTS public.dt_customer_tariff_attestations (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    company_id BIGINT NOT NULL,
    customer_code VARCHAR(6) NOT NULL,
    attestation_type_code VARCHAR(80) NOT NULL
        CHECK (btrim(attestation_type_code) <> ''),
    attestation_number VARCHAR(120),
    is_hospitalized BOOLEAN,
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE,
    source_checked_at TIMESTAMPTZ,
    source_key VARCHAR(32) NOT NULL DEFAULT 'manual'
        CHECK (source_key ~ '^[a-z][a-z0-9_-]{0,31}$'),
    source_reference VARCHAR(120),
    created_by_user_code VARCHAR(6) NOT NULL REFERENCES public.bt_users (user_code) ON DELETE RESTRICT,
    updated_by_user_code VARCHAR(6) NOT NULL REFERENCES public.bt_users (user_code) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (company_id, customer_code)
        REFERENCES public.bt_customers (company_id, customer_code) ON DELETE RESTRICT,
    CHECK (valid_until IS NULL OR valid_until >= valid_from)
);
CREATE INDEX IF NOT EXISTS dt_customer_tariff_attestations_effective_idx
    ON public.dt_customer_tariff_attestations
        (company_id, customer_code, attestation_type_code, valid_from DESC, valid_until);

ALTER TABLE public.dt_customer_reimbursement_profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.dt_customer_tariff_attestations ENABLE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS dt_customer_reimbursement_profiles_company_scope
    ON public.dt_customer_reimbursement_profiles;
CREATE POLICY dt_customer_reimbursement_profiles_company_scope
    ON public.dt_customer_reimbursement_profiles FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM public.ct_company_users cu
            WHERE cu.company_id = dt_customer_reimbursement_profiles.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM public.ct_company_users cu
            WHERE cu.company_id = dt_customer_reimbursement_profiles.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );

DROP POLICY IF EXISTS dt_customer_tariff_attestations_company_scope
    ON public.dt_customer_tariff_attestations;
CREATE POLICY dt_customer_tariff_attestations_company_scope
    ON public.dt_customer_tariff_attestations FOR ALL
    USING (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM public.ct_company_users cu
            WHERE cu.company_id = dt_customer_tariff_attestations.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    )
    WITH CHECK (
        company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
        AND (current_setting('grompil.platform_operator', true) = 'true' OR EXISTS (
            SELECT 1 FROM public.ct_company_users cu
            WHERE cu.company_id = dt_customer_tariff_attestations.company_id
              AND cu.user_code = NULLIF(current_setting('grompil.user_code', true), '')
              AND cu.is_active AND cu.approval_status = 'approved'
        ))
    );

DO $$
DECLARE app_role TEXT;
BEGIN
    FOR app_role IN
        SELECT rolname FROM pg_roles
        WHERE rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    LOOP
        EXECUTE format('GRANT SELECT ON public.xt_apb_reimbursement_categories TO %I', app_role);
        EXECUTE format(
            'GRANT SELECT, INSERT, UPDATE ON public.dt_customer_reimbursement_profiles, public.dt_customer_tariff_attestations TO %I',
            app_role
        );
        EXECUTE format(
            'REVOKE DELETE ON public.dt_customer_reimbursement_profiles, public.dt_customer_tariff_attestations FROM %I',
            app_role
        );
        EXECUTE format(
            'GRANT USAGE, SELECT ON SEQUENCE public.dt_customer_reimbursement_profiles_id_seq, public.dt_customer_tariff_attestations_id_seq TO %I',
            app_role
        );
    END LOOP;
END;
$$;

COMMIT;
