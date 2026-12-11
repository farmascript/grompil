BEGIN;

CREATE TABLE IF NOT EXISTS public.xt_compounding_galenic_forms (
    form_code VARCHAR(3) PRIMARY KEY CHECK (form_code ~ '^[0-9]{2}$'),
    description_nl VARCHAR(160) NOT NULL,
    description_fr VARCHAR(160) NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    source_key VARCHAR(40) NOT NULL DEFAULT 'RIZIV',
    source_reference TEXT NOT NULL DEFAULT ''
);

INSERT INTO public.xt_compounding_galenic_forms
    (form_code, description_nl, description_fr, source_reference)
VALUES
    ('01', 'Gelulen', 'Gélules', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('08', 'Suppo volwassenen', 'Suppositoires adultes', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('09', 'Suppo kinderen', 'Suppositoires enfants', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('10', 'Ovulen', 'Ovules', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('11', 'Rectiolen', 'Rectioles', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('13', 'Ampullen', 'Ampoules', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('15', 'Te verdelen poeders', 'Poudres divisées', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('20', 'Oplossingen inwendig gebruik', 'Solutions à usage interne', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('21', 'Oplossingen uitwendig gebruik', 'Solutions à usage externe', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('27', 'Oogdruppels', 'Collyres', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('28', 'Ooglotion', 'Lotions ophtalmiques', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('30', 'Zalven', 'Pommades', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('31', 'Oogzalven', 'Pommades ophtalmiques', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('40', 'Gemengde poeders of planten', 'Poudres ou plantes mélangées', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('71', 'Omhulde gelulen', 'Gélules enrobées', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('90', 'Afleveringen als dusdanig', 'Délivrances telles quelles', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390'),
    ('91', 'Geprefabriceerde preparaten', 'Préparations préfabriquées', 'https://riziv.be/SiteCollectionDocuments/instructies_elektronische_facturatiegegevens.pdf#page=390')
ON CONFLICT (form_code) DO UPDATE SET
    description_nl = EXCLUDED.description_nl,
    description_fr = EXCLUDED.description_fr,
    is_active = TRUE,
    source_key = EXCLUDED.source_key,
    source_reference = EXCLUDED.source_reference;

WITH company_actor AS (
    SELECT company_id, min(user_code) AS user_code
    FROM ct_company_users
    WHERE is_active AND approval_status = 'approved'
    GROUP BY company_id
), default_packaging(description, charge_price, sort_order) AS (
    VALUES
        ('Zalftube klein', 1.00::NUMERIC, 10),
        ('Zalftube groot', 1.50::NUMERIC, 20),
        ('Fles glas 100 ml', 0.50::NUMERIC, 30),
        ('Fles glas 300 ml', 1.00::NUMERIC, 40),
        ('Knijpfles plastic 200 ml', 2.00::NUMERIC, 50),
        ('Containerpotje klein', 0.50::NUMERIC, 60),
        ('Containerpotje groot', 1.00::NUMERIC, 70),
        ('Zalfpot klein', 1.00::NUMERIC, 80),
        ('Zalfpot groot', 2.00::NUMERIC, 90),
        ('Blisterverpakking 10 stuks', 1.50::NUMERIC, 100)
)
INSERT INTO ct_company_compounding_packaging
    (company_id, description, charge_price, sort_order, updated_by_user_code)
SELECT company_actor.company_id, default_packaging.description, default_packaging.charge_price,
       default_packaging.sort_order, company_actor.user_code
FROM company_actor CROSS JOIN default_packaging
ON CONFLICT (company_id, description) DO NOTHING;

ALTER TABLE dt_company_compounding_preparations
    ADD COLUMN IF NOT EXISTS galenic_form_code VARCHAR(3)
        REFERENCES public.xt_compounding_galenic_forms(form_code) ON DELETE RESTRICT;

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
        EXECUTE format('GRANT SELECT ON public.xt_compounding_galenic_forms TO %I', app_role);
    END IF;
END;
$$;

COMMENT ON TABLE public.xt_compounding_galenic_forms IS
    'Shared RIZIV code list for galenic forms of magistral preparations (recordtype 40, zone 37).';
COMMENT ON COLUMN dt_company_compounding_preparations.galenic_form_code IS
    'Selected RIZIV galenic-form code; galenic_form retains its readable snapshot and optional local note.';

COMMIT;
