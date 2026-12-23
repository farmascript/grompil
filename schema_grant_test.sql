BEGIN;

GRANT CONNECT ON DATABASE grompilc_test TO grompilc_test_app;
GRANT USAGE ON SCHEMA public TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE
    ON ALL TABLES IN SCHEMA public TO grompilc_test_app;
GRANT USAGE, SELECT
    ON ALL SEQUENCES IN SCHEMA public TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ft_substitutions TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ft_access_ip_allowlist TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON st_kbo_lookup_attempts TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON bt_companies, ct_company_users, ct_company_pages TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ct_company_navigation_preferences TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ct_company_preferences TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ft_platform_navigation_preferences TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ft_platform_system_settings TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON st_platform_totp_credentials, st_platform_totp_recovery_codes TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ft_dd_varia TO grompilc_test_app;
DO $$
BEGIN
    IF to_regclass('public.xt_sam_public_products') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_sam_public_products TO grompilc_test_app';
    END IF;
    IF to_regclass('public.xt_sam_atc_classifications') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_sam_atc_classifications TO grompilc_test_app';
    END IF;
    IF to_regclass('public.xt_sam_compounding_catalog') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT, INSERT, DELETE ON public.xt_sam_compounding_catalog TO grompilc_test_app';
    END IF;
    IF to_regclass('public.xt_apb_tar_gtin') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_apb_tar_gtin TO grompilc_test_app';
        EXECUTE 'REVOKE INSERT, UPDATE, DELETE ON public.xt_apb_tar_gtin FROM grompilc_test_app';
    END IF;
    IF to_regclass('public.xt_apb_tar_product') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price TO grompilc_test_app';
        EXECUTE 'REVOKE INSERT, UPDATE, DELETE ON public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price FROM grompilc_test_app';
    END IF;
END;
$$;
DO $$
BEGIN
    IF to_regclass('public.xt_pharmacies') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_pharmacies TO grompilc_test_app';
    END IF;
END;
$$;
DO $$
BEGIN
    IF to_regclass('public.xt_compounding_raw_materials') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_compounding_raw_materials TO grompilc_test_app';
        EXECUTE 'REVOKE INSERT, UPDATE, DELETE ON public.xt_compounding_raw_materials FROM grompilc_test_app';
    END IF;
    IF to_regclass('public.xt_compounding_raw_material_sources') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_compounding_raw_material_sources TO grompilc_test_app';
        EXECUTE 'REVOKE INSERT, UPDATE, DELETE ON public.xt_compounding_raw_material_sources FROM grompilc_test_app';
    END IF;
    IF to_regclass('public.xt_compounding_reimbursement_codes') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON public.xt_compounding_reimbursement_codes TO grompilc_test_app';
        EXECUTE 'REVOKE INSERT, UPDATE, DELETE ON public.xt_compounding_reimbursement_codes FROM grompilc_test_app';
    END IF;
END;
$$;

ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO grompilc_test_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO grompilc_test_app;

GRANT SELECT, INSERT, UPDATE, DELETE ON st_password_reset_tokens, st_password_reset_attempts TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE ON bt_customers, dt_customer_locations TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE ON dt_dispensing_sessions TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON dt_company_customer_profiles TO grompilc_test_app;
GRANT SELECT ON xt_apb_reimbursement_categories TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE ON dt_customer_reimbursement_profiles, dt_customer_tariff_attestations TO grompilc_test_app;
REVOKE DELETE ON dt_customer_reimbursement_profiles, dt_customer_tariff_attestations FROM grompilc_test_app;
GRANT USAGE, SELECT ON SEQUENCE dt_customer_reimbursement_profiles_id_seq, dt_customer_tariff_attestations_id_seq TO grompilc_test_app;
GRANT SELECT, INSERT ON dt_dispensing_parties TO grompilc_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON dt_dispensing_lines TO grompilc_test_app;
GRANT SELECT, INSERT ON st_customer_audit_log TO grompilc_test_app;
GRANT USAGE, SELECT ON SEQUENCE bt_customers_id_seq, dt_customer_locations_id_seq, st_customer_audit_log_id_seq, dt_dispensing_parties_id_seq, dt_dispensing_lines_id_seq TO grompilc_test_app;
REVOKE DELETE ON bt_customers, dt_customer_locations FROM grompilc_test_app;
REVOKE UPDATE, DELETE ON st_customer_audit_log FROM grompilc_test_app;

COMMIT;
