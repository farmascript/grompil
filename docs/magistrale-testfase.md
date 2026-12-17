# Magistrale bereidingen – eerste testfase

## In gebruik nemen

1. Maak eerst een back-up van de testdatabase.
2. Voer `migrations/20261211_132009_compounding_foundation.sql` en daarna `migrations/20261211_143725_compounding_galenic_form_dropdown.sql` als databasebeheerder uit, na de bestaande migraties voor magistrale grondstoffen en aankoopontvangsten. Voer ook `migrations/20261213_160500_compounding_formula_weighing_revisions.sql` en `migrations/20261217_173000_compounding_galenic_form_catalog.sql` uit.
3. Zet de nieuwe PHP- en vertaalbestanden samen met versie `0.18.303` op de testomgeving.
4. Ken in het bedrijfsrollenbeheer de machtiging **Magistrale bereidingen beheren** toe aan een testrol.
5. Stel indien nodig `GROMPIL_PRIVATE_STORAGE_DIR` in op een map buiten de publieke webroot die schrijfbaar is voor PHP. Zonder instelling wordt `grompil_private` naast de applicatiemap gebruikt. Protocol-PDF's worden niet publiek opgeslagen.

Open daarna **Magistrale bereidingen** vanuit de bedrijfsnavigatie via een gebruiker met die machtiging.

## Voorgestelde testvolgorde

1. Voeg onder **Instellingen** een verpakking toe en wijzig de standaardwegingstolerantie.
2. Maak onder **Bereidingen** een individueel papieren voorschrift aan. Koppel minstens één bestanddeel aan een grondstof uit de catalogus en bewaar hoeveelheid, eenheid, posologie en galenische vorm. Controleer de nieuwe M-code en de alleen-lezen detailweergave.
3. Registreer onder **Analyseregister** een pot van die grondstof. Vul lot, vervaldatum en locatie in; test ook een omzetting of densiteit als de analysecertificaatgegevens die bevat. Druk het etiket af en controleer het serienummer en de locatiecode.
4. Open het protocol. Wijzig de volgorde of protocolhoeveelheid, registreer de werkelijke weging en pot-ID, en bewaar. Probeer ook een verkeerde grondstof, een lege pot en een weging buiten tolerantie.
5. Valideer een bereiding die binnen de tolerantie valt. Controleer dat de M-code behouden blijft, een afzonderlijke P-code wordt toegekend en het beveiligde PDF-protocol opent.
6. Maak ook een voorraadbereiding, huisspecialiteit en halffabricaat aan. Controleer dat hun eigen reeksen vanaf 0 lopen en dat ze geen individuele verpakking krijgen.
7. Valideer een voorraadbereiding, halffabricaat of huisspecialiteit. Open **Formule wijzigen** en annuleer; controleer dat de gevalideerde status, wegingen en PDF behouden blijven. Open daarna opnieuw, wijzig of voeg een ingrediënt toe en sla op als concept. Controleer dat de oude wegingen niet bij de nieuwe validatie worden opgeteld, dat de nieuwe revisie opnieuw moet worden gewogen en gevalideerd, en dat de vorige protocol-PDF met historische wegingen bereikbaar blijft. Valideer de nieuwe revisie en controleer daarna opnieuw de PDF-historiek.

Gebruik voor de eerste test fictieve patiënt- en voorschrijvergegevens en niet-klinische hoeveelheden.

## Wat deze eerste versie bevat

- Bedrijfsspecifieke tabellen voor magistralen, protocolregels, analyseregisterpotten, wegingen, verpakkingen, toleranties, tellers en gebeurtenislog.
- Automatisch gegenereerde M-code voor individuele bereidingen; afzonderlijke V-, H- en F-reeksen voor voorraadbereidingen, huisspecialiteiten en halffabrikaten.
- Een protocol- en uitvoeringsscherm met aanpasbare volgorde, protocolhoeveelheden, werkelijke wegingen en koppeling aan één of meer potten.
- Tolerantiecontrole bij afsluiten en een afzonderlijke P-code plus privé opgeslagen PDF na validatie.
- Formules van gevalideerde voorraadbereidingen, halffabricaten en huisspecialiteiten kunnen worden gewijzigd of aangevuld. Annuleren bewaart de gevalideerde revisie; bevestigde wijzigingen gaan terug naar concept. Oude wegingen blijven buiten de nieuwe revisie en worden pas na succesvolle validatie opgeschoond. Eerdere protocol-PDF's blijven als historiek raadpleegbaar.
- Bedrijfsmachtiging, bedrijfsscope op de tabellen en beperkte toegang tot opgeslagen PDF's.

## Bewuste grenzen van deze testfase

- De start gebeurt voorlopig via de module **Magistrale bereidingen**. Er is nog geen magistrale afleverlijn in het gewone afleverscherm of de afleverhistoriek.
- Een BEP-code/recipe-id kan als bronreferentie worden genoteerd; ophalen of verwerken van een elektronisch voorschrift is nog niet aangesloten.
- Potten worden voorlopig in het analyseregisterscherm ingevoerd. De ontvangstcontrole van de bestelmodule maakt ze nog niet automatisch aan.
- Galenische vormen worden gekozen uit de RIZIV-codelijst voor recordtype 40, zone 37. De aanvullende toelichting blijft vrije tekst; tarificatieberekening is nog niet aangesloten. APB-bestanden worden de bron voor een bredere gegevens- en tarificatiestroom, waaronder specialiteiten en magistrale bereidingen. De technische documentatie volgt nog; beoordeel de beschikbare bestanden zodra de specificaties er zijn. Importeer reële brongegevens en implementeer tarificatie pas nadat velden, identifiers, versies, geldigheidsdatums en regels zijn vastgelegd.
- De galenische vormkeuze bevat daarnaast de volledige lokale lijst uit de aangeleverde screenshots. Deze aanvullende keuzes gebruiken interne codes `L01`–`L66`; alleen numerieke codes zijn RIZIV-zone-37-codes en lokale codes mogen niet als tariferingscodes worden doorgestuurd.
- Verpakking wordt gekozen uit de bedrijfsspecifieke verpakkingslijst. Posologie biedt eerder opgeslagen bedrijfsteksten uit favorieten en afleverhistoriek aan, en blijft daarna aanpasbaar.
- Een omzettingsfactor of densiteit wordt bewaard en op de weging vastgelegd, maar de voorgestelde afweeghoeveelheid wordt in deze versie nog niet automatisch berekend.
- De instelling van de tolerantie en de verpakkingslijst zijn bedrijfsspecifiek; de standaardverpakkingen worden door de dropdownmigratie toegevoegd en kunnen per apotheek aangepast worden.
- De platformlijst `compounding_conversion_units` in dd_varia bevat conversie-eenheden in categorieën voor biologische activiteit, massa/massa, vloeistofconcentraties, dichtheid en chemische correcties. Pas de lijst verder aan via het dd_varia-beheer; de gezaaide lijst zorgt op zichzelf nog niet voor automatische conversieberekeningen.
- De eenheidskeuzes voor **Activiteitsconversie** en **Zoutconversie** in het analyseregister gebruiken dd_varia. Activiteitsconversie is de lotgebonden assay/activiteit uit het analysecertificaat; zoutconversie is de stoichiometrische factor tussen voorgeschreven base/actieve vorm en gebruikte zoutvorm. Densiteit gebruikt alleen de categorie **Dichtheid**. De zoutfactor staat in deze testversie nog in de potregistratie; vóór automatische berekeningen hoort die grondstofgebonden opgeslagen te worden. Er zijn tooltips met uitleg en voorbeelden. Bestaande vrije tekstwaarden blijven leesbaar.
- Etiketten worden via de browser afgedrukt. Een lokale printer-/balansbridge en automatisch voorraad- of kostenbeheer zijn nog niet opgenomen.
- Herhaalbereidingen, correctie-/goedkeuringsrechten per rol en de volledige voorschrijverscatalogus blijven vervolgstappen.

Dit is een startpunt voor functionele tests. Laat de apotheker de protocol- en uitvoeringsstappen valideren voordat de module voor echte bereidingen wordt gebruikt.
