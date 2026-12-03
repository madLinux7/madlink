# DASHBOARD_URL beim Containerstart prüfen

Die Prüfung läuft bei jedem Containerstart in zwei Schritten. Vor den Migrationen validiert madlink den konfigurierten Wert. Sobald FrankenPHP antwortet, prüft madlink über die konfigurierte URL, ob der Reverse Proxy das Dashboard dieser gestarteten Instanz ausliefert.

## Verhalten und Logs

| DASHBOARD_URL | Verhalten |
|---|---|
| Fehlt, ist auskommentiert oder leer | Dashboard unter APP_URL/dashboard starten und den Slug dashboard für neue Seiten und Umbenennungen sperren. Der Netzwerkcheck entfällt. |
| Ist gesetzt, aber ungültig | Konfigurationsfehler mit Grund loggen und den Containerstart vor den Migrationen mit Fehlercode abbrechen. |
| Ist gültig und die Prüfung gelingt | Dashboard auf dem konfigurierten Host betreiben und Erfolg loggen. Der öffentliche Slug dashboard ist verfügbar. |
| Ist gültig, aber die Prüfung scheitert | Nach begrenzten Wiederholungen den Fehler loggen und weiterlaufen. Der konfigurierte Dashboard-Host bleibt aktiv und der öffentliche Slug dashboard bleibt verfügbar. |

Die Platzhalter in den gewünschten Logzeilen werden durch die tatsächlichen URLs ersetzt.

(.env) DASHBOARD_URL not set - using [APP_URL]/dashboard for dashboard deployment; slug /dashboard blocked for public page creation

(.env) DASHBOARD_URL set to [DASHBOARD_URL]... checking availability...
✅ Availability test for [DASHBOARD_URL] successful

(.env) DASHBOARD_URL set to [DASHBOARD_URL]... checking availability...
❌ Availability test for [DASHBOARD_URL] failed

Bei einem Fehlschlag folgt eine Zeile mit der konkreten Ursache, etwa DNS-Auflösung, TLS-Zertifikat, Timeout, HTTP-Status oder Antwort einer anderen Instanz. Bei ungültiger Konfiguration nennt die Meldung den fehlerhaften Bestandteil. Eventuell in der URL enthaltene Zugangsdaten werden dabei nicht ausgegeben.

## Technische Umsetzung

- Konfiguration einmal auswerten. Entrypoint, Laravel-Routing und Slug-Validierung verwenden dieselben Regeln. Eine gesetzte URL braucht einen von APP_URL abweichenden Host und in Produktion HTTPS. Ein abschließender / ist erlaubt. Zugangsdaten, Unterpfade, Query und Fragment führen zum Startabbruch.
- Den tatsächlichen Dashboard-Einstieg prüfen. Beim Start eine zufällige, nicht geheime Instanzkennung erzeugen. Die erfolgreiche Dashboard-HTML-Antwort auf HEAD /login liefert diese Kennung in einem Response-Header. Der Prüfer ruft [DASHBOARD_URL]/login mit normaler DNS-Auflösung und Zertifikatsprüfung auf. Erfolg erfordert HTTP 200 und die passende Kennung. Redirects werden als solche gemeldet. Damit fällt auch ein falsch zugeordneter Nginx-VHost auf, der eine andere madlink-Installation mit HTTP 200 ausliefert.
- Einmal pro Start prüfen. Unmittelbar vor dem exec von FrankenPHP einen Hintergrundprozess starten. Er wartet bis zu 90 Sekunden auf die lokale Bereitschaft und versucht anschließend den Dashboard-Aufruf bis zu sechsmal, mit fünf Sekunden Timeout pro Versuch und zehn Sekunden Abstand. Der bestehende Docker-Healthcheck prüft weiterhin lokal /up. So kann der Standalone-Caddy starten, der auf eine gesunde App wartet. Compose-Konfiguration (docker-compose.yml) · Docker-Startreihenfolge
- Dashboard-Modi umsetzen. Ein Vue-Build bedient /dashboard/ im Standardmodus und / auf dem separaten Host. Router, Assets, Editor-, Einladungs- und Reset-Links verwenden die konfigurierte Dashboard-Basis. Im getrennten Modus liegen API, Sanctum und authentifizierte Vorschau auf dem Dashboard-Host. Profil-, Rechtsseiten- und QR-Links verwenden APP_URL. Für dashboard.madl.ink bleibt madl.ink die Passkey-RP-ID. Der Wechsel erfolgt direkt, ohne Weiterleitungen alter Dashboard-Links.

## Abnahme und Betrieb

- Mit fokussierten Tests die vier Konfigurationsfälle, die Slug-Regel bei Anlage und Umbenennung sowie die erzeugten Links prüfen. Für den Netzwerkcheck Erfolg, falsche Instanz, Redirect, DNS-/TLS-Fehler und Erfolg nach einem vorübergehenden Fehler abdecken.
- Am gebauten Container die Logzeilen und das Startverhalten prüfen. Besonders wichtig sind der Abbruch vor den Migrationen bei ungültiger URL und ein weiter erreichbares öffentliches Profil nach fehlgeschlagener HTTPS-Prüfung.
- Nach Typecheck und Produktionsbuild beide Betriebsarten im Browser prüfen, einschließlich Deep Link, Login, Passkey und Vorschau. Öffentliche Profil- und Rechtsseiten samt Folgeanfragen auf fehlende Set-Cookie-Header kontrollieren.
- Beim späteren Produktionswechsel DNS, Zertifikat und Proxy für dashboard.madl.ink einrichten und den Aufruf zusätzlich von außen prüfen. Der automatische Test belegt den Netzwerkweg aus dem Container. Ein Netz, das Zugriffe auf die eigene öffentliche Adresse blockiert, kann eine Fehlermeldung erzeugen, obwohl externe Besucher das Dashboard erreichen.