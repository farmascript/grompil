BEGIN;

ALTER TABLE ft_platform_dispensing_function_keys
    DROP CONSTRAINT IF EXISTS ft_platform_dispensing_function_keys_action_key_check;
ALTER TABLE ft_platform_dispensing_function_keys
    ADD CONSTRAINT ft_platform_dispensing_function_keys_action_key_check
    CHECK (action_key IN (
        'none',
        'focus_customer_search',
        'focus_product_search',
        'open_customer_modal',
        'toggle_customer_regex',
        'clear_product_search',
        'set_status_free_sale',
        'set_status_prescription',
        'close_dispensing',
        'discard_dispensing',
        'open_patient_history',
        'start_compounding',
        'open_url',
        'open_company_website',
        'focus_element',
        'click_element'
    ) OR action_key ~ '^open_page:[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*[.]php$');

ALTER TABLE ct_company_dispensing_function_keys
    DROP CONSTRAINT IF EXISTS ct_company_dispensing_function_keys_action_key_check;
ALTER TABLE ct_company_dispensing_function_keys
    ADD CONSTRAINT ct_company_dispensing_function_keys_action_key_check
    CHECK (action_key IN (
        'none',
        'focus_customer_search',
        'focus_product_search',
        'open_customer_modal',
        'toggle_customer_regex',
        'clear_product_search',
        'set_status_free_sale',
        'set_status_prescription',
        'close_dispensing',
        'discard_dispensing',
        'open_patient_history',
        'start_compounding',
        'open_url',
        'open_company_website',
        'focus_element',
        'click_element'
    ) OR action_key ~ '^open_page:[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*[.]php$');

COMMENT ON COLUMN ft_platform_dispensing_function_keys.action_key IS
    'Allow-listed function-key action; start_compounding opens the company-scoped magistral preparation entry screen.';

COMMIT;
