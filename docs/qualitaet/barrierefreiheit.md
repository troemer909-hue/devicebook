# Barrierefreiheit (DB-104)

## Was geprüft wird
1. **Automatisch in der Testsuite** (`resources/js/pages/a11y.test.ts`, axe-core, WCAG 2.1 A/AA): 17 Kernseiten (Anmeldung, zweiter Faktor, Passwort vergessen, Dashboard, Geräteliste, Kunden, Kalender, Serviceliste, Serviceanfrage neu, Garantien, Berichte, Einstellungen, Benachrichtigungen, Zeitzugänge, Kundenportal, Zugriff verweigert, Seite nicht gefunden) im Zustand „leere Daten“. Ergebnis: **keine Verstöße**. Eine Gegenprobe stellt sicher, dass der Test Fehler (Feld ohne Beschriftung, Bild ohne Alternativtext) wirklich erkennt.
2. **Einmalig im echten Browser** (Chromium, Produktionsbuild, Hell und Dunkel, **inkl. Farbkontrast**): Anmeldung und „Passwort vergessen“: keine Verstöße. Skript im Sitzungsverlauf, nicht im Repository (axe-core über `bypassCSP` eingeschleust).

## Grenzen (ehrlich)
- jsdom hat kein Layout: **Farbkontrast, Zielgrößen, Fokussichtbarkeit und Reflow wurden nur auf den beiden öffentlichen Seiten im echten Browser geprüft**, nicht auf angemeldeten Seiten (Anmeldung verlangt zweiten Faktor; ein Browser-Test mit Testkonto steht bei DB-102 an).
- Zustände mit Daten, Dialoge, Menüs, Fehlermeldungen und die Tastaturbedienung ganzer Abläufe sind nicht automatisiert geprüft.
- **Nicht ersetzt:** manuelle Prüfung mit Screenreader (NVDA/VoiceOver) und Tastatur; automatische Werkzeuge finden nur einen Teil der Probleme. Das ist vor dem Go-Live von einer Person durchzuführen und hier zu protokollieren.
- Es wird kein Konformitätsanspruch (z. B. BITV, EN 301 549) erhoben; Texte und Erklärung zur Barrierefreiheit entscheidet der Betreiber.

## Manuelles Prüfprotokoll (vor Go-Live auszufüllen)
| Ablauf | Tastatur | Screenreader | Befund |
| --- | --- | --- | --- |
| Anmeldung mit zweitem Faktor | | | |
| Gerät anlegen und suchen | | | |
| Wartung durchführen | | | |
| Serviceanfrage anlegen | | | |
| Bericht exportieren | | | |
