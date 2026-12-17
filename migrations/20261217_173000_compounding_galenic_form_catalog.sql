BEGIN;

ALTER TABLE public.xt_compounding_galenic_forms
    DROP CONSTRAINT IF EXISTS xt_compounding_galenic_forms_form_code_check,
    ADD CONSTRAINT xt_compounding_galenic_forms_form_code_check
        CHECK (form_code ~ '^([0-9]{2}|L[0-9]{2})$');

INSERT INTO public.xt_compounding_galenic_forms
    (form_code, description_nl, description_fr, source_key, source_reference)
VALUES
    ('L01', 'Aflevering', 'Délivrance', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L02', 'Aflevering Creme, Gel, Zalf,...', 'Délivrance crème, gel, pommade,…', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L03', 'Aflevering Oplossing I.G.', 'Délivrance solution usage interne', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L04', 'Aflevering Oplossing U.G.', 'Délivrance solution usage externe', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L05', 'Aflevering Poeders', 'Délivrance poudres', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L06', 'Aflevering verbandstoffen', 'Délivrance matériel de pansement', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L07', 'Cachetten', 'Cachets', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L08', 'Caps gelatinosa', 'Capsules gélatineuses', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L09', 'Capsules', 'Capsules', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L10', 'Collyria', 'Collyres', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L11', 'Comprimees', 'Comprimés', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L12', 'Consergens (Inwendig)', 'Conservateurs (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L13', 'Consergens (Uitwendig)', 'Conservateurs (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L14', 'Creme', 'Crème', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L15', 'Druppels (Inwendig)', 'Gouttes (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L16', 'Druppels (Uitwendig)', 'Gouttes (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L17', 'Emulsie (Inwendig)', 'Émulsion (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L18', 'Emulsie (Uitwendig)', 'Émulsion (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L19', 'Gel', 'Gel', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L20', 'Gelulen + Omhullen', 'Gélules + enrobage', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L21', 'Granulaten', 'Granulés', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L22', 'Guttae (Inwendig)', 'Gouttes (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L23', 'Guttae (Uitwendig)', 'Gouttes (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L24', 'Infusiones', 'Infusions', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L25', 'Inhalatio', 'Inhalation', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L26', 'Mengen thee', 'Mélange de tisane', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L27', 'Neusdruppels', 'Gouttes nasales', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L28', 'Neuszalf', 'Pommade nasale', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L29', 'Oculo guttae', 'Gouttes ophtalmiques', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L30', 'Onbekende gal. vorm', 'Forme galénique inconnue', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L31', 'Oogbad', 'Bain oculaire', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L32', 'Ooglotioon', 'Lotion ophtalmique', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L33', 'Oogzalf', 'Pommade ophtalmique', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L34', 'Oordruppels', 'Gouttes auriculaires', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L35', 'Oplossing (Inwendig)', 'Solution (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L36', 'Oplossing (Uitwendig)', 'Solution (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L37', 'Oplossing + Filtratie (Inwendig)', 'Solution + filtration (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L38', 'Oplossing + Filtratie (Uitwendig)', 'Solution + filtration (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L39', 'Ovules', 'Ovules', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L40', 'Parels', 'Perles', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L41', 'Pasta', 'Pâte', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L42', 'Pillen', 'Pilules', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L43', 'Poedermengsel (Inwendig)', 'Mélange de poudres (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L44', 'Poedermengsel (Uitwendig)', 'Mélange de poudres (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L45', 'Poeders verdelen (Inwendig)', 'Poudres divisées (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L46', 'Poeders verdelen (Uitwendig)', 'Poudres divisées (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L47', 'Pommatum', 'Pommade', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L48', 'Potio', 'Potion', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L49', 'Pulveres (Inwendig)', 'Poudres (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L50', 'Pulveres (Uitwendig)', 'Poudres (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L51', 'Pulvis (Inwendig)', 'Poudre (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L52', 'Pulvis (Uitwendig)', 'Poudre (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L53', 'Rectielen', 'Rectioles', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L54', 'Shampoo', 'Shampooing', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L55', 'Siroop', 'Sirop', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L56', 'Solutio (Inwendig)', 'Solution (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L57', 'Solutio (Uitwendig)', 'Solution (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L58', 'Species', 'Mélange de plantes', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L59', 'Strooipoeder', 'Poudre à saupoudrer', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L60', 'Suppo', 'Suppositoire', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L61', 'Suppo Baby', 'Suppositoire bébé', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L62', 'Suspensie (Inwendig)', 'Suspension (usage interne)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L63', 'Suspensie (Uitwendig)', 'Suspension (usage externe)', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L64', 'Theezakjes', 'Sachets de tisane', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L65', 'Unguentum', 'Onguent', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.'),
    ('L66', 'Zalf', 'Pommade', 'LOCAL', 'Transcribed from user-provided screenshots; internal form choice, not a RIZIV code.')
ON CONFLICT (form_code) DO UPDATE SET
    description_nl = EXCLUDED.description_nl,
    description_fr = EXCLUDED.description_fr,
    is_active = TRUE,
    source_key = EXCLUDED.source_key,
    source_reference = EXCLUDED.source_reference;

COMMENT ON TABLE public.xt_compounding_galenic_forms IS
    'Shared galenic-form choices. RIZIV rows use the official zone 37 code; LOCAL rows are internal choices and must not be sent as RIZIV codes.';

COMMIT;
