# Patientgegevens voor tarifering

## Huidige basis

`bt_customers` is de companygebonden patiëntregistratie en `customer_code` is
de interne patiëntcode. `dt_dispensing_parties.customer_code` koppelt die
patiënt aan een partij in een afleversessie. `dt_customer_identifiers` bevat
gevoelige identificatoren, waaronder het INSZ, versleuteld. De geboortedatum
staat al op `bt_customers`.

Er bestond nog geen opslag voor de aan een patiënt gekoppelde
mutualiteitscategorie of tariefattesten.

## Minimale aanvullende koppelingen

- `xt_apb_reimbursement_categories` bevat voorlopig de vereenvoudigde
  tariferingklassen `OXX`, `110` en `111`. Nieuwe klassen worden als
  referentiedata toegevoegd, niet in de tariefcode hardgecodeerd.
- `dt_customer_reimbursement_profiles` koppelt een patiënt aan de
  tariferingklasse, mutualiteitscode (zoals `501`), mutualiteitscategorie
  (zoals `460`) en CG1/CG2-codes. Geldigheidsdatums en raadpleegmoment worden
  bewaard zodat historische afleveringen de toen geldige situatie kunnen
  gebruiken.
- `dt_customer_tariff_attestations` bewaart afzonderlijke attesten met type,
  attest-/RIZIV-nummer, hospitalisatiestatus, bron en geldigheidsdatums.
- `xt_apb_tar_attestation_class` koppelt APB-CNK's aan één of meer
  driecijferige TAR66-attestklassen. Een patiëntattest kan op dezelfde klasse
  worden vastgelegd; CNK's die dezelfde klassecode hebben gebruiken zo hetzelfde
  patiëntattest. Bewaar de klassecode als tekst zodat voorloopnullen behouden
  blijven.
- `xt_apb_tar23_rule`, `xt_apb_tar30_rule` en `xt_apb_tar31_rule` bewaren de
  APB-tarief- en terugbetalingsregels met hun volledige bronrecords en
  gevalideerde CNK-/datumvelden. Ze zijn referentiedata en de applicatierol kan
  ze alleen lezen.

De ruwe eID- of MCN/XML-respons en een tweede kopie van het INSZ worden niet in
deze tabellen bewaard. `source_reference` is uitsluitend voor een niet-
gevoelige bron- of transactiereferentie.

## eID Viewer-import in de patiëntinvoer

De eID-knop staat direct naast het patiëntzoekveld in het afleverscherm. De
patiëntinvoer kan een XML- of `.eid`-exportbestand van de Belgische eID Viewer
lokaal in de browser lezen. Voor de duplicaatcontrole stuurt de browser alleen
het INSZ naar gromPil over de bestaande beveiligde sessie. De server valideert
het nummer, berekent de bestaande companygebonden keyed fingerprint en geeft
alleen terug of er een patiënt bestaat plus de benodigde interne updatecontext.
Bij een bestaande patiënt vraagt de software of de bestaande patiëntgegevens
bijgewerkt mogen worden. De importer vult de naam-, geboortedatum-, adres- en
INSZ-velden vooraf in. De gebruiker controleert de gegevens en bewaart ze met
de gewone patiëntknop. Het ruwe exportbestand, nationaliteit, geslacht,
geboorteplaats, foto en certificaten worden niet opgeslagen.

Het INSZ wordt door de bestaande patiëntopslag gevalideerd, versleuteld
bewaard in `dt_customer_identifiers` en alleen als keyed fingerprint gebruikt
voor duplicaatcontrole. De eID Viewer-export is geen ondertekend bewijs van
identiteit. Deze import vereenvoudigt gegevensinvoer en vervangt geen
identiteitscontrole of eHealth-autorisatie. Rechtstreeks uitlezen van de
kaartlezer vanuit de browser is nog niet aangesloten.

Bij het opslaan blijven de bestaande adresvalidatie en adresopzoeking van de
patiëntinvoer van toepassing. Het importeren opent niet automatisch
adreszoekresultaten. Bij opslaan wordt zo nodig een officiële adresmatch
voorgesteld. Adresvelden kunnen daarvoor naar de bestaande officiële
adresdienst worden gestuurd. De ruwe eID-export zelf wordt daarbij niet
verstuurd. Als de patiëntinvoer zonder opslaan wordt gesloten, worden
eventuele adresresultaten gewist en worden niet-opgeslagen formulierwaarden
teruggezet.

## Scheiding voor wijzigingen

Patiëntprofielen, attestgegevens, APB-referentiecodes en tariefregels blijven
afzonderlijke onderdelen. De tariefberekening leest op afleverdatum het
geldige patiëntprofiel en de toepasselijke attesten; ze bevat geen vaste lijst
met mutualiteitscodes. Nieuwe codes en uitzonderingen worden als gegevens
toegevoegd. Nieuwe berekeningsregels blijven in een aparte tariefmodule,
zodat wijzigingen aan APB-regels niet vermengd raken met patiëntbeheer of
gegevensinname.

## Tijdelijke preview van 2027-tarieven

Voor de tariefproef worden tot en met 31 december 2026 tijdelijk ook een
TAR30-regel en APB-prijsrij met ingangsdatum 1 januari 2027 meegenomen. De
afleverlijn krijgt het label `TEST` wanneer de toekomstige TAR30-regel wordt
gebruikt en vermeldt de ingangsdatum. Deze preview is uitsluitend bedoeld voor
verdere softwaretests en mag niet als actueel aflever- of financieel tarief
worden gebruikt. Vanaf 1 januari 2027 schakelen de queries automatisch terug
naar de normale controle op `CURRENT_DATE`, zodat de previewuitzondering
vervalt zonder handmatige codewijziging.

De vijf cijfers van de TAR30-velden RGA en RGW zijn eurocenten. `01197`
betekent dus €11,97.

## TAR30-updatebestanden

Een TAR30-record wordt niet uitsluitend op CNK geïdentificeerd. De APB-sleutel
omvat ook de ingangsdatum, het verzekeringstype, de terugbetalingscategorie en
de terugbetalingsvoorwaarde. De code in het derde veld bepaalt hoe een update
wordt toegepast. Code `1` wijzigt tariefvelden, `2` maakt een terugbetalingsregel
aan, `5` schrapt de terugbetaling vanaf de opgegeven datum, `7` corrigeert een
fout en `8` verwijdert een foutieve referentie fysiek. De applicatie bewaart de
bronrecords en rekent alleen met de laatst geldige gebeurtenis per volledige
TAR30-sleutel.

De generator `scripts/make_apb_tar30_update_adminer_sql.py` valideert de CNK's
tegen TAR10 uit de FULL-zip en maakt een herhaalbaar Adminer-importbestand voor
TAR30 uit de UPDATE-zip. Het bestand voegt bronrecords toe zonder de FULL-set te
truncateeren. Voer eerst de migratie
`migrations/20261225_174824_apb_tar30_update_support.sql` uit, daarna het
gegenereerde SQL-gzipbestand. Hetzelfde importbestand kan opnieuw worden
uitgevoerd.

De initiële databasewijziging staat in
`migrations/20261223_182224_customer_tariff_data.sql`. Die maakt de tabellen,
company-RLS en minimale referentiewaarden aan. TAR66 krijgt een afzonderlijke
APB-import; automatische controle van klassecodes bij tarificatie volgt wanneer
de tariefberekening wordt aangesloten.
