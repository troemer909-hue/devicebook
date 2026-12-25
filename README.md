# Eastcon DeviceBook

Mandantenfähige SaaS-Plattform zur Geräte- und Betriebsmittelverwaltung: digitale Geräteakte, QR-Gerätepass, Wartung, Prüfung, Service Desk, Garantie, Kundenportal (PWA).

- Spezifikation: [`docs/konzept/`](docs/konzept/Eastcon_DeviceBook_V1.0_Entwicklungskonzept.md)
- Projektregeln und Befehle: [`CLAUDE.md`](CLAUDE.md)
- Fachglossar (de/en/ru/tr): [`docs/glossar.md`](docs/glossar.md)
- Aufgaben: GitHub-Issues, gegliedert nach Meilensteinen (Phase 0 bis Release)

## Schnellstart (lokal)

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate && php artisan migrate
npm run dev & php artisan serve
```

Stack: Laravel · Vue 3 · TypeScript · Tailwind CSS · MySQL/MariaDB (Produktion), SQLite (lokal/Tests).
