BEGIN;

-- Ensure every company has one canonical administrator role with the full
-- company permission catalog.
INSERT INTO public.ct_company_roles
    (company_id, name, description, level, permissions, is_system)
SELECT c.id,
       r.name,
       r.description,
       r.level,
       '["company.users.manage", "company.roles.manage", "company.settings.manage", "company.products.manage", "company.translations.manage", "pharmacy.dispense", "pharmacy.compounding"]'::jsonb,
       TRUE
FROM public.bt_companies AS c
JOIN public.ft_roles AS r ON lower(r.name) = 'beheerder'
ON CONFLICT (company_id, name) DO UPDATE
SET permissions = EXCLUDED.permissions,
    is_system = TRUE,
    updated_at = now();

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

-- Medewerker and Publiek are still used by registration. Keep them as ordinary
-- tenant roles so Beheerder is the only built-in system role.
INSERT INTO public.ct_company_roles
    (company_id, name, description, level, permissions, is_system)
SELECT c.id, r.name, r.description, r.level, '[]'::jsonb, FALSE
FROM public.bt_companies AS c
JOIN public.ft_roles AS r ON lower(r.name) IN ('medewerker', 'publiek')
ON CONFLICT (company_id, name) DO NOTHING;

UPDATE public.ct_company_roles AS cr
SET is_system = FALSE,
    updated_at = now()
WHERE lower(cr.name) IN ('medewerker', 'publiek')
  AND cr.is_system = TRUE;

-- Remove unused case-only duplicates of the registration role. If a custom
-- variant has members, give it a distinct name and preserve its permissions.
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
SET name = CASE
        WHEN EXISTS (
            SELECT 1 FROM public.ct_company_roles AS existing
            WHERE existing.company_id = alias.company_id
              AND lower(existing.name) = 'medewerker (eigen)'
        ) THEN 'Medewerker (eigen ' || alias.id::text || ')'
        ELSE 'Medewerker (eigen)'
    END,
    updated_at = now()
WHERE lower(alias.name) = 'medewerker'
  AND alias.name <> 'Medewerker'
  AND EXISTS (
      SELECT 1
      FROM public.ct_company_users AS cu
      WHERE cu.company_id = alias.company_id
        AND cu.company_role_id = alias.id
  );

-- Preserve memberships in the old Apotheker role as an editable role without
-- changing its limited permissions. Remove it where nobody uses it.
UPDATE public.ct_company_roles AS cr
SET is_system = FALSE,
    updated_at = now()
WHERE lower(cr.name) = 'apotheker'
  AND cr.is_system = TRUE
  AND EXISTS (
      SELECT 1
      FROM public.ct_company_users AS cu
      WHERE cu.company_id = cr.company_id
        AND cu.company_role_id = cr.id
  );

DELETE FROM public.ct_company_roles AS cr
WHERE lower(cr.name) = 'apotheker'
  AND cr.is_system = TRUE
  AND NOT EXISTS (
      SELECT 1
      FROM public.ct_company_users AS cu
      WHERE cu.company_id = cr.company_id
        AND cu.company_role_id = cr.id
  );

COMMIT;
