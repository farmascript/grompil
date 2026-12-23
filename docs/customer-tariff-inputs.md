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

## Scheiding voor wijzigingen

Patiëntprofielen, attestgegevens, APB-referentiecodes en tariefregels blijven
afzonderlijke onderdelen. De tariefberekening leest op afleverdatum het
geldige patiëntprofiel en de toepasselijke attesten; ze bevat geen vaste lijst
met mutualiteitscodes. Nieuwe codes en uitzonderingen worden als gegevens
toegevoegd. Nieuwe berekeningsregels blijven in een aparte tariefmodule,
zodat wijzigingen aan APB-regels niet vermengd raken met patiëntbeheer of
gegevensinname.

De initiële databasewijziging staat in
`migrations/20261223_182224_customer_tariff_data.sql`. Die maakt de tabellen,
company-RLS en minimale referentiewaarden aan. TAR66 krijgt een afzonderlijke
APB-import; automatische controle van klassecodes bij tarificatie volgt wanneer
de tariefberekening wordt aangesloten.
