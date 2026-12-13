# Printer- en apparaatkoppelingen — werkdocument

**Status:** verkenning; geen definitieve printer- of bridgekeuze  
**Bijgewerkt:** 13 december 2026

Dit document bundelt de ervaringen met analyselabels en de eisen voor verdere
ontwikkeling van hardwarekoppelingen in GromPil. De foto's en screenshots uit
de gesprekken zijn observaties van afdrukken en Windows/P-touch-schermen; ze
zijn geen technische configuratiebestanden en worden niet als installatie- of
printinstructies behandeld.

## Kernvereisten

- GromPil wordt als SaaS in een browser gebruikt, maar moet lokaal aangesloten
  of lokaal bereikbare apparaten kunnen aansturen.
- Er worden dagelijks honderden etiketten geprint. Afdrukken moet zonder
  klassieke browser- of Windows-printdialoog kunnen, met zo weinig mogelijk
  wachttijd en met foutinformatie die de gebruiker helpt.
- Netwerkprinters hebben de voorkeur om USB-kabels naar werkstations te
  vermijden. USB blijft aanvaardbaar waar dat de praktische oplossing is.
- De DYMO- en Brother-profielen en bestaande gebruikerskeuzes moeten naast
  elkaar blijven bestaan. Een nieuw model wordt een extra keuze, geen reden om
  bestaande gegevens of printerinstellingen weg te halen.
- De barcodelezer werkt al: die voert de gescande code in als toetsenbordinvoer.
  Dat vereist voor de huidige scanner geen aparte printbridge.
- Informatie uitlezen van eID's is nog niet getest. De praktijktest wacht op de
  nodige vergunningen voor de eHealth-testomgeving. Recept-XML kan wel alvast
  met lokaal opgeslagen voorbeelden worden getest; dat is een afzonderlijke
  werkstroom.

## Huidige printers en media

| Printer | Aansluiting/media | Bekende status |
| --- | --- | --- |
| DYMO LabelWriter 450 | USB; DYMO 99012, 89 × 36 mm | Huidige DYMO-profiel bestaat. De 450-serie heeft volgens DYMO USB 2.0 als hostinterface. |
| Brother QL-720NW | Netwerk en USB; DK-22205 doorlopende tape, 62 mm | Beschikbaar als extra printerkeuze. P-touch Editor kon hiermee afdrukken; Windows-testpagina en een eerdere GromPil-afdruk gaven media-mismatch. |

De Brother-instellingen die op de gedeelde P-touch-screenshot zichtbaar waren:

- papierbreedte 62 mm, lengte automatisch;
- marges links 1,5 mm, rechts 1,6 mm, boven 3 mm, onder 3 mm;
- staande oriëntatie werkte in P-touch Editor; liggend leverde een te groot,
  onbruikbaar etiket op.

De bijbehorende profielbestanden in de code zijn
[`dymo_450_99012.json`](../tmpl/labels/analysis/dymo_450_99012.json) en
[`brother_ql720nw_dk22205.json`](../tmpl/labels/analysis/brother_ql720nw_dk22205.json).
Het DYMO-profiel beschrijft 89 × 36 mm. Het Brother-profiel gebruikt 62 mm
breedte en automatisch afsnijden op basis van inhoud.

## Wat tijdens het printonderzoek is waargenomen

### Analyselabel en uitlijning

- De eerste klacht was dat de bovenkant van het analyselabel, met name het
  ID-/serienummer, werd afgeknipt. De gebruiker wees erop dat er op het etiket
  nog vrije ruimte bovenaan zichtbaar was.
- Meerdere aanpassingen aan de layout leverden volgens de gebruiker geen
  meetbaar verschil op, of veranderden de afdruk niet zoals bedoeld. Er is ook
  een tijdelijke blanco afdruk gemeld. De oorzaak is niet vastgesteld.
- De Brother-layout gaf bij een test met de DYMO te kleine tekst. Het omwisselen
  van printer en labelprofiel is dus geen geldige test van de Brother-layout.
- Een latere foto van een DYMO-afdruk leek qua compactheid bruikbaar, maar een
  herdruk van etiket #7 viel vervolgens weer terug op de slechte layout.
  Resultaten waren daarmee niet reproduceerbaar genoeg om de directe route
  betrouwbaar te noemen.

### Afdrukroutes

Er zijn in GromPil twee routes die in de gesprekken soms door elkaar liepen:

1. **`Rechtstreeks afdrukken`**: stille/directe route via lokale printsoftware
   (QZ Tray) en de printerdriver. Deze route gaf op verschillende momenten een
   verkeerde of wisselende analyselayout.
2. **`Etiket afdrukken`**: opent de afdruk-/etiketpagina en biedt een route via
   de gewone browser-/Windows-afdrukstappen. De gebruiker heeft later bevestigd
   dat etiketten via deze omweg correct konden worden afgedrukt. Een eerdere
   poging met dezelfde zichtbare stappen gaf echter een slechte afdruk; de
   exacte werkende klikvolgorde moet daarom bij hervatting opnieuw worden
   vastgelegd.

De laatste bruikbare gebruikersbevestiging was dat de DYMO-layout op de DYMO
printer aanvaardbaar was via de omweg. Dat is een tijdelijke werkende route,
geen bevestiging dat stil/direct afdrukken is opgelost.

### Brother-foutmeldingen en logging

- Windows meldde bij een eerdere Brother-opdracht dat de media niet overeenkwam
  met de printopdracht; het lampje knipperde en er kwam geen etiket uit.
- Dezelfde melding trad op bij een Windows-testpagina. P-touch Editor kon wel
  afdrukken met zijn eigen pagina-instellingen.
- Een Windows-printgebeurtenis meldde taak 70 als verzonden/afgedrukt via
  `winprint`, foutcode `0x0`, printer Brother QL-720NW - wireless, poort
  `BRW008092E08003`, 98.376 bytes, één pagina. Dat bewijst dat Windows de taak
  heeft verwerkt, maar niet dat de printer hem correct fysiek heeft afgedrukt.
- De gebruiker meldde dat het knipperende lampje met een korte druk op de
  aan-uitknop werd uitgezet. Dat leverde geen verbetering van de GromPil-afdruk
  op.
- `Niet-actief` in Windows terwijl de wachtrij leeg was, is gezien. Op zichzelf
  is dat geen bewijs van een fout; er is geen verband met een mislukte taak
  aangetoond.

## Relevante bestaande implementatie

- In de documentatie staat al een beschrijving van QZ Tray en de lokale
  printerkeuzes: [`local-printing-qz-tray.md`](local-printing-qz-tray.md).
- De analyseroute heeft aparte DYMO- en Brother-profielen.
- De huidige directe workflow vertrouwt op een lokale QZ Tray-installatie,
  lokale drivers, certificaatondertekening en printerkeuze per browser/origin.
- De gewone A4-printers in een apotheek zijn meestal al via de Windows-
  netwerkprinterwachtrij beschikbaar. Dat is een andere, gangbare route dan
  stille directe aansturing van labelprinters.

## Bridge- en printerrichtingen die zijn onderzocht

### thermal-label

`thermal-label` is een open-source TypeScript-project met afzonderlijke
Brother QL- en DYMO LabelWriter-drivers.

- De Brother-driver ondersteunt QL-raster over USB en TCP op poort 9100. De
  projectmatrix markeert de QL-720NW als geverifieerd. De browserdriver gebruikt
  WebUSB; de Node-driver kan netwerktransport gebruiken.
- De DYMO-driver ondersteunt LabelWriter-raster. De LabelWriter 450 staat in
  de hardwarelijst als **expected**, niet als geverifieerd. De DYMO 450 zelf
  heeft USB als hostinterface; voor netwerkgebruik is dus een netwerkvariant of
  een lokale USB-host/printserver nodig.
- WebUSB werkt alleen via USB in Chromium-browsers (Chrome/Edge), op een veilige
  HTTPS-origin en met een gebruikersactie voor koppelen. Dat kan nuttig zijn
  voor een losse USB-proef, maar de netwerkvoorkeur en de Brother-wifi-route
  vragen een lokale component.
- Een rasterdriver kan browser-/driver-schaalgedrag vermijden, maar garandeert
  niet zonder echte afdruktest dat marges, mediaherkenning en papiertoevoer
  perfect zijn.

Bronnen: [thermal-label Brother-hardwarematrix](https://thermal-label.github.io/brother-ql/hardware),
[Brother WebUSB/Node-uitleg](https://thermal-label.github.io/brother-ql/web.html),
[DYMO LabelWriter-hardwarematrix](https://thermal-label.github.io/labelwriter/hardware),
[DYMO 450-handleiding en specificaties](https://download.dymo.com/dymo/user-guides/LabelWriter/LW450Series/UG/LabelWriter_UserGuide_en-US.pdf).

### LPrint

LPrint noemt de QL-720NW, maar Brother-ondersteuning is als experimenteel
aangeduid. De documentatie richt zich vooral op Linux en macOS. Het is daarom
geen eerste Windows-kandidaat voor GromPil.

Bronnen: [LPrint](https://www.msweet.org/lprint/),
[Brother-ondersteuning](https://github.com/michaelrsweet/lprint/blob/master/devdocs/BROTHER.md).

### Toekomstige netwerketiketprinters

- Brother QL-modellen met ingebouwde LAN/Wi-Fi en DK-media sluiten aan bij de
  bestaande Brother-proef en de Brother QL-rasterdriver. Controleer per
  exact model welke aansluiting standaard aanwezig is en of het model in de
  driverhardwarematrix echt geverifieerd is.
- Zebra desktopmodellen gebruiken onder meer ZPL/EPL, een bekende
  printercommando-aanpak voor labels. Ethernet/Wi-Fi kan afhankelijk van het
  model een optionele module zijn. Controleer daarom de exacte SKU, effectieve
  printbreedte, media en aansluiting vóór aankoop.
- De DYMO LabelWriter Wireless is een netwerkoptie in het DYMO-assortiment,
  maar de thermal-label-hardwarelijst markeert dit model momenteel als
  **expected**. Dit is geen bewezen vervanging voor de huidige DYMO 450.

De keuze hoort niet alleen op aanschafprijs te berusten: mediaformaat en
beschikbaarheid, effectieve printbreedte, barcodeleesbaarheid, netwerkbeheer,
driver-/protocolondersteuning en het kunnen testen met de echte analyselabels
zijn eveneens bepalend.

## Voorlopige technische richting

Voor honderden etiketten per dag ligt een lokale printcomponent meer voor de
hand dan de browserprintdialoog:

1. GromPil maakt een label op in een vaste fysieke maat en rasterresolutie.
2. De browser geeft de opdracht aan een lokale agent op de werkcomputer.
3. Die agent stuurt het printerprotocol rechtstreeks naar het gekozen
   netwerkadres (bijvoorbeeld Brother QL-raster over TCP), of via USB waar dat
   nodig is.
4. De agent houdt een seriële wachtrij per printer bij, geeft snelle
   ontvangstbevestiging en meldt print-/mediafouten waar het protocol die kan
   teruggeven. Een bevestiging dat de agent de opdracht aannam mag niet worden
   voorgesteld als bewijs dat het fysieke etiket al goed geprint is.

Dit is een richting om te toetsen, geen besluit om `thermal-label` of een
eigen bridge al in productie te nemen. Een webpagina op een SaaS-server kan
niet zomaar een TCP-verbinding naar een printer in het apotheek-LAN openen.
De netwerkroute vraagt daarom een lokaal proces of een andere expliciet
beveiligde verbinding. WebUSB is alleen de USB-route en beperkt de
browserkeuze.

## Vervolgstappen bij hervatting

1. Leg de **daadwerkelijk werkende** DYMO-afdrukroute exact vast: gekozen
   profiel, knop, dialoog/knop, browser, schaalinstelling, driver/media en
   foto van het resultaat.
2. Houd de bestaande DYMO- en Brother-profielen beschikbaar; maak geen
   hardwarekeuze op basis van een afdruk waarbij printer en profiel niet
   overeenkomen.
3. Beproef de Brother QL-720NW als netwerkprinter met één gecontroleerd
   analyselabel en de DK-22205-tape. Eerst de inhoud/maat vastleggen, daarna
   rastertransport en positie vergelijken met een meetlat.
4. Als de QL-proef slaagt, evalueer dan de lokale agent als onderdeel van
   GromPil: Windows-installatie, veilige koppeling met de SaaS-origin,
   printerselectie, logs/status, seriële wachtrij, herstel en voorkomen van
   dubbele labels.
5. Test een representatieve serie en storingen (media ontbreekt, printer
   offline, verbinding valt weg) vóór dagelijks gebruik. Definieer vooraf wat
   “minimale respons” betekent voor de gebruikersinterface en meet die apart
   van de fysieke printsnelheid.
6. Test de DYMO 450 rechtstreeks alleen als nuttige aparte proef. Als
   netwerkverbinding voor die printer verplicht wordt, is een netwerkmodel of
   lokale USB-printserver nodig; de huidige 450 is geen ingebouwde
   netwerkprinter.
7. Evalueer eID later apart zodra de vergunningen voor de eHealth-testomgeving
   binnen zijn. Recept-XML kan intussen met de reeds lokaal opgeslagen
   bestanden getest worden.

## Besluit tot nu toe

- **Barcode-invoer:** werkt al via toetsenbordemulatie.
- **A4-printers:** doorgaans via de Windows-netwerkprinterwachtrij.
- **Etiketten:** de stille/directe GromPil-route is niet betrouwbaar bewezen;
  de gebruiker heeft een afdrukomweg als werkend bevestigd.
- **Voorkeur:** netwerkprinters; USB blijft mogelijk.
- **Eerste interessante netwerkproef:** Brother QL-720NW via een lokaal
  netwerktransport, met `thermal-label` als te toetsen rasterdriver.
- **Nog niet bewezen:** volledige Brother-layout/doorvoer met de echte
  analyselabels; DYMO LabelWriter 450 met `thermal-label`; productiegeschiktheid
  en belasting van een lokale agent.
- **Nog geen beslissing:** printer vervangen, QZ verwijderen, bridge kiezen of
  een eigen printeragent ontwikkelen.
