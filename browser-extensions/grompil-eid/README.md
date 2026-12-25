# gromPil eID bridge

Deze proef koppelt een Chromium-browser aan de Belgische eID-middleware die al op Windows is geïnstalleerd. De Viewer wordt niet gestart. Vanuit het afleverscherm start je de kaartlezing met de eID-knop naast het patiëntzoekveld. Na het lezen controleert gromPil het INSZ en opent het de patiëntfiche voor een bestaande of nieuwe patiënt.

De lokale bridge bewaart geen kaartgegevens. Om een bestaande patiënt te herkennen, stuurt de pagina het INSZ en de gegevens die nodig zijn voor de vergelijking naar gromPil. De patiëntfiche zelf wordt pas opgeslagen wanneer de gebruiker dat bevestigt. Controleer de ingevulde velden en volg de bestaande adresbevestiging. De bestaande knop voor het laden van een `.eid`- of XML-bestand blijft beschikbaar als alternatief.

## Eenmalige installatie

1. Open `vivaldi://extensions` of `chrome://extensions` en schakel ontwikkelaarsmodus in.
2. Kies **Uitgepakte extensie laden** en selecteer deze map `browser-extensions/grompil-eid`.
3. Kopieer de extensie-ID van de tegel **gromPil eID bridge**. Gebruik niet de ID van een andere gromPil-extensie.
4. Open PowerShell in deze map en voer uit:

   ```powershell
   .\install-host.ps1 -ExtensionId PLAK_HIER_DE_32_LETTERS
   ```

5. Herstart de browser volledig.
6. Open gromPil in de browser waar de extensie is geïnstalleerd. Zodra het afleverscherm actief is, wacht gromPil op een kaart. Steek de eID in de lezer. De eID-knop naast het patiëntzoekveld kan het wachten opnieuw starten. Na herkenning van een bestaande patiënt vraagt gromPil of de gegevens moeten worden bijgewerkt. Bij een nieuwe patiënt vraagt het of de eID-gegevens in een nieuwe fiche mogen worden geladen.

De host gebruikt de officiële eID Viewer-backend die met de Belgische eID-middleware is geïnstalleerd. De host wordt als 32-bit proces gebouwd zodat hij aansluit op de 32-bit backend. De Windows-host draait onder de ingelogde gebruiker en schrijft geen kaartgegevens naar bestanden.

## Verwijderen

Schakel de extensie uit of verwijder die via de browserinstellingen. Voer daarna `uninstall-host.ps1` uit om de lokale native-messagingregistraties te verwijderen. De exe en manifest mogen daarna uit deze map verwijderd worden.

## Beperkingen van de proef

De middleware-PKCS#11-interface levert geparseerde kaartvelden. De SDK-documentatie zegt dat deze velden niet automatisch op handtekening worden gecontroleerd. De gebruiker moet de getoonde gegevens dus blijven controleren. Deze proef maakt geen cryptografische identiteitscontrole en gebruikt de kaartgegevens niet als enige autorisatie.

De productieversie moet nog getest worden met echte kaartinvoer op de apotheekcomputer en met de exacte geïnstalleerde middlewareversie. Readerdrivers en de aanwezigheid van de middleware kunnen per werkplek verschillen.
