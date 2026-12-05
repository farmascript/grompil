BEGIN;

-- Keep the existing price table as the single source for both shared catalog
-- values and company overrides. Legacy price-version rows remain company-bound.
ALTER TABLE public.dt_company_product_prices
    ALTER COLUMN company_id DROP NOT NULL,
    ALTER COLUMN company_product_id DROP NOT NULL,
    ALTER COLUMN amount DROP NOT NULL,
    ALTER COLUMN created_by_user_code DROP NOT NULL;

ALTER TABLE public.dt_company_product_prices
    ADD COLUMN IF NOT EXISTS cnk VARCHAR(7),
    ADD COLUMN IF NOT EXISTS pp NUMERIC(12,4),
    ADD COLUMN IF NOT EXISTS ap NUMERIC(12,4),
    ADD COLUMN IF NOT EXISTS btw_code TEXT,
    ADD COLUMN IF NOT EXISTS code_vvd TEXT,
    ADD COLUMN IF NOT EXISTS code_type TEXT,
    ADD COLUMN IF NOT EXISTS code_wett TEXT,
    ADD COLUMN IF NOT EXISTS pp_type TEXT,
    ADD COLUMN IF NOT EXISTS verkoops_vorm TEXT,
    ADD COLUMN IF NOT EXISTS bewaarcode TEXT,
    ADD COLUMN IF NOT EXISTS recept_nodig TEXT,
    ADD COLUMN IF NOT EXISTS stup_nr TEXT,
    ADD COLUMN IF NOT EXISTS catalogue_source VARCHAR(100) NOT NULL DEFAULT '';

UPDATE public.dt_company_product_prices price
SET cnk = product.cnk
FROM public.ct_company_products product
WHERE price.cnk IS NULL
  AND price.company_id = product.company_id
  AND price.company_product_id = product.id;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.dt_company_product_prices WHERE cnk IS NULL) THEN
        RAISE EXCEPTION 'Cannot add CNK to dt_company_product_prices: at least one existing row has no matching company product';
    END IF;
END;
$$;

ALTER TABLE public.dt_company_product_prices
    ALTER COLUMN cnk SET NOT NULL;

ALTER TABLE public.dt_company_product_prices
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_price_type_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_cnk_format_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_catalog_values_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_catalog_product_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_catalog_company_product_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_pp_nonnegative_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_ap_nonnegative_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_catalog_actor_check,
    DROP CONSTRAINT IF EXISTS dt_company_product_prices_company_actor_check;

ALTER TABLE public.dt_company_product_prices
    ADD CONSTRAINT dt_company_product_prices_price_type_check
        CHECK (price_type IN ('base_purchase', 'public', 'public_maximum', 'other', 'catalog_info')),
    ADD CONSTRAINT dt_company_product_prices_cnk_format_check
        CHECK (cnk ~ '^[0-9]{7}$'),
    ADD CONSTRAINT dt_company_product_prices_catalog_values_check
        CHECK ((price_type = 'catalog_info' AND amount IS NULL)
            OR (price_type <> 'catalog_info' AND amount IS NOT NULL)),
    ADD CONSTRAINT dt_company_product_prices_catalog_product_check
        CHECK (price_type = 'catalog_info' OR (company_id IS NOT NULL AND company_product_id IS NOT NULL)),
    ADD CONSTRAINT dt_company_product_prices_catalog_company_product_check
        CHECK (price_type <> 'catalog_info' OR company_product_id IS NULL),
    ADD CONSTRAINT dt_company_product_prices_pp_nonnegative_check
        CHECK (pp IS NULL OR pp >= 0),
    ADD CONSTRAINT dt_company_product_prices_ap_nonnegative_check
        CHECK (ap IS NULL OR ap >= 0),
    ADD CONSTRAINT dt_company_product_prices_catalog_actor_check
        CHECK (price_type <> 'catalog_info' OR created_by_user_code IS NULL OR company_id IS NOT NULL),
    ADD CONSTRAINT dt_company_product_prices_company_actor_check
        CHECK (price_type = 'catalog_info' OR created_by_user_code IS NOT NULL);

CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_prices_shared_catalog_uidx
    ON public.dt_company_product_prices (cnk)
    WHERE price_type = 'catalog_info' AND company_id IS NULL AND is_active;

CREATE UNIQUE INDEX IF NOT EXISTS dt_company_product_prices_company_catalog_uidx
    ON public.dt_company_product_prices (company_id, cnk)
    WHERE price_type = 'catalog_info' AND company_id IS NOT NULL AND is_active;

CREATE INDEX IF NOT EXISTS dt_company_product_prices_catalog_lookup_idx
    ON public.dt_company_product_prices (cnk, company_id)
    WHERE price_type = 'catalog_info' AND is_active;

COMMENT ON COLUMN public.dt_company_product_prices.cnk IS
    'Seven-character CNK key. Company NULL rows hold shared catalog data; company-specific catalog rows override it.';
COMMENT ON COLUMN public.dt_company_product_prices.pp IS
    'Public price imported from prod_cnk_info.csv; 0.0000 is a real zero price, not missing data.';
COMMENT ON COLUMN public.dt_company_product_prices.ap IS
    'Purchase price imported from prod_cnk_info.csv; 0.0000 is a real zero price, not missing data.';
COMMENT ON COLUMN public.dt_company_product_prices.btw_code IS
    'Original btw field from prod_cnk_info.csv, preserved as source data.';
COMMENT ON COLUMN public.dt_company_product_prices.catalogue_source IS
    'Source identifier for imported catalog information, for example prod_cnk_info.csv.';
COMMENT ON TABLE public.dt_company_product_prices IS
    'Versioned company price overrides and shared CNK price/catalog information in one table. Shared rows use company_id NULL; company rows take precedence.';

ALTER TABLE public.dt_company_product_prices ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS dt_company_product_prices_company_scope ON public.dt_company_product_prices;
DROP POLICY IF EXISTS dt_company_product_prices_select ON public.dt_company_product_prices;
DROP POLICY IF EXISTS dt_company_product_prices_insert ON public.dt_company_product_prices;
DROP POLICY IF EXISTS dt_company_product_prices_update ON public.dt_company_product_prices;

CREATE POLICY dt_company_product_prices_select ON public.dt_company_product_prices
    FOR SELECT
    USING (
        company_id IS NULL
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM public.ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    );

CREATE POLICY dt_company_product_prices_insert ON public.dt_company_product_prices
    FOR INSERT
    WITH CHECK (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM public.ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    );

CREATE POLICY dt_company_product_prices_update ON public.dt_company_product_prices
    FOR UPDATE
    USING (
        (company_id IS NULL AND current_setting('grompil.platform_operator', true) = 'true')
        OR (
            company_id = NULLIF(current_setting('grompil.company_id', true), '')::BIGINT
            AND (
                current_setting('grompil.platform_operator', true) = 'true'
                OR EXISTS (
                    SELECT 1 FROM public.ct_company_users user_company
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
                    SELECT 1 FROM public.ct_company_users user_company
                    WHERE user_company.company_id = dt_company_product_prices.company_id
                      AND user_company.user_code = NULLIF(current_setting('grompil.user_code', true), '')
                      AND user_company.is_active AND user_company.approval_status = 'approved'
                )
            )
        )
    );

COMMIT;
