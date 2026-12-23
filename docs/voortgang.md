<!--
/**
 *
 * @date_cre: Sun 2026-10-18 20:35:46
 * @date_mut: Fri 2026-12-18
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Tracks Grompil progress, current status, and next steps.
 *
 */
-->

# Voortgang Grompil

## 23 december 2026

- APB TAR66 is toegevoegd als afzonderlijke read-only referentietabel met CNK-, supplementdatum- en attestklassekoppelingen. Meerdere klassecodes per CNK worden ondersteund; bijvoorbeeld Eliquis CNK `2843167` en rivaroxaban CNK `4791448` delen code `045`. De private Adminer-importgenerator bewaart de driecijferige code en valideert alle CNK's tegen TAR10. Voer migratie `migrations/20261223_201146_apb_tar66_attestation_class.sql` uit en genereer/importeer daarna het TAR66-bestand lokaal en op test. Softwareversie verhoogd naar `0.18.364`.
- De TAR-catalogusgenerator leegt bij een volledige herimport nu eerst de afhankelijke TAR66-tabel in dezelfde `TRUNCATE`-opdracht; importeer TAR66 na zo'n catalogusherimport opnieuw. De mislukte truncate op test is transactioneel teruggedraaid. Geen migratie nodig; softwareversie verhoogd naar `0.18.365`.
- TAR23, TAR30 en TAR31 hebben nu read-only referentietabellen en een gevalideerde Adminer-importgenerator. Die bewaart volledige APB-bronrecords, met CNK-, datum- en TAR30-wijzigingstypevelden. Voer `migrations/20261223_202524_apb_tar_reimbursement_rules.sql` uit en importeer de private, gesplitste SQL-bestanden lokaal en daarna op test. De generator bevestigde 86.870, 51.070 en 5.003 records. Versie verhoogd naar `0.18.366`.

- De modals voor mutualiteits- en attestgegevens ondersteunen toevoegen en wijzigen. Verwijderen zet een rij op inactief; met **Oude gegevens tonen** verschijnen inactieve rijen weer en kunnen ze opnieuw geactiveerd worden. `schema.sql` en migratie `migrations/20261223_193725_customer_tariff_active_flag.sql` voegen de statusvelden toe. Versie `0.18.363`.

- Het doorgestreepte adresicoon staat nu in een omlijnd label. De dynamische patiëntprofielknop behoudt zijn hover-title ook na wisselen van patiënt. Versie `0.18.362`.

- De modals voor mutualiteits-/terugbetalingsgegevens en attestgegevens tonen ook de registratiedatum van de laatste bronraadpleging. Versie `0.18.361`.

- In het afleverscherm is de tekst voor een ontbrekend adres vervangen door een doorgestreept adresicoon. Er zijn twee patiëntknoppen toegevoegd voor de bestaande mutualiteits-/terugbetalingsgegevens en attestgegevens; de modals tonen de opgeslagen tijdsgebonden gegevens voor de actieve patiënt. De standaard- en wide-layout hebben beide de knoppen, detailregel en modals. Versie `0.18.360`.

- Het patiëntprofielicoon heeft de hover-title nu ook expliciet in de wide-layout. De afspraak voor GUI-aanpassingen verduidelijkt dat alle actieve varianten en hun gerenderde componenten gecontroleerd moeten worden. Versie `0.18.359`.

- Het patiëntprofielicoon op het afleverscherm heeft nu ook een hover-title, gelijk aan zijn toegankelijke label. Versie `0.18.358`.

- De omschrijving op het kasticket is verder ingekort: maximaal 20 tekens per afdrukregel in plaats van 40. Langere productomschrijvingen lopen daardoor over extra regels in de omschrijvingskolom. Versie `0.18.357`.

- Minimale patientgebonden invoer voor tarifering voorbereid: `dt_customer_reimbursement_profiles` koppelt OXX/110/111 aan mutualiteitscode, Cat/CG1/CG2 en geldigheid; `dt_customer_tariff_attestations` is apart voor attesten zoals RVT. De bron-/raadpleegdatum wordt bewaard, het INSZ blijft in de bestaande versleutelde identifieropslag en de geboortedatum blijft op `bt_customers`. De referentiecode is `xt_apb_reimbursement_categories`; company-RLS voorkomt inzage tussen bedrijven. Nog geen invoerscherm of tariefberekening aangesloten. Migratie `migrations/20261223_182224_customer_tariff_data.sql`. Versie `0.18.356`.

- Eerste APB-databasestap: `xt_apb_tar_gtin` legt de TAR19-koppeling vast met GTIN als unieke sleutel en een CNK-index. CNK en GTIN blijven tekst zodat voorloopnullen behouden blijven. De migratie is `migrations/20261223_162554_apb_tar_gtin.sql`; nieuwe databases krijgen dezelfde tabel via `schema.sql`. `scripts/make_apb_tar19_adminer_sql.py` controleert TAR19-records en maakt buiten Git één transactioneel SQL-bestand voor Adminer. Als de huidige gebruiker tafeleigenaar is, verleent het SQL-bestand tijdelijk INSERT en trekt dat weer in vóór commit. De applicatierol houdt daarna alleen leesrechten. Versie `0.18.350`.

## 19 december 2026

- De sleutel- en lokale-vertalingsvelden op **Bedrijfsspecifieke vertalingen** zijn smaller gemaakt. De labels en inhoud staan naast elkaar; het dubbele label boven het veld voor de lokale vertaling is verwijderd. Versie `0.18.339`.

- De algemene tekst bij een gekozen vertaalkey heeft nu de vertaalde labeltekst **Algemene tekst** en wordt groter in een badge getoond. De ontbrekende labelvertalingen zijn toegevoegd in NL, FR, EN en DE. Versie `0.18.338`.

- Het scherm **Bedrijfsspecifieke vertalingen** heeft nu drie kaarten: een bestaande sleutel kiezen met de algemene tekst, de lokale vertaling invoeren en de bestaande lokale sleutels bekijken met acties om te wijzigen of te verwijderen. De potloodactie vult de sleutel en lokale tekst terug in de invoerkaart. Versie `0.18.337`.

- Het scherm **Bedrijfsspecifieke vertalingen** leest en beheert de overrides nu rechtstreeks in `src/lang/companies/<company_id>/lang_<taal>.php`. De company-overridebestanden zijn de bron voor deze schermen en runtime; het scherm gebruikt hiervoor geen `ft_substitutions`-rijen. Versie `0.18.336`.

## 18 december 2026

- De globale vertaling van `dispense_stock` is nu **Bestelrol** in het Nederlandse taalbestand en in de databaseschema-seed. Een idempotente migratie vult of corrigeert dezelfde vier globale vertaalrijen op bestaande databases. Na wijziging van `ft_substitutions` moeten de gepubliceerde PHP-taalbestanden opnieuw worden gegenereerd. Versie `0.18.335`.

- De visuele pagina’s **Kern** van Helder Farma staan als sjabloonoverschrijvingen onder `tmpl/companies/4`, gekoppeld aan het vaste bedrijfs-ID in plaats van de wijzigbare slug. Bedrijfssjablonen worden voortaan uitsluitend op ID gevonden. De bestaande sobere `default`-templates zijn de systeemstandaard; nieuwe bedrijven starten met `default`. Versie `0.18.334`.

- De pagina **Over ons** volgt nu de Kern-mockup met een kleurvlak en grote kop naast elkaar; voor Helder Farma staat **HELDERE ZORG** in het vlak, voor nieuwe bedrijven een vertaalde algemene zorgboodschap. Het scrolltempo van het digitale kruis is verhoogd van 22 naar 10 seconden per lus; bij voorkeur voor minder beweging is dat 15 seconden. Versie `0.18.332`.

- De publieke Kern-layout is live bevestigd op de testwebsite nadat de themawaarde voor slug `helder` was hersteld. De toegankelijkheidsnamen van het mobiele menu en de navigatie worden nu ook correct in de layout ingevuld. Versie `0.18.331`.

- De Helder Farma-themamigratie gebruikte een hoofdlettergevoelige reguliere expressie en kon daardoor `Apotheek Helder Farma` niet vinden. De naam wordt nu eerst genormaliseerd; het herstelbestand kiest de bestaande company rechtstreeks via slug `helder`. Versie `0.18.330`.

- Het thema **Kern** is geïmplementeerd voor de publieke bedrijfssite: strakke navigatie, responsive pagina’s en een vrijstaand groen apothekerskruis met scrollende datum, tweelettige dagcode, tijd en bedrijfsnaam. De Contactpagina haalt het openbare hoofdadres en openbare contactkanalen van de apotheek op; het facturatie-e-mailadres blijft privé. Nieuwe bedrijven starten standaard met Kern. Migratiescript stelt Helder Farma in op Kern en publiceert het hoofdtelefoonnummer. Versie `0.18.329`.

- Na sessieverloop verwijzen beveiligde pagina’s naar het inlogscherm van de laatst actieve company. De company-id blijft uitsluitend als navigatiehint bewaard bij een time-out en in een HttpOnly-cookie voor het geval de PHP-sessie verdwenen is. De login-URL wordt opnieuw opgezocht voor een actief bedrijf; aanmelden en alle toegangscontroles blijven vereist. Bij terugkeer naar platformbeheer wordt de hint gewist. Geen databasemigratie nodig; versie verhoogd naar `0.18.328`.

- De CNK-code op iedere productlijn in het afleverscherm opent bij klikken een Google-zoekopdracht naar de exacte tekst `"cnk <code>"` in een nieuw tabblad. Hover en toetsenbordfocus blijven de ATC-klasse tonen. De wijziging geldt voor zowel de standaard- als brede schermvariant via de gedeelde JavaScript- en CSS-bestanden. Geen databasemigratie nodig; versie verhoogd naar `0.18.327`.

- De activiteitsconversie toont consequent precies drie decimalen in zowel het pottenoverzicht als het bewerkmodaal: `3665.000000` wordt `3665.000`. De oorspronkelijke databaseprecisie blijft bij ongewijzigd opslaan behouden. Geen databasemigratie nodig; versie verhoogd naar `0.18.326`.

- De activiteitsconversie in het bewerkmodaal van een pot toont maximaal drie decimalen zonder overbodige nullen, net als het overzicht. Bij opslaan zonder wijziging van die conversie blijft de oorspronkelijke databaseprecisie behouden. Geen databasemigratie nodig; versie verhoogd naar `0.18.325`.

- Actieve potten hebben vóór **Etiket** een potloodknop. Deze opent het bestaande registratieformulier als bewerkmodaal met alle ingevulde potgegevens, **OK** en **Annuleren**. Opslaan wijzigt de bestaande pot binnen het huidige bedrijf zonder een nieuw potnummer toe te kennen; de zoekcontext blijft behouden en de bevestiging vermeldt potnummer en grondstofnaam. Annuleren bewaart niets. Geen databasemigratie nodig; versie verhoogd naar `0.18.324`.

- Bevestigingen bij toevoegen, inactief zetten en heractiveren noemen nu het potnummer en de grondstofnaam, bijvoorbeeld **De pot, #6 Levomenthol, is opnieuw actief.** De naam wordt binnen het huidige bedrijf uit de database opgehaald en veilig weergegeven. Geen databasemigratie nodig; versie verhoogd naar `0.18.323`.

- Klikken op **Inactief** in het analyseregister activeert de pot opnieuw, maakt **Etiket** en **Pot is leeg** weer beschikbaar en toont een eigen bevestigingsmelding. De server controleert de pot binnen het huidige bedrijf en wist de eerdere leegmarkering met bijbehorende datum en gebruiker. De zoekterm en grondstofselectie blijven bij heractivering behouden. Geen databasemigratie nodig; versie verhoogd naar `0.18.322`.

- Na **Pot is leeg** bevestigt het analyseregister nu dat de status van de pot is gewijzigd naar inactief. De melding over het toevoegen van een pot wordt alleen bij registratie gebruikt. De nieuwe bevestiging is beschikbaar in alle vier talen. Geen databasemigratie nodig; versie verhoogd naar `0.18.321`.

- Naast **Geregistreerde potten** staat een zoekveld voor de grondstofnaam. De server zoekt hoofdletterongevoelig met `%zoekterm%`, binnen het actieve bedrijf en een eventuele bestaande grondstofselectie. Leeg zoeken herstelt het overzicht; bij geen treffers verschijnt een melding. Geen databasemigratie nodig; versie verhoogd naar `0.18.320`.

- Het analyseregister toont het toevoegformulier in een modaal via **Pot toevoegen aan het analyseregister**; de geregistreerde potten blijven op de pagina staan. De kolom heet **ID**, conversie-eenheden hebben nu bronvertalingen in alle vier talen, en de toelichtingen verschijnen bij hover of toetsenbordfocus op de koptekst zonder info-icoon. Actieve potten tonen **Etiket** en **Pot is leeg** naast elkaar; inactieve potten tonen alleen hun status. Toevoegen vanuit een weegprotocol opent het modaal automatisch en behoudt de terugkeer naar het protocol. Geen databasemigratie nodig; versie verhoogd naar `0.18.319`.

- De productsuggesties starten nu direct bij iedere toetsaanslag vanaf drie tekens; de debounce is verwijderd. Een eerdere browseraanvraag wordt bij de volgende invoer afgebroken. Versie verhoogd naar `0.18.318`.

- Een productzoekopdracht met meerdere woorden gebruikt het eerste woord als naamvoorvoegsel en de volgende woorden als extra filters binnen dezelfde naam. Zo vindt `clamox 1000` ook `CLAMOXYL 1000`. De voorvoegselindex blijft bruikbaar. Versie verhoogd naar `0.18.317`.

- De productsuggesties starten na 40 ms zonder nieuwe toetsaanslag in plaats van 120 ms. De korte debounce voorkomt nog steeds een databaseverzoek per getypte letter. Versie verhoogd naar `0.18.316`.

- De specialiteitenzoeker gebruikt nu alleen exact CNK of een naam die met de ingevoerde tekst begint. Substring-, afkortings- en fuzzy-zoekwerk is verwijderd. B-tree-prefixindexen ondersteunen de naamzoekactie zonder `pg_trgm`; bestaande databanken hebben `migrations/20261218_140000_product_prefix_search.sql` nodig. Versie verhoogd naar `0.18.315`.

- De architectuurafspraak is uitgebreid: ook bestaande modules mogen geleidelijk objectgeoriënteerd worden aangepast wanneer ze voor ander werk toch worden gewijzigd, als dit de grenzen of herbruikbaarheid verbetert. Dit gebeurt per onderdeel en zonder algemene herschrijving. Versie verhoogd naar `0.18.314`.

- Vastgelegd als architectuurafspraak: toekomstige tarificatie op basis van APB-bestanden voor specialiteiten en magistrale bereidingen mag objectgeoriënteerd worden opgebouwd waar dit complexe regels, berekeningen en hergebruik helder segmenteert. De bestaande procedurele entrypoints en schermen blijven de integratie verzorgen; er komt geen algemene herschrijving. Snelheid wordt beoordeeld op basis van metingen, met aandacht voor bestandsinvoer, databaseverkeer en bulkverwerking. Zie [tariffing-architecture.md](tariffing-architecture.md). Versie verhoogd naar `0.18.313`.

## 17 december 2026

- Een bedrijfsbeheerder kan nu een gewone bedrijfsrol verwijderen vanuit **Aanpassen**, maar alleen als er geen medewerker aan gekoppeld is. De server controleert dit opnieuw bij de verwijdering; systeemrollen blijven beschermd. Als de ingebouwde registratierol **Medewerker** verwijderd is, wordt die bij een volgende personeelsregistratie zonder rechten opnieuw aangemaakt. Geen databasemigratie nodig; versie verhoogd naar `0.18.312`.

- Het beheerscherm voor vaste verpakkingen staat onder **Magistrale bereidingen → Instellingen** en is beschikbaar voor de bedrijfsbeheerder. Bij een individuele bereiding is nu ook **Varia** beschikbaar: de gebruiker vult de prijs eenmalig in. De omschrijving en prijs worden alleen als snapshot op die bereiding bewaard en komen niet als standaardwaarde in volgende bereidingen terecht. Geen databasemigratie nodig; de bestaande snapshotvelden worden gebruikt. Versie verhoogd naar `0.18.311`.

- Dubbele bedrijfsrollen die alleen verschillen in hoofdletters worden met `migrations/20261217_191000_company_role_case_duplicates.sql` samengevoegd: toewijzingen van `beheerder` gaan naar `Beheerder`; ongebruikte varianten van `medewerker` verdwijnen en gebruikte eigen varianten krijgen een aparte naam met behoud van rechten. Versie verhoogd naar `0.18.310`.

- Bedrijven krijgen voortaan één ingebouwde systeemrol: **Beheerder**, met alle zeven bedrijfsrechten, waaronder artikelbeheer, aflevering en magistrale bereidingen. De registratierollen **Medewerker** en **Publiek** blijven beschikbaar als gewone bedrijfsrollen, omdat accountregistratie ze gebruikt. De oude bedrijfs-systeemrol **Apotheker** wordt verwijderd als niemand hem gebruikt; bij bestaande toewijzingen blijft hij bestaan als gewone bewerkbare rol met de huidige beperkte rechten. De algemene accountrollen in `ft_roles` blijven ongewijzigd. Voer `migrations/20261217_190000_company_admin_only_system_role.sql` uit op bestaande databases. Versie verhoogd naar `0.18.309`.

- De naam van elke galenische vorm is nu afzonderlijk bewerkbaar in NL, FR, EN en DE. De invoerlijst toont alleen de tekst van de gebruikerstaal en valt terug op NL als die vertaling leeg is; de eerdere combinatie NL/FR is weg. Voer `migrations/20261217_184000_compounding_galenic_forms_translations.sql` uit op bestaande databases. Versie verhoogd naar `0.18.308`.

- Het galenische-vormbeheerscherm heeft nu bovenaan en onderaan een knop **Opslaan**. Versie verhoogd naar `0.18.307`.

- De zichtbaarheid van alle bestaande galenische vormen is met `migrations/20261217_183000_compounding_galenic_forms_default_hidden.sql` op `false` gezet; ook nieuwe rijen starten standaard op `false`. De platformbeheerder vinkt de vormen aan die in de invoerlijst moeten verschijnen. Versie verhoogd naar `0.18.306`.

- Het galenische-vormbeheerscherm is vereenvoudigd tot een doorlopende tabel met één rij per vorm. De kolommen heten nu **Sorteer**, **Tonen** en **Vervalt**; de tekst naast het selectievakje is verwijderd. De geldigheidsduur heeft een compact invoerveld voor 1–99 maanden. Versie verhoogd naar `0.18.305`.

- De platformbeheerder kan de gedeelde galenische-vormcatalogus beheren via `compounding-galenic-forms.php`: ASCII-sorteersleutel, opname in de keuzelijst en optionele geldigheidsduur in maanden. De keuzelijst bij invoer van magistrale bereidingen toont alleen actieve, aangevinkte vormen en sorteert op de ASCII-sleutel; dezelfde selectie wordt server-side gecontroleerd. Alle bestaande vormen starten verborgen (`false`), net als nieuwe rijen. Voer `migrations/20261217_180000_compounding_galenic_form_settings.sql` en `migrations/20261217_183000_compounding_galenic_forms_default_hidden.sql` uit op bestaande databases. `date_peremption` wordt hier opgeslagen als configuratie; automatische berekening of opslag van een vervaldatum op bereidingen is nog niet aangesloten. Versie verhoogd naar `0.18.304`.

- De galenische-vormkeuzelijst voor magistrale bereidingen is aangevuld met de vormen uit de twee aangeleverde schermafdrukken. Officiële RIZIV-codes blijven herkenbaar; bijkomende lokale opties gebruiken interne `L01`–`L66`-codes en zijn expliciet geen RIZIV-tariefcodes. Voer `migrations/20261217_173000_compounding_galenic_form_catalog.sql` uit op bestaande databases. Geen andere databasemigratie nodig; versie verhoogd naar `0.18.303`.

- Een gekozen arts wordt nu via zowel het gescande OG/RIZIV-nummer als **Arts toevoegen** aan de afleverpartij gekoppeld. Daardoor verschijnt de arts naast het receptgroepnummer en wordt die ook in de afleverhistoriek bewaard, inclusief bij een naamloze aflevering. De URL-manager kon niet worden bijgewerkt door twee dubbele menunummers; die zijn uniek gemaakt zodat de volledige startscriptsynchronisatie weer werkt. Geen databasemigratie nodig; versie verhoogd naar `0.18.302`.

- APB is gecontacteerd; APB-bestanden worden de bron voor een gedeelde productdata- en tarificatiestroom, waaronder specialiteiten en magistrale bereidingen. De technische documentatie volgt nog. Zodra die beschikbaar is, brengen we bestandsvelden, identifiers, versies, geldigheidsdatums en tariefregels in kaart. Daarna kunnen reële gegevens worden geïmporteerd en tarificatie voor de betrokken productcategorieën worden uitgewerkt. Tarificatie is nog niet aangesloten. Zie [magistral-compounding.md](magistral-compounding.md), [sam-public-products.md](sam-public-products.md) en [company-product-management.md](company-product-management.md).

## 13 december 2026

- Gevalideerde formules van voorraadbereidingen, halffabricaten en huisspecialiteiten kunnen via het protocol worden gecorrigeerd of aangevuld. Het openen van de bewerkmodus wijzigt niets; annuleren behoudt de gevalideerde situatie. Na bevestigde opslag gaat de formule terug naar concept en moet ze opnieuw worden gewogen en gevalideerd. Eerdere wegingen worden inactief gemaakt, blijven bewaard tot de nieuwe validatie slaagt en kunnen de nieuwe controle niet beïnvloeden. Protocol-PDF's van eerdere revisies blijven bewaard en zijn vanuit het protocol te openen; nieuwe PDF's overschrijven de oude niet. Voer op bestaande databases `migrations/20261213_160500_compounding_formula_weighing_revisions.sql` uit voordat deze functie wordt gebruikt. Dit is nog functionele testfase; er is geen productievalidatie uitgevoerd.

- De expliciete QZ-instellingen voor papierformaat, oriëntatie en herschaling maakten het analyselabel leeg. Die opties zijn teruggedraaid; QZ gebruikt weer de eerder werkende printerconfiguratie en de bestaande 89 × 36 mm-PDF. Versie verhoogd naar `0.18.290`.

- De PDF-preview was goed uitgelijnd, maar QZ liet de printerdriver het papierformaat en de schaling automatisch bepalen. Voor analyselabels stuurt QZ nu expliciet 89 × 36 mm, landscape, nulmarges en geen herschaling; de visuele PDF-layout zelf is niet aangepast. Dit staat als printerspecifieke instelling in het DYMO-profiel. Geen migratie nodig; versie verhoogd naar `0.18.289`.

- Na de linkermarge is nu ook de bovenmarge van het pot-ID gecorrigeerd. De ID en productomschrijving staan 3,2 mm lager in zowel de QZ-PDF als de browserafdruk; de wijziging staat in het DYMO-layoutprofiel met dezelfde terugvalwaarden. Geen migratie nodig; versie verhoogd naar `0.18.288`.

- De DYMO-labelinhoud was op de nieuwe proefafdruk links nog afgesneden. De veilige linkermarge is verder vergroot van 5,5 naar 10 mm; nummer, omschrijving, details en barcodeposities zijn daarop afgestemd. Ook de terugvallayout bij ontbrekende JSON-profielen gebruikt dezelfde instellingen. Geen migratie nodig; versie verhoogd naar `0.18.287`.

- Het analyseregister viel uit wanneer een deployment het JSON-layoutprofiel nog niet bevatte. Het profiel wordt nu alleen gelezen als het bestand bestaat en leesbaar is; anders gebruikt de pagina een ingebouwde DYMO-terugvallayout en blijft het analyseregister beschikbaar. De JSON-bestanden moeten wel mee gedeployed worden om het profiel buiten de broncode aanpasbaar te houden. Geen migratie nodig; versie verhoogd naar `0.18.286`.

- De DYMO-afdruk stond links nog te dicht bij de niet-bedrukbare rand. De hele labelinhoud is enkele millimeters naar rechts verschoven. Printerspecifieke afmetingen, marges, barcode- en tekstposities staan nu in `tmpl/labels/analysis/dymo_450_99012.json`; `default.json` kiest het actieve profiel. Een ander printer- of mediaformaat kan zo een eigen profielbestand krijgen zonder de algemene paginacode aan te passen. De huidige printerkeuze koppelt nog niet automatisch een andere QZ-printer aan een ander profiel. Geen migratie nodig; versie verhoogd naar `0.18.285`.

- Het analyselabel heeft nu een grotere barcode rechts van de lot-, vervaldatum-, locatie- en eventueel activiteitsregels. Activiteitsconversie verschijnt alleen als er een waarde is geregistreerd. De bovenmarge is kleiner en synoniemen staan hoger. De omschrijving krijgt bijna de hele bovenregel; de PDF forceert geen afbreking meer na een vaste tekenlengte. Browser- en QZ-afdruk gebruiken dezelfde gegevens. Geen migratie nodig; versie verhoogd naar `0.18.284`.

- Het analyselabel geeft nu extra ruimte boven de productomschrijving om afsnijden te voorkomen. De detailtitels zijn verkort naar **lot**, **vvd**, **loc.** en **syn.**. Zowel browserafdruk als QZ-directafdruk tonen onder het potnummer een Code 128-barcode; even lange cijferreeksen gebruiken Set C voor een compactere barcode. Geen migratie nodig; versie verhoogd naar `0.18.283`.

- De analyse-registervelden en schermteksten zijn aangevuld in Frans en Duits, zodat de labels de actieve taalcode volgen. De activiteits- en zoutconversie-iconen dragen nu ook `data-bs-title`; daardoor initialiseert de gedeelde footer ze als Bootstrap-tooltips nadat Bootstrap is geladen. Versie verhoogd naar `0.18.282`.

- De analysevelden heten nu **Activiteitsconversie** (lotwaarde uit het analysecertificaat) en **Zoutconversie** (stoichiometrische factor tussen base/actieve vorm en zoutvorm). Beide hebben een tooltip met uitleg en voorbeeld. De activiteitslijst toont biologische, massa- en vloeistofconcentraties; zoutconversie beperkt de eenheid tot `factor`. De zoutfactor staat in deze testversie technisch nog bij de potregistratie; vóór gebruik in berekeningen hoort die naar grondstofniveau te verhuizen. Geen migratie nodig; versie verhoogd naar `0.18.281`.

- De eenheidsvelden voor potsterkte, omzetting en densiteit in het analyseregister gebruiken nu `compounding_conversion_units` uit dd_varia. Potsterkte en omzetting tonen de gegroepeerde conversie-eenheden; densiteit toont alleen de dichtheidseenheden. Nieuwe waarden bewaren de stabiele dd_varia-sleutel; in het overzicht wordt het vertaalde label getoond. Bestaande vrije tekst blijft zichtbaar. De migratie `migrations/20261213_110354_compounding_conversion_units.sql` moet uitgevoerd zijn. Geen nieuwe migratie nodig; versie verhoogd naar `0.18.280`.

- De dd_varia-lijst `compounding_conversion_units` is toegevoegd met vijf categorieën en 23 meertalige conversie-eenheden, waaronder `mg/g`, `mcg/g`, `IE/mg`, `IE/g`, `% (m/v)`, `g/ml` en `mmol/l`. De eenheden kunnen via dd_varia uitgebreid of aangepast worden. Dit is alleen de beheerde keuzelijst; automatische berekeningen blijven buiten deze wijziging. Voer `migrations/20261213_110354_compounding_conversion_units.sql` uit; versie verhoogd naar `0.18.279`.

- De Forced-bevestiging faalde doordat de JSON-lijst met pagina’s dubbel HTML-gecodeerd was. Daardoor stopte JavaScript vóór het koppelen van de submitlistener. De lijst wordt nu één keer gecodeerd in het HTML-attribuut. Versie verhoogd naar `0.18.278`.

- De Forced-bevestiging werd niet geïnitialiseerd doordat de inline editorcode eerder draaide dan Bootstrap. De submitlistener wordt nu altijd vooraf ingesteld en haalt de Bootstrap-modal pas op bij submit; zonder Bootstrap is er een browserbevestiging als terugval. De server vereist nog steeds een bevestigingstoken voor Forced. Versie verhoogd naar `0.18.277`.

- De functietoetsinstellingen hebben nu naast **Propageren** de optie **Forced**. Na bevestiging overschrijft die dezelfde toets op alle geregistreerde pagina’s, ook bestaande toewijzingen; bij company-instellingen gebeurt dit binnen de company en kan **Platforminstelling overnemen** bestaande overrides wissen. De bevestiging vermeldt de toetsen en pagina’s. Geen databasemigratie nodig; versie verhoogd naar `0.18.276`.

- Naast **Propageren** is **Forced** toegevoegd aan platform- en bedrijfsbeheer voor functietoetsen. Het overschrijft dezelfde toets op alle geregistreerde pagina’s (of binnen de actieve company) en vraagt eerst bevestiging met de betrokken toetsen en pagina’s. Bij de bedrijfsoptie **Platforminstelling overnemen** verwijdert Forced bestaande overrides. Geen databasemigratie nodig; versie verhoogd naar `0.18.275`.

- De functietoetseditor houdt actienamen zoals **Modulepagina openen** vast in de keuzelijst; de ingestelde module blijft in het aparte bestemmingsveld staan. Bij opnieuw propageren worden eerdere identieke kopieën op andere pagina’s bijgewerkt, terwijl aangepaste toewijzingen behouden blijven. Geldt voor platform- en bedrijfsinstellingen. Geen databasemigratie nodig; versie verhoogd naar `0.18.274`.

## 12 december 2026

- Beheerders kunnen nu per apotheek meerdere eigen synoniemen aan dezelfde chemicalie koppelen, bijvoorbeeld `prl` aan prednisolone. De alias is alleen uniek binnen de apotheek en wordt meegenomen in het zoeken van zowel voorgeschreven bestanddelen als hulpstoffen. Het beheer staat bij de algemene bedrijfsinstellingen. Bestaande databases voeren `migrations/20261212_163942_company_compounding_raw_material_synonyms.sql` uit; versie verhoogd naar `0.18.251`.
- Bij terugkeer uit het analyseregister verschijnt een klein bevestigingsvenster met de grondstofomschrijving en het analysenummer van de geregistreerde pot. Het pot-ID blijft ingevuld en wordt gecontroleerd. De hulpstoffenzoeker heeft nu ook een locatiecodefilter, standaard uitgeschakeld. Geen databasemigratie nodig; versie verhoogd naar `0.18.250`.
- Bij iedere bestanddeelregel in het protocol staat nu rechts een administratief icoon dat het analyseregister opent voor die grondstof. De grondstof is vooraf geselecteerd; bestaande potten worden gefilterd op die grondstof. Als er nog geen potten zijn, kan de eerste direct worden geregistreerd, inclusief locatiecode. Na opslaan keert het scherm terug naar hetzelfde protocol en staat het nieuwe serienummer ingevuld en gecontroleerd in het pot-ID-veld. Geen databasemigratie nodig; versie verhoogd naar `0.18.249`.

## 11 december 2026

- Het invoerscherm voor magistrale bereidingen toont grondstoffen nu als opeenvolgende regels in één uitbreidende kaart. Zodra een eenheid wordt gekozen, verschijnt automatisch de volgende lege regel; galenische vorm, verpakking en posologie staan onder de grondstoffen. Het verpakkingsveld is smaller en de voorbeeldtekst bij de galenische vorm is verwijderd. Geen database-update nodig; versie verhoogd naar `0.18.228`.

### Magistrale posologieën en grondstofzoeken

- Grondstofzoeken voor magistrale bereidingen gebruikt nu een prefixmatch (predn%) bij normale invoer. Begint de invoer met een spatie, dan worden de resterende woorden in volgorde als deelmatches gezocht (%predn%succ); meerdere spaties gelden als één scheiding. Exact zoeken op een grondstof-CNK blijft werken. Geen database-update nodig; versie verhoogd naar 0.18.229.
- De volgende lege grondstofregel wordt nu ook aangemaakt wanneer de gebruiker het eenheidsveld verlaat nadat een eenheid is gekozen. Geen database-update nodig; versie verhoogd naar 0.18.230.
- De eenhedenkeuzelijst las per ongeluk de hoofdingang van dd_varia in plaats van de onderliggende eenheden. De lijst vraagt nu expliciet de opties onder _root op. Geen database-update nodig; versie verhoogd naar 0.18.231.
- Laden van protocolregels faalde doordat de weegsom als tekst werd samengevoegd met de numerieke fallback 0. De fallback is nu tekst '0', passend bij het resultaat van de weegsom. Geen database-update nodig; versie verhoogd naar 0.18.232.
- In het protocol-/wegingsoverzicht worden hoeveelheden tot maximaal drie decimalen getoond en ingevoerd. Pot-ID staat vóór de werkelijke weging; bij het verlaten van een gescand pot-ID controleert de server of de pot bij het bestanddeel hoort en meldt een mismatch als 'Verkeerde pot'. De knop 'Weging uit extra pot toevoegen' heet nu 'Pot is leeg' en voegt een nieuw scanpaar toe. Op het protocolscherm is de kaart 'Nieuwe bereiding' verborgen en de dubbele kleine grondstofnaam verwijderd. Geen database-update nodig; versie verhoogd naar 0.18.233.
- `dt_posology_templates.context_key` scheidt de posologieën voor specialiteiten en magistrale bereidingen; bestaande rijen blijven bij de specialiteiten. Bestaande databases voeren `migrations/20261211_151906_posology_contexts.sql` uit.
- Bij het starten van een magistrale bereiding kan de ingevoerde posologie afzonderlijk als magistrale favoriet worden bewaard.
- Bestanddeelzoeken gebruikt `xt_chem`: tekstzoeken start vanaf drie tekens en een volledige CNK uit de 05-reeks wordt exact opgezocht. De gekozen CNK wordt getoond; als er een canonieke grondstofkoppeling bestaat, wordt die ook gekoppeld.
- Het invoerscherm gebruikt één tekstveld per bestanddeel; de geselecteerde cataloguskoppeling blijft apart verborgen opgeslagen. Instructie staat vóór de hoeveelheid en is half zo breed. Eenheden komen uit de uitbreidbare `compounding_units`-lijst van **dd_varia**: `gr`, `mg`, `cc`, `ml`, `kg`, `IE`, `kIE`. Bestaande databases voeren `migrations/20261211_153453_compounding_units.sql` uit.
- Softwareversie verhoogd naar `0.18.227`.

## 2 december 2026

### Hele aantallen voor voorraadinstellingen

- Minimumstock, besteldrempel en bestelhoeveelheid accepteren en tonen nu hele aantallen zonder decimalen.
- De databasekolommen blijven numeriek compatibel; de invoervalidatie weigert voortaan decimalen voor deze drie instellingen. Stockbewegingen behouden decimalen voor producten die gewogen of fractioneel gemeten worden.
- Softwareversie verhoogd naar `0.18.73`.

### Subnummers voor URL-managermodules

- `sequence_number` ondersteunt nu hiërarchische waarden zoals `10.1` en `10.1.2`. De generator controleert unieke waarden en sorteert de onderdelen numeriek.
- De URL-manager toont subnummers met padding op het hoofdnummer, bijvoorbeeld `10.1` of `05.1`.
- Bestaande dubbele paginanummers zijn opgelost met subnummers: `select-company.php` 12.1, `dd-varia.php` 15.1, `sam-products-test.php` 16.1, `mb_caregivers.php` 17.1 en `release-notes.php` 21.1.
- Softwareversie verhoogd naar `0.18.72`.

### Catalogus zoeken in Artikelbeheer

- De productcatalogus in Artikelbeheer gebruikt nu type-ahead vanaf drie tekens, met debounce, annuleerbare verzoeken, toetsenbordnavigatie en een expliciete zoekknop als fallback.
- Productnamen en verpakkingsinformatie worden in de suggesties getoond. De gedeelde zoekfunctie `grompil_company_product_catalog_search()` blijft in `includes/company_products.php`, zodat andere modules dezelfde catalogusopvraag kunnen hergebruiken.
- De zoekfunctie ondersteunt woorddelen over naam en verpakkingsgrootte, bijvoorbeeld `dafalg fort 32`. De verpakkingsgrootte gebruikt de taal van de sessie waar die beschikbaar is en valt terug op de andere SAM-taal.
- Softwareversie verhoogd naar `0.18.71`.

### Functietoetsen per pagina en company-overrides

- De functietoetsbalk is uitgebreid van de aflevermodule naar alle geregistreerde applicatiepagina’s. Platformbeheerders stellen F1–F12, Ctrl+F1–Ctrl+F12 en Shift+F1–Shift+F12 per pagina in.
- Company-beheerders met `company.settings.manage` beheren Shift+F1–Shift+F12 per pagina vanuit **Eigen functietoetsen** op het dashboard. Een toets op **Platforminstelling overnemen** gebruikt de platformtoewijzing.
- Het vinkje **Propageren** kopieert een rij naar dezelfde toets op andere pagina’s waar geen bruikbare functie is ingesteld. Bestaande toewijzingen worden overgeslagen; acties die op een doelpagina niet beschikbaar zijn, gelden voor deze controle als niet ingesteld.
- Bij **Modulepagina openen** bepaalt de paginakeuze waar de sneltoets geldt; het modulepad bepaalt de bestemming. Paginabestemmingen zijn geregistreerd in `grompil_module_access_rules()` en blijven hun eigen toegangscontrole uitvoeren. `dashboard.php` is toegevoegd als companybeheerbestemming met `company.settings.manage`.
- De onderste balk toont op desktop de actieve F-laag; Ctrl- en Shift-lagen worden getoond zolang de modifier is ingedrukt. Touchapparaten zonder hover krijgen laagknoppen.
- De modulebestemming gebruikt nu een URL die relatief aan de applicatiebasis wordt opgelost. De cacheversie van `assets/function-keys.js` is verhoogd zodat browsers de reparatie ophalen.
- De volledige beheerworkflow, bediening, registratie en migratie staan in `docs/function-keys.md`; de dispensingdocumentatie verwijst ernaar.
- Bestaande databases moeten de nog niet uitgevoerde functietoetsmigraties in volgorde uitvoeren, waaronder `migrations/20261202_150449_page_function_keys.sql`.

## 29 november 2026

### Diagnostiek en vrijgave van hangende receptlocks

- Een company-beheerder krijgt een beveiligde pagina met open receptcorrectiesessies, receptnummer, gebruiker, sessie-ID en laatste activiteit.
- Een actieve afleversessie stuurt elke minuut een heartbeat. Vrijgave is uitsluitend mogelijk nadat 15 minuten zonder heartbeat zijn verstreken.
- Vrijgeven annuleert de sessie en registreert het tijdstip en de beheerder; de afleverhistoriek en sessiegegevens blijven bewaard.
- De databasepolicies beperken inzage en vrijgave tot de actieve company en company-beheerders met de vereiste rolmachtiging.
- De migratie 20261129_195503_dispensing_lock_admin_clearance.sql en de schema-aanpassing zijn aanwezig.
- De gebruiker heeft bevestigd dat het lockbeheerscherm operationeel werkt; de ontbrekende databasekolommen zijn via de migratie toegevoegd en de oude locks zijn vrijgegeven.
- De gedeelde adresinvoer toont bij elk officieel bevestigd adres een Google Maps-wereldbol. De link gebruikt WGS84-coördinaten waar beschikbaar en anders het bevestigde adres; bij het wijzigen van adresvelden verdwijnt de bevestiging en de link.
- De bestaande Google Maps-vertalingen worden gebruikt in de gedeelde adresinvoer. De softwareversie is verhoogd naar 0.18.70.
- De kolom Geopend door toont nu naast de gebruikerscode ook de leesbare naam uit bt_users.display_name.

### Volgende stap

- Publiceer de aangepaste template- en adreszoekbestanden. Controleer daarna in de adresformulieren van bedrijven, gebruikers, klanten en caregivers of bevestigde adressen een wereldbol tonen en gewijzigde adressen die weer verbergen.


## 27 november 2026

### Tijdelijke diagnose voor wachtwoordcontrole

- Tijdens de proefperiode toont de verplichte wachtwoordmodal na een geslaagde aanmelding welke wachtwoordcriteria faalden. Bij een veelgebruikt patroon wordt ook de aangetroffen tekenreeks getoond; het volledige wachtwoord wordt niet opgeslagen of getoond.
- **Actie vóór productie-uitrol:** verwijder de tijdelijke criteriumdiagnose, de sessieopslag en de weergave van het aangetroffen patroon. Behoud de wachtwoordbeleidcontrole en de algemene uitleg voor gebruikers. Details staan in `docs/platform-login-security.md`.

## 20 november 2026

### Naamgeving van SQL-migraties

- Nieuwe timestamped bestanden in `migrations/` volgen `YYYYMMDD_HHMMSS_omschrijving.sql`. `HHMMSS` is de werkelijke lokale tijd in 24-uursformaat en `Europe/Brussels`, inclusief seconden; gebruik geen vaste placeholdertijd.
- Bestaande migratiebestanden behouden hun historische naamgeving. De bonmigratie is hernoemd naar `migrations/20261120_124523_dispensing_receipts.sql`.
- Zie ook `docs/database-table-naming.md`.

## 12 november 2026

### MFA-label voor bedrijfsbeheerders

- De authenticator-accountnaam bevat nu de bedrijfs-slug en het acroniem van de beheerder, bijvoorbeeld `gromPil helder suppo`.
- Bedrijfsbeheerders met MFA-plicht moeten een acroniem hebben. Bij de eerste MFA-aanmelding wordt een ontbrekend acroniem eerst gevraagd; bestaande accountinstellingen laten het daarna niet meer leeg maken. De bestaande unieke index en servercontrole bewaken uniciteit binnen het bedrijf.
- De platformbeheerder behoudt zijn aparte QR-label.
- `scripts/reset_company_authenticators_once.sql` wist eenmalig TOTP-geheimen en herstelcodes van bedrijfsaccounts. Platformaccounts met `company_id IS NULL` blijven behouden. Alleen uitvoeren op lokale en testdatabase, en niet opnieuw nadat de authenticatoren opnieuw zijn ingesteld.
- Nieuwe vertalingen staan in NL, FR, EN en DE. Voer `php scripts/translations_1_import.php` en daarna `php scripts/translations_2_export.php` uit op de lokale en testomgeving.
- Applicatieversie bijgewerkt naar `0.18.1`.

## 11 november 2026

### Officiële adreskeuze en Maps-icoon

- Bij opslaan controleert het adresformulier opnieuw of er een officiële BeSt-adresmatch bestaat. Als die er is, moet de gebruiker de volledige adresregel aanklikken voordat de opslag doorgaat.
- Als er geen officiële match is of de adresdienst niet beschikbaar is, kan de gebruiker handmatige invoer expliciet bevestigen. De server controleert die bevestiging eveneens voor Belgische adressen.
- De Google Maps-link staat nu als toegankelijk wereldbolicoon naast de adresnaam in de adresoverzichten.
- Applicatieversie bijgewerkt naar `0.16.34`.

## 11 november 2026

### Opslaan van een nieuw adres herstellen

- De INSERT-query voor nieuwe adressen miste de parameter-placeholder voor `is_primary`, terwijl die waarde wel werd doorgegeven. Daardoor mislukte het toevoegen van een nieuw adres.
- De query gebruikt nu alle 17 parameters en zet `is_active` apart op `TRUE`.
- Applicatieversie bijgewerkt naar `0.16.33`.

## 11 november 2026

### Adrescoördinaten en Google Maps

- De gedeelde adreszoekfunctie neemt nu Lambert 72 en WGS84-coördinaten over uit de officiële BeSt-adressuggestie.
- Coördinaten worden opgeslagen bij gebruikers- en bedrijfsadressen. Als WGS84 beschikbaar is, toont het adresoverzicht een Google Maps-link.
- Handmatig ingevoerde adressen zonder broncoördinaten blijven geldig; daarvoor verschijnt geen kaartlink.
- Voer na deployment `scripts/20261111-150000_address_coordinates.sql` uit op elke database. Bestaande adressen krijgen coördinaten wanneer ze opnieuw via de officiële adressuggestie worden geselecteerd en opgeslagen.
- Applicatieversie bijgewerkt naar `0.16.32`.

## 11 november 2026

### Adresinvoer: gemeente vóór postcode

- In de gedeelde adresvelden-template staat nu Gemeente vóór Postcode. De veld- en tabvolgorde sluit zo aan op de adreszoeklogica, waarbij een gekozen gemeente de postcode invult.
- De wijziging geldt voor account-, registratie-, gebruikers- en bedrijfsformulieren die deze template gebruiken.
- Applicatieversie bijgewerkt naar `0.16.27`.

### Adreszoekveld en help bij adressen

- Bij een gekozen plaatsuggestie wordt de postcode overgenomen uit de beschikbare BeSt-velden, inclusief de alternatieve API-veldnaam. Bij een brede gemeente zonder concrete postcode blijft het veld leeg: de gemeente Sankt Vith heeft bijvoorbeeld meerdere postcodes en de API koppelt postcode-namen alleen in Vlaanderen.
- De cacheversie van `address-lookup.js` is verhoogd zodat browsers de bijgewerkte zoekcode ophalen.
- Naast “Adres toevoegen” staat nu een DokuWiki-helpicoon op level `users`; het pagina-ID staat in een HTML-template.
- Applicatieversie bijgewerkt naar `0.16.28`.

## 8 november 2026

### Herstel bedrijfskiezer HTTP 500

- `select-company.php` bevatte een SQL-string waarin `'known'` en andere PostgreSQL-stringwaarden niet als PHP-literals waren ge-escaped. Daardoor veroorzaakte de PHP-parser een HTTP 500 bij iedere opening van de pagina.
- De quotes zijn nu correct ge-escaped in de PHP-string. De wijziging repareert ook het pad voor het aanmaken van een company vanuit de KBO-gegevens.
- Applicatieversie bijgewerkt naar `0.16.26`.

## 25 oktober 2026

### Omgevingsafhankelijke credentials

- `includes/credentials_config.php` leest nu per installatie `settings_local.php` en aanvaardt uitsluitend `local`, `test` of `production`. Selectie op basis van bezoeker-IP, Host-header of proxyheaders wordt niet gebruikt.
- De locaties kiezen respectievelijk `credentials_local.php`, `credentials_db_test.php` en `credentials_db_production.php`. Dezelfde arraystructuur met `database`, `kbo` en `mail` blijft beschikbaar; secrets blijven buiten de webroots.
- `.gitignore` sluit `settings_local.php` uit. De lokale marker wordt met een `GROMPIL_ROOT`-controle beschermd tegen rechtstreekse webtoegang; CLI-opdrachten mogen hem laden.
- Ontbrekende of ongeldige markers en ontbrekende private credentials leiden niet tot een stille productie-fallback. De webapp toont de bestaande vertaalde databaseconfiguratiefout.
- README-, mail- en wachtwoordherstel-documentatie bijgewerkt. De databasecontrolehelper gebruikt nu dezelfde selector.

### Huidige stand

- De code verwacht dat elke installatie een eigen `settings_local.php` in de projectroot heeft en dat de corresponderende credentialsfile één niveau boven de hostingwebroot staat. Er zijn in deze wijziging geen lokale of hostingsecrets aangemaakt of gekopieerd.

### Volgende stap

1. Maak lokaal `settings_local.php` met `location => local` en plaats `credentials_local.php` buiten de lokale webroot.
2. Maak op de host afzonderlijke markers in `public_html` (`production`) en `grompil_test` (`test`), en plaats `credentials_db_production.php` en `credentials_db_test.php` erboven.
3. Vul in elk credentialsbestand uitsluitend de gegevens van de bijbehorende omgeving in; gebruik aparte databasegebruikers en controleer de verbinding eerst op test.

## 24 oktober 2026

### Historische naamgeving database-migraties

- De toenmalige conventie was `YYYYMMDD-HHMMSS_omschrijving.sql`; oudere bestanden behouden die historische naam. De actuele conventie voor nieuwe migraties staat bovenaan dit document en in `docs/database-table-naming.md`.

### Klantenmonitor per bedrijf

- Een aparte pagina **Klanten beheren** toegevoegd voor beheerders met het bedrijfsrecht `company.users.manage`. De pagina gebruikt steeds de actieve bedrijfscontext; een bedrijfskiezer is niet nodig en een beheerder kan geen klanten van andere bedrijven opzoeken.
- De type-ahead zoekt serverzijdig op naam, e-mailadres, acroniem of gebruikersnummer, vanaf twee tekens, en toont maximaal twintig suggesties. Alleen klantaccounts (globaal en binnen het bedrijf level 200 of hoger) verschijnen.
- Na keuze toont de pagina accountstatus, goedkeuringsstatus, bedrijfsrol en -toegang, aanmaakdatum en laatste aanmelding. Er zijn geen wijzigingsacties of adresgegevens op deze monitor.
- `migrations/20261024-105957_customer_monitor_search.sql` voegt prefixindexen voor de drie tekstvelden toe. Voer deze migratie uit op de testdatabase en later op productie voordat je de pagina daar gebruikt. `schema.sql` bevat dezelfde indexen.
- Nieuwe teksten zijn toegevoegd voor NL, FR, EN en DE. Navigatiemetadata is toegevoegd en de applicatieversie is bijgewerkt naar `0.5.0`.

### Huidige stand

- De klantenmonitor is in de code opgenomen en beperkt alle zoek- en detailopvragingen tot het actieve bedrijf. De database-indexmigratie moet nog op de betreffende database worden uitgevoerd.

### Volgende stap

1. Voer `migrations/20261024-105957_customer_monitor_search.sql` uit op de lokale database en importeer/publiceer de nieuwe vertalingen.
2. Meld aan als beheerder van een bedrijf en controleer dat de navigatie naar **Klanten beheren** verschijnt; probeer een klant op naam, e-mailadres en acroniem te vinden.
3. Controleer dat een medewerker zonder `company.users.manage` geen toegang heeft en dat een andere bedrijfscontext geen klantgegevens kan teruggeven.

### Resetlink opnieuw versturen en platformparameters

- Na het eerste resetverzoek toont de pagina geen e-mailveld meer, maar een knop **Link opnieuw versturen**. De knop gebruikt hetzelfde adres en dezelfde CSRF-bescherming.
- Het maximum en de schuivende wachttijd zijn instelbaar in **Beheeromgeving → Systeemparameters**. De standaard blijft drie aanvragen per e-mailadres per 15 minuten, inclusief de eerste. Na het maximum wordt de knop tijdelijk uitgeschakeld en automatisch weer actief na de wachttijd. De aanvullende grens van twintig verzoeken per IP per uur blijft gelden.
- De instellingen staan in `platform_system_settings`; `migrations/20261024-110624_platform_system_settings.sql` maakt de tabel aan en stelt de beginwaarden in. De tabel bevat uitsluitend niet-geheime runtimeparameters: de applicatie kan ze lezen en alleen de platformbeheerder kan ze wijzigen. Bewaar hier geen wachtwoorden of sleutels.
- Uitrol: maak een databaseback-up en voer de migratie uit op elke database. De bijgewerkte `schema.sql` bevat dezelfde tabel en beleidsregels.

## 21 oktober 2026

### Wachtwoordherstel

- De login bevat **Wachtwoord vergeten?**, met behoud van de bedrijfsroute. Aanvragen via `forgot-password.php` versturen met de bestaande SMTP-helper een eenmalige resetlink; `reset-password.php` laat een nieuw wachtwoord instellen.
- Nieuwe migratie `migrations/20261021-183938_password_reset.sql` en overeenkomstige aanvulling in `schema.sql`: gehashte resettokens, verzoeklimieten en `users.auth_version` voor het ongeldig maken van eerdere sessies na reset. Gewone logins blijven vóór de migratie bruikbaar.
- Links verlopen na 30 minuten, zijn aan het account en bedrijf gebonden en worden bij gebruik of vervanging ongeldig. De schermbevestiging onthult niet of een account bestaat. Aanvragen zijn begrensd per IP en per e-mailadres/bedrijf; formulieren gebruiken CSRF. Geldige mailtokens verdwijnen via een redirect uit de zichtbare URL.
- Zeventien nieuwe vertaalkeys voor schermen en e-mail toegevoegd in NL, FR, EN en DE, geïmporteerd en gepubliceerd op deze werkplek.
- `scripts/test_password_reset.php` slaagt met tijdelijke PostgreSQL-tabellen, zonder bestaande accounts te wijzigen of mail te sturen. De test dekt onder meer bedrijfsscheiding, hashing, vervallen/vervangen/hergebruikte links, accountstatus, verzoeklimieten, sessieversie, herhaalbare migratie en vertrouwde URL's. Browsercontrole bevestigt de resetlink en het aanvraagformulier voor Ariodante.
- Nog nodig: de databasebeheerder moet de kleine migratie uitvoeren; de applicatiegebruiker is geen eigenaar van `users` en kan die niet toepassen. Daarna moet de echte mailontvangst/reset met een eigen account worden gecontroleerd. Op hosting `GROMPIL_PUBLIC_URL` instellen; lokaal is automatisch `http://localhost:8181/grompil/` beschikbaar. Zie `docs/password-recovery.md`.

### Namiddag: URL-manager met meerdere bladen

- Achtergrondkleuren van bedrijfsblokken hersteld: de kleuracties wijzigden een tijdelijke weergavekopie in plaats van het blok in `state.personal.groups`. Zowel bewaren als herstellen van de standaardkleur wijzigt nu het opgeslagen blok. Gerichte controle met de echte kleuracties, opslagfunctie en weergaveroutine bevestigt tonen, bewaren en terugladen van een kleur op blad2, plus blijvend herstel van de standaardkleur. JavaScript-syntaxcontrole slaagt.
- Herstel na melding van een verdwijnend bedrijfsblok: bij een ingelogde gebruiker zonder geselecteerd bedrijf gaf de voorkeuren-API HTTP 409, waarop de manager de lokale indeling leegmaakte. Deze situatie behoudt nu de zelfstandige browserindeling. Bij het verlaten van een bedrijfscontext wordt alleen de aparte lokale kopie hersteld, zonder bedrijfsgegevens over te nemen.
- Het laatst geopende blad wordt per lokale/bedrijfscontext in de browser onthouden. Toevoegen van een bedrijfsblok blijft automatisch opslaan; er is geen extra bewaarknop nodig. Gerichte regressiecontroles voor herhaalde synchronisatie zonder bedrijf, herstel van het laatste blad en scheiding van lokale/bedrijfsgegevens slagen.
- Vervolg: 65 algemene `manager_`-vertaalkeys toegevoegd in NL, FR, EN en DE, geïmporteerd in de lokale database en gepubliceerd naar de taalbestanden. Managerknoppen, bladbediening, veldlabels en standaardbladnamen volgen nu de taalkeuze. Eigen bladnamen blijven behouden; nieuwe namen kunnen per taal worden ingesteld.
- Online worden gepubliceerde managerlabels via `navigation_labels.php` geladen; de offline catalogus bevat dezelfde teksten. De nieuwe interne labelsmodule gebruikt de gedeelde `includes/module_guard.php` tegen directe uitvoering.
- De werkbalk heeft een automatische hoogte en kan bij kleinere breedtes over meerdere regels lopen. De bladnavigatie heeft eigen witruimte en een scheidingslijn. Browsercontrole bij 1168 en 850 pixels bevestigt dat de exportknop en bladknoppen niet overlappen.
- De navigatiegenerator herkent nu ook NAV-blokken met Windows-regeleinden. De catalogus bevat opnieuw alle 12 bestaande modules. De eerder ontbrekende `company_select`- en `company_select_intro`-vertalingen blijven als bestaande aandachtspunten staan.
- De bestaande lokale database is volgens de gebruiker met `schema.sql` bijgewerkt en werkt met de huidige code.
- De URL-manager begint met `blad1` en `blad2`. De laatste knop `blad toevoegen` maakt een volgend blad en opent het. Een potlood naast elke bladnaam opent het hernoemformulier.
- Bestaande indelingen en vaste Grompil-blokken blijven op het eerste blad. Nieuwe bedrijfsblokken krijgen het geopende blad. Via de blokopties kan een blok samen met zijn links naar een ander blad worden verplaatst; de linkeditor toont blad- en bloknamen samen.
- Bladen en bloktoewijzingen worden in de bestaande browser-/bedrijfsconfiguratie opgeslagen en gaan mee met JSON-export en -import. Hiervoor is geen nieuwe databasekolom of migratie nodig. De bestaande bedrijfsrechten blijven gelden.
- Browsercontrole geslaagd voor een blok en link op het tweede blad, hernoemen, behoud na herladen en verplaatsen van een blok met zijn link. Tijdelijke controlelink en controleblok zijn verwijderd en de bladnaam is hersteld.
- Aanvullende controles geslaagd voor migratie van oude configuratie, bladvalidatie, blad toevoegen, scheiding van bladinhoud, opslagformaat, alleen-lezenbediening en samenvoegen van geïmporteerde bladen. JavaScript-/PHP-syntax en templatecontrole slagen.
- De browsercontrole gebruikte lokale opslag; het opslaan van de bladen via een ingelogde bedrijfscontext moet nog in dagelijks gebruik worden bevestigd.

### Vandaag gedaan

- De tenantkolom `companies.pharmacy_permit_number` is vervangen door `companies.company_permit_number`; `schema.sql` migreert bestaande waarden en indexeert de nieuwe kolom.
- Je hebt het bijgewerkte `schema.sql` op de database uitgevoerd.
- De storefront gebruikt nu de generieke templatewaarde `@company_name@`. Publieke company-links gebruiken `?company=`; bestaande `?pharmacy=`-links blijven geaccepteerd.
- Algemene architectuur- en README-tekst spreekt nu over bedrijven. De apothekenregistertabel en zoekmodule blijven expliciet apotheek-specifiek omdat ze een echte externe sectorregistratie raadplegen.
- Databasevertalingen en hun keywords zijn niet aangepast.
- Het btw-nummer is optioneel in formulier, servervalidatie en databaseschema. Aan het formulier is de vertaalde toelichting `no_vat_number` toegevoegd; zonder btw-nummer blijft de databasewaarde leeg. De vertaalkey is geïmporteerd en naar de NL-, FR-, EN- en DE-taalbestanden geëxporteerd.
- Facturen moeten bij een lege btw-waarde de vertaalde presentatietekst `company_vat_number_missing` tonen. Die tekst wordt niet in het btw-veld opgeslagen; een factuurmodule is nog niet aanwezig.
- Aan de IP-toegangspagina is een vertaalde knop `return_to_navigation` toegevoegd die teruggaat naar `dashboard.php`.
- Vastgelegd dat hardcoded technische foutmeldingen en CLI-diagnostiek die niet door de vertaalroutine lopen in het Engels worden geschreven. De meldingen blijven bewust zichtbaar; alleen hun taal verandert.
- Engelse technische meldingen bijgewerkt in databaseconfiguratie, KBO-, mail- en adreshelpers en de directe uitvoer van beheerscripts. De KBO-configuratiefout gebruikt nu de stabiele token `kbo_not_configured`, die naar de bestaande vertaalde schermtekst verwijst.
- De niet-vertaalde IP-toegangspagina en templatecontrolefeedback op Engels gezet. De normale vertaalde schermteksten zijn ongewijzigd.
- `curl_close()` uit de adres-API verwijderd: sinds PHP 8 is dit een no-op en in PHP 8.5 is de functie deprecated.

### Huidige stand

- De algemene bedrijfswerking gebruikt `company_permit_number` en `?company=`; bestaande `?pharmacy=`-links blijven werken. De bijgewerkte schemakolom is op de database uitgevoerd.
- Een btw-nummer is optioneel. De IP-toegangspagina toont na een wijziging de bevestiging met de extra knop `return_to_navigation`.
- Hardcoded technische meldingen die niet door de vertaalroutine lopen, worden waar aangeraakt in het Engels getoond. Gewone gebruikersinterfacecopy blijft vertaald.

### Volgende stap

1. Controleer op de andere werkplek of de knop `Terug naar navigatie` na het opslaan van de IP-instelling correct naar de navigatie terugkeert.
2. Controleer daar ook de bedrijfswebsite en optionele btw-nummerinvoer met de bijgewerkte code en database.
3. Ga daarna verder met het veralgemenen van resterende bedrijfsspecifieke namen; laat apotheekregisterintegraties en de bestaande databasevertalingen ongewijzigd totdat die apart worden aangepakt.
4. Blijf de taalafspraak toepassen: onvertaalde technische foutmeldingen en CLI-diagnostiek in het Engels, normale gebruikersinterfacecopy via de vertaalroutine.

## 20 oktober 2026

### Vandaag gedaan

- De PHP-paginamodules zijn op functie ingedeeld onder `src/`: account, admin, api, companies, navigation, site, store, translations en users. Interne mappen en nieuwe modulebestanden gebruiken lowercase namen met underscores.
- De bestaande PHP-bestanden in de projectroot zijn behouden als kleine URL-entrypoints die de nieuwe modules laden. Bestaande webadressen, formulieren, redirects en de navigatiecatalogus blijven daardoor naar dezelfde publieke routes verwijzen.
- De interne bronbestanden en taalbestanden zijn tegen rechtstreekse HTTP-toegang afgeschermd met `src/.htaccess`.
- De architectuur en de vaste bestandsindeling zijn beschreven in `README.md`. Nieuwe modules volgen voortaan consequent het beginblokcommentaar met correcte datums, credits, copyright, e-mailadres en een korte Engelstalige `@description`.
- De bestaande `@description`-teksten zijn naar het Engels vertaald en inline gezet na `@description: `; de commentaarinspringing blijft intact.
- De navigatiecatalogus is opnieuw gegenereerd. De 12 navigatiemodules verwijzen naar bestaande projectroot-entrypoints.
- Statische controles zijn geslaagd: PHP-syntax voor 71 bestanden en templatecontrole voor 44 templates en 587 tokens.

### Huidige stand

- De functiegroepen zijn fysiek gescheiden onder `src/`; gedeelde helpers blijven in `includes/`, scripts in `scripts/`, HTML in `tmpl/` en de algemene taalbestanden in `src/lang/`.
- De runtime routes zijn compatibel gehouden via de bestaande root-entrypoints. De nieuwe modulebestanden horen alleen via deze entrypoints geladen te worden.
- De navigatiegenerator meldt nog ontbrekende vertaalsleutels `company_select` en `company_select_intro` voor NL, FR, EN en DE; voor die labels is momenteel een placeholder gepubliceerd.
- De syntax- en templatecontroles zijn uitgevoerd. De lokale browserroutes en de directe HTTP-blokkering van `src/` moeten nog op de Apache-installatie worden nagekeken.

### Volgende stap

1. Controleer in de browser de startpagina, login, registratie, bedrijfswebsite en de beheerpagina’s via hun bestaande root-URL’s.
2. Controleer dat een rechtstreekse HTTP-aanvraag naar een PHP-bestand onder `src/` wordt geweigerd.
3. Voeg de vertalingen voor `company_select` en `company_select_intro` toe in NL, FR, EN en DE en publiceer de navigatiecatalogus opnieuw.
4. Plaats volgende nieuwe modules in de passende functiegerichte map onder `src/` en gebruik het vastgelegde beginblokcommentaar.

## 18 oktober 2026

### Vandaag gedaan

- De URL-manager scheidt nu de vaste Grompil-navigatie van de bedrijfsindeling. Alleen een ingelogde platformbeheerder kan vaste Grompil-links verslepen of vaste Grompil-groepen aanmaken, aanpassen en verwijderen.
- De globale platformindeling wordt opgeslagen in PostgreSQL via `platform_navigation_preferences.php`; de nieuwe tabel en RLS-rechten zijn opgenomen in `schema.sql` en in migratie `migrations/20261018-212150_platform_navigation_preferences.sql`.
- Bedrijfslinks en bedrijfsblokken blijven onder de bestaande bedrijfsrechten vallen en worden opgeslagen in `company_navigation_preferences`.
- Het verslepen van blokken in de URL-manager is verbeterd zodat een blok ook naar een lege plek in het grid kan worden verplaatst. De grid heeft voldoende minimale hoogte om lege dropzones te bieden; de bestaande wisselwerking tussen twee bezette plekken blijft beschikbaar.
- `url-manager/styles.css` is opnieuw geformatteerd met consistente inspringing en één CSS-declaratie per regel. Dit maakt de styles leesbaarder; de browser blijft hetzelfde CSS-bestand gebruiken.
- Bedrijfsbloktitels worden nu per taal opgeslagen en weergegeven. Een titel die in EN wordt aangepast hoort daardoor niet de FR-, NL- of DE-titel te overschrijven.
- Bij persoonlijke managerlinks kan een lokaal pad zoals `/grompil/translations.php` worden ingevoerd. De URL-manager voegt dat toe aan de ingestelde basis-URL; volledige `http://`- en `https://`-adressen blijven bruikbaar voor externe sites.
- Bij het laden worden persoonlijke links die nog een volledige URL naar dezelfde Grompil-installatie bevatten omgezet naar een relatief pad met behoud van querystring en fragment. Externe URL's worden niet omgezet. De manager slaat de genormaliseerde configuratie vervolgens op in de beschikbare opslaglaag.
- Voor toegang per IP-adres is de bestaande tabel `access_ip_allowlist` hergebruikt; daarvoor is geen nieuwe schemamigratie nodig. `includes/bootstrap.php` bepaalt het server-waargenomen adres via `REMOTE_ADDR`, controleert voor company-beheerpagina's de actieve `admin`-allowlist en weigert toegang bij een mismatch. Een lege allowlist blijft onbeperkt om een nieuwe beheerder niet buiten te sluiten.
- Achter een reverse proxy worden `X-Forwarded-For`-adressen alleen gebruikt als het directe `REMOTE_ADDR` voorkomt in de expliciet ingestelde omgevingsvariabele `GROMPIL_TRUSTED_PROXIES`. De keten wordt vanaf de vertrouwde proxyzijde verwerkt; willekeurige doorgestuurde headers worden niet vertrouwd.
- `login.php` controleert de company-IP-regel ook vóór het aanmelden via een bedrijfsroute. De beperking geldt alleen voor beheer (`admin`); publieke bedrijfswebsites en publieke registratie blijven toegankelijk.
- Nieuwe beheerpagina `company_security.php` toont het door de server waargenomen IP-adres en de actieve beheerregels. Een companybeheerder kan het huidige adres als enige toegestane beheerlocatie instellen of de beperking uitschakelen. De wijziging gebeurt transactioneel.
- De gedeelde paginarendering toont nu een gewone footer met copyright. Voor platformbeheerders en companybeheerders met `company.settings.manage` wordt daarin ook het waargenomen IP-adres getoond. De footer staat in de normale documentstroom en blijft dus niet over de pagina-inhoud heen zweven.
- De navigatiecatalogus is opnieuw gegenereerd; `navigation.json` en `url-manager/catalog.js` bevatten de nieuwe beveiligingspagina.
- Voor `company_roles.name` is een PostgreSQL-query gegeven om alleen de eerste letter van bestaande waarden naar kleine letters om te zetten. Dit was een instructie voor handmatig databasegebruik; het is niet als automatische codewijziging uitgevoerd.

### Huidige stand

- Voer voor de bestaande lokale database `migrations/20261018-212150_platform_navigation_preferences.sql` uit als databasebeheerder, of neem de nieuwe tabel en policies mee wanneer `schema.sql` opnieuw wordt toegepast.
- Na de migratie kan een platformbeheerder vanuit de URL-manager vaste Grompil-groepen aanmaken en vaste links verplaatsen. Die indeling geldt daarna voor alle bedrijven.
- De managerwijzigingen zijn in de browser te gebruiken; de cacheversies van de manager-assets zijn verhoogd zodat de browser de bijgewerkte JavaScript, CSS en iframepagina opnieuw laadt. Same-origin persoonlijke URL's worden pas genormaliseerd wanneer de managerconfiguratie opnieuw wordt geladen.
- De IP-regels beperken alleen beheertoegang. De server kan alleen het adres zien dat de verbinding met PHP aanbiedt. Lokaal kan dat `::1` zijn (loopback), wat niet het publieke IP-adres van de computer onthult.
- Op een hostingomgeving achter een proxy moet `GROMPIL_TRUSTED_PROXIES` ingesteld worden op de exacte IP-adressen van de vertrouwde proxy's. Zonder die configuratie gebruikt Grompil het directe `REMOTE_ADDR`, dat dan mogelijk het proxy-adres is. Configureer dit vóór het inschakelen van een allowlist op productie.
- Een vast IP-adres kan wijzigen. Controleer daarom eerst welk adres de beveiligingspagina toont, en stel pas daarna de beperking in. Een platformbeheerder behoudt een herstelroute.
- De footer zit in de gedeelde, ingelogde paginarendering. Losstaande openbare storefront-templates hebben hun eigen template/footer; de beheer-IP-weergave is daar niet bedoeld.
- De labels en uitleg van `company_security.php` zijn momenteel grotendeels Nederlandstalig. De NAV-titel gebruikt wel het bestaande vertaalsysteem. Voor productie moeten de schermteksten nog naar NL, FR, EN en DE worden vertaald.
- De nieuwe beveiligingspagina is opgenomen in de gegenereerde catalogus. De code en navigatie zijn bijgewerkt, maar de IP-instelling moet nog in de browser worden gecontroleerd met de lokale omgeving.

### Volgende stap

1. Controleer in de manager dat vaste blokken naar lege gridplekken kunnen worden versleept en dat platformbeheerderaanpassingen na herladen bewaard blijven.
2. Controleer dat bedrijfsbloktitels per taal blijven verschillen en dat bestaande lokale Grompil-links nu als relatief pad opgeslagen staan.
3. Open als companybeheerder **Beveiligingsinstellingen**, noteer het getoonde IP-adres en stel alleen als dit het juiste adres is de beperking in. Controleer daarna zowel toegestane toegang als herstel via platformbeheer.
4. Voeg vertalingen voor de beveiligingsinstellingen toe in NL, FR, EN en DE en publiceer ze via de bestaande vertaalworkflow.
5. Vóór hosting: configureer de exacte vertrouwde proxy-IP's in `GROMPIL_TRUSTED_PROXIES`, controleer welk clientadres PHP ziet en test de allowlist voordat je die voor echte beheerders activeert.
6. Voer de migratie `migrations/20261018-212150_platform_navigation_preferences.sql` uit als die nog niet op de lokale database is uitgevoerd; dit staat los van IP-beveiliging, waarvoor de bestaande `access_ip_allowlist`-tabel wordt gebruikt.

## 17 oktober 2026

### Vandaag gedaan

- De bestaande codebasis bevestigd als `C:\usr\Dropbox\php\grompil`.
- De NAV-commentaarconventie vastgelegd en een procedurele CLI-generator toegevoegd in `scripts/generate_navigation.php`. De generator leest PHP-modules als tekst, haalt vertalingen uit de bestaande `$arrSubst`-taalarrays, detecteert dubbele IDs en schrijft alleen na geldige controle `navigation.json`.
- NAV-blokken uitgebreid voor negen modules, waaronder platformbeheer, bedrijfsmedewerkers, rollen, vertalingen, accountbeheer, de startpagina en templatecontrole. De generator levert de meertalige catalogus `navigation.json` met NL, FR, EN en DE.
- De zelfstandige browsergebaseerde URL-manager gebouwd en verder uitgebreid met groepen, tegels, zoeken, nummering, favorieten, JSON-import/export, kolom- en tekstgroottekeuze en bewerkbare bedrijfsindeling. De vaste Grompil-catalogus en bedrijfsaanpassingen worden apart behandeld; de bedrijfsindeling wordt in PostgreSQL bewaard.
- De manager toont waar de indeling wordt bewaard (lokaal of SaaS) en gebruikt beschrijvingstooltips. De navigatieknop hergebruikt de geopende manager-tab.
- De navigatieheader verduidelijkt voor platformbeheerders de werkcontext met **“Voor: [company]”**. Gewone bedrijfsleden zien de naam van hun actieve company. De uitlogknop, company-badge en navigatieknop gebruiken Bootstrap-tooltips.
- **Medewerkers beheren** opent voor een platformbeheerder nu zonder vooraf geselecteerde company. Een type-ahead companyzoekveld toont de inhoud pas nadat een company is gekozen. Bij bestaande medewerkers kan de bedrijfsrol gewijzigd en opgeslagen worden.
- `navigation.espanso.yml` aangemaakt met Espanso-triggers voor de negen links uit `navigation.json`, gericht op `http://localhost:8181/grompil/`.
- De technische afspraken en uitvoerwijze vastgelegd in `docs/url-manager.md` en gelinkt vanuit README.

### Huidige stand

- `scripts/generate_navigation.php` gebruikt `src/lang/lang_<taal>.php` of `GROMPIL_LANGUAGE_DIR`; missende/lege vertalingen vallen terug op EN en daarna NL. Moduletoegang en autorisatie blijven in Grompil.
- De URL-manager is bruikbaar als browserstartpagina. Vaste links zijn niet versleepbaar; bedrijfsaanpassingen worden aan de vaste catalogus toegevoegd en in de database bewaard.
- `company_members.php` ondersteunt nu het kiezen van een company en aanpassen van bestaande lidmaatschapsrollen. De nieuwe rolwijziging moet nog in de browser worden uitgeprobeerd.
- `navigation.espanso.yml` bevat vaste lokale URL's. Als poort of installatiepad verandert, moet de basis in dit bestand aangepast worden. Nieuwe modules uit `navigation.json` komen niet automatisch in het Espanso-bestand.
- De eerder afgesproken database-export naar Dropbox blijft de werkwijze om de ontwikkelomgeving tussen werkplekken te synchroniseren.

### Volgende stap

1. Controleer in de browser dat een bestaande medewerker bij PharmaSil de gewenste bedrijfsrol kan krijgen en dat de rol daarna correct in de kopbalk en het medewerkersoverzicht staat.
2. Gebruik de Espanso-triggers en controleer dat de lokale URLs openen; pas zo nodig de basis-URL aan.
3. Voeg NAV-blokken toe aan nieuwe modules en genereer daarna `navigation.json` opnieuw. Overweeg vervolgens een generator die ook `navigation.espanso.yml` vanuit dezelfde JSON bijwerkt.

## 16 oktober 2026

### Vandaag gedaan: storefronts

- De storefront kan per bedrijf een eigen template gebruiken in `tmpl/companies/<company-id>/store.html`. Als die ontbreekt, gebruikt de site het geselecteerde gedeelde thema uit `tmpl/themes/<thema>/store.html`, met `tmpl/default/store.html` als terugval.
- In **Beheer → Bedrijven** zijn keuze van een beschikbaar gedeeld thema en bestandsnamen voor logo en hero-afbeelding toegevoegd.
- Bedrijfsafbeeldingen worden gezocht in `media/companies/<company-id>/`. De template krijgt `@company_logo_url@` en `@company_hero_image_url@`; de standaardtemplate krijgt daarnaast veilige HTML-fragmenten voor logo en hero-afbeelding.
- `schema.sql` voegt de velden `store_theme`, `store_logo_file` en `store_hero_image_file` idempotent toe. README beschrijft de templatehiërarchie, afbeeldingsmappen en placeholders.
- Bij het koppelen van een bestaande gebruiker aan een bedrijf is een bedrijfsrol nu verplicht. De server weigert een ontbrekende of ongeldige rol; vóór opslaan toont een Bootstrap-bevestiging de gebruiker, het bedrijf en de rol. De labels zijn vertaald naar NL, FR, EN en DE.
- De login-cookie en PHP-sessie blijven nu maximaal 30 dagen geldig. Uitloggen verwijdert de login-cookie direct. Het sluiten van de cookiemelding wordt in de browser 180 dagen onthouden.

### Huidige stand

- De nieuwe company-kolommen moeten nog met `schema.sql` in de lokale database worden toegevoegd.
- `users.company_id = NULL` is correct voor de platformbeheerder: die hoort niet bij één bedrijf en kan bedrijven beheren. Koppel dit account niet als gewone bedrijfsmedewerker.
- Er is nog geen gedeeld thema naast `default`; nieuwe thema’s verschijnen automatisch zodra hun map `tmpl/themes/<naam>/store.html` bevat.
- Afbeeldingen worden handmatig in de company-mediamap geplaatst; een uploadfunctie is niet toegevoegd.
- De login-cookie verloopt uiterlijk na 30 dagen; de PHP-sessiedata is op dezelfde termijn ingesteld. De cookiemelding blijft na sluiten 180 dagen verborgen in die browser.

### Volgende stap

1. Maak een databasebackup en voer het bijgewerkte `schema.sql` uit.
2. Plaats desgewenst logo- en hero-bestanden in `media/companies/<company-id>/` en vul de bestandsnamen in bij **Beheer → Bedrijven**.
3. Maak voor een eerste alternatief thema `tmpl/themes/<naam>/store.html`, of maak voor één bedrijf `tmpl/companies/<company-id>/store.html`.
4. Voer `php scripts/translations_1_import.php` uit en publiceer de bijgewerkte NL-, FR-, EN- en DE-bestanden, inclusief de nieuwe rolbevestiging en cookie-uitleg.
5. Controleer de publieke bedrijfswebsite, de bevestiging bij het toevoegen van medewerkers, en het gedrag van de login-cookie en cookiemelding.

### Eerder vandaag: platform- en bedrijfsfuncties

- `select-company.php` uitgebreid voor platformbeheerders met zoeken en paginering van het apothekenregister, een detailweergave en een expliciete aanmaakstap.
- Het KBO-nummer wordt uit `Vergunninghouder` gehaald. De officiële KBO-webservice kan de onderneming controleren en publieke naam-, status-, adres-, telefoon- en e-mailgegevens tonen. De extra telefoon/e-mail en juridische naam worden bij het aanmaken opgeslagen; het adres uit het apothekenregister blijft het vestigingsadres.
- `companies` krijgt `legal_name` en `pharmacy_permit_number`. De unieke koppeling geldt per vergunningsnummer, omdat één KBO-nummer bij meerdere apotheken kan voorkomen. Het bestaande unieke index op `enterprise_number` wordt verwijderd.
- De app-rol krijgt leesrecht op de tabel `pharmacies` wanneer die in `public` aanwezig is. Nieuwe UI-teksten zijn toegevoegd in NL, FR, EN en DE.

- De root van Grompil toont nu de SaaS-startpagina, geïnspireerd op `media/ontwerp_startpagina.png`, met de twee logo-assets uit `media/`.
- De pagina’s home, diensten, over ons en contact zijn beschikbaar via `index.php?page=...`. De Grompil-teksten zijn toegevoegd aan de NL-, FR-, EN- en DE-taalbestanden en kunnen via de bestaande vertaalworkflow worden beheerd.
- De taalkeuze staat rechts in de navigatie. De homepage bevat daarnaast een lijst van actieve bedrijven die hun publieke website hebben ingeschakeld.
- Bedrijven zijn bereikbaar met `/c=<slug>` via `.htaccess`; `index.php?c=<slug>` is de alternatieve route. Per bedrijf zijn home, diensten, over ons en contact beschikbaar.
- Bedrijfsspecifieke pagina-inhoud kan per taal in `company_pages` worden opgeslagen. De structuur en fallbackteksten blijven in PHP; bedrijfsinhoud wordt als gewone tekst opgeslagen en veilig gerenderd. Een invoerscherm om die teksten te beheren is nog niet gemaakt.
- Registratie en login vanuit een bedrijfsroute zijn op dat bedrijf begrensd. `users.company_id` en unieke e-mailadressen per bedrijf zorgen ervoor dat dezelfde e-mail bij verschillende bedrijven aparte gebruikersrecords kan hebben.
- `company_members.php` koppelt voortaan alleen een ongekoppeld algemeen personeelsaccount aan een bedrijf en sluit platformbeheerders daarvan uit.
- `users.acronym` is toegevoegd als optionele, hoofdletterongevoelige loginnaam, uniek binnen het bedrijf. Nieuwe gebruikers kunnen het bij registratie kiezen; bestaande gebruikers kunnen het zelf instellen of wijzigen via **Mijn account**. Het inlogscherm accepteert zowel e-mailadres als acroniem.
- De onduidelijke melding **Aanvraag in behandeling** op een bedrijfspagina is vervangen: accounts zonder bedrijfstoegang krijgen nu uitleg, gebruikers die bij een ander bedrijf zijn aangemeld krijgen een afmeldknop, en platformbeheerders zien de beheerlink.
- De accountpagina controleert dat een acroniem niet botst met een ander e-mailadres of acroniem binnen dezelfde accountscope. De SQL-index blijft de unieke waarde afdwingen bij gelijktijdige wijzigingen.

### Huidige stand

- Voer `schema.sql` opnieuw uit op de lokale database voordat je de nieuwe aanmaakstroom gebruikt. De lokale databaseverbinding was tijdens deze wijziging niet beschikbaar, dus de werking tegen de actuele tabel is nog niet bevestigd.
- Voeg aan het private `credentials.php` een sectie `kbo` toe met de KBO-webservice `username` en `password`. Aanvaard de KBO-webservicevoorwaarden in het portaal. De actuele FOD-documentatie vermeldt een gratis limiet van 3.000 verzoeken per dag.
- Het apothekenregister moet in `public.pharmacies` staan met de kolommen zoals in Adminer getoond, en moet gevuld zijn. De selectieschermzoekactie ondersteunt naam, adres, postcode, gemeente, vergunninghouder en vergunningsnummer.

- De code en `schema.sql` zijn aangepast, maar de schemawijziging is nog niet uitgevoerd op de lokale database. Maak eerst een database-export.
- De schemawijziging dupliceert bestaande gebruikers voor hun bestaande bedrijfslidmaatschappen en deactiveert daarna de oude niet-platformaccounts. De oude records blijven bewaard. Voer de migratie alleen uit nadat de backup is gecontroleerd.
- De publieke route vereist dat het bedrijf actief en publiek is. Test na de migratie zowel `/c=<slug>` als de queryroute, en controleer registratie en login afzonderlijk voor twee bedrijven.
- De Grompil-vertalingen zijn toegevoegd aan de PHP-taalbestanden. Na de schemamigratie kunnen ontbrekende keys met `php scripts/translations_1_import.php` aan de vertalingstabel worden toegevoegd en via Beheer → Vertalingen worden gepubliceerd.
- Voor de acroniemwijziging moet `schema.sql` opnieuw worden uitgevoerd; daarin staat de idempotente `ALTER TABLE` en de unieke index per bedrijf. Importeer daarna ook de nieuwe acroniemvertalingen.
- `.htaccess` gebruikt Apache `mod_rewrite`; als die niet beschikbaar is, blijft `index.php?c=<slug>` werken.

### Volgende stap

1. Exporteer de huidige PostgreSQL-database als backup.
2. Voer `schema.sql` uit met de databasebeheerder en controleer dat alle statements slagen.
3. Voer `php scripts/translations_1_import.php` uit en publiceer de taalbestanden.
4. Controleer in de browser de marketingpagina’s, de taalkeuze, een publieke bedrijfsroute, en registratie/login met dezelfde e-mail bij twee bedrijven.
5. Maak daarna een beheerscherm voor de vier bedrijfspagina’s en hun NL/FR/EN/DE-teksten.

## 15 oktober 2026

### Vandaag gedaan

- De multi-tenantbasis voor apotheken gemaakt: apotheken zijn tenants, `company_users` koppelt accounts aan apotheken en `company_roles` bevat rollen en rechten per apotheek. De login ondersteunt een apotheek kiezen en PostgreSQL Row Level Security is ingesteld voor de tenantgrenzen.
- Beheer van apotheekmedewerkers, personeelsaanvragen en apotheekrollen toegevoegd.
- In **Beheer → Gebruikers** een formulier toegevoegd om algemene gebruikersaccounts aan te maken. De pagina vereist `users.manage` en een gebruikerslevel tussen 1 en 100 (grenzen exclusief). Wachtwoorden moeten minstens 12 tekens bevatten en worden gehasht.
- `users` uitgebreid met `name_first` en `name_last`. Beheer en publieke registratie vragen voornaam en achternaam; `display_name` wordt daaruit samengesteld. Bestaande accounts houden lege waarden in deze nieuwe velden; namen zijn niet automatisch opgesplitst.
- In **Beheer → Apotheken** per apotheek een knop toegevoegd om de publieke website zichtbaar of verborgen te maken. De actie wijzigt alleen `is_public` en laat `id` ongemoeid.
- De rolkeuze bij **Medewerker toevoegen of rol wijzigen** begint leeg, zodat de beheerder bewust een apotheekrol kiest.
- De 30 HTML-templates in `tmpl/default/` opnieuw ingedeeld met regels en inspringing voor de HTML-structuur en formuliervelden. Placeholdernamen en templateverwerking zijn behouden.
- Deze HTML-opmaak als projectstandaard vastgelegd in `.editorconfig` en `README.md`.
- De openbare pagina van **Apotheek De Blauwe Pil** geopend met slug `249037-deblauwepil`. De website werd actief nadat `is_public` voor company `id = 2` op `TRUE` was gezet.
- De ontwerpafspraken en huidige uitrolstatus bijgewerkt in `README.md` en `docs/multi-tenant-architecture.md`.

### Huidige stand

- De openbare apotheekwebsite werkt lokaal. De zichtbaarheid kan nu vanuit **Beheer → Apotheken** gewijzigd worden, zonder Adminer.
- De volledige bijgewerkte `schema.sql` is nog niet bevestigd als uitgevoerd. De database heeft wel de kolom `is_public`; de nieuwe kolommen `name_first` en `name_last` moeten nog in de lokale database worden aangebracht voordat de bijgewerkte accountformulieren gebruikt kunnen worden.
- Vertalingen voor de nieuwe schermen staan in `src/lang/`; importeer en publiceer ze na de schemamigratie.
- `users.email` is nog het centrale loginadres. Een afwijkend contact- of loginadres per apotheek is nog niet geïmplementeerd.
- Domeinrecords voor productie moeten nog via databasebeheer worden toegevoegd en geverifieerd; hiervoor bestaat nog geen beheerscherm.
- De storefront is nog een basispagina. Producten, voorraad, patiëntendossiers en bestellingen zijn nog niet gebouwd.

### Volgende stap

1. Maak een export/backup van de lokale PostgreSQL-database.
2. Voer het bijgewerkte `schema.sql` in Adminer uit met een databasebeheerder. Controleer dat de migratie afrondt, inclusief `name_first`, `name_last`, tenantrollen en RLS-beleid.
3. Voer `php scripts/translations_1_import.php` uit en publiceer de vertalingen via `translations.php` of `php scripts/translations_2_export.php`.
4. Controleer in de browser het aanmaken van een gebruiker, het koppelen aan een apotheek en de nieuwe knop voor openbare website aan/uit.
5. Voeg daarna een beheerscherm toe voor domeinnamen en verificatie, zodat ook domeininstellingen Adminer niet meer vereisen.


## 20 oktober 2026

### Vandaag gedaan

- De KBO-foutafhandeling verbeterd: opgevangen fouten worden serverzijdig gelogd zonder het verzoek of credentials te loggen. SOAP-fouten worden onderscheiden voor niet-aanvaarde gebruiksvoorwaarden, afgewezen aanmelding en onbereikbare dienst.
- Apache-configuratie en accesslog gecontroleerd: `DocumentRoot` wijst naar `C:/usr/Dropbox/php`, en de KBO-POST bereikt `/grompil/select-company.php`. Het Apache-errorlog blijft leeg.
- De PHP-extensie cURL geactiveerd in `C:/php/php.ini`; `php_curl.dll` stond al in de configuratiemap maar `extension=curl` was uitgecommentarieerd.
- Na activatie van cURL wordt de KBO-aanroep wel uitgevoerd, maar de HTTP-verbinding faalt. De diagnose toont voortaan de concrete cURL-fout of HTTP-status.
- De officiële Mozilla CA-bundel van curl opgeslagen als `C:/php/cacert.pem` en `curl.cainfo` in `C:/php/php.ini` daarheen laten verwijzen. De PHP CLI haalt de KBO-WSDL nu op met TLS-controle ingeschakeld (HTTP 200); daarna is de KBO-opvraging via de website ook geslaagd.
- De meldingen voor deze gevallen toegevoegd in NL, FR, EN en DE.
- De gewijzigde PHP-bestanden gecontroleerd met `php -l`.
- In `src/account/select_company.php` een tijdelijke vroege guard toegevoegd: directe toegang zonder `GROMPIL_ROOT` krijgt HTTP 404 en de bestaande `not_allowed.php`-pagina. `set_error_handler()` vangt een ongedefinieerde constante niet af, omdat PHP 8 daarvoor een `Error` werpt.
- De tijdelijke technische KBO-diagnose van de pagina verwijderd zodra de oorzaak gevonden was. In `C:/php/php.ini` zijn `display_errors` en `display_startup_errors` uitgezet; PHP-fouten worden gelogd naar `C:/Apache24/logs/php_errors.log` en niet in HTML getoond.
- Vastgelegd als architectuurafspraak: URL-entrypoints blijven publiek; interne modules worden met een gedeelde guard-include beschermd, geladen via een pad dat niet van `GROMPIL_ROOT` afhangt. Gebruik geen gekopieerde guardblokken per bestand. De Apache-`.htaccess`-bescherming blijft aanvullend en `AllowOverride` moet per server gecontroleerd worden.

### Huidige stand

- De KBO-opvraging werkt op deze werkplek. De problemen zaten in de lokale PHP-configuratie, niet in de KBO-credentials of de applicatiedatabase: eerst was cURL niet geladen, daarna ontbrak voor PHP cURL de CA-bundel om het TLS-certificaat te controleren. TLS-verificatie is ingeschakeld gebleven.

### Volgende stap

1. Vergelijk op de andere werkplek de PHP-instellingen die Apache werkelijk gebruikt (`PHPIniDir` in `httpd.conf`). Controleer dat `extension=curl` actief is en `curl.cainfo` wijst naar een bestaand, leesbaar CA-bundelbestand.
2. Controleer met de bijbehorende `php.exe --ri curl` of cURL geladen is; test eventueel het ophalen van de KBO-WSDL zonder credentials. Herstart Apache na wijzigingen in `php.ini`.
3. Als de KBO-aanroep daar nog faalt, vergelijk de Apache/PHP-instellingen en bekijk het door die server ingestelde PHP-errorlog; deel geen credentials.
## 21 oktober 2026

### Vandaag gedaan

- Vastgelegd dat hardcoded technische foutmeldingen en CLI-diagnostiek die niet door de vertaalroutine lopen in het Engels worden geschreven. De meldingen blijven bewust zichtbaar; alleen hun taal verandert.
- Engelse technische meldingen bijgewerkt in databaseconfiguratie, KBO-, mail- en adreshelpers en de directe uitvoer van beheerscripts. De KBO-configuratiefout gebruikt nu de stabiele token `kbo_not_configured`, die naar de bestaande vertaalde schermtekst verwijst.
- De niet-vertaalde IP-toegangspagina en templatecontrolefeedback op Engels gezet. De normale vertaalde schermteksten zijn ongewijzigd.
- `curl_close()` uit de adres-API verwijderd: sinds PHP 8 is dit een no-op en in PHP 8.5 is de functie deprecated.

### Huidige stand

- Technische meldingen die rechtstreeks uit PHP of CLI komen, zijn waar aangeraakt Engelstalig. De taalafspraak staat ook in de README.

### Volgende stap

1. Blijf deze afspraak toepassen wanneer nieuwe technische foutmeldingen of CLI-diagnostiek worden toegevoegd.
2. Houd alle normale gebruikersinterfacecopy in de bestaande vertaalroutine of expliciete taalvarianten.

## 24 oktober 2026

### Vandaag gedaan

- `scripts/generate_navigation.php` genereert nu naast `navigation.json` en `url-manager/catalog.js` ook `navigation.espanso.yml` in de projectroot.
- Iedere aanroepbare applicatiemodule met een NAV-blok krijgt een individuele `:gp-...`-trigger en de gedeelde `:gpmod`-trigger. Espanso kan bij de gedeelde trigger een keuzelijst tonen; de bestandsnaam staat als label bij elke keuze. Modules onder `scripts/` worden uit het Espanso-bestand weggelaten.
- Bestaande individuele triggers blijven bij opnieuw genereren behouden. Nieuwe modules krijgen een trigger op basis van hun modulepad.
- De lokale URL-basis is standaard `http://localhost:8181/grompil/` en kan worden aangepast met `--base-url=URL`.
- Semantische versie verhoogd van 0.5.0 naar 0.6.0 voor deze generatoruitbreiding.

### Huidige stand

- Na het toevoegen van een aanroepbare module met een geldig NAV-blok volstaat het om `php scripts/generate_navigation.php` opnieuw uit te voeren. Het Espanso-bestand wordt dan op dezelfde plek bijgewerkt.

### Volgende stap

1. Kopieer `navigation.espanso.yml` naar de Espanso-matchmap als die map een eigen kopie gebruikt; herlaad Espanso indien de wijziging niet automatisch wordt opgepikt.

## 25 oktober 2026

### Vandaag gedaan

- Een platformbeheerder kan vanuit een actieve bedrijfscontext via **Terug naar platformbeheer** de company verlaten zonder uit te loggen. De knop wordt alleen getoond aan platformbeheerders en leidt terug naar het platformbeheerscherm.
- Het wissen van de actieve context vraagt bevestiging omdat de sessiecontext ook in andere tabbladen van dezelfde browser verandert.
- De knop en bevestiging zijn vertaald in NL, FR, EN en DE. De vertalingen staan in migratie `20261025-094147_platform_leave_company_context.sql`.
- Semantische versie verhoogd naar 0.7.0.

### Huidige stand

- De bedrijfscontext wordt verwijderd uit de sessie; de platformbeheerder blijft ingelogd en behoudt platformrechten.
- De vertaalmigratie moet nog op databases worden uitgevoerd waar de nieuwe teksten in `substitutions` moeten worden opgenomen.

### Volgende stap

1. Voer `migrations/20261025-094147_platform_leave_company_context.sql` uit op de lokale database en later op test en productie.

## 31 oktober 2026

### Vandaag gedaan

- Platformbeheerders met een globale rol op level 1–100 krijgen na hun wachtwoord een TOTP-stap voor Google Authenticator en compatibele apps. Nieuwe koppelingen tonen handmatig invoerbare sleutel en eenmalige herstelcodes.
- TOTP-geheimen worden met Sodium versleuteld in `platform_totp_credentials`; herstelcodes worden gehasht opgeslagen. De encryptiesleutel komt uit `settings_local.php` en hoort per installatie uniek te zijn.
- De bestaande `access_ip_allowlist` is aangesloten voor platformbeheer. Een beheerpagina laat platformbeheerders IP-adressen of CIDR-netwerken beheren.
- De IP-controle voor companybeheer geldt voor rollen onder level 200. Klantrollen vanaf level 200 worden niet door de bedrijfs-allowlist geblokkeerd.
- OTPHP 11.5.0 en de vereiste pakketten zijn toegevoegd via Composer. De softwareversie is verhoogd naar 0.11.0.
- Databasewijziging: `migrations/20261031-090000_platform_mfa.sql`. De drie omgevingsgebonden `schema_grant_*.sql`-bestanden verlenen ook toegang tot de nieuwe MFA-tabellen.
- De instel- en uitrolstappen staan in `docs/platform-login-security.md`.

### Huidige stand

- De code en migratie zijn lokaal voorbereid; de migratie is nog niet uitgevoerd op een database en niets is naar de test- of productiesite gedeployed. Omdat `vendor/` niet in Git staat, moet op de testserver na synchronisatie ook `composer install --no-dev --prefer-dist --optimize-autoloader` worden uitgevoerd.
- Configureer eerst per omgeving `platform_totp_encryption_key` in het genegeerde `settings_local.php`-bestand. Zonder geldige sleutel kan platformbeheer niet aanmelden.

### Volgende stappen

1. Volg `docs/platform-login-security.md` voor de lokale sleutel, migratie en grants.
2. Synchroniseer naar test; voeg daar een aparte sleutel toe en voer migratie en grants uit.
3. Test platformaanmelding, herstelcodes en toegestane IP-regels op test voordat productie aan de beurt komt.

### Aanvulling: company-context na platformlogin

- Platformbeheerders komen na een nieuwe login altijd eerst in het platformbeheer, ook als ze maar één company kunnen kiezen.
- **Terug naar platformbeheer** wist de actieve company-context dus ook voor volgende logins. Opnieuw naar een company gaan gebeurt bewust via **Bedrijven kiezen**.
- Semantische versie verhoogd naar 0.11.1; hiervoor is geen databasemigratie nodig.

### Aanvulling: rolnaamvergelijkingen bij company-aanmaak

- Rolnamen worden bij lookup hoofdletterongevoelig vergeleken. Dit ondersteunt bestaande databases waarin standaardrollen lowercase zijn opgeslagen.
- `schema.sql` seed geen dubbele standaardrollen met alleen een andere hoofdletter en past de standaardrollen ook lowercase toe.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.2.

### Aanvulling: scheiding van app- en front-endtemplates

- Generieke beheer-, account-, e-mail- en productsite-templates staan nu onder `tmpl/core/`.
- De publieke companysite gebruikt `tmpl/themes/<thema>/site/layout.html` en aparte bodytemplates voor `home`, `services`, `about_us` en `contact` in `site/pages/`.
- De standaardstorefront staat onder `tmpl/themes/default/store.html`; de bestaande `serene` storefront bleef op zijn huidige pad staan.
- Een company-override gebruikt dezelfde relatieve paden onder `tmpl/companies/<company-id>/` en valt per ontbrekend bestand terug op het geselecteerde thema en daarna op `default`.
- De standaard app-renderer en foutpagina laden hun templates voortaan uit `tmpl/core/`. Er is geen databasemigratie nodig; softwareversie verhoogd naar 0.11.3.
- Bij een eerste bezoek via een companylink wordt nu de standaardtaal van die company gebruikt. Een expliciete taalkeuze via de taalselector blijft leidend in de sessie; softwareversie verhoogd naar 0.11.4.

### Aanvulling: publieke companysite voor het Serene-thema

- Serene heeft nu een eigen site-layout en eigen bodytemplates voor Home, Diensten, Over ons en Contact onder `tmpl/themes/serene/site/`.
- De pagina’s houden de inhoud per bedrijf en taal uit `company_pages`; Serene bepaalt de omlijsting en presentatie. Een eigen stylesheet geeft het thema een zachtere, ruimere vormgeving dan `default`.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.5.

### Aanvulling: URL-manager opent in de actieve taal

- De URL-manager krijgt de huidige sessietaal mee bij het openen vanuit de applicatie en gebruikt die als starttaal boven de eerder opgeslagen managerkeuze.
- Een taalkeuze die de gebruiker daarna zelf in de URL-manager maakt, werkt zoals voorheen en wordt bewaard.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.6.

### Aanvulling: platformblad met URL-modules

- Platformbeheerders krijgen in de URL-manager een apart blad **Module lijst** met de bereikbare PHP-ingangen en rechtstreekse links.
- Webrootmodules worden automatisch gevonden; geregistreerde geneste modules komen uit `grompil_module_access_rules()`. De lijst blijft daardoor actueel als de routebestanden volgens die conventie worden toegevoegd.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.7.

### Aanvulling: compactere Module lijst

- In het platformblad **Module lijst** is de bestandsnaam nu zelf de link; de aparte kolom met de knop **Openen** is verwijderd.
- De tabel gebruikt de beschikbare breedte beter. Versie verhoogd naar 0.11.8; geen databasemigratie nodig.

### Aanvulling: links naar navigatie-API’s

- De links naar de company- en platformnavigatievoorkeuren bevatten nu de verplichte `application=grompil`-parameter.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.9.

### Aanvulling: vertaling van de knop naar de publieke website

- Het navigatielabel **Naar publiekswebsite** komt nu uit de algemene vertalingen en is beschikbaar in NL, FR, EN en DE.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.10.

### Aanvulling: platforminstellingen en modulelijstbreedte

- `platform-settings.php` toont nu foutcode 86142 met **Keuze niet mogelijk** wanneer de platformbeheerder nog voor een bedrijf werkt. De pagina kan daardoor niet meer in een kale HTTP 500 eindigen.
- Een ontbrekende lege parameterlijst in de query voor platforminstellingen is aangevuld.
- Het Module lijst-tabblad spant nu de volledige managerbreedte en lange URL-paden mogen afbreken zodat hun eindtekens zichtbaar blijven.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.11.

### Aanvulling: voorbeeldlink voor de adres-API

- De Module lijst opent `address_api.php` nu met de verplichte parameters voor een voorbeeldzoekopdracht (`type=postal&q=1000`) in plaats van een onvolledige API-aanroep.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.12.

### Aanvulling: geselecteerd thema op publieke companysite

- `resolve_company_slug()` gaf het veld `store_theme` niet mee, waardoor de publieke companysite bij elk bezoek op het standaardthema terugviel. De query haalt het thema nu ook op; bedrijfssite en storefront gebruiken daarmee allebei de ingestelde themakeuze.
- De README beschrijft nu dat Serene ook eigen templates voor de publieke bedrijfspagina’s heeft.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.13.

### Aanvulling: link naar publieke website in bedrijfscontext

- De gedeelde navigatie had de link naar de publieke website al, maar `current_company_context()` haalde `is_public` niet op. Daardoor bleef de knop verborgen in een actieve bedrijfscontext. De query geeft dit veld nu mee, zodat de knop verschijnt als de publieke website van het bedrijf openbaar is.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.11.14.

### Aanvulling: DokuWiki-links volgen de actieve taal

- Contextuele DokuWiki-links behouden in het Nederlands hun bestaande pagina-ID. Bij FR, EN en DE wordt de taalnamespace vóór het bestaande ID geplaatst (`fr:`, `en:` of `de:`).
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.12.1.

### Aanvulling: contact- en adresgegevens genormaliseerd

- Login-e-mail, overige contactkanalen en adressen zijn verplaatst uit de basisrijen naar `dt_user_contacts`, `dt_company_contacts`, `dt_user_locations` en `dt_company_locations`.
- De contact- en adressoorten komen uit de `contact_types`- en `address_types`-keuzelijsten in `ft_dd_varia`; adressen kunnen meerdere keren per soort voorkomen met maximaal één actief primair adres.
- De login-, wachtwoordreset-, account-, gebruikers-, bedrijfs-, klanten- en winkelroutes gebruiken nu de detailtabellen. Bedrijfsgegevens zijn publiek leesbaar per rij gemarkeerd.
- Bestaande gegevens worden eerst gekopieerd met `scripts/20261107-160000_migrate_contact_locations.sql`. Na uitrollen en controleren verwijdert `scripts/20261107-160100_cleanup_legacy_contact_columns.sql` de oude kolommen.
- Softwareversie verhoogd naar 0.16.0.

### Aanvulling: meerdere adressen beheren in Mijn account

- De accountpagina toont het gekozen adres met positie en totaal, en opent een adresbeheer-pop-up.
- Gebruikers kunnen adressen toevoegen, aanpassen, tonen, op volgorde zetten, een standaardadres kiezen en adressen deactiveren.
- Adreskeuzes gebruiken de vertaalde opties uit `ft_dd_varia`; er is geen databaseschemawijziging nodig.
- Softwareversie verhoogd naar 0.16.1.

### Aanvulling: labels voor adressoorten en beheerrechten

- De zeven bestaande adressoort-sleutels hebben nu NL/FR/EN/DE-bronvertalingen, zodat een ontbrekende gepubliceerde vertaling niet meer als ruwe sleutel in het keuzemenu verschijnt.
- Het beheer van `dd_varia` is al uitsluitend toegankelijk voor de platformbeheerder; de modulecontrole en expliciete rolcontrole blokkeren ook rechtstreekse URL-toegang voor anderen.
- `address_type_list_key` blijft staan als discriminator voor de samengestelde foreign key naar `ft_dd_varia(list_key, key)`. Daardoor kan een adressoort niet per ongeluk verwijzen naar een contactsoort.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.2.

### Aanvulling: gemeente automatisch invullen bij postcodezoeking

- Als een postcode maar één gemeente oplevert, vult de adreszoeker die gemeente automatisch in zodra het antwoord binnenkomt. Zo blijft de gemeente ingevuld wanneer iemand direct met Tab naar straat en huisnummer gaat.
- Een handmatig ingevulde gemeente wordt niet door een later antwoord overschreven. De adreszoeker gebruikt een nieuwe cacheversie op account- en registratiepagina's.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.3.

### Aanvulling: standaardadres tonen na opslaan

- Na het toevoegen of aanpassen van een adres keert Mijn account terug zonder tijdelijke adresselectie in de URL. Daardoor toont de pagina weer het standaardadres (of de eerste adresregel als nog geen standaard is ingesteld).
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.4.

### Aanvulling: postcode verversen bij gemeente als startpunt

- Een gekozen gemeente wist nu een eventueel eerder ingevulde postcode en oude straat/huisnummerkeuze. Zo beperkt een postcode uit een andere gemeente de adreszoekopdracht niet; de geselecteerde volledige adressuggestie zet de juiste postcode terug.
- De adreszoeker gebruikt cacheversie 4. Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.5.

### Aanvulling: plaatsnaam- en postcodegestuurde adreskeuze

- Het plaatsveld zoekt nu eerst in de BeSt-postale gebieden. Een plaats zoals Ekeren kan daardoor als `2180 — Ekeren` worden gekozen en meteen de postcode invullen.
- Als de bron voor een regio geen benoemde postale gebieden aanbiedt, valt de zoekfunctie terug op officiële gemeenten; de bijbehorende NIS-code wordt gebruikt om straten te filteren.
- Postcodekeuze zoekt straten uitsluitend op postcode. Straatsuggesties tonen ook de officiële gemeente; het selecteren van een volledig adres vult postcode en gemeente vanuit de officiële adresbron.
- Bij geen resultaat verschijnt een duidelijke melding; vrije invoer blijft beschikbaar en wordt niet als een gekozen officieel adres voorgesteld.
- De nieuwe hulp- en geen-resultaatteksten zijn toegevoegd voor NL, FR, EN en DE. Importeer de nieuwe vertalingen via Vertalingen beheren en exporteer ze daarna naar de taalbestanden.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.6.

### Aanvulling: grotere en toetsenbordbedienbare adreskeuzelijst

- De plaatszoekopdracht haalt maximaal 100 bronresultaten op en toont maximaal 50 suggesties, zodat plaatsen zoals Ekeren niet wegvallen achter de eerste tien resultaten.
- De adreskeuzelijst ondersteunt nu pijltjestoetsen, Enter en Escape, met ARIA-comboboxsemantiek.
- Scrollen in de suggestielijst sluit de lijst niet meer doordat het invoerveld focus verliest. De lijst houdt het scrollen binnen zichzelf.
- Cacheversie van de adreszoeker verhoogd; softwareversie verhoogd naar 0.16.7. Geen databasemigratie nodig.

### Aanvulling: overzichtelijker adresbeheer

- Adreskaarten hebben nu een subtiel donkerdere achtergrond en hun acties staan consequent in een aparte rij onder de adresgegevens.
- Tijdens het aanpassen blijft alleen de kaart van het adres dat wordt bewerkt zichtbaar; andere adreskaarten worden verborgen tot het bewerken is afgerond.
- Softwareversie verhoogd naar 0.16.8. Geen databasemigratie nodig.

### Aanvulling: vaste breedte voor de adresacties

- De adresgegevens-container sluit nu vóór de actierij. Daardoor loopt de scheidingslijn en de rij met knoppen over de volledige breedte van de adreskaart.
- Softwareversie verhoogd naar 0.16.9. Geen databasemigratie nodig.

### Aanvulling: adresvolgnummer in het overzicht

- Herkenningsnamen in het adressenoverzicht krijgen een `#1`, `#2` enzovoort op basis van de ingestelde adresvolgorde.
- Softwareversie verhoogd naar 0.16.10. Geen databasemigratie nodig.

### Aanvulling: standaardvolgorde bij een nieuw adres

- Een nieuw adres krijgt standaard het hoogste bestaande volgordenummer plus 10. Dit geldt zowel voor de vooraf ingevulde waarde als wanneer het veld bij opslaan leeg is.
- Softwareversie verhoogd naar 0.16.11. Geen databasemigratie nodig.

### Aanvulling: QR-code voor authenticatorinstelling

- Bij het eerste instellen van TOTP verschijnt nu naast de handmatige sleutel een QR-code met de OTPHP-provisioning-URI. De gebruiker kan de code met de authenticator-app scannen.
- De QR wordt in de browser aangemaakt met een lokaal opgeslagen MIT-gelicentieerde generator; het geheim wordt niet naar een externe QR-dienst gestuurd. De handmatige sleutel blijft beschikbaar als terugvaloptie.
- De scaninstructie, handmatige terugvalinstructie en QR-toegankelijkheidslabel zijn vertaald in NL, FR, EN en DE. Importeer de drie nieuwe vertaalcodes met `php scripts/translations_1_import.php` en exporteer ze daarna met `php scripts/translations_2_export.php` op lokaal en test. Geen structurele databasemigratie nodig; softwareversie verhoogd naar 0.16.12.

### Aanvulling: vertalingsscripts sorteren op uitvoervolgorde

- `scripts/translations_import.php` is hernoemd naar `scripts/translations_1_import.php` en `scripts/translations_export.php` naar `scripts/translations_2_export.php`.
- Alle documentatiereferenties en de DokuWiki-bronpagina-generator zijn bijgewerkt; de importer staat nu vóór de exporter in de alfabetische lijst.
- Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.13.

### Aanvulling: authenticator opnieuw instellen

- Platformbeheerders met een ingestelde authenticator kunnen die opnieuw instellen via **Mijn account** (`account.php#platform-authenticator`).
- De stroom vraagt opnieuw om het huidige wachtwoord en een geldige code van de huidige authenticator. Daarna wordt een nieuwe QR-code getoond; het bestaande geheim blijft geldig totdat de gebruiker een code van de nieuwe authenticator bevestigt.
- Na bevestiging wordt het nieuwe geheim opgeslagen en worden nieuwe herstelcodes aangemaakt. Deze codes worden eenmalig getoond. De QR-instelling verloopt na tien minuten.
- Nieuwe schermteksten zijn toegevoegd voor NL, FR, EN en DE. Importeer ontbrekende teksten met `php scripts/translations_1_import.php` en publiceer ze met `php scripts/translations_2_export.php`. Geen databasemigratie nodig; softwareversie verhoogd naar 0.16.14.

### Aanvulling: e-mailadres weglaten uit authenticator-QR

- Nieuwe authenticator-QR-codes gebruiken voortaan `Platformbeheerder <user_code>` als accountlabel in plaats van het e-mailadres. Dit geldt voor de eerste instelling en voor het opnieuw instellen.
- De TOTP-geheimen en verificatie blijven ongewijzigd; alleen het label dat de authenticator-app toont is aangepast. Softwareversie verhoogd naar 0.16.15.
- Correctie: ook de uiteindelijke provisioning-URI voor zowel de eerste instelling als de herinstelling gebruikt nu dit label. Versie verhoogd naar 0.16.16.

### Aanvulling: duidelijkere accountacties en authenticatorherstel

- Wachtwoord wijzigen en authenticator opnieuw instellen zijn verplaatst naar afzonderlijke modals. Bij validatiefouten of een lopende authenticatorinstelling opent de relevante modal automatisch opnieuw.
- De melding voor het huidige wachtwoord en de huidige authenticatorcode is opgesplitst, zodat duidelijk is welke controle faalde. De controle van huidige en nieuwe TOTP-codes gebruikt nu dezelfde tijdsafwijking als de logincontrole.
- Pogingen voor authenticatorherstel worden alleen per ingelogde sessie beperkt, zodat ze de normale loginlimiet niet blokkeren. Geen databasemigratie nodig.
- Nieuwe labels en meldingen zijn toegevoegd in NL, FR, EN en DE. Importeer en publiceer ze met `php scripts/translations_1_import.php` en `php scripts/translations_2_export.php`. Softwareversie verhoogd naar 0.16.17.

### Aanvulling: PostgreSQL-foutdetails bij authenticatorherstel

- `DELETE` op de herstelcodes faalde op de testserver ondanks dat de expliciete DELETE-privilege aanwezig is. De foutafhandeling registreert nu ook de PostgreSQL-fouttekst voor deze ene bewerking, zodat de oorzaak gericht kan worden vastgesteld.
- Geen databasemigratie of vertaalwijziging nodig; softwareversie verhoogd naar 0.16.18.

### Aanvulling: databasecontext herstellen tijdens authenticatortransactie

- De centrale tenantcontextquery ontving vijf configuratieparen, maar voerde slechts vier `set_config`-aanroepen uit. Daardoor faalde het opnieuw instellen van de context tijdens de resettransactie en werd die transactie afgebroken vóór het verwijderen van oude herstelcodes.
- Alle vijf instellingen worden nu gezet. Dit herstelt ook tenantcontextaanroepen elders in de software. Geen databasemigratie of vertaalwijziging nodig; softwareversie verhoogd naar 0.16.19.

### Aanvulling: authenticator-reset duidelijker afronden

- De resetmelding spreekt nu over de huidige (oude) authenticator, zodat duidelijk is welke code nodig is vóór de vervanging.
- Na een geslaagde reset toont de modal alleen de eenmalige herstelcodes; het resetformulier verschijnt pas weer nadat de gebruiker de modal sluit en opnieuw opent. Vertalingen bijgewerkt in NL, FR, EN en DE. Versie verhoogd naar 0.16.20.

### Aanvulling: instelbare wachttijd voor authenticator-reset

- De resetblokkering treedt na vijf mislukte pogingen in werking. De wachttijd kan per installatie via `platform_mfa_reset_lockout_minutes` in `settings_local.php` worden ingesteld; standaard 15 minuten, toegestane waarden 1–1440.
- De resterende pogingen worden nu gefilterd met de geconfigureerde periode en de foutmelding toont diezelfde waarde. Vertalingen bijgewerkt in NL, FR, EN en DE; vertaalworkflow uitvoeren. Versie verhoogd naar 0.16.21.

### Aanvulling: authenticator herstellen met herstelcode

- Een platformbeheerder kan bij het vervangen van een authenticator het wachtwoord combineren met een TOTP-code of een ongebruikte herstelcode. Een gebruikte herstelcode wordt direct ongeldig.
- Het invoerveld aanvaardt nu ook hexadecimale herstelcodes. Vertalingen bijgewerkt in NL, FR, EN en DE; voer de vertaalworkflow uit. Versie verhoogd naar 0.16.22.

### Aanvulling: opmaak van herstelcodes accepteren

- Het browserformulier accepteert nu herstelcodes met optionele spaties en koppeltekens. Die scheidingstekens worden vóór servervalidatie verwijderd; daarna moet de code nog steeds exact overeenkomen met een geldige ongebruikte herstelcode van 16 hexadecimale tekens. Versie verhoogd naar 0.16.23.

### Aanvulling: voorbeeldpad voor persoonlijke links

- De url-manager toont nu `translations.php` als voorbeeldpad en verduidelijkt dat interne paden relatief aan het ingestelde basisadres worden ingevoerd. De uitleg is vertaald in NL, FR, EN en DE. Dit werkt bij een Grompil-webroot op een domeinroot en bij een lokale installatie in een submap. Versie verhoogd naar 0.16.24.

### Aanvulling: directe URL naar authenticator-reset

- Een url-manager-link naar `account.php#platform-authenticator` opent nu meteen de authenticator-modal. Voorheen scrolde de browser naar een element binnen een gesloten modal, waardoor het leek alsof de link niet werkte.
- De cacheversie van `account-modals.js` is verhoogd en de softwareversie naar 0.16.25.

### Aanvulling: postcode bepalen vanuit een adreskeuze

- Na selectie van een gemeente zonder eigen postcode toont het adresformulier een korte aanwijzing dat de straat en huisnummerkeuze de postcode bepalen.
- De postcode wordt bij een straat- en huisnummercombinatie automatisch ingevuld zodra BeSt precies één postcode teruggeeft. Bij keuze van een officieel adres worden postcode en gemeente uit de adresbron ingevuld.
- De API-respons haalt de postcode ook op uit de embedded `hasPostalInfo` gegevens wanneer die niet rechtstreeks in `hasPostalInfo` staan. Vertalingen bijgewerkt in NL, FR, EN en DE; voer de vertaalworkflow uit. Softwareversie verhoogd naar 0.16.29.

### Aanvulling: terug naar de volledige adressenlijst na opslaan

- Na het opslaan van een adres opent de adresbeheerder opnieuw met alle adressen zichtbaar, in plaats van terug te keren naar het accountoverzicht. De bewerkstand blijft gesloten. Softwareversie verhoogd naar 0.16.30.

### Aanvulling: hulplink bij blad toevoegen in de URL-manager

- Naast de knop ‘blad toevoegen’ staat nu een toegankelijk info-icoon dat de DokuWiki-hulppagina in de `users`-namespace opent in een nieuw tabblad. De link volgt de ingestelde DokuWiki-basis-URL en de geselecteerde taal.
- De hulppagina gebruikt ID `384727` (`doc:grompil:users:384727`). Softwareversie verhoogd naar 0.16.31.

### Aanvulling: afleverlayout per bedrijf

- De beschikbare layouts (`standard`, `wide`) staan als kindwaarden in `ft_dd_varia`, lijst `dispensing_templates`; de zichtbare namen zijn vertaalbaar.
- Een bedrijfsbeheerder met `company.settings.manage` kiest de layout via de bedrijfsinstellingen. De keuze wordt per bedrijf bewaard in `ct_company_preferences` en toegepast door de aflevermodule. Zonder opgeslagen keuze gebruikt de module `standard`.
- Bestaande databases krijgen de tabel en keuzewaarden via `migrations/20261113-090000_company_dispensing_template.sql`; voer daarna het toepasselijke `schema_grant_*.sql` uit. Softwareversie verhoogd naar 0.16.32.

### Aanvulling: functietoetsen voor de aflevermodule

- De platformbeheerder kan 36 toetsen configureren: F1–F12, Ctrl+F1–Ctrl+F12 en Shift+F1–Shift+F12. Per toets zijn actie, titel en tooltip instelbaar; de labels worden per taal bewaard.
- Naast ingebouwde acties kunnen geregistreerde modulepagina’s en vrije webadressen worden toegewezen. Modulepagina’s blijven hun eigen toegangscontrole uitvoeren. Webadressen accepteren alleen HTTP(S) of een intern pad; openen in een nieuwe tab is de standaard en kan per toets worden uitgezet.
- URL en tabkeuze staan als JSON-object in `action_config`. De opslag encodeert ook lege configuraties als `{}` zodat de PostgreSQL-controle op JSON-objecten slaagt. De modulepagina en functietoetsbalk geven de opgeslagen actie, bestemming, titel en tooltip weer.
- Ctrl+F1 opent de publieke website van de actieve company in een nieuwe tab. De URL wordt bij het renderen met de actuele companyslug samengesteld. Migratie `migrations/20261119-190000_dispensing_ctrl_f1_company_website.sql` voegt de actie toe en wijst Ctrl+F1 eraan toe.
- Op touchapparaten zonder hover verschijnen laagknoppen voor F1–F12, Ctrl en Shift. De gekozen laag blijft actief tot een andere laag wordt gekozen. Op gewone desktops blijft de functietoetsbalk ongewijzigd en werken fysieke Ctrl- en Shift-toetsen zoals voorheen.
- De configuratie- en schermteksten zijn beschikbaar in NL, FR, EN en DE. Voor URL-acties is `migrations/20261119-180000_dispensing_function_key_urls.sql` nodig; modulepaginabestemmingen gebruiken `migrations/20261119-170000_dispensing_function_key_module_targets.sql`. De cacheversie van de afleverassets staat op 0.18.28.

### Huidige stand

- De functietoetsacties, URL-opslag en Ctrl+F1 naar de companywebsite werken. De tabletlaagkiezer is toegevoegd; een database-update is daarvoor niet nodig.
- De platformbeheerder beheert de toewijzingen centraal. Gewone gebruikers kunnen de toetsen uitvoeren, maar niet de toewijzingen aanpassen.
- F12 kan nu de huidige afleveringssessie wissen: de gebruiker bevestigt eerst, waarna de open sessie en de gekoppelde regels uit `dt_dispensing_sessions`, `dt_dispensing_parties` en `dt_dispensing_lines` worden verwijderd. Migratie `migrations/20261120_142834_dispensing_session_discard.sql` staat klaar; ze wijst F12 toe als die nog niet was ingesteld.
- **OK** op de gecontroleerde afleverbon bewaart een onveranderlijke kopie en alle productregels in `st_dispensing_history` en `st_dispensing_history_lines`. F12 blijft voor het bewust wissen van een open aflevering.
- `dispensing-history.php` toont per bedrijf alle opgeslagen afleverregels met zoeken, instelbare paginagrootte en eerste/vorige/volgende/laatste paginering.
- De actie `open_patient_history` toont de historiek van de actieve patiënt in een modaal. Zonder actieve patiënt toont F6 de naamloze afleveringen. Ze wordt standaard aan F6 gekoppeld als die toets nog vrij is.
- Bestaande databases hebben migratie `migrations/20261121_143422_dispensing_history_access.sql` nodig na de ontvangst- en F12-migraties. Softwareversie verhoogd naar `0.18.25`.
- In het algemene historiekoverzicht en de patiëntmodal staat de verpakkingsgrootte nu direct naast de productnaam; de aparte verpakkingskolom is verwijderd. Softwareversie verhoogd naar `0.18.26`.
- Receptnummers lopen vanaf 1 per bedrijf. Bij het bevestigen krijgt een aflevering alleen een nummer als minstens één regel de status `prescription` heeft; regels met `incomplete_prescription` blijven zonder nummer. Het nummer staat in beide historiekweergaven. De tellerwijziging en historiekopslag gebeuren in dezelfde transactie. Migratie `migrations/20261121_150833_dispensing_prescription_numbers.sql` is vereist op bestaande databases; softwareversie verhoogd naar `0.18.27`.
- Open afleverregels zijn via een modaal te wijzigen: ontvanger, status en aantal. Bij verplaatsen naar een ontvanger/status waar hetzelfde product al staat, worden de regels samengevoegd zolang het totaal maximaal 999 blijft. Zo kan vrije verkoop ook worden omgezet naar een voorschrift en aan een patiënt worden gekoppeld. Hiervoor is geen databasewijziging nodig; versie verhoogd naar `0.18.28`.
- Lege ontvangersgroepen verdwijnen uit de productlijst. De keuze voor naamloze/vrije verkoop verschijnt alleen wanneer vrije verkoop als status is geselecteerd of wanneer daar al regels staan. Dit voorkomt dat vrije verkoop tussen voorschriftregels overbodig in beeld staat; versie verhoogd naar `0.18.29`.
- De afleverhistoriek filtert automatisch tijdens het typen vanaf drie tekens, zowel op de algemene historiekpagina als in de patiëntmodal. De zoekknop blijft werken; API-paginering en paginagrootte blijven behouden. Versie verhoogd naar `0.18.30`.
- Naast geneesmiddel zoeken staat de UH-schakelaar (uit de handel). Standaard worden producten met een ingetrokken AMP- of AMPP-status weggefilterd; inschakelen toont ze voor de huidige afleversessie. Na afsluiten of wissen wordt de schakelaar teruggezet. Versie verhoogd naar `0.18.31`.
- De achtergrond van het invoergedeelte in de patiëntmodal gebruikt nu dezelfde lichte groen-grijze kleur als de adres-suggesties (`#f1f5f3`), zodat witte invoervelden beter afsteken. Versie verhoogd naar `0.18.32`.
- Patiënten/klanten kunnen een optionele overlijdensdatum krijgen. Die datum wordt in het patiëntformulier beheerd en getoond bij de klantgegevens. Bij patiënt- en klantzoekopdrachten zijn overleden personen standaard verborgen; met `+` worden ze meegezocht en krijgen ze in de suggestielijst een zachte afwijkende kleur met overlijdensdatum. Migratie `migrations/20261121_163331_customer_death_date.sql` is vereist op bestaande databases; versie verhoogd naar `0.18.33`.
- Bij overleden patiënten en klanten toont de zoeklijst nu ook de bereikte leeftijd tussen haakjes, berekend met de geboortedatum en overlijdensdatum. Als de geboortedatum ontbreekt, wordt geen leeftijd getoond. Versie verhoogd naar `0.18.34`.
- Bij het toevoegen of aanpassen van een patiënt/klant waarschuwt een bevestigingsmodaal als binnen hetzelfde bedrijf al iemand met dezelfde voor- en familienaam op exact hetzelfde adres bestaat. De registratie blijft toegestaan; bevestigen slaat de tweede persoon op. Dit vereist geen database-update. Versie verhoogd naar `0.18.35`.
- De patiëntbalk op het afleverscherm toont nu na de naam de leeftijd (in maanden onder 2 jaar, anders in jaren), gevolgd door straat/huisnummer, postcode en gemeente, Google Maps-link en de herbruikbare knop met het aantal contactgegevens. Bij overleden patiënten wordt de leeftijd berekend op de overlijdensdatum. Versie verhoogd naar `0.18.36`.
- De patiëntbalk wordt nu bijgewerkt wanneer tijdens een afleversessie van naam/patiënt wordt gewisseld. De sessie-API levert hiervoor de naam, leeftijd, adres, kaartcoördinaten en contacttelling van iedere patiëntgroep mee. Versie verhoogd naar `0.18.37`.
- Correctie contactgegevensmodal: de algemene modalachtergrond blijft wit; alleen de kaarten met contactvelden gebruiken `#f1f5f3`. De invoervelden blijven wit. De GUI-stijlgids beschrijft deze verdeling.
- Het inlogscherm heeft een optionele functie `Mij onthouden op dit apparaat`. Het herinnerde apparaat blijft maximaal de ingestelde duur aangemeld; standaard is dit 1 dag, configureerbaar met `remember_me_days` (1–30) in `settings_local.php`. De token wordt gehasht opgeslagen, uitgegeven na succesvolle volledige login inclusief eventuele MFA, ingetrokken bij uitloggen en ongeldig na wachtwoordwijziging. Migratie `migrations/20261121_173559_remember_me.sql` is vereist op bestaande databases. Versie verhoogd naar `0.18.40`.
- De herbruikbare GUI-kleurafspraken voor pagina-, witte en gedempte oppervlakken, randen en actieve suggesties zijn vastgelegd in `docs/gui-style-guide.md` en gelinkt vanuit de README.
- De opslagparameter voor de uitvoerende gebruiker wordt in de SQL expliciet als `VARCHAR(6)` getypeerd. Dit verhelpt PostgreSQL-fout “inconsistent types deduced for parameter $3” bij het bevestigen van de afleverbon.
- Het getal rechtsboven in de middenkolom telt de verschillende productregels, niet de aantallen stuks.
- In de contactgegevensmodal blijft het formulier voor een nieuw contact verborgen tot de gebruiker op ‘Nieuw contactgegeven toevoegen’ klikt. Bij een foutmelding blijft het formulier open; na opslaan of verwijderen keert het terug naar de ingeklapte weergave. Versie verhoogd naar `0.18.41`.
- De contactsoorten die als `dd_varia`-vertalingen worden geladen, zijn toegevoegd aan de standaardtaalbestanden in NL, FR, EN en DE. Daardoor toont de keuzelijst leesbare labels als een vertaling nog niet naar de databasebestanden is geëxporteerd. Geen database-update nodig; versie verhoogd naar `0.18.42`.
- Het potloodicoon voor patiëntbewerking staat nu direct na de contactenteller in de patiëntbalk. Het opent de bestaande bewerkmodal voor de actieve patiënt; dit werkt ook na wisselen tussen patiëntgroepen in een open afleversessie. Geen database-update nodig; versie verhoogd naar `0.18.43`.
- De geneesmiddelzoekactie start na 120 ms in plaats van 220 ms. De zoekvoorwaarden vergelijken nu rechtstreeks Nederlandse en Franse productnamen en verpakkingen, zodat de bestaande trigram-indexen gebruikt kunnen worden. Versie verhoogd naar `0.18.44`.
- De algemene afleverhistoriek heeft nu naast het smallere tekstzoekveld een datumbereikfilter met `Vanaf` en `Tot en met`. Beide velden starten op de huidige datum in de Brusselse tijdzone en ondersteunen handmatige invoer plus de kalenderkiezer van de browser. De gekozen periode filtert de resultaten en blijft behouden bij paginering; vertalingen zijn beschikbaar in NL, FR, EN en DE. Geen database-update nodig; versie verhoogd naar `0.18.45`.
- De algemene afleverhistoriek groepeert nu alle regels van dezelfde afleversessie in één kaart. De paginering telt sessies, zodat een sessie niet over meerdere pagina's wordt gesplitst; binnen de kaart blijven ontvanger, status en productregels zichtbaar. Geen database-update nodig; versie verhoogd naar `0.18.46`.
- De klantcode neemt in de afleverhistoriek geen extra regel meer in. Hij verschijnt als tooltip wanneer de gebruiker over de patiënt-/klantnaam beweegt. Versie verhoogd naar `0.18.47`.
- In de afleverhistoriek worden overeenkomende tekstfragmenten in de sessiekaart rood gemarkeerd, ook in de andere regels die ter context bij dezelfde sessie worden getoond. Versie verhoogd naar `0.18.48`.
- De zoek- en datumfilters van de afleverhistoriek staan nu in een aparte kaart met de afgesproken achtergrondkleur `#f1f5f3`; de invoervelden blijven wit. De stijlgids is hiervoor aangevuld. Versie verhoogd naar `0.18.49`.
- Het sessienummer is niet langer zichtbaar in de afleverhistoriekkaart. Het volledige nummer verschijnt als tooltip bij het label ‘Receptnummer’; het receptnummer blijft zichtbaar. Versie verhoogd naar `0.18.50`.
- De CNK-kolom is uit de afleverhistoriekkaart verwijderd. De CNK verschijnt als tooltip bij de productnaam en blijft doorzoekbaar. Versie verhoogd naar `0.18.51`.
- Bij een zoekopdracht die een CNK van een productregel raakt, wordt de volledige productnaam en verpakking van die regel rood gemarkeerd; de overige regels van dezelfde sessie blijven als context zichtbaar. Versie verhoogd naar `0.18.52`.
- De foutregistratie voor het laden van de algemene afleverhistoriek vermeldt nu ook de exceptionbron en regel, zodat PHP-fouten gericht te diagnosticeren zijn. Versie verhoogd naar `0.18.53`.
- Een ontbrekende PHP-escaping rond de CNK-wildcards veroorzaakte een `TypeError` bij het laden van de afleverhistoriek. De quotes zijn escaped; de CNK-match kan nu correct worden berekend. Versie verhoogd naar `0.18.54`.
- Bij het openen van de modal ‘Patiënt toevoegen’ staat de focus nu op het veld ‘Voornaam’. Bij patiëntbewerking wordt de focus niet verplaatst. Versie verhoogd naar `0.18.55`.
- Een overleden patiënt toont in de afleverbalk de overlijdensdatum en leeftijd, plus de melding ‘Geen aflevering mogelijk’. Zoeken en toevoegen van afleverregels voor deze patiënt wordt in de interface geblokkeerd; de API controleert dit ook serverzijdig. De melding is vertaald in NL, FR, EN en DE. Geen database-update nodig; versie verhoogd naar `0.18.56`.
- Na ‘Aflevering wissen’ worden queryparameters die patiënt-, bewerk- of contactmodals automatisch openen verwijderd voordat de lege afleverpagina wordt geladen. Zo opent bijvoorbeeld de patiëntmodal niet opnieuw wanneer wissen vanuit `?new_patient=1` gebeurt. Versie verhoogd naar `0.18.57`.
- Bij een magistrale bereiding gestart vanuit het afleverscherm staan patiënt en arts vast en worden ze bovenaan als informatie getoond; de patiëntcode blijft verborgen. Suggestielijsten ondersteunen pijltjestoetsen, Enter en Escape. Bij meer dan 12 ingrediëntmatches verschijnt het aantal resultaten met het verzoek de zoekopdracht te verfijnen. Spaties worden als `%`-wildcards verwerkt; een voorloopspatie zoekt ook binnen omschrijvingen. Geen databasemigratie nodig; versie verhoogd naar `0.18.234`.
- In de F9-modal voor een nieuwe magistrale bereiding zijn de vaste velden soort bereiding, bron, bronreferentie en voorschriftnummer verborgen. De aanvraag wordt opgeslagen als individueel voorschrift met de bestaande standaardbron. Geen databasemigratie nodig; versie verhoogd naar `0.18.235`.
- De chemische bestanddeelsuggesties blijven als keuzelijst beschikbaar en gebruiken vorige/volgende paginering bij lange resultatenlijsten. De beheerder stelt per apotheek de paginagrootte in (standaard 20, toegestaan 5–100). Migratie `migrations/20261212_132020_compounding_chemical_results_per_page.sql` is vereist; vertalingen staan in NL, FR, EN en DE. Versie verhoogd naar `0.18.236`.
- Na selectie van een bestanddeel springt de focus direct naar het veld hoeveelheid. Het veldlabel ‘Instructie’ heet voortaan ‘AAA’. Geen databasemigratie nodig; versie verhoogd naar `0.18.237`.
- Chemische suggesties tonen nu de plaatscodes van geregistreerde analysepotten direct na de CNK. Het vinkje ‘Plaatscode’ filtert desgewenst op chemicaliën met minstens één ingevulde plaatscode en staat standaard uit. De filter geldt voor de ingrediëntzoeking; locatiecodes blijven bedrijfsspecifiek. Geen databasemigratie nodig; versie verhoogd naar `0.18.238`.
- Het kruisje in de F9-modal voor een nieuwe magistrale bereiding keert nu terug naar het afleverscherm, met behoud van de actieve afleverstatus en patiënt wanneer die geselecteerd is. Geen databasemigratie nodig; versie verhoogd naar `0.18.239`.
- Het optionele vrije veld onder de galenische vorm is vervangen door verplichte velden voor bereide hoeveelheid en eenheid. De waarden worden apart opgeslagen en getoond in de bereidingsoverzichten, protocolweergave en PDF; `stuks` is toegevoegd als eenheid voor onder meer gelulen. Voer migratie `migrations/20261212_134623_compounding_galenic_quantity.sql` uit. Versie verhoogd naar `0.18.240`.
- De recente magistrale bereidingen tonen nu de lokale invoerdatum en het acroniem van de invoerder. De M-code opent de detailsweergave weer via de normale paginalink. Beheerders kunnen een bereiding met bevestiging verwijderen; gekoppelde wegingen, gebeurtenissen, lijnen en het bijbehorende protocol-PDF worden verwijderd. Geen databasemigratie nodig; versie verhoogd naar `0.18.241`.
- De hoeveelheden in de alleen-lezen detailmodal worden nu, net als in protocol en uitvoering, op maximaal drie decimalen afgerond weergegeven. Versie verhoogd naar `0.18.242`.
- Dezelfde weergaveregel geldt nu ook voor de protocol-PDF, ontvangen hoeveelheden bij de analyseregisterselectie en sterkte-, conversie- en dichtheidswaarden in het analyseregister. Rekenwaarden blijven ongewijzigd in de database. Geen migratie nodig; versie verhoogd naar `0.18.243`.
- De protocolhoeveelheidsvelden zijn tot ongeveer de helft van hun eerdere breedte versmald; de eenheidskeuzes blijven compact voor codes zoals `mg`, `gr`, `ml` en `IE`. Werkelijk gewogen hoeveelheden kleuren geel binnen de bedrijfstolerantie en rood erbuiten, ook tijdens het invoeren. Het pot-ID-veld is versmald en ‘Pot is leeg’ staat als toegankelijk icoon ernaast. Het volgnummer staat compact naast de bestanddeelomschrijving. Hulpstoffen gebruiken dezelfde chemische zoekwidget als bestanddelen en worden na opslag bovenaan de protocolregels toegevoegd, met cataloguskoppeling wanneer die beschikbaar is. Geen migratie nodig; versie verhoogd naar `0.18.245`.
- Eenheidsvelden zijn iets verbreed en de werkelijk gewogen hoeveelheid heeft extra ruimte voor decimalen. De hulpstofhoeveelheid, eenheid en `+`-actie staan nu samen; `+` bewaart de hulpstof bovenaan de protocolregels. De kolom `AAA` toont instructies naast de voorgeschreven hoeveelheid. De exacte kopij gebruikt `bestanddeel AAA hoeveelheid eenheid`, scheidt bestanddelen met `; ` en eindigt met een punt. Geen migratie nodig; versie verhoogd naar `0.18.246`.
- Voorgeschreven bestanddelen en hulpstoffen staan nu in afzonderlijke groepen. Hulpstoffen verschijnen onderaan onder een scheidingslijn en krijgen hun eigen nummering vanaf 1; zonder hulpstoffen staat er `0. geen`. Bij opslaan wordt de volgorde binnen elke groep afzonderlijk bewaard. Geen migratie nodig; versie verhoogd naar `0.18.247`.
- Een weging zonder pot-ID wordt nu als gerichte validatiefout op de geopende protocolpagina gemeld. Een ongeldige hoeveelheid wordt eveneens als invoerfout afgehandeld in plaats van als algemene aanvraagfout. Geen migratie nodig; versie verhoogd naar `0.18.248`.
- De afdrukinhoud van een analyseregisteretiket blijft nu binnen 88,5 × 35,5 mm op de 89 × 36 mm DYMO 99012-pagina. De inhoud wordt linksboven vastgezet en de afdrukpagina knipt eventuele browser-/driver-overloop af, om een extra blanco etiket door afronding te voorkomen. Rechtstreeks stil afdrukken is niet toegevoegd: standaard browserafdruk vereist bevestiging; stil afdrukken vergt een beheerde kioskconfiguratie of lokale printerbrug. Geen migratie nodig; versie verhoogd naar `0.18.256`.
- QZ Tray 2.3.0 is toegevoegd als lokale printerbrug. Printers worden per browser en website-origin toegewezen voor kastickets en analyseregisteretiketten; beide schermen bieden rechtstreeks afdrukken, met browserafdruk als alternatief voor analyselabels. Server-side ondertekening gebruikt certificaat- en sleutelbestanden buiten de webroot. Geen migratie nodig; versie verhoogd naar `0.18.257`.
- De QZ-printerinstellingen zijn zelfstandig vormgegeven, zodat ze ook op de losse etiketpagina leesbaar zijn. Die pagina toont alleen de keuze voor de analyselabelprinter en benoemt die expliciet. Versie verhoogd naar `0.18.258`.
- De QZ HTML-labelafdruk gaf per ongeluk de millimeterwaarden als inches door aan de renderer, wat meerdere lege pagina's/etiketten kon veroorzaken. De renderafmetingen worden nu omgerekend naar inches; het ingestelde printerpapier blijft 89 × 36 mm. Versie verhoogd naar `0.18.259`.
- De QZ-labelafdruk gebruikt nu een 300-dpi PNG-afbeelding van exact 89 × 36 mm in plaats van HTML-pixelrendering. Daarmee vermijden we verschillen in de HTML-renderer van QZ Tray. De browserafdruk blijft beschikbaar. Versie verhoogd naar `0.18.260`.
- De certificaat- en sleutelbestandslocaties voor QZ Tray kunnen nu per deployment in `settings_local.php` worden ingesteld; PHP-FPM-omgevingsvariabelen blijven als fallback werken. De sleutelinhoud blijft buiten de webroot. Versie verhoogd naar `0.18.261`.
- De QZ-serverhandtekening verwerkt nu de SHA-256-hash die QZ Tray aanbiedt (in plaats van die als JSON te interpreteren). De printerzoekactie en printopdracht kunnen daardoor worden ondertekend; foutstatussen uit de ondertekeningsendpoint worden duidelijker getoond. Versie verhoogd naar `0.18.262`.
- De QZ-client gebruikt nu expliciet SHA512, gelijk aan de serverhandtekening. De QZ-client stond standaard op SHA1, wat verificatiemeldingen en afwijzing van printopdrachten kon veroorzaken. Versie verhoogd naar `0.18.263`.
- De DYMO-QZ-labelconfig geeft de 89 × 36 mm papiermaat nu zonder extra `landscape`-rotatie door; de verhouding van de maat bepaalt de oriëntatie. Dit voorkomt dubbele rotatie door de driver. Versie verhoogd naar `0.18.264`.

### Volgende stap

- Controleer op de testomgeving de standaardweergave van vandaag, een aangepast datumbereik, een lege datumgrens en paginering binnen het gekozen bereik.
- Controleer in de afleverhistoriek dat alle producten met hetzelfde sessienummer in één kaart staan en dat zoeken/filteren en paginering volledige kaarten opleveren.
- Voer `migrations/20261121_173559_remember_me.sql` uit op de testdatabase. Controleer daarna met een gewoon account en een MFA-account: zonder vinkje de bestaande 30-minutentime-out, met vinkje herstel na browsersluiten en een MFA-herhaling na de ingestelde dag, en intrekking bij uitloggen/wachtwoordwijziging.
- Voer migratie `migrations/20261121_163331_customer_death_date.sql` uit op bestaande databases en controleer het toevoegen/wijzigen van overlijdensdatums, de standaardfiltering en de `+`-zoekoptie in beide patiëntzoekschermen.
- Controleer de dubbele-registratiewaarschuwing met dezelfde naam/adres, met een afwijkend adres en met twee personen met dezelfde naam op hetzelfde adres.
- Valideer de volledige functietoetsbalk op een tablet met alleen touchscreen en op een desktop met toetsenbord. Controleer daarbij alle drie de lagen, openen van URLs in dezelfde/nieuwe tab en dat een toegangsbeperkte modulepagina haar eigen controle blijft toepassen.

- QZ Tray stuurde het 89 × 36 mm analyselabel zonder expliciete oriëntatie als portrait naar de DYMO-driver, waardoor de inhoud microscopisch op de korte zijde belandde. De printconfig forceert nu `landscape` naast het 99012-papierformaat. Versie verhoogd naar `0.18.265`.
- De DYMO-driver bleef het analyselabel leeg afdrukken met automatische inhoudsschaling. De QZ-config gebruikt nu de native 300 dpi van het PNG-label en schakelt automatisch schalen uit, zodat de afbeelding op ware grootte naar het liggende 99012-formaat gaat. Versie verhoogd naar `0.18.266`.
- Omdat QZ de PNG-route nog leeg afdrukte terwijl browserafdruk wel werkte, is de rechtstreekse analyselabelopdracht teruggezet naar een zelfstandige HTML-pagina met hetzelfde etiketontwerp en expliciete paginaafmetingen. Versie verhoogd naar `0.18.267`.
- De QZ-HTML-opties `pageWidth` en `pageHeight` waren ten onrechte als millimeters opgegeven, terwijl QZ deze waarden in inches interpreteert. Daardoor werd een pagina van 89 × 36 inch aangevraagd en kwamen meerdere lege etiketten uit de DYMO. De paginamaten zijn nu omgerekend naar inches, gelijk aan de 89 × 36 mm labelmaat. Versie verhoogd naar `0.18.268`.
- De QZ-HTML-route bleef drie lege etiketten geven, terwijl de gewone browserafdruk wel werkte. Rechtstreeks afdrukken gebruikt nu een eenpagina-PDF met ingesloten 89 × 36 mm MediaBox, via dezelfde QZ-PDF-route als het kasticket. Versie verhoogd naar `0.18.269`.
- Het QZ-PDF-analyselabel heeft nu een grotere veilige linkermarge, een grotere productnaam en grotere detailtekst; lotnummer, vervaldatum en locatiecode staan op afzonderlijke regels. Versie verhoogd naar `0.18.270`.
- De veilige linkermarge van het QZ-PDF-analyselabel is vergroot tot circa 10 mm en de productnaam, het potnummer en de detailregels zijn vergroot. Apotheeksynoniemen worden via de bedrijfsgebonden synoniementabel geladen en zowel op het QZ-label als het browseretiket afgedrukt. Versie verhoogd naar `0.18.271`.
- De lettergrootte op het QZ-PDF-analyselabel is opnieuw verhoogd: #ID 23 pt, productnaam 15 pt en gegevens 11,5 pt. De volledige synoniemenregel past zich horizontaal aan de beschikbare ruimte aan. Versie verhoogd naar `0.18.272`.
- Op basis van de label-foto is de witte bovenstrook herkend als de ingestelde PDF-linkermarge (de afdruk staat liggend). Die marge is voorzichtig verkleind van circa 10 mm naar 8 mm om ruimte te winnen en clipping te voorkomen. Versie verhoogd naar `0.18.273`.
- De analyse-etiketinhoud krijgt nu één expliciete verschuiving van 3 mm naar boven, toegepast op alle onderdelen in zowel het QZ-PDF als de browserafdruk. Versie verhoogd naar `0.18.292`.
- De bestaande DYMO-layout blijft behouden. Er is een apart Brother QL-720NW-profiel voor DK-22205-tape toegevoegd; het profiel kan op de etiketpagina worden gekozen en wordt per browser onthouden. Printer en profiel worden afzonderlijk ingesteld. Versie verhoogd naar `0.18.293`.
- De expliciete QZ-media-aanvraag voor het Brother-profiel veroorzaakte opnieuw een media-mismatch. Het Brother-profiel laat QZ nu de PDF-paginagrootte erven en forceert geen oriëntatie of aangepaste papiermaat; DYMO blijft op de bestaande QZ-instellingen. Versie verhoogd naar `0.18.295`.
- Het Brother-profiel gebruikt nu de 62mm-brede DK-22205-rol met een etiketlengte die uit de inhoud wordt berekend, in plaats van een vaste snijlengte van 50 mm. De DYMO-layout blijft ongewijzigd. Versie verhoogd naar `0.18.296`.
- De Brother-driver gebruikt portretoriëntatie voor de 62mm-rol. De QZ-afdruk forceert nu eveneens portret, omdat de korte variabele PDF-pagina anders automatisch als liggend kan worden behandeld. DYMO blijft ongewijzigd. Versie verhoogd naar `0.18.297`.
- Op basis van de testafdruk van de Brother-layout via DYMO zijn de Brother-profiellettertypen circa 25% vergroot; de DYMO-layout zelf blijft ongewijzigd. Versie verhoogd naar `0.18.298`.
- Op basis van de nieuwe testfoto zijn de lettertypen in het Brother-profiel verder vergroot (detail 15 pt, omschrijving 16 pt, ID 20 pt) en de detailregelafstand verruimd. De DYMO-profielinstellingen blijven ongewijzigd. Versie verhoogd naar `0.18.299`.
- De nieuwe Brother-testafdruk liet zien dat de grotere tekst te weinig horizontale ruimte kreeg. De omschrijving start daarom dichter bij het ID en het barcodevak is smaller en verder naar rechts geplaatst, zodat de detailkolom meer breedte heeft. DYMO-profiel blijft ongemoeid. Versie verhoogd naar `0.18.300`.
- De PDF-renderer perste lange productomschrijvingen horizontaal samen tot één regel, waardoor grotere lettertypen visueel nauwelijks groter werden. Omschrijvingen worden nu op woordgrenzen afgebroken; de Brother-detailregels en synoniemen zijn omlaag verplaatst zodat ze vrij blijven. Versie verhoogd naar `0.18.301`.
