# Platform- en bedrijfsbeveiliging

<!--
 * @date_mut: Fri 2026-11-27 22:13:23
-->

Nieuwe wachtwoorden moeten minstens 12 tekens en 6 verschillende tekens bevatten. De applicatie weigert veelgebruikte wachtwoorden, sterke herhaling en eenvoudige oplopende of aflopende reeksen met letters, cijfers en toetsenbordtekens. Als een bestaand wachtwoord bij het aanmelden klopt maar niet aan deze controle voldoet, wordt het account gemarkeerd voor verplichte wachtwoordwijziging. De gebruiker kan aanmelden, eventuele MFA afronden en daarna een nieuw wachtwoord instellen via **Mijn account**.

## Tijdelijke diagnose tijdens de proefperiode

Tijdens de testperiode toont de verplichte wachtwoordmodal na een geslaagde aanmelding welke wachtwoordcriteria niet voldeden. Bij een veelgebruikt patroon toont de diagnose ook het aangetroffen woord, bijvoorbeeld `admin`; het volledige wachtwoord wordt nooit opgeslagen of getoond. De diagnostische uitkomst staat alleen tijdelijk in de aanmeldsessie.

**Actie vóór de productie-uitrol:** verwijder de tijdelijke diagnose-uitvoer en de sessieopslag van de diagnose uit `src/account/account.php` en `src/account/login.php`, de tijdelijke criteriafunctie en detailweergave uit `includes/password_policy.php`, en de bijbehorende `password_diagnostic_*` vertalingen uit de taalbestanden. Behoud de wachtwoordcontrole zelf en de algemene uitleg over de regels voor gebruikers.

## Gedrag

- Platformbeheerders (globale rollen level 1–100) melden zich aan met wachtwoord en daarna een TOTP-code uit Google Authenticator, Microsoft Authenticator of een compatibele app.
- Bedrijfsaccounts met de rechten `company.users.manage`, `company.roles.manage`, `company.settings.manage` of `company.translations.manage` gebruiken eveneens verplicht TOTP. Een account krijgt dit pas nadat het bij de eerste MFA-aanmelding de QR-code heeft gekoppeld en de eerste code heeft bevestigd. Operationele rechten zoals alleen `pharmacy.dispense` activeren MFA niet.
- De authenticator toont voor een bedrijfsbeheerder de issuer, bedrijfs-slug en het verplichte bedrijfsacroniem, bijvoorbeeld `gromPil helder suppo`. Het acroniem is maximaal 80 tekens en uniek binnen het bedrijf.
- De eerste platformaanmelding na activering begeleidt de beheerder bij het koppelen van een authenticator. Het instelscherm toont een scanbare QR-code en daarnaast de sleutel voor handmatige invoer. Eenmalige herstelcodes verschijnen nadat de eerste TOTP-code is bevestigd.
- De QR-code wordt lokaal in de browser gegenereerd; de TOTP-instellingslink wordt niet naar een externe QR-dienst gestuurd.
- De TOTP-sleutel wordt versleuteld opgeslagen. De versleutelingssleutel staat uitsluitend in het genegeerde `settings_local.php`-bestand.
- Platformbeheer kan onder **Beheeromgeving → IP-toegang platformbeheer** tot IPv4- of IPv6-adressen/netwerken worden beperkt. Een lege lijst betekent dat er geen IP-filter is.
- De bestaande company-IP-regels gelden voor companybeheerders en medewerkers. Klantrollen (level 200 of hoger) vallen buiten dit filter.
- Een gebruikte herstelcode wordt ongeldig. Bewaar de getoonde codes buiten de server.
- Bij het opnieuw instellen van een authenticator kan naast een TOTP-code ook een ongebruikte herstelcode worden gebruikt, samen met het wachtwoord. Herstelcodes bevatten 16 hexadecimale tekens; spaties en streepjes in de invoer worden genegeerd. De gebruikte herstelcode wordt meteen verbruikt.
- De authenticator-reset wordt na vijf mislukte pogingen tijdelijk geblokkeerd. `platform_mfa_reset_lockout_minutes` in `settings_local.php` bepaalt de wachttijd in minuten; de standaard is 15 en toegestane waarden zijn 1 tot en met 1440. Deze instelling geldt per installatie.
- De time-out na inactiviteit wordt per installatie ingesteld met `session_idle_timeout_minutes` in `settings_local.php`. De standaardwaarde is 30 minuten. Na een time-out vraagt Grompil opnieuw om in te loggen.
- Beveiligde pagina’s verwijzen na sessieverloop naar `login.php?c=<slug>` van de laatst actieve company. De time-out bewaart alleen de taal en een afzonderlijke `login_company_id`-navigatiehint, geen actieve company of aanmeldrechten. De HttpOnly-cookie `grompil_login_company` bewaart dezelfde hint maximaal 30 dagen, ook wanneer de PHP-sessie is verdwenen. De loginbestemming wordt via de bestaande beperkte company-loginlookup opnieuw gecontroleerd op een actief bedrijf. Zonder geldige hint volgt het algemene inlogscherm. Een expliciete terugkeer naar platformbeheer wist de hint; een volgende bedrijfskeuze stelt hem opnieuw in.
- Optioneel kan het inlogscherm `Mij onthouden op dit apparaat` tonen. De duur staat per installatie in `settings_local.php` met `remember_me_days`; de veilige standaard is 1 dag en toegestane waarden zijn 1 t/m 30 dagen. Voor de eerste test kan de instelling expliciet op `'remember_me_days' => 1` staan. Zonder aanvinken blijft `session_idle_timeout_minutes` gelden. Een herinnerde aanmelding verloopt absoluut na de ingestelde termijn; een nieuwe login en eventuele verplichte authenticatorcontrole zijn daarna nodig. De server bewaart alleen een hash van het willekeurige browser-token. Uitloggen trekt het token voor die browser in; een wachtwoordwijziging maakt eerder uitgegeven tokens ongeldig via `auth_version`.

## Voorbereiding per installatie

Voer dit op iedere installatie afzonderlijk uit. Gebruik per installatie een eigen sleutel; kopieer de sleutel niet naar GitHub.

1. Genereer lokaal een willekeurige sleutel met `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`.
2. Voeg de uitvoer toe aan het genegeerde `settings_local.php`-bestand, bijvoorbeeld:

   ```php
   'platform_totp_encryption_key' => 'PLAK_HIER_DE_44_TEKENS_LANGE_BASE64_SLEUTEL',
   ```

3. Herhaal dit voor de testinstallatie met een andere sleutel. Houd de sleutel buiten de repository en maak er een beveiligde back-up van. Verlies van de sleutel maakt opgeslagen TOTP-sleutels onleesbaar.
4. De lokale Composer-update heeft `composer.json`, `composer.lock` en de lokale `vendor/` bijgewerkt. Voer op de testserver na synchronisatie in de projectmap `composer install --no-dev --prefer-dist --optimize-autoloader` uit; `vendor/` staat niet in Git.
5. Voer `migrations/20261031-090000_platform_mfa.sql` op een bestaande database uit als dat nog niet is gebeurd. Nieuwe databases krijgen de MFA-tabellen via `schema.sql`.
6. Voer `migrations/20261112-141548_company_admin_mfa.sql` als database-eigenaar uit op bestaande databases. Deze wijziging laat de applicatierol alleen de eigen TOTP- en herstelcoderegels lezen en beheren. De bestaande `schema_grant_*.sql`-bestanden verlenen al de benodigde tabelrechten; opnieuw uitvoeren is hiervoor niet nodig.
7. Synchroniseer daarna de code naar de testsite, installeer daar de Composer-afhankelijkheden indien nodig en vul de eigen testsleutel in `settings_local.php` in.
8. Gebruik indien nodig `scripts/reset_company_authenticators_once.sql` op de lokale en testdatabase om de bedrijfs-authenticators opnieuw te koppelen. Dit eenmalige script verwijdert alleen bedrijfs-TOTP-sleutels en herstelcodes; platformaccounts met `company_id IS NULL` blijven behouden. Voer het niet opnieuw uit nadat gebruikers hun authenticator hebben ingesteld.
9. Meld lokaal en daarna op test aan als platformbeheerder en als bedrijfsbeheerder met een van de genoemde beheerdersrechten. Koppel de authenticator en bewaar de herstelcodes.

Voer de migratie en grants niet uit op productie tot de testuitrol is gecontroleerd.

## Herstel

Een platformbeheerder die door een gewijzigde IP-lijst wordt buitengesloten, kan de globale regels via SSH en PostgreSQL herstellen. Een verloren authenticator kan door de ontwikkelaar worden hersteld door de betreffende rij(en) uit `platform_totp_credentials` en `platform_totp_recovery_codes` te verwijderen; bij de volgende aanmelding wordt de authenticator opnieuw gekoppeld.
