ALTER TABLE public.dt_customer_identifiers
    ADD COLUMN IF NOT EXISTS eid_last_updated_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS eid_valid_until DATE NULL;
