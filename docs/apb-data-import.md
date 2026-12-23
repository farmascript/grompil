# APB-data importeren

## TAR19 CNK–GTIN-relatie

De eerste import verwerkt de TAR19-snapshot naar `xt_apb_tar_gtin`. De migratie
`migrations/20261223_162554_apb_tar_gtin.sql` moet vóór de import op de doel-
database zijn uitgevoerd.

Genereer lokaal een privé SQL-bestand buiten de Git-repository:

```powershell
python scripts/make_apb_tar19_adminer_sql.py `
  "C:\usr\Dropbox\apb_files\TAR\FULL\TARcpl\TAR19a02.txt" `
  "C:\usr\Dropbox\apb_files\generated\TAR19-import.sql"
```

De generator controleert de recordlengte en het recordtype, datum, CNK en GTIN,
en dubbele GTIN's. Alleen na een volledige geldige invoer maakt hij SQL. Het
SQL-bestand vervangt de tabelinhoud binnen één transactie; bij een fout wordt
de oude inhoud niet gecommit.

Importeer hetzelfde gegenereerde SQL-bestand via Adminer eerst in de lokale
database en daarna in de testdatabase. Voer de imports uit als eigenaar van
`xt_apb_tar_gtin`. De SQL verleent die rol binnen de transactie tijdelijk
`INSERT`-recht en trekt dat recht vóór de commit weer in. Bewaar het
gegenereerde SQL-bestand buiten Git en verwijder het na de imports volgens de
afgesproken APB-dataretentie.

Deze eerste generator is alleen voor TAR19. Hij importeert geen andere TAR-,
BAN- of MAG-bestanden.

## Volgende fase: TAR-catalogus en tarieven

De exacte telling op de testdatabase bevestigt 74.672 rijen in
`xt_apb_tar_gtin`. De `~42.987`-weergave van Adminer was een schatting; de
TAR19-import hoeft niet opnieuw uitgevoerd te worden.

De eerste structurele inventaris van de lokale FULL TAR-bestanden geeft:

| Bestand | Records | Recordlengte |
| --- | ---: | ---: |
| TAR10 | 479.030 | 180 bytes |
| TAR15 | 479.030 | 130 bytes |
| TAR21 | 479.030 | 139 bytes |

De APB TAR-technische documentatie bevestigt dat:

- TAR10 de CNK-productbasis en status-/regelgevingsmetadata bevat.
- TAR15 de Franse en Nederlandse productnamen bevat, met CNK en
  synoniemnummer als sleutel. In deze FULL-snapshot staat één naamrij per CNK.
- TAR21 prijsinformatie per CNK bevat, met een ingangsdatum. De actuele
  prijsvelden zijn onderscheiden van oudere prijsvelden die de documentatie
  als vervallen aanduidt.

Structurele controles vonden 479.030 records en 479.030 unieke CNK's in elk
van TAR10, TAR15 en TAR21. De CNK-verzamelingen komen exact overeen. Alle
synoniemnummers in deze TAR15 FULL-snapshot zijn `1`; de relevante regels
hebben de verwachte vaste lengte en de prijsvelden zijn numeriek.

De migratie `migrations/20261223_161025_apb_tar_core.sql` maakt verwante
`xt_apb_`-tabellen voor de TAR10-productbasis, TAR15-namen en TAR21-prijzen.
De TAR21-bedragen worden met twee impliciete decimalen naar `NUMERIC` omgezet;
de prijsingangsdatum wordt apart bewaard. TAR10-records blijven ook als
bronrecord bewaard. De tabellen zijn voor de applicatie alleen-lezen.

Maak het gecomprimeerde Adminer-importbestand buiten Git:

```powershell
python scripts/make_apb_tar_core_adminer_sql.py `
  "C:\usr\Dropbox\apb_files\TAR\FULL\TARcpl" `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR-core-import-owner.sql.gz"
python scripts/split_apb_adminer_sql.py `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR-core-import-owner.sql.gz" `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR-core-import-owner-parts" `
  --max-uncompressed-mb 12
```

Voer eerst `migrations/20261223_162554_apb_tar_gtin.sql`,
`migrations/20261223_161025_apb_tar_core.sql` en
`migrations/20261223_201146_apb_tar66_attestation_class.sql` uit, gevolgd door
`migrations/20261223_163735_apb_catalog_read_grants.sql`, lokaal en op de
testdatabase. De TAR66-migratie moet vóór een catalogusimport/herimport zijn
uitgevoerd, omdat de attestklasse-tabel een foreign key naar de producttabel
heeft. De laatste migratie geeft de actieve applicatierol expliciet
leesrecht op alle APB-catalogustabellen; bij de hoster kan de rolnaam afwijken
van de databasenaam. Importeer daarna de
bestanden `TAR-core-import-owner-part-01.sql.gz` en verder, één voor één en in
numerieke volgorde, eerst in de lokale database en daarna in de testdatabase.
Adminer kan elk `.sql.gz`-deel rechtstreeks lezen; pak ze niet uit. Deel 01
maakt de drie catalogustabellen leeg; de laatste deelimport controleert de
exacte totalen. Als een deel faalt, begin die database opnieuw bij deel 01. De
generator valideert recordlengtes, velden, dubbele sleutels en overeenkomende
CNK-sets vóórdat SQL wordt geschreven. Een catalogusherimport leegt ook
`xt_apb_tar_attestation_class` vóór de producttabel; importeer TAR66 daarna
opnieuw. Verwerking van UPDATE-bestanden blijft een afzonderlijke latere stap.

## APB-lookupproef

De TAR-catalogus is lokaal en op de testdatabase geïmporteerd. De volgende
integratiestap is een platform-beheerde, alleen-lezen proefpagina die exacte
CNK- en GTIN-zoeking en naam-prefixzoeking vergelijkt met de APB-records. De
prijsweergave gebruikt de meest recente prijsrij waarvan de ingangsdatum niet
later is dan vandaag. De proefpagina is bedoeld om de gegevens te controleren
voordat de aflevermodule op de APB-catalogus wordt aangesloten. Een ingevoerde
13-cijferige EAN wordt als GTIN-14 met voorloopnul opgezocht.

De zoekproef is uitgevoerd en werkt. De volgende gegevensstap is daarom de
aanvulling van de tariefcomponenten voordat deze in de aflevering worden
gebruikt. Structurele controle van de beschikbare FULL-bestanden:

| Bestand | Records | Lengte | Relevante inhoud |
| --- | ---: | ---: | --- |
| TAR23 | 86.870 | 90 bytes | CNK, geldigheidsinterval, groothandelsmarge, economische apothekersmarge en basishonorarium |
| TAR30 | 51.070 | 62 bytes | CNK, verzekerings-/terugbetalingscategorie, voorwaarden en remgeld |
| TAR31 | 5.003 | 35 bytes | CNK, geldigheidsdatum, RIZIV-cluster en indicator goedkoopste/substitutie |
| TAR66 | 13.561 | 23 bytes | CNK, supplementdatum en driecijferige attestklasse |
| TAR90 | 260 | 566 bytes | Honorarium-/forfait-CNK, geldigheidsdatum, omschrijving en tussenkomst |

TAR66 bevat meerdere klassecodes per CNK en soms meerdere CNK's per code.
Eliquis CNK `2843167` en rivaroxaban CNK `4791448` hebben bijvoorbeeld allebei
klassecode `045`. De unieke sleutel is daarom CNK, supplementdatum en klassecode.
Alle 13.561 rijen verwijzen naar CNK's in TAR10. De code wordt als drie tekens
bewaard, dus `045` blijft met zijn voorloopnul intact.

De tabel `xt_apb_tar_attestation_class` bewaart deze APB-relatie. Voer de
migratie `migrations/20261223_201146_apb_tar66_attestation_class.sql` uit nadat
de TAR-catalogustabellen zijn aangemaakt. Genereer de import buiten Git:

```powershell
python scripts/make_apb_tar66_adminer_sql.py `
  "C:\usr\Dropbox\apb_files\TAR\FULL\TARcpl" `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR66-import-owner.sql.gz"
```

De generator controleert vaste recordlengte en type, datums, CNK's, driecijferige
codes, CNK-verwijzingen naar TAR10 en unieke CNK-/datum-/klassecombinaties.
Importeer het `.sql.gz`-bestand via Adminer als eigenaar van
`xt_apb_tar_attestation_class`, eerst lokaal en daarna op test. De transactie
vervangt alleen de TAR66-tabelinhoud en controleert het exacte aantal rijen.

De TAR66-code kan vervolgens als klassecode op een patiëntattest worden
opgeslagen en de applicatie kan bij een CNK de toepasselijke klasse(s) ophalen.
De overige tariferingregels uit TAR23, TAR30 en TAR31 blijven afzonderlijke
import- en validatiestappen; TAR90 nemen we apart mee waar honoraria of forfaits
nodig zijn.
De bestaande aflevering blijft tot die validatie de huidige bron gebruiken.

## TAR23-, TAR30- en TAR31-import

De FULL-snapshot bevat 86.870 TAR23-, 51.070 TAR30- en 5.003 TAR31-records.
De import bewaart de volledige vaste-lengterecords, naast de gevalideerde
CNK- en datumvelden. TAR30 bewaart ook het APB-wijzigingstype. De bronrecords
blijven behouden zodat de financiële en terugbetalingsvelden later exact volgens
de APB-zonedefinities kunnen worden ontsloten.

Voer `migrations/20261223_202524_apb_tar_reimbursement_rules.sql` uit nadat
`xt_apb_tar_product` bestaat en vóór de import, eerst lokaal en daarna op test.
Maak het private importbestand en splits het voor Adminer:

```powershell
python scripts/make_apb_tar_rules_adminer_sql.py `
  "C:\usr\Dropbox\apb_files\TAR\FULL\TARcpl" `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR-rules-owner.sql.gz"
python scripts/split_apb_tar_rules_adminer_sql.py `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR-rules-owner.sql.gz" `
  "C:\Users\Lieven\Documents\Codex\apb_work\TAR-rules-owner-parts" `
  --max-uncompressed-mb 12
```

De importgenerator valideert recordlengtes, recordtypes, datums, CNK's tegen
TAR10, dubbele bronrecords en de verwachte recordaantallen. Importeer de
`TAR-rules-import-owner-part-*.sql.gz`-bestanden in numerieke volgorde als
eigenaar van de drie nieuwe tabellen. Deel 01 leegt de drie TAR-regeltabellen;
deel 02 controleert de exacte aantallen. Bij een fout start je die database
opnieuw bij deel 01. De aflevermodule gebruikt deze regels nog niet voor de
tarificatie; dit is de gevalideerde database-importstap.
