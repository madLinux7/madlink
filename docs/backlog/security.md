# Backlog: Sicherheit

Zurückgestellte Punkte aus der Sicherheits- und Datenschutzprüfung vom 2026-12-01 (Schritt 20). Die vollständigen Befunde stehen in `PLANS/v0.1-release.md`, Abschnitt „Schritt 20 — Befunde“. Geprüfter Stand: `ba67975`.

Einstufungen gelten nur für bestätigte Befunde. „Validierung offen“ heißt: Der Quelltext belegt den Pfad, eine entscheidende Tatsache liegt außerhalb des Repositorys.

## B10 — Ein deaktivierter Inhaber sperrt seine Mitarbeiter nicht; Inhaber heben Sperren des Superadmins auf

**Einstufung:** niedrig (S01, S02). **Status:** zurückgestellt am 2026-12-01. Das Verhalten ist derzeit in Ordnung; die Funktion wird später eventuell relevant.

- `EnsureAuthenticationVersion` prüft nur `is_active` des Aufrufers (`app/Http/Middleware/EnsureAuthenticationVersion.php:23`, `:41`). Nach `PUT /accounts/{inhaber} {is_active:false}` arbeiten dessen Mitarbeiter weiter.
- `PUT /employees/{employee}` akzeptiert vom Inhaber `is_active:true` (`app/Http/Requests/EmployeeUpdateRequest.php:25`), auch wenn der Superadmin den Mitarbeiter gesperrt hat.
- Ansatz: Inhaberstatus in `EnsureAuthenticationVersion` mitprüfen; für die zweite Hälfte einen eigenen Zustand „vom Superadmin gesperrt“.

## B15 — Einladungen zeigen kontoübergreifend, ob eine Adresse vergeben ist

**Einstufung:** niedrig (S01). **Status:** zurückgestellt am 2026-12-01; derzeit nicht kritisch.

- `InvitationService::assertAddressAvailable` antwortet unterscheidbar mit „already registered“ und „already has a pending invitation“ (`app/Services/InvitationService.php:249-262`).
- Folge: Ein Inhaber erfährt, ob eine Adresse irgendwo auf der Instanz registriert oder eingeladen ist. Seine offene Einladung sperrt die Adresse sieben Tage für alle anderen Konten und lässt sich durch erneutes Senden verlängern; der Superadmin kann sie widerrufen.
- Bezug: Der Fixing-Plan zu Schritt 20 schließt dieselbe Auskunft an der Anmeldung (B11). Die Einladung bleibt danach der verbleibende Weg, eine Adresse zu prüfen; er setzt ein Inhaberkonto voraus.

## B18 — Dashboard-Cookies und Dashboard-Browserspeicher sind nirgends beschrieben

**Einstufung:** offene Produktentscheidung (L09). **Status:** zurückgestellt am 2026-12-01; im selbst gehosteten Betrieb zunächst nicht relevant.

- Die erzeugte Datenschutzerklärung gilt ausdrücklich nur für die öffentliche Seite.
- Das Dashboard setzt beim Aufruf von `/dashboard/login` die Cookies `madlink-session` und `XSRF-TOKEN` und speichert Vorschaumodus, Vorschaugerät und Darstellung im localStorage (`dashboard/src/components/layout/GlobalLayout.vue:53-112`, `dashboard/src/composables/useAppearance.ts:25-70`).
- L09 verlangt, Dashboard-Sitzung und CSRF korrekt zu beschreiben. Wo diese Beschreibung stehen soll, ist offen (Bezug L01, L10, Schritt 22).
- Wird relevant, sobald eine Instanz Konten für Dritte anbietet.

## B19 — Anmeldelimits zählen auf dem Datei-Cache nicht atomar

**Einstufung:** Validierung offen (S02). **Status:** zurückgestellt am 2026-12-01.

- `.env.production.example` setzt `CACHE_STORE=file`. `FileStore::increment` liest und schreibt ohne Sperre (`vendor/laravel/framework/src/Illuminate/Cache/FileStore.php:187-194`).
- Gleichzeitige Anfragen können damit mehr TOTP- oder Passwortversuche pro Minute durchbringen als konfiguriert.
- Offen: Messung am Produktionsimage. Wie viele Versuche durchkommen, hängt von der Workerzahl ab.
- Ansatz: einen Cache-Speicher mit atomarem Zähler für die Limits verwenden (zum Beispiel `database`).

## B20 — Headless-Chromium läuft ohne Sandbox im Anwendungscontainer

**Einstufung:** Validierung offen (S03). **Status:** zurückgestellt am 2026-12-01.

- `'noSandbox' => true` (`app/Services/Scraper/HeadlessFetcher.php:51`). Der Browser läuft als Anwendungsnutzer und hätte bei einer Renderer-Lücke denselben Zugriff auf Datenbank, `APP_KEY` und Speicher wie PHP.
- Erreichbar über `POST /links/scrape` mit Links-Schreibrecht für `linktr.ee`- und `beacons.ai`-Adressen.
- Offen: ob der Container die Chromium-Sandbox zulässt.
- Chromium ist nur im Image, wenn es mit `FEATURE_SCRAPER=true` gebaut wurde. Ohne den Schalter fehlt der Browser und `POST /links/scrape` antwortet mit 404.
- Daneben gibt `LinkImportController::scrape` die rohe Ausnahmemeldung an den Client zurück (`app/Http/Controllers/Api/V1/LinkImportController.php:34`).

## B21 — Uploads haben keine Obergrenze für Bildabmessungen

**Einstufung:** Validierung offen (S03, S07). **Status:** zurückgestellt am 2026-12-01.

- `MediaValidationService` prüft nur, dass Breite und Höhe mindestens 1 betragen (`app/Services/MediaValidationService.php:31-38`).
- Ein stark komprimiertes PNG mit extremen Abmessungen bindet die Bildverarbeitung bis zum Timeout von 60 s je Anfrage; die Upload-Routen haben kein Anfragelimit.
- Offen: Messung des tatsächlichen Speicher- und Zeitbedarfs.
- Ansatz: Obergrenze für Breite, Höhe und Pixelzahl vor dem Dekodieren.
