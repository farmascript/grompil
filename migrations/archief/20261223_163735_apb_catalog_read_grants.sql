-- Ensure the active database application role can read APB catalog parents
-- and the read-only tariff reference tables.
BEGIN;

DO $$
DECLARE app_role NAME;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE (current_database() = 'grompil_test' AND rolname = 'grompilc_test_app')
       OR (current_database() = 'grompil' AND rolname = 'grompil_app')
       OR (current_database() = 'grompilc' AND rolname = 'grompilc_app')
       OR rolname::text = current_user
       OR rolname::text = current_database() || '_app'
    ORDER BY CASE
        WHEN current_database() = 'grompil_test' AND rolname = 'grompilc_test_app' THEN 0
        WHEN current_database() = 'grompil' AND rolname = 'grompil_app' THEN 0
        WHEN current_database() = 'grompilc' AND rolname = 'grompilc_app' THEN 0
        WHEN rolname::text = current_user THEN 1
        ELSE 2
    END
    LIMIT 1;

    IF app_role IS NOT NULL THEN
        EXECUTE format(
            'GRANT SELECT ON TABLE public.xt_apb_tar_gtin, public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price TO %I',
            app_role
        );
        EXECUTE format(
            'REVOKE INSERT, UPDATE, DELETE ON TABLE public.xt_apb_tar_gtin, public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price FROM %I',
            app_role
        );
    END IF;
END;
$$;

COMMIT;
