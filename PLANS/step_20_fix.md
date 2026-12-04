---
title: Schritt 20 Sicherheitskorrekturen - Plan
type: fix
date: 2026-12-01
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-plan-bootstrap
execution: code
---

# Schritt 20 Sicherheitskorrekturen - Plan

## Goal Capsule

- **Objective:** Besucher einer madlink-Seite kontaktieren keinen fremden Server, den ein Seitenautor gewählt hat. Die Anmeldung verrät nicht, ob eine Adresse registriert ist. Mitarbeiter sehen und ändern an einer Seite nur, was ihre Rechte hergeben. Die mitgelieferte Betriebskonfiguration speichert keine Besucher-IP, und die Länderzuordnung arbeitet mit einer aktuellen Datenbank.
- **Authority:** Bei Widerspruch gilt diese Reihenfolge: Entscheidungen des Nutzers vom 2026-12-01 (Key Decisions), dann `CLAUDE.md`, dann dieser Plan, dann die Befundtexte in `PLANS/v0.1-release.md`.
- **Execution profile:** eine Änderungsserie auf `main`, eine Einheit je Commit, kein Pull-Request-Schnitt. Commit und Push nur auf Anweisung des Nutzers.
- **Stop conditions:** Stoppen und nachfragen, wenn eine Korrektur eine Key Decision verletzen müsste, wenn eine öffentliche Route dadurch ein `Set-Cookie` senden würde, oder wenn ein Schritt echte Konten, Rechte oder gespeicherte Rechtstexte der lokalen Installation ändern würde.
- **Finishing:** Die Checklistenpunkte S01–S07 und L09 schließt der Nutzer nach eigener Abnahme. Dieser Plan setzt keine Checkbox.

---

## Product Contract

### Summary

Der Plan behebt zehn Befunde der Sicherheits- und Datenschutzprüfung vom 2026-12-01 und ergänzt die Aktualisierung der GeoIP-Datenbank. Er schließt drei Wege zu fremden Servern (CSS, Markdown, Favicon-Pfad), vereinheitlicht die Antwort auf fehlgeschlagene Anmeldungen, zieht vier Rechtegrenzen nach und setzt Logkonzept und Browser-Sicherheitsheader in den mitgelieferten Konfigurationen um.

### Problem Frame

Die Prüfung von Stand `ba67975` ergab 21 Befunde. Der Nutzer hat sie am 2026-12-01 eingeordnet: Zehn werden jetzt behoben, acht stehen im Backlog unter `docs/backlog/`, drei sind so beabsichtigt oder akzeptiert.

Die zehn Befunde verletzen Zusagen, die madlink öffentlich macht oder in der Release-Checkliste festhält:

- „Kein ungeplanter Browserkontakt zu Dritten“: Ein CSS-Escape wie `\75rl(` umgeht das `url()`-Verbot (B01), Markdown-Rechtstexte binden fremde Bilder ein (B02).
- „Upload bleibt ohne Medien-Schreibrecht verboten“ (S01): Der Metadatenabruf für Links legt mit bloßem Leserecht dauerhafte Medien an (B05), und Leserecht genügt, um Bilder einer Seite zu ersetzen oder zu lösen (B17).
- „Keine IP-Speicherung über die gesamte Kette“ (S04): Die Nginx-Vorlage protokolliert jede Besucher-IP (B08).
- „CSP und weitere Browserheader abstimmen“ (S06): HTML-Antworten tragen keine davon (B09).

Dazu kommen die Auskunft über registrierte Adressen an der Anmeldung (B11), der ungeprüfte Hostname im Favicon-Cachepfad (B13), der ungeschützte Lesezugriff auf die rechtliche Infrastruktur (B14) und die Vorschau, die jede Freigabe öffnet (B16). Die GeoIP-Datenbank wird nur beim ersten Start geladen und altert danach.

### Key Decisions

- **Die Vorschau setzt ein Leserecht auf Inhalt oder Medien der Seite voraus.** Wer einen Teil der Seite pflegt, muss das Ergebnis sehen können; eine Teilvorschau wäre deutlich aufwendiger. (session-settled: user-directed — chosen over „nur Inhaltsrechte“, „alle Inhaltsrechte zugleich“ und „Teilvorschau je Bereich“: Medien-Bearbeiter sollen weiter sehen, wo ihre Bilder landen.) Governs R7, R8.
- **Medien-Leserecht ändert nichts an der Seite.** (session-settled: user-directed — chosen over „nur das Lösen sperren“: Ein Ersetzen löst das bisherige Bild ebenfalls von der Seite.) Governs R9, R11.
- **Die kontoweite Medienbibliothek bleibt für Mitarbeiter mit Medien-Leserecht sichtbar.** (session-settled: user-approved — chosen over eine Begrenzung auf Dateien freigegebener Seiten: D05 beschreibt gemeinsame Medien je Konto.) Governs R10.
- **Die rechtliche Infrastruktur liest nur, wer sie bearbeiten darf.** (session-settled: user-directed — chosen over den bisherigen Lesezugriff aller angemeldeten Nutzer ohne `evidence_notes`: Nicht konfigurierte Kategorien erscheinen in keiner Datenschutzerklärung und gehen andere Nutzer nichts an.) Governs R6.
- **Eine Anmeldung ist erfolgreich oder nicht.** (session-settled: user-directed — chosen over die kleinere Korrektur nur an Limit und Hash-Vergleich: Auch Antworttext und Sonderfälle wie deaktivierte Konten sollen nichts verraten.) Governs R4, R5.
- **Die GeoIP-Datenbank wird beim Container-Start und täglich um 03:00 Uhr auf Aktualität geprüft.** (session-settled: user-directed — chosen over den Abruf nur beim ersten Start.) Governs R13.
- **B05, B08 und B09 gehören in diesen Plan.** (session-settled: user-directed — chosen over einen Eintrag in `docs/backlog/security.md`.) Governs R12, R15–R19.

### Requirements

**Kein Kontakt zu fremden Servern**

- R1. Benutzerdefiniertes CSS einer Seite oder eines Links löst in keinem Browser einen Abruf von einem fremden Server aus, auch nicht über CSS-Escapes oder Steuerzeichen. Das gilt beim Speichern und für bereits gespeichertes CSS beim Rendern. (B01)
- R2. Rechtstexte aus Markdown enthalten keine Bilder. Das gilt für die öffentliche Ausgabe, die Rechtstext-Vorschau im Dashboard, die Editor-Vorschau und für bereits gespeicherte Texte. (B02)
- R3. Der Favicon-Cachepfad und die Favicon-Abfrage entstehen nur aus einem gültigen Hostnamen. Bei jedem anderen Wert gibt es kein Favicon, keinen Abruf und keine Datei. (B13)

**Anmeldung**

- R4. Eine fehlgeschlagene Anmeldung liefert dieselbe Antwort (Status, Text, Fehlerfelder, Limit-Header), gleich ob die Adresse unbekannt ist, das Passwort falsch ist, das Konto deaktiviert ist, kein Passwort hat oder sich während des Versuchs ändert. (B11)
- R5. Der Aufwand eines fehlgeschlagenen Versuchs hängt nicht davon ab, ob die Adresse registriert ist. (B11)

**Rechtegrenzen**

- R6. `GET /api/v1/legal-infrastructure` antwortet nur Nutzern mit dem globalen Recht „Rechtliche Infrastruktur → Bearbeiten“ und dem Superadmin; alle anderen erhalten 403. Die Erzeugung von Datenschutztexten und Vollständigkeitshinweisen bleibt davon unberührt. (B14)
- R7. Die Vorschau einer Seite öffnen nur Inhaber, Superadmin und Mitarbeiter mit mindestens einem Leserecht auf Profil, Design, Links, Support oder Medien dieser Seite. Das gilt für `GET /preview/{slug}` und `POST /api/v1/pages/{page}/preview/render`. (B16)
- R8. Das Dashboard zeigt den Vorschaubereich nur Nutzern, die die Vorschau nach R7 öffnen dürfen. (B16)
- R9. Profilbild, Hintergrund und Link-Thumbnail einer Seite zuweisen, ersetzen oder lösen verlangt das Medien-Schreibrecht auf dieser Seite, auf jedem Weg der API. (B17)
- R10. Das Medien-Leserecht zeigt die Medienbibliothek des Kontos und die aktuelle Belegung der Seite. (B17)
- R11. Das Dashboard bietet Zuweisen, Ersetzen und Lösen nur mit Medien-Schreibrecht an. (B17)
- R12. Ein dauerhaftes Medium entsteht nur mit Medien-Schreibrecht. Der Metadatenabruf für Links liefert ohne dieses Recht den Titel, aber kein Thumbnail. (B05)

**Betrieb**

- R13. Die Anwendung prüft beim Container-Start und täglich um 03:00 Uhr (Zeitzone aus `TIMEZONE`), ob eine neuere GeoIP-Datenbank vorliegt, und lädt nur dann. (S05, O06)
- R14. Eine fehlgeschlagene oder unvollständige GeoIP-Aktualisierung lässt die installierte Datenbank und den Container-Start unberührt.
- R15. Die mitgelieferten Proxy-Konfigurationen und Vorlagen (Nginx-Vorlage, eigenständiger Caddy, eingebetteter Caddy) schreiben keine Besucher-IP in gespeicherte Logs. (B08)
- R16. Die Betriebsanleitung beschreibt, wie Container- und Hostlogs nach 7 Tagen gelöscht werden. (B08)
- R17. HTML-Antworten der öffentlichen Seiten, der Rechtstextseiten, der Vorschau und des Dashboards tragen eine Content-Security-Policy, die Bilder, Schriften, Medien, Skripte und Verbindungen auf die eigenen Ursprünge der Instanz beschränkt und das Einbetten durch fremde Seiten untersagt. (B09)
- R18. Dieselben Antworten tragen `X-Content-Type-Options: nosniff` und über HTTPS `Strict-Transport-Security`. Die Antworten nennen keine PHP-Version mehr. (B09)
- R19. Keine Korrektur dieses Plans lässt eine öffentliche Route eine Sitzung starten oder ein `Set-Cookie` senden.

### Scope Boundaries

- B03, B04, B10, B15, B18, B19, B20 und B21 sind zurückgestellt und stehen in `docs/backlog/efficency.md`, `docs/backlog/scaling_optimization.md` und `docs/backlog/security.md`.
- B07 (Rechtstexte instanzweit) und B12 (keine erneute Anmeldung bei Kontoänderungen) sind so beabsichtigt. B06 ist akzeptiert: Favicons liegen im öffentlichen Speicher und zählen nicht gegen Kontingente.
- Die Sichtbarkeit der Medienbibliothek ändert sich nicht (R10).
- Mitarbeiter, die nur Support-Links oder nur Medien einer Seite lesen dürfen, sehen in der Vorschau weiterhin den ganzen Entwurf. Das folgt aus der Entscheidung zu R7 und gilt als akzeptierter Rest von B16.
- Die Theme-Schnittstelle (`docs/theme-contract.md`) ändert sich nicht.

Geprüft und bewusst nicht gebaut:

- **Alpine-CSP-Build.** Die Themes sind eigenständig veröffentlichte Pakete und nutzen Alpine-Ausdrücke; ein Wechsel würde die Theme-Schnittstelle ändern. Neu zu bewerten, wenn eine Lücke Markup in öffentliche Seiten einschleusen lässt.
- **CSP-Meldeendpunkt.** Er wäre ein weiterer öffentlicher, unbegrenzt beschreibbarer Endpunkt (vergleiche B04).
- **Favicons für Hostnamen mit Nicht-ASCII-Zeichen.** Solche Links speichern ohne Favicon. Neu zu bewerten, wenn Nutzer das melden.
- **Engeres Muster für Link-Adressen (`Link::URL_PATTERN`).** B13 entsteht am Favicon-Pfad und wird dort geschlossen.
- **Eigenes Entschlüsseln von CSS-Escapes.** Siehe KTD1.

#### Deferred to Follow-Up Work

- **Antwortzeit von „Passwort vergessen“.** Mit `QUEUE_CONNECTION=sync` aus `.env.production.example` wird die Mail in der Anfrage versendet. Die Mindestdauer in `PasswordRecoveryService` deckt einen langsamen Versand nicht ab. Aus dem Quelltext abgeleitet, nicht gemessen; betrifft nur Instanzen mit aktiviertem `forgot_password_feature`.
- **Anzeige von Anmeldesperren im Dashboard.** Bei 429 zeigt das Dashboard den unübersetzten Servertext `Too Many Attempts.` (`dashboard/src/stores/auth.ts`).
- **Planstand Schritt 18.** `PLANS/v0.1-release.md` beschreibt drei Infrastrukturrechte (I18-R3); der Code kennt nur `infrastructure_edit`.

### Open Questions

Keine dieser Fragen blockiert den Start.

- **Fehlerlog der Nginx-Vorlage (U10).** Der Plan verwirft das Fehlerlog des madlink-Hosts, weil jede Zeile die Besucheradresse enthält und Nginx das Format nicht ändern lässt (KTD12). Der Betreiber verliert damit Nginx-Diagnosen für diesen Host. Soll stattdessen ein Fehlerlog mit 7 Tagen Aufbewahrung bleiben, widerspricht das dem bestätigten Logkonzept und braucht eine Entscheidung des Nutzers. Unabhängig davon schreibt Nginx Verbindungsfehler vor der Hostauswahl, etwa gescheiterte TLS-Handshakes, mit Besucheradresse in das Fehlerlog des gesamten Servers. Das liegt außerhalb der Vorlage; die Anleitung nennt es und verweist auf die 7-Tage-Rotation des Hosts.
- **Bereits gespeicherte Rechtstexte (U2).** Das einmalige Neu-Rendern ändert gespeicherte Daten der lokalen Installation und braucht vor der Ausführung die Zustimmung des Nutzers.

---

## Planning Contract

### Key Technical Decisions

- KTD1. **`CssSanitizer` lehnt Backslash und Steuerzeichen in der Eingabe ab.** Der Parser und der Browser lesen Zeichenketten unterschiedlich: Der Parser liest über Zeilenenden hinweg, der Browser beendet die Zeichenkette dort. Eine Prüfung des Parser-Ergebnisses allein reicht deshalb nicht. Ohne Backslash kann `url(` nur wörtlich vorkommen, und das erkennt die bestehende Prüfung des Rohtexts. Der Preis: Schreibweisen wie `content: "\2022"` und maskierte Selektoren werden abgewiesen; das Zeichen lässt sich direkt schreiben. Verworfen: Escapes selbst entschlüsseln und dann prüfen. Das bildete die Escape-Regeln des Browsers ein zweites Mal nach, mit demselben Risiko einer Abweichung. Governs R1.
- KTD2. **Der Markdown-Konverter ersetzt Bildknoten durch ihren Alternativtext.** Das Muster steht in `app/Theming/Presentation/ThemePresentation.php` (Listener auf das geparste Dokument, `unwrap()`). Die Editor-Vorschau im Dashboard gibt für Bilder ebenfalls nur den Alternativtext aus, indem sie die Bildausgabe von `markdown-it` überschreibt. Die Bildregel abzuschalten reicht nicht: `markdown-it` liest die Eingabe dann als Ausrufezeichen mit Link auf die Bildadresse. Governs R2.
- KTD3. **Gespeichertes `legals.content_html` wird einmalig außerhalb des Lieferumfangs neu gerendert.** `CLAUDE.md` schließt Migrationspfade für Altbestände aus und sieht eine einmalige lokale Überführung vor. Governs R2.
- KTD4. **Eine Funktion leitet den Favicon-Host aus einer Adresse ab, und alle vier Stellen nutzen sie.** Sie liefert einen kleingeschriebenen Hostnamen nach dem Muster aus `RestrictedHttpFetcher::destination()` oder nichts. Betroffen sind `FaviconService`, `TemporaryAssetService::stageFavicon`, `TemporaryAssetService::faviconPath` und `PageContentSaveRequest::faviconIsAvailable`. Die Abfrage kodiert den Host als Parameterwert. Governs R3.
- KTD5. **Das Kontolimit der Anmeldung hängt an der eingegebenen Adresse, nicht am gefundenen Nutzer.** Der Schlüssel ist ein HMAC der normalisierten Eingabe; der Limiter fragt die Datenbank nicht mehr ab. Limiter und Kontosuche normalisieren die Adresse mit derselben Funktion (`EmailAddress::normalize`); heute weichen sie voneinander ab. Beide Limits (30 je Client, 5 je Adresse) gelten immer, also sind die Limit-Header für bekannte und unbekannte Adressen gleich. Governs R4.
- KTD6. **`AuthController::login` hat genau einen Ausgang für Fehlschläge.** Bei unbekannter Adresse oder fehlendem Passwort läuft ein Vergleich gegen einen Platzhalter-Hash, damit der Rechenaufwand gleich bleibt, unabhängig von der Hardware. Der Platzhalter entsteht mit den konfigurierten Hash-Kosten, nicht als fest eingetragener Wert, weil die Kosten je Umgebung abweichen (`BCRYPT_ROUNDS`). Eine Mindestdauer nach dem Muster `Timebox` in `PasswordRecoveryService` deckt den Rest ab, etwa den Audit-Eintrag, der nur bei bekannten Konten entsteht. Governs R4, R5.
- KTD7. **Die Vorschau bekommt eine eigene Policy-Fähigkeit statt einer Änderung an `view`.** `view` ist Grundprüfung für andere Fähigkeiten (`assignLegal`, `editAssignedLegal`, Seitenabruf) und bleibt, wie es ist. `PageResource` liefert das Ergebnis der neuen Fähigkeit mit den übrigen Rechten aus, damit das Dashboard die Regel nicht nachbaut. Governs R7, R8.
- KTD8. **Jeder Medienschlüssel in einer Anfrage verlangt das Medien-Schreibrecht, auch der Wert `null`.** Das ersetzt die Prüfungen auf Leserecht in `PageContentSaveRequest` (einschließlich `mediaOnlyDomain`), `PagePreviewRenderRequest` (einschließlich der Link-Änderungen in `link_delta`), beim Anlegen und Verlängern von Medien-Reservierungen und in den drei `DELETE`-Routen. Die Prüfung liegt in `authorize()` und antwortet 403; Thumbnail-Schlüssel von Links werden heute erst in der Validierung geprüft und der Wert `null` gar nicht. Eine Ausnahme bleibt: Ein Profil-Bearbeiter ohne Medien-Schreibrecht darf das Teilen-Bild (`og_image_asset_key`) weiter auf `null` setzen; diese Ausnahme ist im Code begründet und betrifft keinen der drei Plätze aus R9. Governs R9, R12.
- KTD9. **Die Übernahme eines temporären Mediums verlangt das Medien-Schreibrecht zum Zeitpunkt des Aufrufs.** Die Prüfung sitzt in `TemporaryAssetService::promoteMedia`, dem einzigen Weg zu einem dauerhaften Medium. Die Vorschau temporärer Medien braucht keine eigene Prüfung, weil ihr einziger Aufrufer hinter `PagePreviewRenderRequest` liegt (KTD8). Die Prüfung sitzt nicht im gemeinsamen `ownedMedia`, weil `consumeMedia` darüber auch Reservierungen freigibt und das nach einem Rechteentzug weiter möglich sein muss. Ein vor dem Entzug hochgeladenes Medium lässt sich danach nicht mehr dauerhaft anlegen. `LinkMetadataService` lädt das `og:image` nur für Nutzer mit Schreibrecht. Governs R12.
- KTD10. **`app:download-geoip` prüft vor dem Laden.** Es fragt die Anbieteradresse per `HEAD` ab und lädt, wenn keine Datenbank installiert ist oder die Quelle neuer ist als die installierte Datei (`Last-Modified` gegen Änderungszeit). Liefert ein Anbieter kein `Last-Modified`, vergleicht der Befehl den Baumonat der installierten Datenbank mit dem laufenden Monat. Ein `--force` lädt immer. Verworfen: eine Begleitdatei mit Versionsstand, weil die Änderungszeit der Datei dieselbe Auskunft gibt. Governs R13.
- KTD11. **Die neue Datenbank ersetzt die alte durch Umbenennen.** Der Befehl schreibt in eine temporäre Datei im selben Verzeichnis, öffnet sie probeweise als GeoIP-Datenbank und benennt sie erst dann um. Heute überschreibt er die aktive Datei, während Anfragen sie lesen. Governs R14.
- KTD12. **Logs enthalten keine Adressfelder, statt sie nachträglich zu kürzen.** Die Nginx-Vorlage schaltet in beiden Serverblöcken das Zugriffslog ab und verwirft deren Fehlerlog. Der eigenständige Caddy löscht aus seinen Logzeilen die Adressfelder der Anfrage (`remote_ip`, `remote_port`, `client_ip`) und das ganze Kopfzeilenobjekt, weil dort weitergereichte Adressen wie `X-Forwarded-For` stehen. Der eingebettete Caddy braucht nach heutigem Stand keine Änderung: Octane gibt im Produktionsbetrieb nur den Meldungstext seiner Warnungen und Fehler aus. Für die 7-Tage-Frist nennt die Anleitung den Logtreiber `journald` mit `MaxRetentionSec=7day` und `MaxFileSec=1day`, weil Dockers Treiber `local` nur nach Größe begrenzt und `journald` ohne tägliche Rotation bis zu einem Monat in der aktiven Datei hält. Beide Einstellungen gelten für das ganze Journal des Hosts. Der Standard in `docker-compose.yml` bleibt `local`, damit Hosts ohne systemd weiter starten. Governs R15, R16.
- KTD13. **Eine Middleware setzt die Header für HTML-Antworten, getrennt nach Oberfläche.** Sie ist in PHPUnit prüfbar und gilt in beiden Deployment-Formen; die Caddy-Dateien bräuchten dieselbe Regel doppelt. Sie überschreibt keine vorhandene Policy, weil Theme-Assets und Medien bereits strengere eigene tragen. Sie setzt und liest keine Cookies. Der HSTS-Wert ist `max-age=31536000` ohne `includeSubDomains` und ohne `preload`, weil madlink die übrigen Subdomains eines Betreibers nicht kennt und Browser den Wert ein Jahr behalten. Governs R17, R18, R19.
- KTD14. **Öffentliche Seiten und Vorschau erlauben `'unsafe-eval'` für Skripte, das Dashboard nicht.** Alpine wertet Ausdrücke in Theme-Vorlagen zur Laufzeit aus. Der Nutzen der Policy auf öffentlichen Seiten liegt damit in der Beschränkung von Bildern, Schriften, Medien, Verbindungen und Einbettung; das fängt B01 und B02 ein zweites Mal ab. Das Dashboard kommt ohne aus, sobald das Inline-Skript für die Darstellung aus `dashboard/index.html` in eine eigene Datei wandert. Keine Policy erlaubt `'unsafe-inline'` für Skripte. Die Vorschau lässt über `'unsafe-hashes'` genau einen Inline-Handler zu, `event.preventDefault()`: Core-Komponenten geben ihn im Vorschaumodus aus, und `ThemeContractCheck` erlaubt Themes genau diesen. Governs R17.

### High-Level Technical Design

Medienrechte nach der Korrektur (R9–R12):

| Aktion an einer Seite | Ohne jedes Medienrecht | Medien-Leserecht | Medien-Schreibrecht |
| --- | --- | --- | --- |
| Medienbibliothek des Kontos sehen | nein | ja | ja |
| Aktuelle Belegung der Seite sehen | nein | ja | ja |
| Vorhandene Datei einem Platz zuweisen oder ersetzen | nein | nein (bisher ja) | ja |
| Bild von einem Platz lösen | nein | nein (bisher ja) | ja |
| Datei hochladen oder von fremder Adresse übernehmen | nein | nein | ja |
| `og:image` aus dem Metadatenabruf übernehmen | nein | nein (bisher ja) | ja |
| Teilen-Bild als Profil-Bearbeiter entfernen | ja | ja | ja |

Header je Oberfläche (R17, R18). Die genauen Quellenlisten ergeben sich bei der Browserprüfung in U11; die Tabelle legt die Unterschiede fest.

| Oberfläche | Skripte | Einbettung durch andere Seiten | Bilder |
| --- | --- | --- | --- |
| Öffentliche Seite, Rechtstextseite, Fehlerseiten dort | eigener Ursprung, `'unsafe-eval'` | keine | eigener Ursprung, `data:` |
| Vorschau `/preview/{slug}` | eigener Ursprung, `'unsafe-eval'`, Hash für `event.preventDefault()` | nur das Dashboard | eigener Ursprung, `data:` |
| Dashboard | eigener Ursprung | keine | eigene Ursprünge, `data:`, `blob:` |
| Theme-Assets, Medien, temporäre Medien | vorhandene Policy bleibt | vorhandene Policy bleibt | vorhandene Policy bleibt |

Bei gesetztem `DASHBOARD_URL` liegen Dashboard und Vorschau auf einem anderen Host als die öffentlichen Seiten. Die Policies nennen dann beide konfigurierten Ursprünge, wo eine Oberfläche Dateien der anderen lädt.

### Assumptions

- Die nicht committeten Änderungen des Nutzers in `routes/console.php`, `config/app.php` und `docker-compose.yml` sind gewollt und bilden die Ausgangslage. U9 baut auf dem Scheduler-Stand des Arbeitsbaums auf.
- `tests/Feature/Theming/ThemeCatalogScheduleTest.php` passt nach Lektüre nicht mehr zu diesem Arbeitsbaum (erwartet minütliche Theme-Prüfung und acht Einträge). Der Test wurde für diesen Plan nicht ausgeführt.
- DB-IP und MaxMind beantworten `HEAD` mit `Last-Modified`. Das ist vor U9 an beiden Anbietern zu prüfen; welcher der beiden Vergleiche aus KTD10 je Anbieter greift, hängt davon ab.

### Risks & Dependencies

| Risiko | Folge | Umgang |
| --- | --- | --- |
| Gespeichertes CSS mit Backslash | Rendert nach U1 leer, bis der Autor es anpasst | Vor U1 den Bestand der lokalen Installation zählen (nur lesend) und dem Nutzer nennen |
| CSP blockiert etwas, das kein PHPUnit-Test sieht | Theme-Verhalten oder Dashboard-Funktion fällt aus | Browserprüfung in U11 ist Pflicht, mit Konsole ohne CSP-Verstöße |
| Kontolimit gilt jetzt auch für unbekannte Adressen | Fünf Fehlversuche je Minute sperren die Passwortanmeldung für eine beliebige Adresse | Besteht für bekannte Adressen schon heute; Passkey-Anmeldung bleibt möglich |
| Tests schreiben das alte Verhalten fest | Mehrere Tests schlagen nach U5–U8 fehl | Jede Einheit nennt die Tests, die sie umschreibt; kein Test wird ohne Ersatz entfernt |
| U7 nimmt Mitarbeitern mit Medien-Leserecht eine Funktion | Der bisherige Nur-Medien-Editor braucht Schreibrecht | Entscheidung des Nutzers; bestehende Freigaben der lokalen Installation ändert der Plan nicht |

### System-Wide Impact

- **Rechtegrenzen:** U5–U8 ändern Antworten von 200 auf 403 für Nutzer, die bisher Zugriff hatten. Betroffen sind Dashboard-Bereiche, die diese Antworten voraussetzen: Vorschaubereich, Medienauswahl, Nur-Medien-Editor und Link-Metadatenassistent.
- **Folgen der Vorschauregel:** Ein Mitarbeiter nur mit dem Recht zur Slug-Änderung sieht im Seitenmodus keinen Inhalt und keine Vorschau. Wer Rechtstexte zuordnen darf und an der Seite nur Analytics liest, verliert die Vorschau neben dem Rechtstextbereich.
- **Rechteentzug bei offenem Dashboard:** Eine Rechteänderung beendet die Sitzungen des Mitarbeiters bereits heute (`PageAccessController`, `AccountService`); der nächste Aufruf führt zur Anmeldung. Übrig bleiben vor dem Entzug hochgeladene temporäre Medien, die KTD9 beim Speichern abweist.
- **Öffentliche Routen:** U1, U2 und U11 ändern Antworten der cookielosen Gruppe. Es gilt `docs/solutions/workflow-issues/public-route-cookie-session-boundary.md`: Erfolg, Weiterleitung und Fehler ohne `Set-Cookie` prüfen.
- **Container-Start:** U9 ändert `docker/entrypoint.sh`, U10 ändert `docker/Caddyfile`, U11 ändert `docker/octane.Caddyfile` und `docker/Dockerfile`. Ein Fehler in einer dieser Dateien verhindert den Start; `tests/test-scheduler-startup.sh` prüft die Reihenfolge der Startbefehle.
- **Octane:** Nach `pnpm run build` liefern laufende Worker das alte Manifest aus (`docs/solutions/workflow-issues/octane-stale-vite-manifest-preview.md`). Vor jeder Browserprüfung die Worker neu laden.

### Sources

- Befunde: `PLANS/v0.1-release.md`, Abschnitt „Schritt 20 — Befunde der Sicherheits- und Datenschutzprüfung (2026-12-01)“, dort auch die Disposition.
- Checkliste: `CHECKLIST__BEFORE_RELEASE.md`, S01–S07 und L09; Logkonzept vom 2026-10-02 unter S04.
- Regeln für öffentliche Routen: `docs/solutions/workflow-issues/public-route-cookie-session-boundary.md`.
- Startreihenfolge des Containers: `docs/solutions/workflow-issues/pre-release-theme-catalog-rewrite.md`.

---

## Implementation Units

| Einheit | Titel | Wichtigste Dateien | Hängt ab von |
| --- | --- | --- | --- |
| U1 | CSS-Escapes und Steuerzeichen abweisen | `app/Services/CssSanitizer.php` | – |
| U2 | Bilder aus Markdown-Rechtstexten entfernen | `app/Providers/AppServiceProvider.php`, `dashboard/src/components/legal/MarkdownForm.vue` | – |
| U3 | Favicon-Host prüfen | `app/Services/FaviconService.php`, `app/Services/TemporaryAssetService.php` | – |
| U4 | Anmeldung ohne Kontoauskunft | `app/Providers/FortifyServiceProvider.php`, `app/Http/Controllers/Api/V1/AuthController.php` | – |
| U5 | Lesezugriff auf die rechtliche Infrastruktur | `app/Http/Controllers/Api/V1/LegalInfrastructureController.php` | – |
| U6 | Vorschau an Rechte binden | `app/Policies/PagePolicy.php`, `dashboard/src/components/layout/GlobalLayout.vue` | – |
| U7 | Medienbelegung nur mit Schreibrecht | `app/Http/Requests/PageContentSaveRequest.php`, `dashboard/src/stores/pageDraft.ts` | U6 |
| U8 | Dauerhafte Medien nur mit Schreibrecht | `app/Services/TemporaryAssetService.php`, `app/Services/LinkMetadataService.php` | U7 |
| U9 | GeoIP-Datenbank aktuell halten | `app/Console/Commands/app/DownloadGeoIp.php`, `docker/entrypoint.sh`, `routes/console.php` | – |
| U10 | Logs ohne Besucher-IP | `docs/deployment/host-nginx.md`, `docs/deployment/operations.md`, `docker/Caddyfile` | – |
| U11 | Browser-Sicherheitsheader | `app/Http/Middleware/`, `bootstrap/app.php`, `dashboard/index.html`, `routes/dashboard.php` | U1, U2, U6 |

### U1. CSS-Escapes und Steuerzeichen abweisen

- **Goal:** Benutzerdefiniertes CSS kann `url(` und `image-set(` nicht mehr über Escapes oder Steuerzeichen einschleusen.
- **Requirements:** R1, R19.
- **Dependencies:** keine.
- **Files:**
  - `app/Services/CssSanitizer.php`
  - `tests/Unit/Services/CssSanitizerTest.php`
  - `tests/Feature/Security/CustomCssSecurityTest.php`
- **Approach:**
  1. Die Rohprüfung beider Einstiege (`sanitizeStylesheet`, `sanitizeDeclarations`) weist Backslash und Steuerzeichen außer Tabulator, Zeilenvorschub und Wagenrücklauf ab (KTD1).
  2. `sanitizeDeclarations` prüft sein gerendertes Ergebnis erneut, wie es `sanitizeStylesheet` bereits tut.
  3. Die Speicherregeln `SafeStylesheet` und `SafeCssDeclarations` rufen den Sanitizer auf und brauchen keine eigene Änderung.
- **Patterns to follow:** Datenprovider `unsafeStylesheets` und `unsafeDeclarations` in `tests/Unit/Services/CssSanitizerTest.php`.
- **Test scenarios:**
  - Deklaration `background:\75rl("https://attacker.example/p.gif")` ergibt eine leere Zeichenkette.
  - Dieselbe Erwartung für `\000075rl(`, `u\72l(`, `\55RL(`, `\69mage-set(` und ein Escape mit folgendem Leerzeichen (`\75 rl(`).
  - Stylesheet mit Seitenvorschub in einer Attribut-Zeichenkette und maskiertem `url` in der folgenden Regel (Variante aus B01) ergibt eine leere Zeichenkette.
  - Dasselbe Stylesheet mit einem Zeilenvorschub statt des Seitenvorschubs ergibt eine leere Zeichenkette.
  - Ein gültiges, mit Tabulatoren und Zeilenumbrüchen formatiertes Stylesheet bleibt unverändert gültig.
  - Gültige Deklarationen liefern weiter die bisherige kompakte Ausgabe.
  - `content:"\2022"` wird abgewiesen; der Test hält die bewusste Einschränkung aus KTD1 fest.
  - `PATCH /pages/{page}/content` mit maskiertem Link-CSS antwortet 422.
  - Eine Seite, deren gespeichertes Link-CSS und Seiten-CSS ein maskiertes `url` enthält, rendert auf `/{slug}` und `/preview/{slug}` ohne `url(` und ohne `Set-Cookie` auf der öffentlichen Route.
- **Verification:** Die beiden Eingaben aus B01 werden beim Speichern abgewiesen und rendern aus dem Bestand leer. Der Bestand an gespeichertem CSS mit Backslash in der lokalen Installation ist gezählt und dem Nutzer genannt.

### U2. Bilder aus Markdown-Rechtstexten entfernen

- **Goal:** Kein Rechtstext lässt einen Browser ein Bild laden.
- **Requirements:** R2, R19.
- **Dependencies:** keine.
- **Files:**
  - `app/Providers/AppServiceProvider.php`
  - `app/Services/LegalService.php` (Kommentar zu `parseMarkdown` stimmt dann)
  - `dashboard/src/components/legal/MarkdownForm.vue`
  - `tests/Feature/Legal/LegalMarkdownTest.php`
  - `tests/Feature/Legal/PublicPageLegalTest.php`
- **Approach:**
  1. Der Konverter ersetzt Bildknoten durch ihren Alternativtext (KTD2).
  2. Die Editor-Vorschau überschreibt die Bildausgabe von `markdown-it` (KTD2).
  3. Die gespeicherten Texte der lokalen Installation werden nach Zustimmung des Nutzers einmalig neu gerendert (KTD3, Open Questions).
- **Patterns to follow:** `app/Theming/Presentation/ThemePresentation.php`, Listener und `unwrap()`.
- **Test scenarios:**
  - `![Logo](https://attacker.example/p.gif)` ergibt HTML ohne `<img` und mit dem Text „Logo“.
  - Ein Bild in Referenzschreibweise (`![a][b]` mit Definition) ergibt HTML ohne `<img`.
  - Ein Bild innerhalb eines Links behält den Link und dessen Text und enthält kein `<img`.
  - Rohes `<img>` in der Eingabe bleibt maskiert (bestehender Test).
  - Das Aktualisieren eines Rechtstexts rendert neu und entfernt ein zuvor gespeichertes Bild.
  - `/{slug}/tos` für einen solchen Text enthält kein `<img` und sendet kein `Set-Cookie`.
- **Verification:** Im Browser zeigt die Editor-Vorschau für ein Markdown-Bild den Alternativtext, und das Netzwerkprotokoll zeigt keinen Abruf einer fremden Adresse. In `legals.content_html` der lokalen Installation steht nach der Überführung kein `<img`.

### U3. Favicon-Host prüfen

- **Goal:** Ein Link kann weder den Favicon-Cache eines anderen Hosts überschreiben noch Dateien außerhalb von `uploads/favicons/` anlegen.
- **Requirements:** R3.
- **Dependencies:** keine.
- **Files:**
  - `app/Services/FaviconService.php`
  - `app/Services/TemporaryAssetService.php`
  - `app/Http/Requests/PageContentSaveRequest.php`
  - `tests/Unit/Services/FaviconServiceTest.php` (neu)
  - `tests/Feature/TemporaryAssetTest.php`
  - `tests/Feature/LinkImportTest.php`
- **Approach:** KTD4. Liefert die Ableitung nichts, überspringt der Aufrufer das Favicon, ohne Abruf und ohne Datei; der Link selbst speichert wie bisher.
- **Patterns to follow:** Hostnamenmuster in `RestrictedHttpFetcher::destination()`; `Http::fake` für `https://www.google.com/s2/favicons*` wie in `tests/Feature/LinkImportTest.php`.
- **Test scenarios:**
  - `https://attacker.example&domain=x\..\github.com/` liefert keinen Host; es wird nichts abgerufen und keine Datei geschrieben.
  - `https://Example.COM/pfad` liefert `example.com` und den Pfad `uploads/favicons/example.com.ico`.
  - Hosts mit `..`, Schrägstrich, Prozentkodierung, Leerzeichen oder abschließendem Punkt liefern keinen Host.
  - `http://localhost/` und eine IPv4-Adresse liefern keinen Host.
  - Ein Hostname mit Nicht-ASCII-Zeichen liefert keinen Host; der Test hält die Grenze aus den Scope Boundaries fest.
  - `fetchBatch` mit gültigen und ungültigen Adressen ruft nur die gültigen Hosts ab.
  - `POST /pages/{page}/temporary-assets/favicon` mit einer Adresse ohne gültigen Host legt keine temporäre Datei an.
  - Ein Speichern über `PATCH /pages/{page}/content` mit einem Link ohne gültigen Host speichert den Link ohne Favicon.
- **Verification:** Die Eingabe aus B13 erzeugt weder einen Abruf noch eine Datei. Alle vier Stellen aus KTD4 nutzen dieselbe Ableitung.

### U4. Anmeldung ohne Kontoauskunft

- **Goal:** Aus keiner Antwort auf einen Anmeldeversuch lässt sich ablesen, ob eine Adresse registriert ist.
- **Requirements:** R4, R5.
- **Dependencies:** keine.
- **Files:**
  - `app/Providers/FortifyServiceProvider.php`
  - `app/Http/Controllers/Api/V1/AuthController.php`
  - `tests/Feature/Security/AuthenticationThrottleTest.php`
  - `tests/Feature/Auth/AuthControllerTest.php`
- **Approach:**
  1. Der Limiter `login` bildet beide Limits ohne Datenbankabfrage (KTD5) und verträgt eine Eingabe, die keine Zeichenkette ist.
  2. `AuthController::login` führt alle Fehlschläge nach der Eingabeprüfung auf eine Antwort zusammen (KTD6). Heute gibt es drei Formen: 422 mit `errors.email`, 422 mit `errors: null` (deaktiviertes Konto, Passwortänderung während des Versuchs) und 401 aus `UserSecurityLock::run`. Die 401 wird nur in `login` umgewandelt, weil andere Aufrufer dieselbe Sperre nutzen.
  3. Audit-Einträge bleiben, wie sie sind: bei bekannten Konten mit Grund, bei unbekannten Adressen keiner.
- **Execution note:** Mit einem Test beginnen, der die vollständige Antwort für eine unbekannte und eine bekannte Adresse vergleicht, einschließlich der Limit-Header.
- **Patterns to follow:** `Timebox` in `app/Services/PasswordRecoveryService.php`; Helfer `dashboard()`, `fromClient()` und `withSessionCookie()` in `tests/Feature/Security/AuthenticationThrottleTest.php`.
- **Test scenarios:**
  - Unbekannte Adresse und bekannte Adresse mit falschem Passwort liefern denselben Status, denselben Antworttext und dieselben Werte für `X-RateLimit-Limit` und `X-RateLimit-Remaining`.
  - Der sechste Versuch innerhalb einer Minute für eine unbekannte Adresse antwortet 429, wie für eine bekannte.
  - Ein deaktiviertes Konto mit richtigem Passwort liefert dieselbe Antwort wie ein falsches Passwort, und der Audit-Eintrag mit Grund `inactive` entsteht weiter.
  - Ein Konto ohne Passwort liefert dieselbe Antwort.
  - Für eine unbekannte Adresse läuft ein Hash-Vergleich.
  - Für eine unbekannte Adresse entsteht kein Audit-Eintrag (bestehender Test).
  - `USER@Example.com` mit Leerzeichen am Ende und `user@example.com` teilen sich ein Kontolimit.
  - Das Limit für Adresse A sperrt Adresse B nicht.
  - 30 verschiedene Adressen von einem Client führen beim 31. Versuch zu 429; ein anderer Client ist nicht betroffen (bestehender Test).
  - Ein Feld `email`, das keine Zeichenkette ist, antwortet 422 aus der Eingabeprüfung.
  - Die erfolgreiche Anmeldung liefert unverändert `requires_two_factor` und den Nutzer.
- **Verification:** Die Tabelle der Unterschiede zwischen unbekannter und bekannter Adresse aus der Befundaufnahme (Limit-Header, 429-Schwelle, Hash-Aufwand, Antworttext) hat keine Zeile mehr mit zwei verschiedenen Werten; der Audit-Eintrag bleibt der einzige Unterschied und liegt unter der Mindestdauer.

### U5. Lesezugriff auf die rechtliche Infrastruktur

- **Goal:** Die Infrastrukturangaben liest nur, wer sie bearbeiten darf.
- **Requirements:** R6.
- **Dependencies:** keine.
- **Files:**
  - `app/Http/Controllers/Api/V1/LegalInfrastructureController.php`
  - `app/Http/Resources/LegalInfrastructureResource.php`
  - `app/Policies/LegalInfrastructurePolicy.php`
  - `tests/Feature/Legal/LegalInfrastructureTest.php`
- **Approach:**
  1. `show` prüft dieselbe Fähigkeit wie das Schreiben.
  2. Der Zweig der Resource für Nutzer ohne Verwaltungsrecht entfällt, ebenso eine danach unbenutzte Policy-Fähigkeit.
- **Patterns to follow:** `Gate::authorize(...)` in `app/Http/Controllers/Api/V1/LegalController.php`; `withGlobalPermissions(['infrastructure_edit' => true])` in den bestehenden Tests.
- **Test scenarios:**
  - Ein Inhaber ohne das Recht erhält 403 im API-Antwortformat.
  - Ein Mitarbeiter ohne das Recht erhält 403.
  - Ein Nutzer mit dem Recht erhält 200 mit `evidence_notes`.
  - Der Superadmin erhält 200.
  - Ohne Anmeldung antwortet die Route 401.
  - Ein Nutzer ohne das Recht erzeugt weiterhin eine Datenschutzerklärung mit den konfigurierten Infrastrukturangaben und erhält die Vollständigkeitshinweise.
  - `test_evidence_notes_are_visible_only_to_infrastructure_managers` wird umgeschrieben: Der Leser ohne Recht erhält 403.
- **Verification:** Im Dashboard bleibt die Ansicht „Rechtliche Infrastruktur“ für Berechtigte unverändert; für alle anderen ist sie schon heute per Router gesperrt (`dashboard/src/router/index.ts`).

### U6. Vorschau an Rechte binden

- **Goal:** Die Vorschau öffnet nur, wer an der Seite Inhalt oder Medien lesen darf.
- **Requirements:** R7, R8.
- **Dependencies:** keine.
- **Files:**
  - `app/Policies/PagePolicy.php`
  - `app/Http/Controllers/PreviewController.php`
  - `app/Http/Requests/PagePreviewRenderRequest.php`
  - `app/Http/Resources/PageResource.php`
  - `dashboard/src/components/layout/GlobalLayout.vue`
  - `dashboard/src/components/nav/TopBar.vue`
  - `dashboard/src/types/index.ts`
  - `tests/Feature/PreviewControllerTest.php`
  - `tests/Feature/PagePreviewRenderTest.php`
  - `tests/Feature/Security/PermissionMatrixTest.php`
- **Approach:**
  1. Eine neue Policy-Fähigkeit bildet die Regel aus R7 ab (KTD7); beide Einstiege prüfen sie statt `view`.
  2. `PageResource` liefert das Ergebnis im Rechteobjekt der Seite.
  3. Das Dashboard zeigt den geteilten Vorschaubereich und das mobile Vorschaublatt (`GlobalLayout.vue`) sowie die Vorschau-Schaltfläche der Kopfleiste (`TopBar.vue`) nur bei gesetztem Wert; der Bearbeitungsbereich nutzt dann die volle Breite. Die Live-Aktualisierung sitzt im Vorschaubereich und sendet ohne ihn keine Render-Anfragen mehr.
  4. Der Helfer `createAssignedUserWithPage()` in `PreviewControllerTest` vergibt künftig ein Leserecht, damit die sieben Tests darauf gültig bleiben.
- **Patterns to follow:** `PermissionMatrixTest::scopeMatrix` und `::access()` für Rechtematrizen; `PageAccess::hasEffectiveCapability()` als vorhandene Auswertung der Rechtezeile.
- **Test scenarios:**
  - Je ein Mitarbeiter mit genau einem Leserecht auf Profil, Design, Links, Support oder Medien erhält 200 auf beiden Einstiegen.
  - Ein Mitarbeiter nur mit Analytics-Leserecht erhält 403 auf beiden Einstiegen.
  - Ein Mitarbeiter nur mit dem Recht zur Slug-Änderung erhält 403.
  - Ein Mitarbeiter mit einer Freigabe ohne jedes Recht erhält 403.
  - Inhaber und Superadmin erhalten 200.
  - Ein Nutzer eines anderen Kontos wird wie bisher abgewiesen.
  - Die Regel gilt auch für eine veröffentlichte Seite.
  - `POST …/preview/render` mit leerem Inhalt antwortet einem Mitarbeiter nur mit Analytics-Recht mit 403.
  - `PageResource` liefert den Vorschauwert `false` für den Analytics-Mitarbeiter und `true` für den Medien-Mitarbeiter.
  - `test_any_assigned_account_can_view_the_complete_preview` wird durch die Matrix ersetzt.
- **Verification:** Im Browser sieht ein Mitarbeiter nur mit Analytics-Recht keinen Vorschaubereich, auf Desktop und bei 390 px Breite, und der Analytics-Bereich füllt die Fläche. Ein Mitarbeiter mit Links-Leserecht sieht die Vorschau wie bisher.

### U7. Medienbelegung nur mit Schreibrecht

- **Goal:** Das Medien-Leserecht ändert keinen Bildplatz einer Seite mehr.
- **Requirements:** R9, R10, R11.
- **Dependencies:** U6 (beide ändern `PagePreviewRenderRequest`).
- **Files:**
  - `app/Http/Requests/PageContentSaveRequest.php`
  - `app/Http/Requests/PagePreviewRenderRequest.php`
  - `app/Http/Controllers/Api/V1/PageController.php`
  - `app/Http/Controllers/Api/V1/LinkController.php`
  - `app/Http/Controllers/Api/V1/MediaCatalogController.php` (Verlängern und Freigeben einer Reservierung)
  - `app/Http/Requests/MediaReservationRequest.php`
  - `dashboard/src/stores/pageDraft.ts`
  - `dashboard/src/components/profile/ProfileImageUpload.vue`
  - `dashboard/src/components/design/BackgroundImageUpload.vue`
  - `dashboard/src/components/links/LinkEditorPanel.vue`
  - `dashboard/src/components/links/ThumbnailUploader.vue`
  - `dashboard/src/composables/useLinkMetadataWizard.ts`
  - `dashboard/src/components/layout/GlobalLayout.vue`
  - `dashboard/src/components/media/PageMediaEditor.vue`
  - `dashboard/src/components/media/MediaPickerDialog.vue`
  - `dashboard/src/composables/useMediaAccess.ts`
  - `tests/Feature/MediaSelectionTest.php`
  - `tests/Feature/MediaLifecycleTest.php`
  - `tests/Feature/Security/PermissionMatrixTest.php`
- **Approach:**
  1. Die Prüfungen nach KTD8 wechseln von Lese- auf Schreibrecht. Das Freigeben einer Reservierung bleibt mit Leserecht möglich.
  2. Die Ausnahme „nur Medienfelder ohne Bereichsrecht“ (`mediaOnlyDomain`) bleibt bestehen, gilt aber für das Schreibrecht.
  3. Im Dashboard hängen Auswählen, Ersetzen und Entfernen an `permissions.media.write`. Die Entfernen-Schaltflächen sind heute ohne Bedingung sichtbar und legen `null` in den Entwurf.
  4. Das Dashboard sendet Medienschlüssel nur mit Schreibrecht. Das betrifft den Entwurfsspeicher (`pageDraft.ts`) und den Link-Assistenten, der heute für jeden neuen Link `thumbnail_asset_key: null` setzt. Ein Speichern überträgt alle geänderten Bereiche zusammen; ein einziger unerlaubter Schlüssel ließe sonst das ganze Speichern mit 403 scheitern.
  5. Der Nur-Medien-Bereich zeigt mit Leserecht die Belegung ohne Bedienelemente, und die Speichern-Schaltfläche ist dort ohne Schreibrecht nicht aktiv (`GlobalLayout.vue`).
  6. Backend und Dashboard dieser Einheit werden zusammen ausgeliefert.
- **Patterns to follow:** `DisabledReasonTooltip.vue` für gesperrte Aktionen; `canWrite` in `MediaPickerDialog.vue`; `MediaSelectionTest::privateThumbnailSlot()` für Testdaten.
- **Test scenarios:**
  - Medien-Leserecht: `PATCH /pages/{page}/content` mit `image_asset_key: null` antwortet 403, ebenso mit `background_asset_key: null` und mit einem Link-Eintrag `{id, thumbnail_asset_key: null}`.
  - Medien-Leserecht: Dieselben drei Felder mit einem Reservierungsschlüssel antworten 403.
  - Medien-Leserecht: `DELETE /pages/{page}/image`, `…/background` und `…/links/{link}/thumbnail` antworten 403.
  - Medien-Leserecht: `POST /pages/{page}/media-reservations` antwortet 403.
  - Medien-Leserecht: Die Medienbibliothek des Kontos und die Medienfelder in `PageResource` bleiben lesbar.
  - Medien-Schreibrecht ohne Bereichsrechte: Zuweisen, Ersetzen und Lösen aller drei Plätze antwortet 200; der bisherige Test des Nur-Medien-Editors läuft mit Schreibrecht.
  - Profil-Bearbeiter ohne jedes Medienrecht: Speichern des Titels antwortet 200; Speichern mit `image_asset_key` antwortet 403.
  - Profil-Bearbeiter ohne jedes Medienrecht und Profil-Bearbeiter mit Medien-Leserecht: `og_image_asset_key: null` antwortet 200; ein Schlüssel dort antwortet 403.
  - Links-Bearbeiter mit Medien-Leserecht: Speichern eines Links ohne Thumbnail-Feld antwortet 200; mit `thumbnail_asset_key` antwortet 403.
  - `POST …/preview/render` mit einem Medienschlüssel antwortet bei Medien-Leserecht mit 403, auch für einen Thumbnail-Schlüssel in `link_delta`.
  - Links-Bearbeiter ohne jedes Medienrecht: Ein neuer Link ohne Thumbnail-Feld speichert mit 200 (der Weg des Link-Assistenten nach der Dashboard-Änderung).
  - Medien-Leserecht: Das Freigeben einer eigenen Reservierung antwortet weiter 200, das Verlängern 403.
  - Eine wiederholte Speicheranfrage mit demselben Idempotenzschlüssel antwortet nach Entzug des Schreibrechts mit 403, weil die Rechteprüfung vor der Wiederholungserkennung läuft.
  - Die bestehenden Tests zu Wiederholung nach Rechteentzug und zu Revisionskonflikten werden auf das Schreibrecht umgestellt und behalten ihre Aussage.
- **Verification:** Im Browser hat ein Mitarbeiter mit Medien-Leserecht an Profilbild, Hintergrund, Link-Thumbnail und im Nur-Medien-Bereich keine Schaltfläche zum Auswählen, Ersetzen oder Entfernen; ein Mitarbeiter mit Schreibrecht hat alle. Ein Links-Bearbeiter ohne Medien-Schreibrecht legt über den Link-Assistenten einen Link an und speichert ohne Fehler. Ein Profil-Bearbeiter ohne Medien-Schreibrecht schaltet die SEO-Schalter um und speichert ohne Fehler. Die Bedienelemente sind gemäß den UI-Regeln in `CLAUDE.md` mit ihren Nachbarn verglichen, auf Desktop und mobil.

### U8. Dauerhafte Medien nur mit Schreibrecht

- **Goal:** Kein Weg legt ohne Medien-Schreibrecht ein dauerhaftes Medium an.
- **Requirements:** R12.
- **Dependencies:** U7.
- **Files:**
  - `app/Services/TemporaryAssetService.php`
  - `app/Services/LinkMetadataService.php`
  - `dashboard/src/composables/useLinkMetadataWizard.ts`
  - `tests/Feature/TemporaryAssetTest.php`
  - `tests/Feature/LinkImportTest.php`
  - `tests/Feature/Security/RemoteFetchSecurityTest.php`
- **Approach:**
  1. `promoteMedia` verlangt das Schreibrecht (KTD9).
  2. `LinkMetadataService` ruft das `og:image` nur für Nutzer mit Schreibrecht ab und liefert sonst `thumbnail: null`.
  3. Der Metadatenassistent im Dashboard bietet das Thumbnail ohne Schreibrecht nicht an.
  4. Der Link-Import mit Thumbnails verlangt das Schreibrecht bereits (`ImportLinksRequest`) und bleibt unverändert.
- **Patterns to follow:** bestehende Abruf-Tests mit `Http::fake` in `tests/Feature/Security/RemoteFetchSecurityTest.php`.
- **Test scenarios:**
  - Links-Schreibrecht und Medien-Leserecht: `POST /pages/{page}/links/metadata` liefert den Titel und `thumbnail: null`; es entsteht kein temporäres Medium, und das Bild wird nicht abgerufen.
  - Links-Schreibrecht und Medien-Schreibrecht: derselbe Aufruf liefert ein Thumbnail mit Schlüssel.
  - Links-Schreibrecht ohne jedes Medienrecht: der Aufruf liefert nur den Titel.
  - Ein mit Schreibrecht hochgeladenes temporäres Medium lässt sich nach der Herabstufung auf Leserecht nicht mehr über `PATCH /pages/{page}/content` übernehmen; es entsteht kein `Media`-Eintrag.
  - Nach derselben Herabstufung lässt sich die Reservierung noch freigeben, und der Aufräumlauf entfernt das temporäre Medium.
  - Ein Link-Import mit `import_thumbnails` durch einen Nutzer ohne Medien-Schreibrecht antwortet weiterhin 403 (bestehendes Verhalten, als Regressionstest).
- **Verification:** Der Ablauf aus B05 (Metadatenabruf, dann Speichern) endet für einen Mitarbeiter mit Medien-Leserecht ohne neues Medium in der Bibliothek und ohne Belastung des Speicherkontingents.

### U9. GeoIP-Datenbank aktuell halten

- **Goal:** Die Länderzuordnung arbeitet mit einer Datenbank, die höchstens einen Tag hinter dem Anbieter liegt.
- **Requirements:** R13, R14.
- **Dependencies:** keine.
- **Files:**
  - `app/Console/Commands/app/DownloadGeoIp.php`
  - `docker/entrypoint.sh`
  - `routes/console.php`
  - `docs/deployment/operations.md`
  - `tests/Feature/GeoIpDownloadCommandTest.php` (neu)
  - `tests/Feature/Theming/ThemeCatalogScheduleTest.php`
  - `tests/test-scheduler-startup.sh`
- **Approach:**
  1. Der Befehl prüft vor dem Laden (KTD10) und ersetzt atomar (KTD11). Er protokolliert das Ergebnis, weil der Entrypoint die Ausgabe des Schedulers unterdrückt (O06).
  2. Ausgabe und Log nennen Anbieter, Ergebnis und HTTP-Status oder Fehlerklasse, aber weder die Abrufadresse noch den rohen Fehlertext. Die MaxMind-Adresse enthält den Lizenzschlüssel, und der HTTP-Client hängt sie an Verbindungsfehler an.
  3. Der Befehl bestimmt sein Zielverzeichnis über eine überschreibbare Stelle, wie `GeoIpServiceTest` es für den Datenbankpfad tut. Die Tests arbeiten in einem temporären Verzeichnis mit einer kleinen gültigen Testdatenbank. Ohne das schrieben sie in `/data/geoip` des Entwicklungscontainers und damit in die installierte Datenbank.
  4. Der Entrypoint ruft den Befehl bei jedem Start auf, nicht nur bei fehlender Datei. Ein Fehlschlag hält den Start nicht auf; der Verbindungsaufbau hat eine kurze Zeitgrenze.
  5. `routes/console.php` plant den Befehl täglich um 03:00 Uhr ohne Überlappung.
  6. `ThemeCatalogScheduleTest` wird an den Scheduler-Stand des Arbeitsbaums angepasst (neun Einträge, stündliche Theme-Prüfung, Zeitzone aus `TIMEZONE`).
- **Execution note:** Zuerst an beiden Anbietern prüfen, ob `HEAD` ein `Last-Modified` liefert (Assumptions). Erst danach den Vergleich festlegen.
- **Patterns to follow:** `themes:check-updates {--due} {--startup}` als Befehl, der beim Start und nach Plan läuft; `Http::fake`, weil `Tests\TestCase` unerwartete Abrufe blockiert.
- **Test scenarios:**
  - Ohne installierte Datenbank lädt der Befehl und legt eine gültige Datei ab.
  - Mit einer Datei, die neuer ist als die Quelle, sendet der Befehl nur die Prüfanfrage und endet erfolgreich.
  - Mit einer neueren Quelle lädt der Befehl und ersetzt die Datei.
  - Antwortet die Quelle mit 404 (Monatsdatei noch nicht veröffentlicht), bleibt die installierte Datei und der Befehl endet ohne Fehler.
  - Liefert der Download beschädigte Daten, ist die installierte Datei danach bytegleich, und der Befehl meldet einen Fehler.
  - Bei einem Netzwerkfehler bleibt die installierte Datei unverändert.
  - `--force` lädt unabhängig vom Vergleich.
  - Der Anbieter MaxMind ohne Lizenzschlüssel meldet einen Fehler und ändert nichts.
  - Mit MaxMind und gesetztem Lizenzschlüssel enthalten Ausgabe und Log nach einem Verbindungsfehler bei Prüfung oder Download den Schlüssel nicht.
  - Liefert die Prüfanfrage kein `Last-Modified`, entscheidet der Baumonat: gleicher Monat lädt nicht, älterer Monat lädt.
  - Der Scheduler enthält den Befehl täglich um 03:00 Uhr ohne Überlappung.
  - `tests/test-scheduler-startup.sh` zeigt den Befehl in der Startfolge auch bei vorhandener Datei, und der Start läuft nach einem Fehlschlag des Befehls weiter.
- **Verification:** Ein Container-Neustart mit vorhandener, aktueller Datenbank lädt nichts und startet ohne spürbare Verzögerung. Die Länderzuordnung eines öffentlichen Seitenaufrufs funktioniert direkt nach einem Austausch ohne Neuladen der Worker.

### U10. Logs ohne Besucher-IP

- **Goal:** Wer madlink nach Anleitung betreibt, speichert in keinem Log eine Besucher-IP.
- **Requirements:** R15, R16.
- **Dependencies:** keine.
- **Files:**
  - `docs/deployment/host-nginx.md`
  - `docs/deployment/host-standalone.md`
  - `docs/deployment/operations.md`
  - `docker/Caddyfile`
- **Approach:**
  1. Die Nginx-Vorlage schaltet in beiden Serverblöcken (Weiterleitung auf Port 80, Host auf Port 443) das Zugriffslog ab und verwirft das Fehlerlog (KTD12, Open Questions). Die Anleitung nennt den Grund und die Grenze beim Fehlerlog des gesamten Servers.
  2. `docker/Caddyfile` entfernt die Adressfelder und das Kopfzeilenobjekt aus seinen Logzeilen (KTD12). Ob das am Host oder am Standard-Logger in den globalen Optionen sitzen muss, zeigt die Laufzeitprüfung: Fehler des Reverse-Proxys schreibt Caddy über den Standard-Logger.
  3. `docker/octane.Caddyfile` bleibt unverändert, solange die Laufzeitprüfung bestätigt, dass die Fehlerzeilen des eingebetteten Caddy ohne Anfragefelder im Containerlog ankommen.
  4. `operations.md` erhält einen Abschnitt „Logs“: was madlink protokolliert, dass keine Besucher-IP darunter ist, dass das für den eingebetteten Caddy nur ohne `--log-level` beim Octane-Start gilt, und wie die 7-Tage-Frist mit `journald` eingehalten wird.
- **Test scenarios:** Test expectation: none -- Konfiguration und Anleitung ohne Anwendungslogik; der Nachweis ist die Laufzeitprüfung unter Verification.
- **Verification:**
  - `docker/Caddyfile` besteht die Konfigurationsprüfung von Caddy, und der Container startet.
  - Ein provozierter Fehler am eigenständigen Caddy (Anwendung gestoppt, eine Anfrage mit einem erkennbaren Testwert in `X-Forwarded-For`) erzeugt eine Logzeile, in der weder die Adresse der anfragenden Seite noch der Testwert steht. Die Adresse selbst wird in keinem Protokoll dieses Plans festgehalten.
  - Eine Anfrage mit demselben Testwert, die am eingebetteten Caddy einen Fehler auslöst, hinterlässt im Containerlog weder Adresse noch Testwert. Steht eines davon doch dort, bekommt `docker/octane.Caddyfile` dieselbe Löschung.
  - Lässt sich das Profil `standalone` lokal nicht starten, bleibt dieser Nachweis für die Betriebsabnahme in Schritt 21 offen und wird so berichtet.

### U11. Browser-Sicherheitsheader

- **Goal:** Der Browser lädt auf madlink-Seiten nur Inhalte der Instanz und lässt sie nicht von fremden Seiten einbetten.
- **Requirements:** R17, R18, R19.
- **Dependencies:** U1, U2 (die Policy ist die zweite Verteidigungslinie dahinter), U6 (Vorschau im Dashboard).
- **Files:**
  - `app/Http/Middleware/SecurityHeaders.php` (neu)
  - `bootstrap/app.php`
  - `dashboard/index.html`
  - `dashboard/public/appearance.js` (neu)
  - `routes/dashboard.php`
  - `docker/Dockerfile`
  - `docker/octane.Caddyfile`
  - `tests/Feature/Security/SecurityHeadersTest.php` (neu)
  - `tests/Feature/DashboardHostingTest.php`
- **Approach:**
  1. Die Middleware hängt an der Gruppe `public`, an `web` und an der Dashboard-Hülle und setzt die Header nach der Tabelle im High-Level Technical Design (KTD13, KTD14).
  2. Das Inline-Skript für die Darstellung zieht aus `dashboard/index.html` in eine Datei, die vor dem ersten Rendern lädt. Die Route `/dashboard-assets/{asset}` lässt heute nur `favicon.svg` und `assets/…` zu und wird um diese Datei erweitert; sonst antwortet sie am gebauten Dashboard mit 404.
  3. PHP nennt seine Version nicht mehr (`expose_php`), und der eingebettete Caddy entfernt den Header `Server`.
  4. Die Quellenlisten werden an den drei Core-Themes und am Dashboard im Browser abgestimmt, bis die Konsole keinen Verstoß meldet.
- **Execution note:** Erst die Tests für Vorhandensein und Unterschiede der Header schreiben, dann die Quellenlisten im Browser abstimmen. Vor jeder Browserprüfung nach einem Build die Octane-Worker neu laden.
- **Patterns to follow:** vorhandene Header in `app/Theming/Assets/ThemeAssetDelivery.php` und `app/Services/MediaDeliveryService.php`; Cookie-Zusicherungen in `tests/Feature/Legal/PublicPageLegalTest.php`; Host-Konfiguration in `tests/Feature/DashboardHostingTest.php`.
- **Test scenarios:**
  - Eine öffentliche Seite antwortet mit einer Policy, die fremde Ursprünge ausschließt und das Einbetten untersagt, mit `nosniff` und ohne `Set-Cookie`.
  - Dieselben Header trägt die 404-Antwort einer öffentlichen Route und eine Rechtstextseite, ebenfalls ohne `Set-Cookie`.
  - Die Vorschau erlaubt das Einbetten durch das Dashboard und durch niemanden sonst.
  - Die Dashboard-Hülle antwortet mit einer Policy ohne `'unsafe-eval'` und ohne `'unsafe-inline'` für Skripte.
  - Die Policy der Vorschau enthält den Hash für `event.preventDefault()`; die Policies der öffentlichen Seite und des Dashboards enthalten ihn nicht, und keine Policy enthält `'unsafe-inline'` für Skripte.
  - `/dashboard-assets/appearance.js` antwortet 200 mit JavaScript-Typ, auch auf einem eigenen Dashboard-Host.
  - `Strict-Transport-Security` steht nur in Antworten auf HTTPS-Anfragen und hat genau den Wert aus KTD13.
  - Die Antwort eines Theme-Assets behält ihre eigene Policy.
  - Mit gesetztem `DASHBOARD_URL` nennen die Policies von Dashboard und Vorschau die konfigurierten Ursprünge.
  - Die Weiterleitung `/go/{link}` behält `Referrer-Policy: no-referrer` und sendet kein `Set-Cookie`.
- **Verification:** Die Prüfungen von Dashboard und eingebetteter Vorschau laufen gegen das gebaute Dashboard auf `http://localhost:8080`, nach `pnpm --dir dashboard run build` und neu geladenen Workern. Der Entwicklungsserver auf Port 5174 liefert die Dashboard-Hülle selbst aus und sendet keine Policy; eine saubere Konsole dort belegt nichts. Vor jeder Bewertung ist der Header `Content-Security-Policy` an der geprüften Antwort bestätigt. Im Browser melden die Konsolen keinen CSP-Verstoß bei:
  - öffentlichen Seiten der Themes Humilis, Aviditas und Aura, mit Rechtstextblatt, QR-Code, Support-Schaltfläche und Marketing-Auswahl im strikten EU-Modus;
  - der Vorschau im Dashboard, eingebettet und mit Live-Aktualisierung;
  - dem Dashboard bei Anmeldung, Bildzuschnitt mit Upload, Medienauswahl und Rechtstext-Editor.
  Eine Testseite auf einem anderen Ursprung kann die öffentliche Seite nicht in einem `iframe` anzeigen. Die Antwort enthält kein `X-Powered-By`.

---

## Verification Contract

| Prüfung | Befehl oder Vorgehen | Gilt für |
| --- | --- | --- |
| Betroffene PHPUnit-Tests | `dex php artisan test --compact <Testdateien der Einheit>` | U1–U9, U11 |
| Gesamte PHPUnit-Suite | `dex php artisan test --compact`, nach Rückfrage beim Nutzer | Abschluss |
| PHP-Format | `vendor/bin/pint --dirty --format agent` | jede Einheit mit PHP |
| Statische Analyse | `mago lint && mago analyze` | jede Einheit mit PHP |
| Dashboard-Typen | `pnpm --dir dashboard run typecheck` | U2, U6, U7, U8, U11 |
| Dashboard-Lint | `pnpm --dir dashboard run lint` | U2, U6, U7, U8, U11 |
| Dashboard-Build | `pnpm --dir dashboard run build` | U2, U6, U7, U8, U11 |
| Blade-Format | `pnpm run format:blade:check <Dateien>` | nur bei geänderten Blade-Dateien |
| Startfolge des Containers | `bash tests/test-scheduler-startup.sh` | U9, U10, U11 |
| Browserprüfung | chrome-devtools gegen `http://localhost:8080` und `http://localhost:5174/dashboard/`; für U11 nur gegen das gebaute Dashboard auf Port 8080 | U2, U6, U7, U11 |
| Leerraumfehler | `git diff --check` | Abschluss |

Nicht ausführen: `pnpm run test:config` und die Tests unter `dashboard/tests/`. `tests/seed-container.sh` nur auf ausdrückliche Anweisung des Nutzers. `php artisan migrate:fresh` nie.

Die Browserprüfungen zu U6 und U7 brauchen Mitarbeiterkonten mit bestimmten Rechten. Solche Konten oder Rechte in der lokalen Installation anzulegen oder zu ändern, setzt die Zustimmung des Nutzers voraus. Scheitert der Browserzugriff, wird die Sichtprüfung als offen berichtet und nicht aus Build oder Quelltext abgeleitet.

---

## Definition of Done

- R1–R19 sind umgesetzt und durch die Tests und Prüfungen ihrer Einheiten belegt.
- Jeder Test, der bisheriges Verhalten festschrieb, ist umgeschrieben; keiner ist ersatzlos entfernt.
- Die betroffenen Testdateien laufen grün, Pint, Mago, Typecheck, Lint und Dashboard-Build ohne Fehler.
- Keine öffentliche Route sendet ein `Set-Cookie`; die bestehenden Zusicherungen dazu laufen unverändert grün.
- Browsernachweise zu U2, U6, U7 und U11 liegen vor oder sind mit genauem Hindernis als offen berichtet.
- Nachweise, die nur am Produktionssystem möglich sind (echte Proxy-Logs, echte Header hinter dem Proxy), sind als offen für Schritt 21 benannt.
- Verworfene Ansätze und Hilfscode aus der Umsetzung sind aus dem Diff entfernt.
- Es gibt keine Rückwärtskompatibilität für das alte Verhalten: keine Übergangsschalter, keine Migration alter Rechte, keine Tests für das abgelöste Verhalten.
- `CHECKLIST__BEFORE_RELEASE.md` ist unverändert; S01–S07 und L09 schließt der Nutzer.

| Einheit | Fertig, wenn |
| --- | --- |
| U1 | Beide Eingaben aus B01 scheitern beim Speichern und rendern aus dem Bestand leer |
| U2 | Kein Renderweg gibt für Markdown ein `<img` aus; der lokale Bestand ist nach Zustimmung überführt |
| U3 | Die Eingabe aus B13 erzeugt weder Abruf noch Datei; vier Stellen nutzen eine Ableitung |
| U4 | Unbekannte und bekannte Adresse sind an Status, Text und Headern nicht zu unterscheiden |
| U5 | Ohne das Recht antwortet die Route 403; Generatoren arbeiten weiter |
| U6 | Die Rechtematrix aus R7 ist auf beiden Einstiegen getestet; das Dashboard blendet die Vorschau passend aus |
| U7 | Medien-Leserecht ändert auf keinem API-Weg einen Bildplatz; das Dashboard bietet es nicht an |
| U8 | Der Ablauf aus B05 legt ohne Schreibrecht kein Medium an |
| U9 | Start und Tagesplan prüfen auf Aktualität; ein Fehlschlag lässt Datei und Start unberührt |
| U10 | Nginx-Vorlage und eigenständiger Caddy protokollieren keine Besucheradresse; für den eingebetteten Caddy ist das am Containerlog belegt; die 7-Tage-Frist ist beschrieben |
| U11 | Header stehen auf allen vier Oberflächen; die Konsolen melden keinen Verstoß |
