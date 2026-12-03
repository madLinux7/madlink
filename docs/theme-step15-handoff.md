# Schritt 15: TOML-/Commit-Übergabe

**Aktueller Status, 2026-10-27: abgeschlossen.** Die historischen offenen Zwischenstände weiter unten sind durch die finale Abnahme in `CHECKLIST__BEFORE_RELEASE.md` abgelöst. Schritt 16/17 werden erst auf neuen Nutzerauftrag begonnen.

Stand: 2026-10-22. Der bisherige Auftrag zur Veröffentlichung von Theme-Release-Paketen ist abgelöst. Es werden weder neue Tags noch Release-Pakete benötigt. Bestehende veröffentlichte Tags bleiben unverändert.

Die drei offiziellen Theme-Repositories wurden separat lokal auf Integer-Version `1` committet. Ihre vollständigen Commits stehen in `tests/Fixtures/official-themes.lock.json` und im vorbereiteten `builtin.toml`. Lokale Themes und frühere Integrationstest-Fixtures sind unter `/tmp/madlink-toml-backup/` gesichert. Nutzerdaten und Seitenzuordnungen bleiben erhalten.

Der Katalog enthält `builtin.toml` und `community.toml`; Autoren ändern ausschließlich ihren Eintrag mit Name, Repository-URL und Integer-Version/Commit-Paaren. Technische Prüfungen liegen im Core unter `docker/theme-checker/`. Referenzdaten stammen aus dem commitgebundenen Git-Inventar; Autoren führen keine Prüfsummen oder separaten Reviewdateien. Quell-/Browserabnahme wird direkt am PR festgehalten, menschliche Freigabe erfolgt durch bewussten Maintainer-Merge.

## Reihenfolge für die Veröffentlichung

1. Der Nutzer pusht das aus dem getesteten Core-Commit gebaute Checker-Image. Der konkrete Tag wird nach dem lokalen Build übergeben.
2. Nach Bestätigung den echten Registry-Digest und die öffentliche Abrufbarkeit prüfen. `checker-image.txt` ist nach erfolgreichem anonymem Pull und Abgleich von Image-ID/Quellcommit auf `sha256:1498981fca66c3baa9c68a264aa42b56ec8ba91793efff12ba7fc625eb49dde9` gesetzt.
3. Neue Hauptbranch-Commits der drei Theme-Repositories durch den Nutzer pushen, keine Tags ändern. Danach echte GitHub-Commitarchive gegen die Inventare prüfen.
4. Den Katalog-Commit mit bestätigtem Digest zum Push übergeben. Hauptbranchschutz mit `docker/theme-checker/catalog-protection.json` einrichten und nachweisen. Ein echter Einreichungs-PR muss Historien-, Quell- und isolierte Browserchecks durchlaufen; Maintainer dokumentieren die menschliche Abnahme am PR und mergen bewusst.
5. Erst anschließend echten Katalogabruf, leeren/einzeln fehlenden Themebestand, Offline-Start und Verified abnehmen. Core bleibt bis zur fertigen Release-Checkliste und ausdrücklicher Freigabe lokal.

Vor jedem benötigten Git-/Image-Push hält der Agent an und übergibt konkrete Nutzerbefehle. T08/T09/T11/T12/T18 und Schritt 15 bleiben bis zur Online-Abnahme offen. Installation älterer Versionen über die Verwaltung gehört zu Schritt 16; Update-Anwendung zu Schritt 17.

## Aktueller Nachweis und nächster Nutzer-Push

Image, drei Theme-Commits und Katalog sind veröffentlicht und geprüft. Der Nutzer hat den Katalog vor dem Erstpush auf den Initialcommit `913996a91c8a5792db48eaeaae801e00a011b9fb` zusammengefasst; TOML und Checkerpin entsprechen dem abgenommenen Stand. Das aktive GitHub-Ruleset `25660095` erzwingt PR, aufgelöste Threads und `theme-package-checks`; Force-Push und Löschen sind gesperrt, ohne Bypass-Akteure.

Echter Core-Katalogabruf, Installation aller drei Themes aus leerem Testbestand und Verified erfolgreich. Offline-Start, Erhalt des tatsächlichen Prüfzeitpunkts bei Abruffehlern, Entzug von Verified bei zusätzlichen Dateien und Startabbruch unter Erhalt defekter Bestandsdateien nachgewiesen. Bericht: `storage/framework/testing/catalog-online/report.json` (ignoriertes lokales Artefakt). Das Dashboard zeigt die drei bestehenden Themes als Verified, geprüft am 22.10.2026 um 19:34; keine Seitenzuordnung oder Designwerte geändert.

Für die echte PR-CI sind zwei isolierte lokale Testbranches vorbereitet. Der Artisan-generierte Kandidat `catalog-acceptance` liegt ausschließlich auf dem Testbranch des Humilis-Repositories, nicht auf dessen Hauptbranch. Theme-Commit `96f0290cf470e2aaaac2010eca267f9d656ec411`; Katalog-Testcommit `15af7cf`. Lokaler TOML-/Historiencheck und Paketprüfung im veröffentlichten isolierten Checker bestanden; Renderbilder unter `/tmp/madlink-catalog-acceptance-report/`.

Der Nutzer hat beide Testbranches gepusht. Draft-PR https://github.com/madLinux7/madlink-themes/pull/1 bestand den echten CI-Lauf 39952231102 einschließlich Commit-Download, Quellprüfung und isoliertem Rendering. Artefakte und Git-Dateihashes wurden geprüft; die Agentenabnahme steht am PR. Nicht gemergt; menschliche Abschlussabnahme bleibt offen.

## Dateibeschränkung und negative Smoke-Tests (2026-10-23)

Auf Nutzerauftrag erlaubt der aktive Workflow ausschließlich Änderungen an `community.toml`. Der neue Schritt läuft vor dem Image-Download, prüft den exakten PR-Head und vergleicht die Änderungen ab gemeinsamer Git-Basis mit NUL-getrennten Dateinamen. Kandidatendateien werden nicht ausgecheckt oder ausgeführt. Keine Maintainer-Ausnahme: Auch spätere Wartungs-PRs für andere Dateien scheitern an dieser Regel.

Lokal: sechs Katalogtests erfolgreich, einschließlich unbekannter Felder auf Wurzel-, Theme- und Versionsebene. Der echte Workflow-Schritt wurde zusätzlich gegen elf isolierte Git-Szenarien geprüft (zulässige Änderung, verbotene Dateien/Umbenennung/Löschung/Workflow, ungewöhnlicher Dateiname, veralteter Head, weitergelaufene Basis und leerer Diff). Aufruf aus dem Core:

```sh
python3 -m unittest discover -s docker/theme-checker -p 'test_catalog.py' -v
python3 docker/theme-checker/check_catalog_workflow.py /tmp/madlink-community-only-prs/.github/workflows/check.yml
```

Die Workflow-Korrektur wurde als PR #2 vom Nutzer gemergt; auf `main` aktiv seit Commit `f5d6463eb5b79e3f6c98389415dcb08711ffcfdc`. Auf ausdrückliche Nutzerfreigabe wurden verpflichtende Fremd-, Codeowner-, Last-Push- und zusätzliche Freigaben für nicht zugeordnete Änderungen deaktiviert. PR-Pflicht, erforderlicher erfolgreicher Check mit aktueller Basis, Thread-Auflösung, Force-Push-/Löschschutz und fehlende Bypass-Akteure bleiben bestehen.

Beide negativen Testbranches wurden vom Nutzer gepusht und als Draft-PRs eingereicht. Echte CI-Ergebnisse anhand der Jobschritte und Logs bestätigt:

- [PR #3](https://github.com/madLinux7/madlink-themes/pull/3), Commit `bd685485afccbd6f8c12e6472af2ab9e5ef6c5c0`: ausschließlich README.md geändert. [Lauf 39983560936](https://github.com/madLinux7/madlink-themes/actions/runs/39983560936) scheitert bei `Allow only community.toml changes` mit `Only community.toml may be changed in a catalog PR.` Image-Download, Katalog- und Paketprüfung übersprungen.
- [PR #4](https://github.com/madLinux7/madlink-themes/pull/4), Commit `371375a7dad087c0ca08d54105ba17066308415a`: ausschließlich community.toml mit unerlaubtem Theme-Feld `unexpected` geändert. [Lauf 39983563984](https://github.com/madLinux7/madlink-themes/actions/runs/39983563984) besteht Dateiprüfung und Image-Download, scheitert bei `Validate candidate data and full base history` mit `ValueError: Invalid theme fields`. Isoliertes Rendering übersprungen.

Die erwarteten Ablehnungen sind damit online nachgewiesen. Beide Test-PRs bleiben Drafts und wurden nicht gemergt oder geschlossen; keine Branches gelöscht. Schritt 15 bleibt bis zur vollständigen menschlichen Abschlussabnahme offen. Core weiterhin nicht pushen.

- **2026-10-23 — Positiver PR-Test mit aktiver Dateibeschränkung bestanden:** PR #1 erneut geöffnet; finaler Lauf [39986038391](https://github.com/madLinux7/madlink-themes/actions/runs/39986038391) verwendet nachweislich Basis `f5d6463eb5b79e3f6c98389415dcb08711ffcfdc`. Dateigate, Digest-Download, Katalog/Historie, konkreter Commit-Download sowie isolierte Quell-/Browserchecks erfolgreich. Sechs SHA256- und Git-Blob-Hashes gegen Theme-Commit `96f0290cf470e2aaaac2010eca267f9d656ec411` abgeglichen; acht PNG und vier HTML vorhanden, DE öffentlich 390px visuell unauffällig. Artefakte lokal unter `/tmp/madlink-positive-final/`. Vorlauf 39985804758 war ebenfalls grün, enthielt jedoch noch den alten Basis-SHA im Ereignis und ist nicht der finale Nachweis. PR #1 bleibt Draft, kein Merge oder Aufräumen. Menschliche Abschlussabnahme separat; Schritt 15 bleibt offen.

- **2026-10-23 — Abschlussvorbereitung / Test-PRs geschlossen:** Positive und negative technische CI-Nachweise abgeglichen. PRs #1, #3 und #4 ohne Merge geschlossen, nur Workflow-PR #2 ist gemergt. Schutzregelvorlage im Core an ausdrücklich freigegebenen Solo-Maintainer-Ablauf angepasst und sämtliche konfigurierten Parameter gegen aktives Ruleset 25660095 geprüft. Keine Remote-Branches gelöscht; Löschung der drei Katalog-Testbranches und des Humilis-Testbranches als Nutzer-Push übergeben. Kein Testkandidat im Hauptbranch, keine Core-Veröffentlichung. Menschliche Gesamt-/Quell-/Browserabnahme weiterhin separat; Schritt 15 nicht pauschal abgehakt.

- **2026-10-23 — Remote-Testbranches bereinigt:** Nutzer hat alle drei Katalog-Testbranches und den Humilis-Testbranch gelöscht. Nach vorübergehendem GitHub-Serverfehler bei der Katalog-Sammellöschung waren Einzelversuche erfolgreich; abschließende GitHub-Abfrage bestätigt in beiden Repositories ausschließlich `main`. Test-PRs/CI-Nachweise bleiben erhalten. Lokale Testbranches und Artefakte nicht gelöscht. Menschliche Abschlussabnahme bleibt separat; Core unveröffentlicht.

## Aktueller Stand nach Checker-Veröffentlichung (2026-10-23)

Auf ausdrücklichen Nutzerauftrag ist der Checker aus Core-Commit `8a644f90c2e3a27b7bc519849ec0420c8452c963` jetzt in GHCR veröffentlicht und im Katalog per Digest `sha256:2b87b03276575b22b06b774023bab1c5b88556fb0f1f56812200315690f9d994` aktiv. Anonymen Registry-Manifestabruf, dessen SHA-256 sowie Gleichheit der Image-Konfiguration mit dem lokal geprüften Image bestätigt. Elf Python-Katalogtests unter diesem veröffentlichten Digest erfolgreich. Isolierte positive Pakete für Codeberg und GitLab mit jeweils acht Renderbildern und übereinstimmenden Git-Blob-Inventaren unter `/tmp/madlink-provider-checker-smoke/`; Live-Transportnachweise unter `/tmp/madlink-provider-live-smoke.json`.

Der Nutzer hat das Katalog-Repository auf Initialcommit `7e738ad` neu aufgesetzt und die README fertiggestellt. Dabei fehlte die alte PR-Dateiprüfung; deren Wiederherstellung wurde ausdrücklich bestätigt. Katalog-Commit `4094ac1a9b43aee143f4c19d7bc6305447ec67f2` veröffentlicht ausschließlich neuen Checker-Pin und wiederhergestellten Dateigate. Remote-Stand und Dateien nach Push bytegenau geprüft; elf Dateigate-Szenarien erfolgreich. Keine README-/PR-Vorlagen- oder Katalogeintragsänderung durch diesen Veröffentlichungscommit.

Der Nutzer verlangt eigene direkte Pushes: Ruleset `25660095` hat deshalb dauerhaft `RepositoryRole` 5 (Repository-Admins) mit `bypass_mode: always`. Der tatsächliche direkte Katalog-Push bestätigt diesen Bypass. Alle anderen Regeln bleiben unverändert. Die PR-Dateiprüfung gilt für PRs und beschränkt diese weiterhin auf `community.toml`; Admin-Pushes starten den PR-only-Workflow nicht. Frühere Aussagen über fehlende Bypass-Akteure und zwingende Maintainer-PRs sind überholt. Die historischen Test-PRs belegen den damaligen Stand; kein neuer CI-Lauf oder neue Test-PRs durch den Digest-Push. Core bleibt unveröffentlicht, menschliche Abschlussabnahme und Schritt 15 bleiben offen.

## Finale Abnahme und Übergabe (2026-10-27)

Die fünf gemeinsam durchgegangenen Abnahmepunkte sind abgeschlossen. Zuletzt aktive Schutzregeln, Admin-Bypass, entfernte Remote-Testbranches, erhaltene ungemergte PRs und die drei maßgeblichen CI-Läufe erneut gelesen. Elf lokale Git-Szenarien gegen den aktuellen Remote-Dateigate erfolgreich. Keine weiteren Abschlussbefunde für Schritt 15.

Die ursprünglichen acht CI-Bilder, vier HTML-Dateien und der Bericht aus Lauf `39986038391`, alle sechs hashgeprüften Quelldateien des Testcommits `96f0290cf470e2aaaac2010eca267f9d656ec411` sowie aktuelle PR-/CI-/Branch-/Regel-Metadaten liegen zusätzlich im geprüften lokalen ZIP `storage/framework/testing/step15-final-evidence/step15-acceptance.zip` samt `.sha256`. Das schützt den lokalen Nachweis vor Ablauf der 14-tägigen GitHub-Artefaktfrist; das ZIP ist gitignoriert, kein veröffentlichtes Releaseartefakt.

T08/T09/T11/T12 sind erledigt. Das T18-Backend ist abgenommen; seine sichtbare Darstellung bleibt in Schritt 16 offen. Ausdrückliche Nutzerentscheidung: Verified-Status und tatsächlicher letzter erfolgreicher Katalog-Prüfzeitpunkt ausschließlich auf der Theme-Katalog-Seite im Marketplace, keine zusätzlichen Details auf den neuen Auswahlkacheln aus `7c1ae4d`. Installation/Deinstallation über die Verwaltung, globale Rechte/Workerintegration und Update-Anwendung gehören weiterhin in Schritt 16/17. Kein Core-Push und kein automatischer Beginn des Folgeschritts.
