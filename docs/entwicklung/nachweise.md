# Installation und Einweisung (DB-063)

Register in der Geräteakte (Konzept 7.2). Backend; die Oberfläche (Tab „Installation“) folgt.

- Tabellen `installations`, `trainings`, `training_participants` (mandanten- und kundengebunden). Anlegen/Ändern mit `devices.manage`, Lesen mit `devices.view`; außer Betrieb genommene Geräte erhalten keine neuen Einträge.
- `GET|POST /devices/{id}/installations`, `PATCH /installations/{id}`; `GET|POST /devices/{id}/trainings`, `PATCH /trainings/{id}` (ersetzt bei Angabe die Teilnehmerliste), `POST /trainings/{id}/anonymize` (`devices.release`).
- **Nachweise sind versioniert:** Sie sind normale Dokumente (Typen `installation_proof`, `training_proof`) des Dokumentenzentrums (Quarantäne, Virenscan, Fassungen, Audit). Beim Hochladen (`POST /documents`) binden `record_type` (`installation|training`) und `record_id` das Dokument zusätzlich an den Eintrag; neue Fassungen über `POST /document-versions`. Der Eintrag zeigt seine Nachweise mit Fassungszahl.
- **Löschkonzept für Personenbezogenes:** Einweiser und Teilnehmer erscheinen nie im Änderungsprotokoll (nur Anzahl), Namen sieht nur, wer bearbeiten darf (Lesende sehen die Teilnehmerzahl). Nach `TRAINING_RETENTION_YEARS` (Standard 5, Platzhalter – die Frist legt der Betreiber fest) anonymisiert `trainings:anonymize` (täglich) Namen und Rollen automatisch, auf Anforderung sofort über die API. Datum, Thema und Nachweisdokumente bleiben; ein anonymisierter Eintrag ist nicht mehr änderbar. Die Dokumente selbst unterliegen den Regeln des Dokumentenzentrums.
- **Übergabe:** Der Installationsnachweis zählt zur technischen Historie und geht mit. Einweisungen samt Einweisungsnachweisen gehören zur Kategorie „personenbezogen“ (Voreinstellung nein): sonst bleiben sie beim Vorbesitzer (Archivkopie), sonst gehen sie mit.
- Feld „Ausführende“ der Installation nimmt Firma oder Funktion auf, keine Privatperson.
