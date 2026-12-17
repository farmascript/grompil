BEGIN;

UPDATE public.ct_company_roles
SET permissions = '["company.users.manage", "company.roles.manage", "company.settings.manage", "company.products.manage", "company.translations.manage", "pharmacy.dispense", "pharmacy.compounding"]'::jsonb,
    is_system = TRUE,
    updated_at = now()
WHERE name = 'Beheerder';

-- Names are unique with case sensitivity, so consolidate legacy spellings of
-- Beheerder into the canonical role and keep every assigned user on it.
UPDATE public.ct_company_users AS cu
SET company_role_id = canonical.id,
    updated_at = now()
FROM public.ct_company_roles AS alias
JOIN public.ct_company_roles AS canonical
  ON canonical.company_id = alias.company_id
 AND canonical.name = 'Beheerder'
WHERE cu.company_id = alias.company_id
  AND cu.company_role_id = alias.id
  AND lower(alias.name) = 'beheerder'
  AND alias.id <> canonical.id;

DELETE FROM public.ct_company_roles AS alias
USING public.ct_company_roles AS canonical
WHERE alias.company_id = canonical.company_id
  AND lower(alias.name) = 'beheerder'
  AND canonical.name = 'Beheerder'
  AND alias.id <> canonical.id;

-- Medewerker and Publiek are registration roles, but only Beheerder is a
-- system role for company staff.
UPDATE public.ct_company_roles AS cr
SET is_system = FALSE,
    updated_at = now()
WHERE lower(cr.name) IN ('medewerker', 'publiek')
  AND cr.is_system = TRUE;

DELETE FROM public.ct_company_roles AS alias
WHERE lower(alias.name) = 'medewerker'
  AND alias.name <> 'Medewerker'
  AND NOT EXISTS (
      SELECT 1
      FROM public.ct_company_users AS cu
      WHERE cu.company_id = alias.company_id
        AND cu.company_role_id = alias.id
  );

UPDATE public.ct_company_roles AS alias
SET name = 'Medewerker (eigen ' || alias.id::text || ')',
    updated_at = now()
WHERE lower(alias.name) = 'medewerker'
  AND alias.name <> 'Medewerker'
  AND EXISTS (
      SELECT 1
      FROM public.ct_company_users AS cu
      WHERE cu.company_id = alias.company_id
        AND cu.company_role_id = alias.id
  );

COMMIT;
