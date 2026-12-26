Voer vanuit `scripts/bash` uit:

```bash
bash check_lang.sh
```

Laat `check_lang.awk` naast `check_lang.sh` staan; dat bestand herkent de aanroepen.

Het script controleert recursief alle `.sh`-bestanden onder die map. Het slaat
`lang/` en het controlescript zelf over. Elk `.sh`-bestand onder `lang/` wordt
als taalbestand gecontroleerd. De menu's worden niet gestart; de taalbestanden
worden wel in een afzonderlijke Bash-subshell ingelezen om de array `l` te lezen.

De controle herkent de gebruikelijke aanroepen `t key`, `t -nocol key`,
`t key -nocol`, `fn_menu_show key` en rechtstreekse verwijzingen `${l[key]}`.
Letterlijke keys mogen tussen enkele of dubbele aanhalingstekens staan.
Commentaar telt niet als gebruik. De optionele `_c`-keys tellen mee wanneer
`t` de bijbehorende gekleurde tekst gebruikt; ontbrekende `_c`-keys zijn toegestaan.
Een aanwezige maar lege vertaling of gebruikte kleurinstelling wordt gemeld.

Dit is een statische controle voor deze aanroepvormen, geen volledige Bash-parser.
Bij keys die via variabelen worden opgebouwd, geef je de mogelijke keys expliciet
op, vlak voor de aanroep of op dezelfde regel:

```bash
# lang-check: calDaySu calDayMo calDayTu calDayWe calDayTh calDayFr calDaySa
dag=$(t -nocol "calDay$dag")
```

Die lijst bepaalt welke keys de dynamische aanroep gebruikt. Ook een key die in
alle taalbestanden ontbreekt, wordt zo gevonden. Houd de lijst actueel wanneer
de mogelijke waarden veranderen. Een dynamische aanroep zonder lijst wordt
gemeld; in dat geval zijn de ongebruikte keys slechts kandidaten.
Nieuwe vertaalwrappers, indirecte aanroepen, `eval`, backticks en here-documents
worden niet algemeen geanalyseerd. Gebruik de ondersteunde aanroepen voor
betrouwbare resultaten.

Per taal verschijnt een lijst ontbrekende/lege en ongebruikte keys. Ontbrekende
keys krijgen een bronbestand en regelnummer. Er worden geen taalbestanden gewijzigd.

Exitstatus:

- `0`: geen ontbrekende, lege of ongebruikte keys gevonden.
- `1`: ontbrekende, lege of ongebruikte keys gevonden.
- `2`: controle onvolledig, bijvoorbeeld door een dynamische aanroep zonder annotatie
  of een onleesbaar taalbestand.

Er zijn alleen Bash, awk en standaard Unix-programma's nodig. Een andere map
controleren kan met `bash check_lang.sh /pad/naar/scripts/bash`.
