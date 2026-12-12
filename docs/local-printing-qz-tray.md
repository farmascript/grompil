# Rechtstreeks afdrukken via QZ Tray

Grompil kan afdrukopdrachten vanuit de browser naar een printer sturen die op
de werkcomputer is geïnstalleerd. De webserver print zelf niets. QZ Tray draait
lokaal op de werkcomputer en verbindt de browser met de lokale printerdrivers.

## Huidige afdruktypes

- **Kasticket:** de gebruiker bekijkt eerst het ticketvoorbeeld. De knop
  `Ticket rechtstreeks afdrukken` stuurt de PDF naar de toegewezen printer.
  `Aflevering bevestigen` blijft een afzonderlijke actie.
- **Analyseregisteretiket:** de knop `Rechtstreeks afdrukken` stuurt het etiket
  naar de toegewezen labelprinter, met paginaformaat 89 × 36 mm (DYMO 99012).
  De browserafdruk blijft als alternatief beschikbaar.

De knop `Printers instellen` toont de lokale printers. De keuzes voor kasticket
en analyselabel worden in `localStorage` van de huidige browser en website-origin
opgeslagen. Stel ze dus opnieuw in op iedere werkcomputer en in iedere browser.
Latere printtypes kunnen als aparte printercategorie worden toegevoegd.

## Installatie per werkcomputer

1. Installeer QZ Tray op de computer die met de printer is verbonden. Installeer
   ook de juiste printerdriver en controleer dat de printer vanuit het
   besturingssysteem kan afdrukken.
2. Start QZ Tray en laat het actief zijn terwijl Grompil wordt gebruikt.
3. Open in Grompil `Printers instellen`, vernieuw de lijst en kies voor elk
   afdruktype de juiste printer.
4. Configureer voor een DYMO LabelWriter 450 het materiaal 99012 in de
   printerdriver. De etiketinhoud gebruikt 89 × 36 mm.

## Certificaat en stil afdrukken

Voor QZ Tray-vertrouwde, stille opdrachten moet Grompil iedere QZ-opdracht
digitaal ondertekenen. Plaats het certificaat en de private sleutel buiten de
publieke webroot, bijvoorbeeld in een map die alleen de PHP-service kan lezen.
Bewaar ze niet in Git of in de webmap. Voeg de paden toe aan de array in
`settings_local.php`:

```php
'qz_printing' => [
    'certificate_path' => '/home/grompilc/grompil_private/qz/digital-certificate.txt',
    'private_key_path' => '/home/grompilc/grompil_private/qz/private-key.pem',
    'private_key_passphrase' => '', // optioneel; leeg laten voor een onversleutelde sleutel
],
```

De omgevingsvariabelen `GROMPIL_QZ_CERT_PATH`,
`GROMPIL_QZ_PRIVATE_KEY_PATH` en `GROMPIL_QZ_PRIVATE_KEY_PASSPHRASE` blijven als
fallback beschikbaar voor hosts die PHP-FPM zelf beheren.

Geef de private sleutel alleen leesrechten voor het PHP-serviceaccount. Het
certificaat wordt alleen aan een ingelogde gebruiker met bedrijfscontext
aangeboden. De ondertekeningsendpoint controleert de sessie en CSRF-token en
ondertekent de hash die QZ Tray van de opdracht aanlevert. Zonder certificaat en sleutel kan QZ Tray bij een
opdracht een vertrouwensvraag tonen; de bestaande browserafdruk blijft dan
beschikbaar.

De QZ Tray-client `assets/qz-tray.js` is versie 2.3.0 en valt onder LGPL-2.1-only.
De licentietekst staat in [LGPL-2.1.txt](../licenses/LGPL-2.1.txt). De upstream
documentatie beschrijft [ondertekening](https://qz.io/docs/signing),
[installatie](https://qz.io/docs/getting-started) en de
[JavaScript-API](https://qz.io/api).
