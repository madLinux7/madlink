# Backlog: Skalierung

Zurückgestellte Punkte aus der Sicherheits- und Datenschutzprüfung vom 2026-12-01 (Schritt 20). Die vollständigen Befunde stehen in `PLANS/v0.1-release.md`, Abschnitt „Schritt 20 — Befunde“. Geprüfter Stand: `ba67975`.

## B04 — Öffentliche Statistik-Endpunkte sind unbegrenzt beschreibbar

**Einstufung:** mittel (S07, S05). **Status:** zurückgestellt am 2026-12-01.

**Sachverhalt**

- `GET /{slug}`, `GET /go/{link}`, `POST /go/{link}` und `POST /analytics/{page}/eu-attribute` haben kein Anfragelimit (`routes/public.php:18-23`, `:62`). Jede Anfrage schreibt eine Zeile.
- Die fünf UTM-Felder (je bis 255 Byte, `PageViewEuAttributionService::utmValues`) und der Host aus dem `Referer`-Header sind frei wählbar und zugleich Dimensionen der Tagesaggregation (`app/Console/Commands/analytics/AggregateAnalytics.php:58-64`).
- Jede neue Kombination ergibt eine eigene Aggregatzeile, die 400 Tage bleibt.

**Folge**

Jeder anonyme Aufrufer kann die gemeinsame SQLite-Datenbank unbegrenzt wachsen lassen (rund 1,3 kB je Anfrage bei ausgeschöpften Feldern) und die Statistiken fremder Seiten beliebig verfälschen. Im strikten EU-Modus genügt dafür `statistics_consent=true` im Beacon.

**Ansatz**

- Anfragelimit für die vier Routen.
- Obergrenze je Seite und Tag für unterschiedliche UTM- und Herkunftskombinationen; Überzählige in eine Sammelzeile „sonstige“ aggregieren.

**Vor der Umsetzung offen**

- Ein IP-bezogenes Limit ist mit der Zusage „keine IP-Speicherung“ abzustimmen. Der Limiter speichert einen Hash der IP im Cache für die Dauer des Zeitfensters.
- Die öffentlichen Routen müssen zustandslos bleiben: Ein Limit darf keine Sitzung starten und kein `Set-Cookie` senden (`docs/solutions/workflow-issues/public-route-cookie-session-boundary.md`).
