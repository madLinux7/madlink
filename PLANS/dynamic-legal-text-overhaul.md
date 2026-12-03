Die deutsche Vorlage braucht eine inhaltliche Überarbeitung. Die Betreiberhinweise sollten vollständig aus dem veröffentlichten Text verschwinden. Ihr bloßes Streichen würde allerdings an mehreren Stellen fehlende Angaben zu Rechtsgrundlagen, Zuständigkeiten und Speicherfristen zurücklassen.

Geprüft habe ich die deutsche Vorlage (resources/views/legal/privacy-template-de.blade.php), ihre dynamischen Bedingungen und die zugehörigen Datenflüsse. Dafür habe ich die Datenschutz- und Zitier-Skills sowie aktuelle Gesetzestexte und Behördenleitlinien verwendet. Dateien und englische Fassung bleiben unverändert.

1. Interne Prüf- und Ergänzungshinweise vollständig auslagern

   Neben deinen drei Beispielen betrifft das insbesondere:
   - „Unbekannt; Angaben sind noch zu ergänzen.“
   - „Die Verantwortlichkeit richtet sich nach den tatsächlichen Verarbeitungszwecken.“
   - „Weitere Zwecke, Quellen mittelbar erhobener Daten, Empfänger und gesetzliche Pflichten hängen von der tatsächlichen Nutzung ab und sind gegebenenfalls durch den Betreiber zu erläutern.“
   - Den Hinweis auf eine „allgemeine Vorschau ohne konkrete Seite“: Er gehört zur Vorschauoberfläche, außerhalb des eigentlichen Erklärungstextes.

   „Bei erfolgreicher geplanter Bereinigung“ ist ebenfalls ungeeignet: Besucher sollen erfahren, wann Daten gelöscht werden. Hinweise zur Überwachung des Bereinigungslaufs gehören ins Dashboard beziehungsweise in die Betriebsdokumentation.

   Dabei müssen die fehlenden Sachangaben ergänzt werden. Ein verschwundener Platzhalter macht einen unvollständigen Abschnitt noch nicht vollständig.
2. Geltungsbereich und Verantwortliche sauber trennen

   Die Einleitung benennt den Seitenbetreiber. Anschließend beschreibt die Vorlage pauschal Dashboardkonten, Anmeldung und Uploads. Bei unterschiedlichen Seiten- und Instanzbetreibern bleibt dadurch unklar, wer diese Daten verarbeitet und wer Anfragen dazu beantwortet.

   Meine Empfehlung: Der Text einer öffentlichen Linkseite beschreibt deren Besucher, Inhalte und Datenverarbeitung. Die Verarbeitung für Benutzerkonten und Dashboard wird dem Instanzbetreiber eindeutig zugeordnet und vorzugsweise in dessen eigener Erklärung behandelt. Ein gemeinsamer Text ist möglich, benötigt aber eine klare Zuordnung.

   Der Satz „Der Softwarename madlink bezeichnet nicht den Verantwortlichen“ kann entfallen, sobald die zuständige Person oder Organisation verständlich benannt ist. Die jetzige Formulierung erklärt die Softwarearchitektur, löst aber die Rollenfrage nicht. Fundstellen: Einleitung und Dashboardabschnitt (resources/views/legal/privacy-template-de.blade.php:23).
3. Rechtsgrundlagen verbindlich benennen

   Formulierungen wie „kann auf … beruhen“ und „muss der Betreiber … bestimmen“ lassen die entscheidende Information offen. Art. 13 verlangt die tatsächlich verwendete Rechtsgrundlage und bei berechtigten Interessen auch die verfolgten Interessen. DSGVO, Art. 13 Abs. 1 lit. c und d

   Dafür sollten Seitenauslieferung, Nutzungsstatistik, UTM-Weitergabe und gegebenenfalls Kontoverwaltung getrennt betrachtet werden. Eine Rechtsgrundlage für die notwendige Seitenauslieferung begründet nicht automatisch sämtliche Analysezwecke.

   Der Generator erhebt derzeit keine gesonderten Angaben dazu; vorhanden sind Betreiberkontakt, Datenschutzbeauftragter und ein Freitext für weitere Verarbeitung. Diese Lücke lässt sich nicht allein sprachlich schließen. Die endgültigen Aussagen brauchen ein festgelegtes Betriebsmodell oder entsprechende Betreiberangaben. Aktuelle Konfigurationsfelder (app/Http/Requests/LegalSaveRequest.php:75)
4. Statistikbeschreibung an den tatsächlichen Ablauf anpassen

   Gut belegt sind die lokale Länderbestimmung und die fehlende Speicherung von IP-Adressen in den Statistikdatensätzen. Auch eine eigens erzeugte Besucherkennung wird dort nicht gespeichert.

   Die Beschreibung „serverseitig“ ist dennoch unvollständig: Linkklicks werden zusätzlich durch JavaScript im Browser gemeldet. Dieser Klickpfad liegt in der Web-Middleware mit Sitzungsverwaltung. Das belegt keine Auswertung von Sessioncookies durch Analytics, verhindert aber eine ungeprüfte Zusage, die gesamte öffentliche Nutzung sei cookielos. Cookie-Header habe ich nicht live untersucht. Klickmeldung (resources/js/app.js:8), Klickrouten (routes/web.php:10)

   Außerdem werden übergebene UTM-Werte gespeichert und bei aktivierter Weitergabe an Zieladressen angehängt. Sie können individuelle Kennungen enthalten. Deshalb sollten wir auch künftig keine pauschale Anonymität versprechen. Der Hinweis, dass der Zielbetreiber die anschließende Verarbeitung verantwortet, erklärt noch nicht den eigenen Zweck der Weitergabe.

   Cookie-Verzicht allein beantwortet die Einwilligungsfrage nicht: Die EDSA-Leitlinien behandeln ausdrücklich URL-Tracking und weitere Endgerätezugriffe. Ob eine Ausnahme greift, ist gesondert zu beurteilen. EDSA-Leitlinien 2/2023, Rn. 40 und 49–51, § 25 TDDDG
5. Aufbewahrung präziser und verständlicher beschreiben

   Hier gibt es konkrete Unterschiede zwischen Text und Implementierung:

   | Bereich | Befund für die Überarbeitung |
   |---|---|
   | Einzelne Statistikereignisse | Werden regulär täglich für abgeschlossene Tage zusammengefasst und anschließend gelöscht. Diese Zeitangabe fehlt. |
   | Tagesstatistiken | Die konfigurierte Altersgrenze wird wöchentlich durchgesetzt. Eine exakte maximale Speicherung von nur dieser Tageszahl wäre deshalb unzutreffend. |
   | Sitzung | Der konfigurierte Wert bezeichnet die erlaubte Inaktivitätsdauer, keine feste Gesamtdauer der Anmeldung. |
   | Website-Symbole | Die 30 Tage betreffen die Cache-Aktualisierung. Danach erfolgt keine automatische Löschung. |
   | Konten, Medien und Backups | Benötigen eigene Fristen oder nachvollziehbare Löschkriterien. Der bisherige Ergänzungsauftrag liefert diese nicht. |

   Grundlage sind Aggregation (app/Console/Commands/analytics/AggregateAnalytics.php:30), Zeitplanung (routes/console.php:10), Sitzungskonfiguration (config/session.php:28) und Favicon-Cache (app/Services/FaviconService.php:29).

   Die finale Erklärung sollte konkrete Fristen oder verständliche Kriterien je Datenart nennen. Allgemeine Vorbehalte ersetzen das nicht. Transparenzleitlinien WP260 rev.01, Anhang zur Speicherdauer
6. Dashboardabschnitt ergänzen, falls er im Geltungsbereich bleibt

   Die derzeitige Darstellung beschränkt sich weitgehend auf Konto-, Sitzungs- und CSRF-Daten. Tatsächlich kommen unter anderem hinzu:
   - Lokaler Browserspeicher für Darstellung und Vorschaupräferenzen.
   - Sicherheitsprotokolle mit Kontozuordnung, Ereignis, Zeitpunkt und Metadaten.
   - Eine eigenständige Aufbewahrungsfrist für diese Sicherheitsprotokolle.

   Diese Daten unterliegen nicht einfach der genannten Sitzungsdauer. Auch die Kontolöschung bedeutet keine sofortige Entfernung sämtlicher Nachweise. Browserspeicher (dashboard/src/composables/useAppearance.ts:23), Sicherheitsprotokolle (app/Services/SecurityAuditService.php:28), Aufbewahrungskonfiguration (config/madlink.php:23)
7. Infrastruktur und Drittlandangaben lesbarer und vollständiger machen

   Die vorhandenen Kategorien bilden eine brauchbare Grundlage. Begriffe wie „Empfängerrolle“, „Drittlandstatus“ und „Transfermechanismus“ lesen sich allerdings wie Formularfelder. Im öffentlichen Text sollten sie erklären, wer welche Daten zu welchem Zweck erhält und gegebenenfalls auf welcher Grundlage Daten außerhalb des EWR verarbeitet werden.

   Bei entsprechenden Garantien gehört auch dazu, wo diese eingesehen oder wie Kopien erhalten werden können. Das wird durch die derzeitige Ausgabe nicht zuverlässig abgedeckt. DSGVO, Art. 13 Abs. 1 lit. f

   Die bestehende Ausblendung nicht verwendeter Kategorien ist sinnvoll. Eine deaktivierte zentrale Verwaltung bedeutet aber nur, dass deren Angaben nicht übernommen werden; daraus folgt keine Aussage über die tatsächlich eingesetzten Dienstleister.
8. Website-Symbole, Medien und Betroffenenrechte gezielt überarbeiten

   Beim Google-Abruf sollte die zutreffende Unterscheidung erhalten bleiben: Der Server ruft Symbole ab; dadurch wird die Besucher-IP nicht unmittelbar an Google übertragen. Die anschließende Bereitstellung aus dem eigenen Speicher lässt sich verständlicher erklären als die bisherige Cache-Angabe.

   Der Medienabschnitt beschreibt überwiegend technische Verarbeitung und Ausnahmen. Die Grenzen der Metadatenentfernung sind sachlich relevant, besonders für Uploadende. Im Erklärungstext sollten jedoch Zweck, Veröffentlichung, Empfänger und Aufbewahrung der Inhalte im Vordergrund stehen. Eine pauschale Zusage zur Entfernung sämtlicher Metadaten wäre weiterhin falsch.

   Die Rechte sind grundsätzlich vorhanden. Das Widerspruchsrecht sollte einen eigenen, klar erkennbaren Absatz erhalten; derzeit steht es mitten in einer Sammelpassage. Bei Einwilligungen sollte ergänzt werden, dass der Widerruf die Rechtmäßigkeit der vorherigen Verarbeitung nicht berührt. DSGVO, Art. 21 Abs. 4 und Art. 13 Abs. 2 lit. c

   Ergänzend fehlt eine Beschreibung der Kontaktaufnahme, soweit der Betreiber Anfragen über die angegebene E-Mail-Adresse bearbeitet. Diese Verarbeitung ist von technischen Versanddiensten der Instanz zu unterscheiden.

Für die deutsche Neufassung würde ich zuerst Geltungsbereich und Verantwortliche festlegen, anschließend die tatsächlichen Rechtsgrundlagen und Löschregeln zuordnen und daraus den Veröffentlichungstext formulieren. Die Hinweise zur Prüfung, Vervollständigung und Betriebsverantwortung werden dabei vollständig außerhalb dieses Textes geführt.