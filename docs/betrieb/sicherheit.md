# Sicherheits-Grundkonfiguration (DB-031)

Maßnahmen und ihre Prüfung. Das ist eine technische Grundhärtung, kein Nachweis einer Zertifizierung oder Rechtskonformität.

## HTTP-Header (`SecurityHeaders`, alle Antworten)
| Header | Wert / Zweck |
| --- | --- |
| `Content-Security-Policy` | `default-src 'self'`, Skripte nur vom eigenen Ursprung (keine Inline-Skripte), `frame-ancestors 'none'`, `object-src 'none'`, `base-uri` und `form-action` `'self'`. Stile erlauben `'unsafe-inline'`, weil Vue/Tailwind zur Laufzeit `style`-Attribute setzen (bewusste Einschränkung). Mit laufendem Vite-Server (Entwicklung) werden lokale Dev-Server-Adressen zusätzlich zugelassen. |
| `Strict-Transport-Security` | nur über HTTPS und wenn `SECURITY_HSTS` aktiv ist (Standard: in Produktion an); ein Jahr, mit Subdomains. Erst einschalten, wenn HTTPS dauerhaft funktioniert. |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `X-Frame-Options` | `DENY` |
| `Permissions-Policy` | Kamera nur für den eigenen Ursprung (QR-Scan), sonst gesperrt |
| `Cache-Control` | `no-store, private` für alle `/api/*`-Antworten |

## Cookies
Sitzung: `HttpOnly`, `SameSite=Lax`, `Secure` in Produktion (`SESSION_SECURE_COOKIE`). Das `XSRF-TOKEN`-Cookie ist absichtlich für das Frontend lesbar (Sanctum).

## Ratenbegrenzung (HTTP 429 mit `Retry-After`)
| Grenze | Standard je Minute | Schlüssel | Konfiguration |
| --- | --- | --- | --- |
| `login` | 10 | E-Mail-Adresse + IP | `RATE_LIMIT_LOGIN` |
| `password-reset` | 5 | IP | `RATE_LIMIT_PASSWORD_RESET` |
| `mfa` | 10 | Sitzung + IP | `RATE_LIMIT_MFA` |
| `api` (alle `/api/v1`-Routen) | 120 | Benutzer, sonst IP | `RATE_LIMIT_API` |
| `qr` (QR-Auflösung) | 30 | IP | `RATE_LIMIT_QR` |

Zusätzlich gilt die Kontosperre nach 5 Fehlversuchen (`config/security.php`). Die Grenze `qr` ist definiert; die Route (Gerätemodul) muss `throttle:qr` tragen.
Hinter einem Proxy/Load-Balancer müssen die vertrauenswürdigen Proxys gesetzt sein, sonst gilt die Proxy-IP für alle Anfragen.

## CORS
Die SPA kommt vom selben Server, fremde Ursprünge sind nicht erlaubt. Ausnahmen nur ausdrücklich: `CORS_ALLOWED_ORIGINS=https://a.example,https://b.example` (nie `*`).

## Fehler und Logs
- Mit `APP_DEBUG=false` zeigen Fehlerantworten nur eine allgemeine Meldung, keine Pfade, Klassen oder Traces.
- Logs: Werte von Feldern mit `password`, `token`, `secret`, `authorization`, `cookie`, `recovery`, `otp`, `api_key`, `credential` im Namen werden vor dem Schreiben durch `[redacted]` ersetzt (`RedactLogContext` an den Kanälen `single`, `daily`, `monthly`). Eigene Kanäle müssen denselben `tap` setzen.
- Das Versandprotokoll der E-Mails und das Audit-Log enthalten keine Geheimnisse (eigene Schwärzung).

## Vor jedem Staging-/Produktiv-Deployment
`php artisan security:check` – prüft `APP_DEBUG`, `APP_KEY`, https-URL, Secure-Cookie, HSTS, Queue ≠ sync, echter Mailversand, CORS ohne `*`. Exitcode 1 bei Abweichung.
