<h3 class="privacy-policy__section-title">{{ $sectionNumber }}. Konto und Dashboard</h3>
@php
    $sessionMinutes = (int) config('session.lifetime');
    $sessionLifetime = $sessionMinutes . ' ' . ($sessionMinutes === 1 ? 'Minute' : 'Minuten');
    if ($sessionMinutes >= 1440 && $sessionMinutes % 1440 === 0) {
        $sessionDays = intdiv($sessionMinutes, 1440);
        $sessionLifetime = $sessionDays . ' ' . ($sessionDays === 1 ? 'Tag' : 'Tage') . ' (' . $sessionLifetime . ')';
    }
    $resetMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');
    $auditDays = config('madlink.audit_retention_days');
@endphp
<p>Im Dashboard verwalten angemeldete Personen ihre Seiten. Dieser Abschnitt beschreibt, welche Daten der Server für
    Ihr Konto, Ihre Anmeldung und Ihre Arbeit im Dashboard verarbeitet. „Betreiber“ meint den oben genannten
    Verantwortlichen.</p>
<h4>Kontodaten</h4>
<p>Ein Konto entsteht bei der Ersteinrichtung der Website, durch eine angenommene Einladung oder dadurch, dass der
    Superadmin es anlegt. Der Superadmin ist der Hauptadministrator des Dashboards. Legt er Ihr Konto an, stammen
    Ihr Name, Ihre E-Mail-Adresse und Ihr erstes Passwort von ihm.</p>
<p>Zu Ihrem Konto speichert der Server Ihren Namen, Ihre E-Mail-Adresse und Ihr Passwort. Das Passwort liegt nur als
    Hashwert vor, nicht im Klartext. Hinzu kommen die Sprache, Ihre Rolle, bei Mitarbeiterkonten die Zuordnung zum
    Konto des Inhabers, Ihre Berechtigungen, für das Konto festgelegte Grenzwerte, der Status des Kontos und die
    Seite, die Sie zuletzt im Dashboard geöffnet haben. Der Server speichert auch, wann das Konto angelegt und
    zuletzt geändert wurde und wann eine Einladung angenommen wurde.</p>
<p>Der Server speichert außerdem, welche Seiten und hochgeladenen Dateien zu einem Konto gehören und welches Konto
    eine Datei hochgeladen hat. Daraus berechnet er, wie weit ein Konto seine Grenzwerte ausschöpft, zum Beispiel
    die Zahl der Seiten und den belegten Speicher.</p>
<p>Wenn Sie Änderungen an einer Seite speichern, hält der Server fest, welches Konto gespeichert hat und wann. Er
    löscht diese Einträge, wenn die Seite oder das Konto gelöscht wird oder die Seite den Inhaber wechselt. Eine
    automatische Löschung nach Zeitablauf ist dafür nicht eingerichtet. Wenn Sie eine Datei für eine Seite hochladen
    oder auswählen, speichert der Server zunächst einen vorläufigen Eintrag, der die Datei Ihrem Konto und der Seite
    zuordnet. Wird sie nicht mit der Seite gespeichert, läuft der Eintrag einen Tag nach der letzten Verwendung ab.
    Ein stündlicher Aufräumlauf entfernt abgelaufene Einträge.</p>
<p>Sobald Sie die Einrichtung der Zwei-Faktor-Authentifizierung beginnen, erzeugt der Server einen geheimen
    Schlüssel für Ihr Konto und speichert ihn verschlüsselt. Wenn Sie die Einrichtung bestätigen, speichert er den
    Zeitpunkt und die Wiederherstellungscodes als Hashwerte. Einen verwendeten Wiederherstellungscode löscht er. Er
    speichert außerdem, in welchem Zeitabschnitt zuletzt ein Code verwendet wurde, damit derselbe Code nicht zweimal
    gilt.</p>
<p>Für jeden Passkey speichert der Server den Namen, die Kennung und den öffentlichen Schlüssel des Passkeys. Hinzu
    kommen technische Angaben des verwendeten Geräts oder Passwortmanagers, zum Beispiel eine Modellkennung, die
    Übertragungswege und ein Zähler, sowie die Zeitpunkte der Registrierung und der letzten Verwendung. Bei der
    Registrierung übermittelt der Server Ihrem Gerät oder Passwortmanager den Namen und die E-Mail-Adresse des
    Kontos und eine pseudonyme Kennung, damit der Passkey Ihrem Konto zugeordnet werden kann.</p>
<p>Der Superadmin hat Zugriff auf Name, E-Mail-Adresse, Rolle, Status und Berechtigungen aller Konten und auf die
    Zeitpunkte der Erstellung und der letzten Änderung. Er kann auch abrufen, ob die Zwei-Faktor-Authentifizierung
    aktiv ist, wie viele Passkeys hinterlegt sind und wie weit das Konto eines Inhabers seine Grenzwerte
    ausschöpft. Inhaber eines Kontos haben Zugriff auf Name, E-Mail-Adresse, Status und Seitenrechte ihrer
    Mitarbeiterkonten.</p>
<p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO. Das berechtigte Interesse liegt darin, berechtigten Personen den
    Zugang zum Dashboard zu geben, ihre Rechte und die Nutzung des Dashboards zu verwalten und Konten vor unbefugtem
    Zugriff zu schützen.</p>
<p>Die Kontodaten bleiben gespeichert, bis das Konto gelöscht wird. Das gilt auch für ein deaktiviertes Konto.
    Konten löscht der Superadmin, Mitarbeiterkonten auch der Inhaber des zugehörigen Kontos. Das Konto des
    Superadmins kann nicht gelöscht werden. Eine automatische Löschung nach Zeitablauf ist nicht eingerichtet. Die
    Daten zur Zwei-Faktor-Authentifizierung und Ihre Passkeys bleiben gespeichert, bis Sie sie entfernen, bis der
    Superadmin sie für Ihr Konto zurücksetzt oder bis Sie Ihr Passwort per E-Mail zurücksetzen. Für das
    Sicherheitsprotokoll, für Einladungen und für Links zum Zurücksetzen des Passworts gelten die weiter unten
    genannten Fristen.</p>
<h4>Anmeldung und Sitzung</h4>
<p>Sobald Sie das Dashboard aufrufen, setzt der Server zwei Cookies. Das gilt schon für die Anmeldeseite und für die
    Seiten zum Annehmen einer Einladung und zum Zurücksetzen des Passworts.</p>
<ul>
    <li>„{{ config('session.cookie') }}“ ist das Sitzungscookie. Es enthält die verschlüsselte Kennung Ihrer
        Sitzung. Daran erkennt der Server Ihre Sitzung wieder, wenn das Dashboard eine Anfrage sendet.</li>
    <li>„XSRF-TOKEN“ enthält einen zufälligen, verschlüsselten Wert, der zu Ihrer Sitzung gehört. Das Dashboard
        sendet ihn bei seinen Anfragen an den Server mit. Bei Anfragen, die etwas ändern, prüft der Server zuerst
        die Angabe Ihres Browsers, dass die Anfrage von derselben Website stammt. Bestätigt diese Angabe die
        Herkunft nicht, prüft er stattdessen diesen Wert.</li>
</ul>
<p>In der Sitzung hält der Server fest, welches Konto angemeldet ist und wann zuletzt eine Anfrage aus der
    angemeldeten Sitzung einging. Hinzu kommen Prüfwerte, die die Sitzung absichern. Während einer Anmeldung
    speichert er dort auch Angaben zum laufenden Schritt, etwa zur Zwei-Faktor-Abfrage oder zur Anmeldung mit einem
    Passkey. Die Sitzung enthält außerdem die Adresse, die das Dashboard zuletzt beim Server abgerufen hat. Öffnen
    Sie einen Link aus einer Einladung oder zum Zurücksetzen des Passworts, ist das zunächst dieser Link.</p>
<p>
    @if (config('session.expire_on_close'))
        Das Sitzungscookie hat kein Ablaufdatum. Browser verwerfen es in der Regel, wenn Sie sie schließen. Das
        Cookie „XSRF-TOKEN“ erneuert der Server bei jeder Anfrage des Dashboards. Es läuft {{ $sessionLifetime }}
        nach der letzten Anfrage ab.
    @else
        Der Server erneuert beide Cookies bei jeder Anfrage des Dashboards. Sie laufen {{ $sessionLifetime }} nach
        der letzten Anfrage ab.
    @endif
    Geht {{ $sessionLifetime }} lang keine Anfrage aus Ihrer angemeldeten Sitzung ein, endet Ihre Anmeldung. Wenn
    Sie sich abmelden, löscht der Server die Sitzung und ersetzt beide Cookies durch neue Werte für eine nicht
    angemeldete Sitzung. Abgelaufene Sitzungen entfernt der Server bei einem späteren Aufräumlauf. Einen festen
    Zeitpunkt gibt es dafür nicht.
</p>
<p>Das Sitzungscookie ist für die Anmeldung erforderlich: Ohne es kann der Server Sie nach der Anmeldung nicht
    wiedererkennen. Das Cookie „XSRF-TOKEN“ dient dem Schutz Ihres Kontos vor gefälschten Anfragen fremder Websites.
    Rechtsgrundlage für die damit verbundene Verarbeitung personenbezogener Daten ist Art. 6 Abs. 1 lit. f DSGVO.
    Das berechtigte Interesse liegt darin, Ihre Anmeldung über mehrere Aufrufe hinweg zu erhalten und das Dashboard
    vor Missbrauch zu schützen.</p>
<h4>Einstellungen im Browser</h4>
<p>Das Dashboard speichert drei Einstellungen im Browserspeicher (localStorage) Ihres Geräts: das Erscheinungsbild
    (hell, dunkel oder Systemeinstellung), die Vorschaugröße und das Gerät, dessen Bildschirm die Vorschau
    nachbildet. Das Erscheinungsbild speichert es, wenn Sie eines auswählen. Die beiden Vorschaueinstellungen
    speichert es, sobald Sie das Dashboard nach der Anmeldung öffnen, zunächst mit der Voreinstellung. Die Einträge
    enthalten nur die jeweilige Einstellung und keine Kennung Ihres Kontos oder Ihres Geräts. Sie gelten für alle
    Konten, die das Dashboard in diesem Browser nutzen. Sie haben kein Ablaufdatum und bleiben erhalten, bis Sie
    den Browserspeicher löschen.</p>
<p>Das Dashboard liest das Erscheinungsbild bei jedem Öffnen, auch auf der Anmeldeseite, und die
    Vorschaueinstellungen nach der Anmeldung. So stellt es die Ansicht wieder her, wie sie zuletzt eingestellt war.
    Rechtsgrundlage für die damit verbundene Verarbeitung personenbezogener Daten ist Art. 6 Abs. 1 lit. f DSGVO.
    Das berechtigte Interesse liegt darin, Ihre Einstellungen im Dashboard beizubehalten.</p>
<h4>Schutz der Anmeldung</h4>
<p>Der Server begrenzt, wie oft Anmeldungen, Zwei-Faktor-Abfragen, Anmeldungen mit einem Passkey und Anfragen zum
    Zurücksetzen des Passworts innerhalb einer Minute versucht werden können. Dafür führt er getrennte Zähler: zu
    Ihrer IP-Adresse und, je nach Vorgang, zur eingegebenen E-Mail-Adresse, zur Kennung des Kontos oder zur Kennung
    der Sitzung. Als Schlüssel eines Zählers speichert er nicht die Angabe selbst, sondern einen Hashwert, den er
    mit einem geheimen Serverschlüssel berechnet. Diese Zähler enthalten also weder Ihre IP-Adresse noch Ihre
    E-Mail-Adresse. Jeder Zähler gilt eine Minute. Danach wertet der Server ihn nicht mehr aus. Aus dem
    Zwischenspeicher entfernt wird er je nach dessen Einrichtung erst später.</p>
<p>Auch weitere Vorgänge ohne Anmeldung sind so begrenzt, etwa das Öffnen und Annehmen einer Einladung. Dort
    berechnet der Server den Hashwert ohne geheimen Serverschlüssel aus Ihrer IP-Adresse. Einzelne Funktionen im
    angemeldeten Dashboard sind je Konto begrenzt. Dort dient ein Hashwert der Kontokennung als Schlüssel.</p>
<p>Der Server führt ein Sicherheitsprotokoll. Es verzeichnet erfolgreiche Anmeldungen, fehlgeschlagene
    Anmeldeversuche mit Passwort oder Zwei-Faktor-Code bei bestehenden Konten sowie Änderungen an Name,
    E-Mail-Adresse, Passwort, Zwei-Faktor-Authentifizierung, Passkeys, Einladungen, Konten, Berechtigungen und der
    Zuordnung von Seiten. Das Zurücksetzen des Passworts per E-Mail verzeichnet es nicht. Ein Eintrag enthält die Art
    des Vorgangs, den Zeitpunkt und, soweit vorhanden, die internen Kennungen des handelnden und des betroffenen
    Kontos. Hinzu kommen ergänzende Angaben, zum Beispiel die Anmeldemethode, der Grund eines Fehlschlags, die
    Namen geänderter Felder oder die Kennungen betroffener Seiten, Einladungen, Passkeys und Konten. IP-Adressen,
    Passwörter und Codes enthält das Protokoll nicht. Einsehen kann es nur der Superadmin. Er hat dabei Zugriff auf
    Name und E-Mail-Adresse der beteiligten Konten, solange diese bestehen.</p>
<p>
    @if ($auditDays !== null)
        Ein täglicher Aufräumlauf löscht Einträge des Sicherheitsprotokolls, die älter als {{ $auditDays }}
        {{ (int) $auditDays === 1 ? 'Tag' : 'Tage' }} sind.
    @else
        Für das Sicherheitsprotokoll ist keine automatische Löschung nach Alter eingerichtet.
    @endif
    Wird ein Konto gelöscht, bleiben die Einträge im Protokoll. Name und E-Mail-Adresse des gelöschten Kontos zeigt
    das Protokoll dann nicht mehr an. Seine interne Kennung kann in den ergänzenden Angaben erhalten bleiben.
</p>
<p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO. Das berechtigte Interesse liegt darin, Konten vor unbefugtem
    Zugriff zu schützen und sicherheitsrelevante Änderungen nachvollziehen zu können.</p>
<h4>Einladung und Zurücksetzen des Passworts per E-Mail</h4>
<p>Hat der Betreiber Einladungen per E-Mail aktiviert, können der Superadmin und Inhaber eines Kontos Personen
    einladen. Inhaber können nur Mitarbeiter für ihr eigenes Konto einladen. Ihre E-Mail-Adresse stammt dann von der
    Person, die Sie einlädt. Der Server speichert zur Einladung Ihre E-Mail-Adresse, die vorgesehene Rolle, die
    Sprache, das einladende Konto, bei Mitarbeitern das zugehörige Konto und die vorgesehenen Seitenrechte sowie
    die Zeitpunkte der Erstellung, des Ablaufs und eines Widerrufs.</p>
<p>Der Server sendet Ihnen eine E-Mail mit einem Link, der einen geheimen Schlüssel enthält. Zur Einladung speichert
    er von diesem Schlüssel nur einen Hashwert. Der Link ist höchstens sieben Tage gültig. Er wird früher ungültig,
    wenn Sie die Einladung annehmen oder wenn sie widerrufen oder erneut versendet wird. Wer den Link öffnet, kann
    die Angaben der Einladung abrufen, solange sie gültig ist.</p>
<p>Wenn Sie die Einladung annehmen, geben Sie Ihren Namen und ein Passwort an. Der Server legt damit Ihr Konto an,
    meldet Sie an und löscht die Einladung. Abgelaufene und widerrufene Einladungen bleiben gespeichert. Eine
    automatische Löschung ist dafür nicht eingerichtet. Zugriff darauf haben der Superadmin und der Inhaber des
    Kontos, zu dem eingeladen wurde.</p>
<p>Hat der Betreiber das Zurücksetzen des Passworts per E-Mail aktiviert und wird für Ihr aktives Konto ein Link
    angefordert, sendet der Server ihn an die E-Mail-Adresse des Kontos. Auch dieser Link enthält einen geheimen
    Schlüssel. Der Server speichert dazu Ihre E-Mail-Adresse, einen Hashwert des Schlüssels und den Zeitpunkt der
    Ausstellung. Der Link gilt höchstens {{ $resetMinutes }} {{ $resetMinutes === 1 ? 'Minute' : 'Minuten' }}. Ein
    neu ausgestellter Link ersetzt den vorherigen. Den Eintrag zu einem eingelösten Link löscht der Server sofort,
    den zu einem abgelaufenen Link bei einem Aufräumlauf, der alle 15 Minuten stattfindet.</p>
<p>Beim Zurücksetzen entfernt der Server die Zwei-Faktor-Authentifizierung und alle Passkeys des Kontos. Danach
    haben Sie in derselben Sitzung 15 Minuten Zeit, neue Anmeldefaktoren einzurichten, bevor Sie sich wieder
    anmelden. Dafür speichert der Server einen befristeten Eintrag zu Ihrem Konto. Er löscht ihn, wenn Sie die
    Einrichtung abschließen, sonst nach Ablauf bei einem stündlichen Aufräumlauf.</p>
<p>Die E-Mails versendet der Server über den E-Mail-Dienst, den der Betreiber eingerichtet hat. Dieser Dienst erhält
    dabei Ihre E-Mail-Adresse und die Nachricht mit dem Link. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO. Das
    berechtigte Interesse liegt darin, Personen zur Mitarbeit einladen zu können und Personen mit einem Konto den
    Zugang wiederzugeben.</p>
<h4>Protokolle des Servers</h4>
<p>Die Anwendung schreibt Betriebs- und Fehlermeldungen in das Protokoll des Servers. Ihre IP-Adresse nimmt sie in
    diese Einträge nicht auf. Ein Eintrag zu einem Fehler kann die interne Kennung Ihres Kontos und Angaben zum
    fehlgeschlagenen Vorgang enthalten, zum Beispiel eine Adresse (URL), die Sie im Dashboard eingegeben haben. Ob
    der Server darüber hinaus einzelne Aufrufe protokolliert und wie lange Protokolle aufbewahrt werden, richtet
    sich nach der Einrichtung des Servers. Vorgeschaltete Systeme, etwa ein Proxy oder der Hosting-Anbieter, können
    eigene Protokolle mit Ihrer IP-Adresse führen.</p>
<p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO. Das berechtigte Interesse liegt darin, Störungen zu erkennen und
    zu beheben.</p>
