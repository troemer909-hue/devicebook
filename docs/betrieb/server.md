# Serverbetrieb (DB-001)

Status: **Entwurf – Server noch nicht gebucht.** Das Strato-Produkt ist offen (Konzept 21.4).

## Anforderungen an das Strato-Produkt
- VPS, vServer oder Root-Server (kein Shared Hosting), Rechenzentrum in Deutschland.
- Root-Zugriff, Linux (Ubuntu 24.04 LTS oder Debian 12).
- Mindestens 4 GB RAM (ClamAV braucht ca. 1,5 GB), 2 vCPU, 80 GB SSD; je Umgebung (Staging, Produktion) ein eigener Server oder eine strikt getrennte Instanz.

## Aufbau je Server
| Baustein | Vorgabe |
| --- | --- |
| Webserver | nginx, nur HTTPS (Let's Encrypt), HTTP leitet um |
| PHP | 8.3 mit FPM; Extensions: ctype, curl, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, tokenizer, xml, zip |
| Datenbank | MariaDB 10.11+, nur lokal erreichbar |
| Queue | Laravel-Worker unter systemd (`devicebook-worker.service`), startet nach Neustart |
| Scheduler | Cron-Eintrag `php artisan schedule:run` jede Minute |
| Zugang | SSH nur per Schlüssel, kein Root-Login, fail2ban |
| Firewall | nur 22, 80, 443 offen (ufw) |
| Updates | unattended-upgrades für Sicherheitsupdates |

## Einrichtung
Das Skript `scripts/server/provision.sh` richtet einen frischen Server als root ein (idempotent). Es enthält keine Zugangsdaten; Datenbankpasswort und `.env` werden auf dem Server erzeugt und nie ins Repository gelegt.

```bash
sudo bash provision.sh --domain staging.example.de --deploy-user deploy
```

Danach: Deployment-Pipeline (DB-002) einrichten, Backup (DB-003) aktivieren.

## Offen
- [ ] Strato-Produkt wählen und buchen (Produktverantwortlicher)
- [ ] Domain und DNS festlegen
- [ ] Skript auf frischem Server ausführen und Ergebnis hier dokumentieren
- [ ] Wiederherstellungsanleitung ergänzen (nach DB-003)
