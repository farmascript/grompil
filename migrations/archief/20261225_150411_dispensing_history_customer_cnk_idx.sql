BEGIN;

CREATE INDEX IF NOT EXISTS st_dispensing_history_lines_customer_cnk_idx
    ON public.st_dispensing_history_lines (customer_code, cnk, history_id)
    WHERE party_type = 'customer' AND customer_code IS NOT NULL;

COMMIT;
