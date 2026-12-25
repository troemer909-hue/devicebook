# Mehrsprachigkeit im Backend (DB-030)

- **Dateien:** `lang/{de,en,ru,tr}/*.php`. Deutsch ist die Quelle. Eigene Dateien: `auth`, `audit`, `roles`, `permissions`, `validation`, `passwords`, später je Modul. Das Fachglossar `docs/glossar.md` gilt.
- **Sprache einer Anfrage** (`SetRequestLocale`, Gruppe `api`): Einstellung des angemeldeten Benutzers, sonst `Accept-Language` (de, en, ru, tr), sonst Deutsch. Fehlermeldungen der Validierung und der Fachlogik erscheinen in dieser Sprache.
- **Sprache einer E-Mail:** die des Empfängers (`->locale(...)` an der Notification), unabhängig von der auslösenden Anfrage.
- **Prüfungen:**
  - `LangFilesTest`: alle Sprachen haben dieselben Schlüssel, keine leeren Texte.
  - `LangUsageTest`: jeder im Code mit `__('datei.schlüssel')` verwendete Schlüssel existiert in allen vier Sprachen (dynamisch zusammengesetzte Schlüssel prüft der jeweilige Fachtest).
  - `ApiLocaleTest`: Meldungen erscheinen je Kopfzeile bzw. Benutzersprache.
- **Neue Texte:** im selben Arbeitsschritt in alle vier Sprachen. Keine festen Texte in Controllern, Actions oder Notifications.
