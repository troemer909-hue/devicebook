# Lokal gegen MariaDB testen

Die Tests laufen standardmäßig gegen SQLite. Produktionsdatenbank ist MariaDB; die CI prüft beides (Job `backend-mariadb`).

```bash
export DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=3306 \
       DB_DATABASE=devicebook_test DB_USERNAME=devicebook DB_PASSWORD=<lokales-passwort>
php artisan test
```

Die Variablen aus der Umgebung haben Vorrang vor `phpunit.xml`. Die Testdatenbank wird bei jedem Lauf zurückgesetzt – keine Entwicklungsdaten darin halten.
