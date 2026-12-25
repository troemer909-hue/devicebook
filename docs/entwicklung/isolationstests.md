# Isolationstestsuite (DB-017)

`tests/Isolation/IsolationSuiteTest.php` erkennt alle API-Routen automatisch und lässt die CI fehlschlagen, wenn eine Route keinen Isolationsnachweis hat.

## Neue Route anlegen – was zu tun ist
1. Route in `routes/api.php` mit `can:modul.aktion` oder `access:…` versehen (siehe Policy-Schicht).
2. Eintrag in `tests/Isolation/IsolationCatalog.php` (Schlüssel `METHODE uri`), Art:
   - `public` – nur mit Begründung (z. B. Anmeldung, Health),
   - `self` – wirkt nur auf den angemeldeten Benutzer; Nachweis = vorhandene Testmethode,
   - `list` – Liste ohne ID; Nachweis = Testmethode, die fremde Mandanten und Kunden ausschließt,
   - `probe` – Route mit Pfadparametern (`{device}` …); zusätzlich Eintrag in `IsolationFixtures::creators()`, wie ein Objekt von Mandant A / Kunde A entsteht.
3. Der Test prüft: Katalog vollständig, keine veralteten Einträge, genannte Testmethoden existieren, Pfadparameter haben Fixtures.

## Probe (`IsolationProbe`)
Ruft die Route als Benutzer eines anderen Mandanten und als Kundenbenutzer eines anderen Kunden im selben Mandanten mit echten IDs aus A auf. Erlaubt: 401/403/404/422 ohne Namen oder Kennungen der Fremddaten in der Antwort. `test_probe_erkennt_undichte_und_geschuetzte_routen` belegt, dass die Probe eine undichte Route (Basisschicht umgangen) erkennt.

Suchen, Berichte, Exporte und Downloads (Konzept 22.4) bekommen mit ihren Modulen je einen `list`- bzw. `probe`-Eintrag; ohne Eintrag bleibt die CI rot.
