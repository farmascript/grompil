-- Preserve patient tariff history while allowing records to be retired from active use.
BEGIN;

ALTER TABLE public.dt_customer_reimbursement_profiles
    ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;

ALTER TABLE public.dt_customer_tariff_attestations
    ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;

DROP INDEX IF EXISTS public.dt_customer_reimbursement_profiles_open_idx;
CREATE UNIQUE INDEX dt_customer_reimbursement_profiles_open_idx
    ON public.dt_customer_reimbursement_profiles (company_id, customer_code)
    WHERE valid_until IS NULL AND is_active;

CREATE INDEX IF NOT EXISTS dt_customer_reimbursement_profiles_active_idx
    ON public.dt_customer_reimbursement_profiles (company_id, customer_code, valid_from DESC)
    WHERE is_active;

CREATE INDEX IF NOT EXISTS dt_customer_tariff_attestations_active_idx
    ON public.dt_customer_tariff_attestations (company_id, customer_code, valid_from DESC)
    WHERE is_active;

COMMIT;
