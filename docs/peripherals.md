# Randapparatuur

Dit document bundelt keuzes en aandachtspunten voor randapparatuur die met gromPil wordt gebruikt. Het eerste onderdeel gaat over Bluetooth-barcodescanners voor een iPad.

## Bluetooth-barcodescanners voor iPad

### Waarop letten

Voor gebruik met de gromPil-webapp op een iPad is een scanner in **Bluetooth HID / toetsenbordmodus** het meest rechttoe rechtaan. De scanner stuurt de gescande code dan als toetsaanslagen naar het invoerveld dat op dat moment actief is. Een scanner die standaard in een eigen iOS-appmodus staat, moet mogelijk eerst op HID worden ingesteld.

Kies voor apotheekproducten bij voorkeur een **2D-imager**. Die leest gewone 1D-codes zoals EAN-13 én 2D-codes zoals Data Matrix. De scanner leest alleen de code; gromPil moet de ontvangen code vervolgens wel in de productgegevens kunnen terugvinden. Controleer ook of de scanner een Enter/Return-teken na de scan kan meesturen, als het invoerscherm dat nodig heeft.

### Kwaliteitsselectie

Dit is een selectie van gevestigde professionele modellen, geen geverifieerde rangschikking op verkoopaantallen. Een openbare, vergelijkbare verkoopranglijst voor alle merken is niet beschikbaar. De volgorde is daarom geen verkooprangorde.

| Model | Sterke punten |
|---|---|
| Zebra DS8178 | Premium 1D/2D-handscanner voor intensief gebruik; lange accuduur en Bluetooth. |
| Honeywell Xenon XP 1952g | Robuuste 1D/2D-imager; fabrikant vermeldt IP52, valbestendigheid en tot 65.000 scans per acculading. |
| Datalogic Gryphon GBT4500 | Professionele 2D-scanner; Bluetooth HID stuurt de barcode als toetsenbordinvoer. |
| Zebra DS2278 | Veelzijdige 1D/2D-handscanner; ondersteunt HID-toetsenbordmodus op Apple iOS. |
| Honeywell Voyager XP 1472g | Stevige 1D/2D-scanner; fabrikant vermeldt IP52, valbestendigheid en tot 100.000 scans per acculading. |
| Zebra CS6080 | Compacte 1D/2D-scanner; ondersteunt Bluetooth HID en heeft een optie voor het iOS-schermtoetsenbord. |
| Socket Mobile D745 Healthcare | 1D/2D-model voor zorg- en apotheekomgevingen; behuizing kan met geschikte medische reinigingsmiddelen worden afgenomen. |
| Socket Mobile S740 | Compacte 1D/2D-scanner; leest codes op papier en schermen en is geschikt voor iPad. |
| Socket Mobile D840 | Duurzame 1D/2D-scanner met rubberen bescherming en verwisselbare accu. |
| Honeywell Voyager 1602g 2D | Compact pocketmodel; kies nadrukkelijk de 2D-uitvoering. HID-toetsenbordmodus werkt met iOS zonder MFi wanneer alleen barcodegegevens als toetsen worden verstuurd. |

### Praktische aanbeveling

- **Algemene keuze:** Zebra DS2278.
- **Premium keuze voor intensiever gebruik:** Zebra DS8178 of Honeywell Xenon XP 1952g.
- **Keuze specifiek voor zorg/apotheek:** Socket Mobile D745 Healthcare.
- **Compacte keuze:** Socket Mobile S740 of Honeywell Voyager 1602g 2D.

De beste keuze hangt ook af van het gebruik: handheld of handsfree, aantal scans per dag, formaat van de barcodes, val- en reinigingsrisico, gewenste laadstandaard en vervangbaarheid van de accu. Controleer het exacte modelnummer en de Bluetooth-modus bij de leverancier; eigenschappen kunnen per variant verschillen.

### Aandachtspunten bij aansluiten op de iPad

1. Stel de scanner in op **Bluetooth HID / Basic Keyboard Mode**.
2. Koppel hem via de Bluetooth-instellingen van de iPad, tenzij de fabrikant voor dit model een andere installatieprocedure voorschrijft.
3. Open in gromPil het juiste invoerveld en controleer of de cursor daar staat.
4. Test een 1D-code en, indien gebruikt, een Data Matrix-code op een echt product.
5. Controleer of de volledige code aankomt en of een eventueel Enter-achtervoegsel het gewenste gedrag geeft.
6. Sommige scanners verbergen het iPad-schermtoetsenbord zodra ze als toetsenbord gekoppeld zijn. Raadpleeg de handleiding voor een toetscombinatie of instelling om het toetsenbord weer te tonen.

### Bronnen

- [Zebra DS8178: productspecificaties](https://www.zebra.com/us/en/products/scanners/general-purpose-handheld-scanners/ds8100-series/ds8178.html)
- [Zebra DS2278: productspecificaties](https://www.zebra.com/ap/en/products/scanners/general-purpose-handheld-scanners/ds2200-series/ds2278.html)
- [Zebra DS2278: HID- en iOS-configuratiehandleiding](https://www.zebra.com/content/dam/zebra_new_ia/en-us/manuals/barcode-scanners/general/ds2278/ds2278-prg-en.pdf#page=114)
- [Zebra CS6080: HID- en iOS-configuratiehandleiding](https://www.zebra.com/content/dam/support-dam/en/documentation/unrestricted/guide/product/cs6080-prg-en.pdf#page=150)
- [Honeywell Xenon XP 1952g: productspecificaties](https://prod-edam.honeywell.com/content/dam/honeywell-edam/sps/ppr/en-us/public/products/barcode-scanners/general-purpose-handheld/1952g/documents/sps-ppr-xenon-xp-1952g-general-duty-scanner-data-sheet-en.pdf)
- [Honeywell Voyager XP 1472g: productspecificaties](https://prod-edam.honeywell.com/content/dam/honeywell-edam/sps/ppr/en-us/public/products/barcode-scanners/general-purpose-handheld/1472g/documents/sps-ppr-voyager-xp-1472g-general-duty-scanner-data-sheet-en.pdf)
- [Honeywell: HID-gebruik met iOS en MFi](https://sps-support.honeywell.com/s/article/Voyager-1602g-MFi-certification)
- [Datalogic Gryphon GBT4500: HID-koppeling](https://cdn.datalogic.com/Download?iddwnfile=30028#page=27)
- [Socket Mobile D745 Healthcare: functies en specificaties](https://www.socketmobile.com/products/d745)
- [Socket Mobile S740: functies en specificaties](https://www.socketmobile.com/products/s740)
- [Socket Mobile D840: functies en specificaties](https://www.socketmobile.com/eu/products/d840)
- [Socket Mobile: configuratie naar HID-toetsenbordmodus](https://cdn.socketmobile.com/sitefinity-assets/docs/default-source/downloads/programming-guides/d740-d745-d840-ds840-xw940-s740-s840-xg640-xs940-xg940-programming-guide.pdf#page=6)
