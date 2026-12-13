# Functietoetsen per pagina

Op `dispense.php` kan de actie **Magistrale bereiding starten** aan een functietoets worden gekoppeld. Ze opent het invoerscherm van de magistrale module; de bedrijfsgebonden toegangscontrole blijft gelden. De migratie `20261211_135804_dispensing_start_compounding.sql` voegt deze actie toe aan de toegestane databasewaarden.

De functietoetsbalk staat onderaan elke geregistreerde applicatiepagina. De configuratie is per pagina: dezelfde toets kan op verschillende pagina’s een andere actie uitvoeren.

## Beheerworkflow

### Platformbeheerder

1. Open in het platformbeheer **Functietoetsen aflevermodule** (`platform-dispensing-keys.php`).
2. Kies bij **Pagina** de pagina waarop de toetsen actief moeten zijn.
3. Stel per rij de actie, titel en tooltip in. De platformbeheerder beheert F1–F12, Ctrl+F1–Ctrl+F12 en Shift+F1–Shift+F12.
4. Klik op **Opslaan**. De knop boven de kaart en de knop onderaan slaan hetzelfde formulier op.

### Company-beheerder

1. Open op het dashboard **Eigen functietoetsen** (`company-function-keys.php`). Dit is beschikbaar voor company-beheerders met `company.settings.manage`.
2. Kies bij **Pagina** de pagina waarop de Shift-toetsen actief moeten zijn.
3. Stel Shift+F1–Shift+F12 in en klik op **Opslaan**.
4. Kies **Platforminstelling overnemen** als de company geen eigen override meer moet hebben. De platformtoewijzing voor die pagina en toets wordt dan weer gebruikt.

Company-instellingen overschrijven alleen Shift-toetsen, en alleen binnen die company en pagina. F-toetsen en Ctrl-toetsen blijven platformbeheerd.

### Propageren

Het vinkje **Propageren** staat per functietoetsrij naast Tooltip. Als het is aangevinkt, past **Opslaan** dezelfde actie, bestemming, titel en tooltip toe op dezelfde toets op andere geregistreerde pagina’s waar de toets effectief op **Geen functie** staat. Een eerder gepropageerde instelling wordt bij een volgende opslag mee bijgewerkt zolang actie, bestemming en labels nog gelijk zijn aan de vorige broninstelling. Een afwijkende toewijzing blijft behouden. Voor company-instellingen geldt dezelfde regel na toepassing van de platformterugval.

Het vinkje **Forced** propageert de gekozen functietoets naar alle geregistreerde pagina’s en overschrijft daar bestaande toewijzingen. Voor bedrijfsinstellingen geldt dit binnen de actieve company; bij **Platforminstelling overnemen** worden bestaande company-overrides voor die toets verwijderd. Voor het opslaan verschijnt een bevestigingsvenster met de geselecteerde toetsen en de betrokken pagina’s. De actiekeuzelijst blijft de vaste actienaam tonen; een modulepad, URL of element-id staat alleen in het aparte bestemmingsveld.

Een actie die op een bepaalde pagina niet beschikbaar is, wordt daar als **Geen functie** behandeld. Zo kan een generieke actie, zoals **Modulepagina openen**, een eerder opgeslagen maar op die pagina onbruikbare afleveractie vervangen. Afleveracties zoals **Vrije verkoop** en **Voorschrift** zijn alleen zinvol in `dispense.php`.

## Acties en paginabestemmingen

- **Pagina** in de beheerkaart is de pagina waarop de sneltoets geldt.
- **Modulepagina openen** gevolgd door een modulepad is de bestemming die bij de sneltoets wordt geopend. De pagina zelf blijft haar normale toegangscontrole uitvoeren.
- **Webpagina openen** accepteert HTTP(S)-adressen en interne paden. Een nieuw tabblad is standaard; dit kan per toets worden uitgezet.
- **Focus naar invoerveld** en **Knop activeren** gebruiken een HTML-id op de doelpagina.
- Titels en tooltips worden per taal opgeslagen. Een lege titel of tooltip gebruikt de vertaalde standaardtekst van de actie.

De keuze bij **Pagina** en de bestemming van **Modulepagina openen** zijn dus twee verschillende zaken: de eerste bepaalt waar de toets werkt, de tweede waarheen de toets navigeert.

## Weergave en gebruik

- De balk staat vast onderaan de pagina. Op een desktop toont zij standaard de gewone F1–F12-laag; houd Ctrl of Shift ingedrukt om de overeenkomstige laag te tonen. De fysieke toetscombinatie voert de actie uit.
- Op een touchscreen zonder hover verschijnen laagknoppen voor F1–F12, Ctrl en Shift. Kies een laag om haar toetsen te tonen; kies de actieve laag opnieuw om terug te keren naar de gewone F-toetsen.
- De knoppen in de balk zijn ook aanklikbaar.
- Een toets met **Geen functie** blijft zichtbaar, maar voert niets uit.

## Pagina’s registreren

De modulebestemmingen komen uit `grompil_module_access_rules()` in `includes/module_access.php`. `fn_dispensingShortcutModuleTargets()` in `includes/dispensing_shortcuts.php` neemt alleen geregistreerde PHP-pagina’s op die werkelijk bestaan. Een vermelding in deze lijst maakt een pagina niet toegankelijk: de doelpagina blijft zelf rechten controleren.

Voeg een nieuwe gebruikerspagina aan `grompil_module_access_rules()` toe als zij als functietoetsbestemming beschikbaar moet zijn. Zo is onder meer `dashboard.php` geregistreerd met `company.settings.manage`.

## Gegevens en migraties

- Platformtoewijzingen staan in `ft_platform_dispensing_function_keys`, met een primaire sleutel per `module_path` en `key_code`.
- Company-overrides voor Shift-toetsen staan in `ct_company_dispensing_function_keys`, per `company_id`, `module_path` en `key_code`.
- `action_config` en taalafhankelijke labels worden als JSONB bewaard.
- Bestaande databases moeten alle nog niet uitgevoerde functietoetsmigraties in timestampvolgorde uitvoeren. De paginagebonden toewijzingen en company-overrides zijn toegevoegd in `migrations/20261202_150449_page_function_keys.sql`.

Belangrijke implementatiebestanden zijn `includes/dispensing_shortcuts.php`, `assets/function-keys.js`, `assets/dispensing.js`, `src/admin/platform_dispensing_shortcuts.php`, `src/companies/company_function_keys.php` en de templates onder `tmpl/core/`.
