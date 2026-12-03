---
title: Cookies und Sessions auf öffentlichen Routen gezielt begrenzen
date: "2026-11-12"
category: workflow-issues
module: Public routes and authentication
problem_type: workflow_issue
component: development_workflow
severity: high
applies_when:
  - "Öffentliche Routen, Middleware oder Authentifizierungsabläufe werden geändert"
  - "Anonyme Besucher erhalten Session- oder CSRF-Cookies"
tags: [cookies, session, csrf, public-routes, privacy, tdddg]
---

# Cookies und Sessions auf öffentlichen Routen gezielt begrenzen

## 1. Anlass und Projektregel

Ein anonymer Aufruf von `POST /go/{link}` setzte `madlink-session` und `XSRF-TOKEN`, obwohl die Klickerfassung keine Session verwendete. Die Route lag in `routes/web.php` und erbte dadurch Session- und CSRF-Middleware. Ein fehlender Dashboard-Login verhindert die Session-Erzeugung nicht. Die Verlagerung beider `/go`-Routen nach `routes/public.php` beseitigt diese Ursache.

Für öffentliche Besucherfunktionen gilt in madlink: keine Session starten, keine Cookies setzen oder für die Funktion auswerten. Das umfasst nicht nur das HTML-Dokument, sondern auch Medien, Theme-Assets, Weiterleitungen und Analytics-Beacons. Eine Session ist nur für einen konkret benötigten Zustand zulässig; die Erreichbarkeit ohne Login allein entscheidet darüber nicht.

## 2. Entscheidung nach Funktion

| Funktion | Session erforderlich? | Umsetzung und Begründung |
| --- | --- | --- |
| Veröffentlichte Profil- und Rechtstextseiten | Nein. | Servergerendertes Lesen benötigt keinen individuellen Sitzungszustand. |
| Öffentliche Medien und Theme-Assets | Nein. | Öffentliche Auslieferung darf keine Besuchersession erzeugen. Geschützte Medien benötigen eine getrennte Autorisierungsprüfung. |
| `GET /go/{link}` und `POST /go/{link}` | Nein. | Weiterleitung und Klickerfassung arbeiten ohne Session; die Sichtbarkeitsprüfung bleibt erhalten. |
| Dashboard-Login und angemeldetes Dashboard | Für die bestehende sitzungsbasierte Authentifizierung ja. | Session und CSRF-Schutz für den konkreten Authentifizierungsablauf erhalten. Die Erforderlichkeit jedes Cookies bleibt zweckbezogen zu prüfen. |
| OAuth, Passkeys, Wiederherstellung und andere Sicherheitsabläufe | Nach dem tatsächlichen Ablauf entscheiden. | Beispielsweise kann eine vorübergehende Session zur Zuordnung eines begonnenen Vorgangs nötig sein, bevor ein Nutzer angemeldet ist. Schutzmechanismen nicht pauschal entfernen. |
| REST API | Nach dem Authentifizierungsmodus entscheiden. | Sanctums zustandsbehaftete SPA-Anfragen von Token-Anfragen unterscheiden. Ein API-Pfad allein garantiert keine Cookiefreiheit. |
| Neue öffentliche Formulare oder Einstellungen | Vor der Implementierung entscheiden. | Benötigten Zustand, Alternative ohne Cookie und Sicherheitsanforderungen prüfen. Eine neue Funktion begründet keine pauschale Session für alle Besucher. |

Für jede begründete Ausnahme sind Zweck, betroffene Routen, Cookie-Inhalt, Laufzeit, Domain/Path, Sicherheitsattribute und rechtliche Einordnung festzuhalten. Die Reichweite und Dauer müssen zum benötigten Vorgang passen. Bestehende Authentifizierung nicht durch eine ungeprüfte globale Änderung von `SESSION_PATH` oder Middleware beschädigen.

## 3. Laravel-Middleware richtig zuordnen

[`bootstrap/app.php`](../../../bootstrap/app.php) lädt [`routes/public.php`](../../../routes/public.php) mit der Gruppe `public`. Diese enthält `SubstituteBindings` für Route Model Binding, aber keine Session- oder CSRF-Middleware. [`routes/web.php`](../../../routes/web.php) erhält dagegen automatisch die Gruppe `web`.

`->middleware('public')` auf einer bereits mit `web` geladenen Route ergänzt Middleware und entfernt die bestehende Gruppe nicht. Zustandslose Besucherfunktionen gehören deshalb in die vorhandene öffentliche Routendatei. Authentifizierung, Autorisierung und CSRF-Schutz bleiben auf den dafür vorgesehenen zustandsbehafteten Routen erhalten.

Nur die CSRF-Middleware auszuschließen reicht nicht: `StartSession` kann weiterhin ein Cookie setzen. Nach Framework-Upgrades ist außerdem die tatsächlich registrierte Klasse zu prüfen. Beim beobachteten Fehler schloss die Route `VerifyCsrfToken` aus; Laravel 13 registrierte bereits `PreventRequestForgery`. Maßgeblich ist die aufgelöste Middleware-Kette, nicht der Name eines alten Ausschlusses.

## 4. Rechtliche Prüfung

Recherchestand: 12. November 2026. Die folgenden Maßstäbe betreffen den Betrieb einer Instanz in Deutschland. Der Instanzbetreiber und der jeweilige Seitenbetreiber sind entsprechend ihrer tatsächlichen Verarbeitung getrennt einzuordnen.

Nach [§ 25 Abs. 1 TDDDG](https://www.gesetze-im-internet.de/ttdsg/__25.html) bedürfen das Speichern und Auslesen von Informationen auf Endgeräten grundsätzlich einer informierten Einwilligung. Die Norm setzt keine personenbezogenen Daten voraus. Absatz 2 enthält Ausnahmen für die Nachrichtenübertragung sowie für technisch erforderliche Zugriffe zur Bereitstellung eines ausdrücklich gewünschten Dienstes. Die [Datenschutzaufsicht Niedersachsen, FAQ zum TDDDG, Fragen 8–10](https://www.lfd.niedersachsen.de/faq/faq-telekommunikation-digitale-dienste-datenschutzgesetz-tdddg-206449.html), abgerufen am 12. November 2026, betont deren enge Auslegung.

Für madlink folgt daraus: Der Name „Session“, „Sicherheit“ oder „CSRF“ genügt nicht zur Begründung. Ein Cookie muss für die konkrete Funktion erforderlich sein. Eine für den Dashboard-Login benötigte Session rechtfertigt keine Session bei einem anonymen Linkklick. Ein technisch vermeidbares Framework-Cookie wird durch seine automatische Erzeugung nicht erforderlich.

Sind die Voraussetzungen einer Ausnahme erfüllt, ist für diesen Zugriff keine Cookie-Einwilligung nötig. Greift keine Ausnahme, muss die wirksame Einwilligung vor dem betreffenden Zugriff vorliegen; ein bloßer Hinweisbanner ersetzt sie nicht. Projektregel ist, unnötige Cookies zu entfernen, statt sie durch einen Banner zu rechtfertigen.

Bei personenbezogenen Daten sind zusätzlich Rechtsgrundlage, Transparenz, Datenminimierung und datenschutzfreundliche Voreinstellungen zu prüfen; maßgeblich sind insbesondere [Art. 5 Abs. 1 lit. c, Art. 6, Art. 13 und Art. 25 DSGVO](https://eur-lex.europa.eu/eli/reg/2016/679/oj?locale=de). Eine Ausnahme nach dem TDDDG ersetzt diese Prüfung nicht. Ebenso beweist cookiefreie Analytics allein weder Einwilligungsfreiheit noch die Rechtmäßigkeit der Statistik- oder UTM-Verarbeitung. Auch andere Endgerätezugriffe, etwa über Browser-Speicher, sind gesondert zu betrachten.

## 5. Prüfung bei Änderungen und Framework-Upgrades

1. Alle betroffenen Routen und Folgerequests erfassen, einschließlich GET, HEAD, POST, Weiterleitungen, Medien und Beacons. Mit `dex php artisan route:list -vv --no-interaction` die effektiven Middleware-Ketten prüfen. Öffentliche Besucherfunktionen dürfen keine Session-/CSRF-Middleware erben.
2. In den passenden Featuretests bei zustandslosen Routen `assertHeaderMissing('Set-Cookie')` ergänzen. Erfolgreiche Antworten sowie relevante Fehler und Weiterleitungen prüfen; Authentifizierungstests müssen die benötigte Session weiterhin abdecken. Ein Test nur für die Profilseite schützt den Beacon-Endpunkt nicht. Vorhandene Beispiele stehen in `tests/Feature/Legal/PublicPageLegalTest.php`, `tests/Feature/Legal/LegalOnepagerTest.php` und `tests/Feature/ThemeAssetDeliveryTest.php`; `/go`-Verhalten gehört in `tests/Feature/Analytics/LinkRedirectTrackingTest.php`.
3. In einem frischen privaten Browserkontext ohne Dashboard-Login die gesamte betroffene Anfragefolge prüfen. Für jede Antwort alle `Set-Cookie`-Header kontrollieren, auch bei 204 und 302. Nach Middleware-Änderungen müssen die Octane-Worker den aktuellen Stand geladen haben. Fehlende Browserprüfung als offen ausweisen.
4. Zusätzlich mit bereits vorhandenen Dashboard-Cookies prüfen, dass die öffentliche Funktion keinen Sitzungszustand benötigt und keine Cookies erneuert. Vorhandene Cookies im Request-Header sind von neu gesetzten Cookies im Response-Header zu unterscheiden. Den angemeldeten Dashboard-Ablauf bei Änderungen an gemeinsam verwendeter Middleware mitprüfen.
5. Browser-Speicher und eingebundene Skripte auf weitere Endgerätezugriffe prüfen. Kein `Set-Cookie`-Header allein beweist nicht, dass JavaScript, Proxy oder Drittanbieter keine Cookies bzw. anderen Speicher verwenden. Cookie-Werte nicht in Logs oder Berichte kopieren.
6. Bei jeder Ausnahme die Begründung aus Abschnitt 2 und die Datenschutzinformation prüfen. Technischer Nachweis, rechtliche Einordnung und tatsächlich geprüfte Routen/Antwortzustände getrennt dokumentieren; ein Stichprobentest ist keine Gesamtabnahme.

Die Routineprüfung darf keine realen Konten oder Berechtigungen verändern. Für Klicktests bevorzugt Featuretest-Fixtures verwenden; Live-Klicks erzeugen Statistikdaten. Ein isolierter Browser-Prüfcontainer wird nur nach den Projektvorgaben und mit der dafür nötigen Freigabe gestartet.

## 6. Lokale Test-Cookies und Cookie-Reichweite

Der zusätzliche Cookie `step16_fixes_session` stammte aus einer früheren Browser-Fixture auf einem anderen localhost-Port. Cookies sind nicht nach Ports isoliert, siehe [RFC 6265, Abschnitt 8.5](https://www.rfc-editor.org/rfc/rfc6265.html#section-8.5). Ein separater Container, Port oder Cookie-Name isoliert deshalb die Cookie-Speicherung im Browser nicht vollständig.

Für Browserprüfungen einen getrennten Browserkontext oder einen getrennten Host verwenden. Verbliebene Fixture-Cookies gezielt im Prüfkontext löschen, ohne die echte Dashboard-Session zu entfernen. Domain und Path auf den benötigten Umfang begrenzen; Cookie-Path ist keine vollständige Sicherheitsgrenze. Auf einem gemeinsamen Host kann der Browser Dashboard-Cookies auch an öffentliche Routen mitsenden. Die öffentliche Route darf sie deshalb weder benötigen noch als Besucherkennung verwenden.

## 7. Nachweisgrenze dieses Eintrags

Nach der Verlagerung von `/go` zeigte die aufgelöste Middleware für GET und POST nur `SubstituteBindings`. Die bestehenden Trackingtests bestanden mit 23 Tests und 82 Assertions. Das belegt die Routing-Zuordnung und das bisher getestete Trackingverhalten; es ersetzt weder explizite Cookie-Regressionstests für `/go` noch eine aktuelle Browserprüfung aller öffentlichen Routen.
