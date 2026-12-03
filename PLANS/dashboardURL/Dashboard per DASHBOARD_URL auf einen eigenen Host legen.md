# Dashboard per DASHBOARD_URL auf einen eigenen Host legen

## Verhalten

| Konfiguration | Dashboard | dashboard als Seiten-Slug |
|---|---|---|
| DASHBOARD_URL fehlt, ist auskommentiert oder leer | https://madl.ink/dashboard | Bei Neuanlage und Umbenennung gesperrt, auch bei abweichender Großschreibung |
| DASHBOARD_URL=https://dashboard.madl.ink | https://dashboard.madl.ink/ | Verfügbar. Ein veröffentlichtes Profil mit diesem Slug erscheint unter https://madl.ink/dashboard. |

Bestehende Seiten behalten ihre Slugs. Der Wechsel erfolgt direkt. Alte Dashboard-URLs werden nicht umgeleitet. Bereits verschickte Einladungs- und Reset-Links bei Bedarf neu ausstellen.

## Umsetzung

- Konfiguration und Slug-Validierung. DASHBOARD_URL über Laravel-Konfiguration einlesen und Dashboard-Origin, Basispfad und Links daraus ableiten. Einen abweichenden Host verlangen. In Produktion eine HTTPS-Origin ohne Unterpfad, Query oder Fragment akzeptieren. Beide Seiten-Form-Requests verwenden dieselbe bedingte Slug-Regel. Bei einer Kollision antwortet die API wie bei anderen Validierungsfehlern mit 422 und errors.slug. Andere Änderungen an einer bereits vorhandenen Seite und die Umbenennung auf einen freien Slug bleiben möglich.
- Routing und Anmeldung. Im getrennten Modus Dashboard, /api/v1, /sanctum/csrf-cookie und die authentifizierte Vorschau auf dem Dashboard-Host bedienen. Anfragen an diese Pfade auf dem öffentlichen Host vor der Session-Middleware abweisen. Öffentliche Profile und Rechtsseiten auf APP_URL bedienen. Medien, Theme-Assets und andere von der Vorschau benötigte Ressourcen behalten ihre zustandslose Auslieferung. Sanctum verwendet den Dashboard-Origin und hostgebundene Cookies. Die Vorschau bleibt auf derselben Origin wie der Editor.
- Vue und Build. Ein Dashboard-Build für beide Modi. Vue Router und der Login-Redirect lesen den Basispfad aus dem vom Server ausgelieferten HTML. Die gebauten Dashboard-Dateien außerhalb von public/ ablegen und nur auf dem aktiven Dashboard-Host unter einem festen Asset-Präfix ausliefern. Die SPA fängt nur Dashboard-Navigation ab. Fehlende Assets und API-Endpunkte behalten ihre Fehlerantworten. Der lokale Vite-Start bleibt unter /dashboard/.
- Links und Passkeys. Einladungen, Passwort-Resets und Editor-Links verwenden die konfigurierte Dashboard-Basis. Öffentliche Profil-, Rechtsseiten- und QR-Ziele verwenden APP_URL, auch wenn sie im Dashboard erzeugt werden. Für dashboard.madl.ink die bestehende RP-ID madl.ink beibehalten und den neuen Origin für WebAuthn konfigurieren. So können bereits für madl.ink registrierte Passkeys auf der Subdomain weiterverwendet werden. W3C WebAuthn

## Abnahme und Umschaltung

- Gezielte SQLite-Featuretests für beide Modi. Slug beim Anlegen und Umbenennen prüfen, ein bestehendes dashboard-Profil mit Rechtsseite im getrennten Modus abrufen und URL-Erzeugung für Mails, Editor und öffentliche Seiten prüfen. Auf dem öffentlichen Host für erfolgreiche Antworten, Weiterleitungen und Fehler einschlägiger Routen das Fehlen von Set-Cookie prüfen.
- Typecheck, Produktionsbuild und Browserprüfung für beide Modi. Dashboard-Einstieg, neu geladenen Deep Link, Login und Passkey, Mail-Einstiege und Live-Vorschau prüfen. Auf dem öffentlichen Host auch die Folgeanfragen und Cookie-Header kontrollieren.
- Für madl.ink DNS und TLS für dashboard.madl.ink vorbereiten und einen zweiten Nginx-VHost auf denselben aktuell eingesetzten Compose-Upstream legen. Danach DASHBOARD_URL in der vorhandenen .env aktivieren und den Container mit dem geprüften Image neu erstellen. APP_URL, APP_KEY und Datenvolumes bleiben erhalten. Der bisherige Nginx-Upstream stammt aus dem früheren VPS-Stand und ist vor der Umschaltung zu verifizieren. Der Produktionswechsel ist ein eigener Schritt.