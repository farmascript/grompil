# Tarificatie: architectuurafspraak

## Reikwijdte

Deze afspraak geldt voor de toekomstige tarificatie op basis van APB-bestanden
en omvat zowel specialiteiten als magistrale bereidingen. De technische
documentatie van APB en de beschikbare bestanden worden eerst onderzocht. De
tariefregels en databronkoppelingen worden pas ontworpen nadat velden,
identifiers, versies, geldigheidsdatums en gebruiksvoorwaarden zijn begrepen.

## Keuze van programmeerstijl

De bestaande applicatie is hoofdzakelijk procedureel PHP. De tarificatie mag
objectgeoriënteerd worden opgebouwd waar dat de bedrijfsregels duidelijk
afbakent en hergebruik tussen modules mogelijk maakt. De bedoeling is om
tariefgegevens, tariefregels, berekeningen en de verklaring van een resultaat
als samenhangende onderdelen te modelleren.

De bestaande URL-entrypoints blijven het aansluitpunt voor de gebruiker.
Interne schermmodules kunnen de tarificatiecomponenten aanroepen en het
resultaat tonen. Ook bestaande modules mogen geleidelijk naar een
objectgeoriënteerde opbouw verschuiven wanneer ze voor ander werk toch worden
aangepast of uitgebreid en objecten daar heldere grenzen of hergebruik bieden.
Dat gebeurt per onderdeel en zonder verplichte algemene herschrijving.

## Gewenste grenzen

- **Broninvoer:** APB-bestanden inlezen, valideren en normaliseren, met behoud
  van bronidentifiers, bestandsversie, geldigheidsperiode en herkomst.
- **Tariefgegevens:** de geïmporteerde brongegevens onderscheiden van de
  bestaande SAM-, RIZIV-, chemische en bedrijfsproductgegevens.
- **Tariefregels:** regels voor specialiteiten en magistrale bereidingen
  afzonderlijk en versieerbaar toepassen.
- **Berekening:** een tarief berekenen op basis van de juiste brongegevens,
  datum, productcategorie en toepasselijke regels.
- **Uitleg en historie:** vastleggen welke gegevens en regelversie tot een
  berekend bedrag hebben geleid, zodat het resultaat controleerbaar blijft.

De concrete klassen, interfaces en mappenindeling worden gekozen na analyse
van de APB-specificaties. Maak geen abstracties die nog geen duidelijke
verantwoordelijkheid of hergebruik hebben.

## Verwachte prestaties

De keuze tussen procedurele functies en objecten zal op zichzelf naar
verwachting geen merkbaar verschil geven voor de gebruiker. Bestandstoegang,
databaseverkeer, algoritmen, bulkverwerking en herhaald opzoeken van
tariefgegevens zijn waarschijnlijk belangrijker. Vermijd onnodig grote
objectgrafen bij bulkimport en berekeningen. Meet een concreet knelpunt voordat
optimalisaties worden gekozen.

## Ontwikkelrichting

Gebruik objectgeoriënteerde code voor complexe tarificatieregels en
berekeningen wanneer dat de grenzen en herbruikbaarheid verbetert. Pas bij
reguliere wijzigingen ook bestaande modules geleidelijk aan wanneer dat voor
het betrokken onderdeel een duidelijke verbetering oplevert. Houd eenvoudige
requestverwerking procedureel wanneer die stijl helder blijft. Zo kan de
applicatie evolueren zonder een losstaande migratie van alle modules.

Zie ook [APB- en productgegevens](sam-public-products.md) en
[magistrale bereidingen](magistral-compounding.md).
