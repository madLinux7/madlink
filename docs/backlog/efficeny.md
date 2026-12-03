# Backlog: Effizienz

Zurückgestellte Punkte aus der Sicherheits- und Datenschutzprüfung vom 2026-12-01 (Schritt 20). Die vollständigen Befunde stehen in `PLANS/v0.1-release.md`, Abschnitt „Schritt 20 — Befunde“. Geprüfter Stand: `ba67975`.

## B03 — Jeder öffentliche Seitenaufruf hält eine instanzweite exklusive Sperre

**Einstufung:** mittel (S07). **Status:** zurückgestellt am 2026-12-01.

**Sachverhalt**

- `PageViewController::show` (`app/Http/Controllers/PageViewController.php:31`) und `PageViewDataService` (`:47`) rendern innerhalb von `ThemeStorage::locked`.
- Die Sperre ist ein `flock(LOCK_EX)` auf eine einzige Datei, mit 1 ms Abfrageintervall und 120 s Wartezeit (`app/Theming/Distribution/ThemeStorage.php:47-84`). `LOCK_SH` kommt im Code nicht vor.
- Dieselbe Sperre nehmen Theme-Assets, Vorschau und Theme-Verwaltung. Die Instanz rendert damit unabhängig von der Workerzahl immer nur eine öffentliche Seite gleichzeitig.
- Innerhalb der Sperre wird das CSS der Seite und jedes Links bei jedem Aufruf neu geparst (`app/Services/PageViewDataService.php:171`, `app/Theming/Rendering/DisplayDataFactory.php:97`).
- Gemessen im Entwicklungscontainer: 100 Links mit je 9.990 Zeichen gültigem CSS kosten 1,88 s Parserzeit pro Aufruf.

**Folge**

Ein Autor bereitet eine solche Seite vor; danach genügt ein anonymer Aufrufer. Wenige Aufrufe pro Sekunde auf diese Seite lassen die öffentlichen Seiten und Vorschauen aller Konten warten. Wartende Anfragen belegen je einen Worker und fragen die Sperre tausendmal pro Sekunde ab.

**Ansatz**

- Bereinigtes CSS beim Speichern ablegen, statt es bei jedem Aufruf zu parsen.
- Für Leser eine geteilte Sperre (`LOCK_SH`) verwenden; nur Installation, Update und Deinstallation von Themes sperren exklusiv.

**Vor der Umsetzung offen**

- Lastmessung am Produktionsimage. KTD4 in der Planung zu Schritt 17 verlangt eine Messung der Wartezeiten; ein Messergebnis ist nicht dokumentiert.
- Der Fixing-Plan zu Schritt 20 (`PLANS/step_20_fix.md`) ändert `CssSanitizer`. Wird bereinigtes CSS später beim Speichern abgelegt, muss der gespeicherte Bestand nach jeder Verschärfung des Sanitizers neu bereinigt werden.
