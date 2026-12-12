BEGIN;

CREATE INDEX IF NOT EXISTS bt_customers_company_last_name_prefix_idx
    ON bt_customers (company_id, lower(name_last) text_pattern_ops) WHERE is_active;

CREATE INDEX IF NOT EXISTS bt_customers_company_first_name_prefix_idx
    ON bt_customers (company_id, lower(name_first) text_pattern_ops) WHERE is_active;

COMMIT;
