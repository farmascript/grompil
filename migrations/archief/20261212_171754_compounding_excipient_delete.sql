BEGIN;

DO $$
DECLARE app_role NAME;
BEGIN
    SELECT rolname INTO app_role
    FROM pg_roles
    WHERE rolname::text = current_database() || '_app'
       OR rolname IN ('grompil_app', 'grompil_test_app', 'grompilc_app', 'grompilc_test_app')
    ORDER BY CASE WHEN rolname::text = current_database() || '_app' THEN 0 ELSE 1 END
    LIMIT 1;

    IF app_role IS NOT NULL THEN
        EXECUTE format('GRANT DELETE ON dt_company_compounding_preparation_lines, dt_company_compounding_weighings TO %I', app_role);
    END IF;
END;
$$;

COMMIT;
