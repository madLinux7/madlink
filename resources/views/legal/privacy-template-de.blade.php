@php
    $config = $config ?? ($legal->privacy_config ?? []);
    $section = 0;
    $categories = [
        'hosting' => 'Hosting',
        'database' => 'Datenbank',
        'storage' => 'Dateispeicher',
        'backups' => 'Backups',
        'mail' => 'E-Mail',
        'proxy' => 'Proxy/CDN',
        'monitoring' => 'Monitoring',
    ];
    $categories = array_filter(
        $categories,
        fn(string $key): bool => ($infrastructure[$key]['status'] ?? 'not_used') === 'configured',
        ARRAY_FILTER_USE_KEY,
    );
    $hasInfrastructure = $centralManagementEnabled && $categories !== [];
@endphp
<div class="privacy-policy">
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Verantwortlicher und Geltungsbereich</h3>
    <p>
        @if ($instance)
            Diese Datenschutzerklärung gilt für das Dashboard dieser Website: für Ihr Konto, die Anmeldung,
            Einladungen, das Zurücksetzen des Passworts und die Arbeit im Dashboard. Sie gilt auch für den Abruf der
            Rechtstexte dieser Website, zu denen diese Erklärung gehört. Für den Besuch der öffentlichen Seiten, die
            über das Dashboard veröffentlicht werden, gilt sie nicht. Darüber informiert die Datenschutzerklärung der
            jeweiligen Seite, soweit vorhanden.
        @else
            Diese Datenschutzerklärung gilt für den Besuch dieser öffentlichen Seite.
        @endif
        Verantwortlich für die Verarbeitung personenbezogener Daten ist:
    </p>
    <br>
    <p>
        <strong>{{ $legal->company }}</strong>
        <br>
        {!! nl2br(e($legal->address)) !!}
        <br>
        {{ $legal->email }}
    </p>
    @if (($config['dsb_status'] ?? 'not_appointed') === 'appointed' && filled($config['dsb_contact'] ?? null))
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Datenschutzbeauftragter</h3>
        <p>
            {!! nl2br(e($config['dsb_contact'])) !!}
        </p>
    @endif
    @if ($instance)
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Auslieferung</h3>
        <p>Der Server verarbeitet die Verbindungsdaten, die zur Auslieferung des Dashboards und der Rechtstexte dieser
            Website erforderlich sind, auf Grundlage von Art. 6 Abs. 1 lit. f DSGVO. Dazu gehören Ihre IP-Adresse,
            die aufgerufene Adresse und Angaben, die Ihr Browser mitsendet, etwa die bevorzugte Sprache. Das
            berechtigte Interesse liegt darin, Ihnen das Dashboard und die von Ihnen aufgerufenen Seiten
            bereitzustellen.</p>
    @else
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Auslieferung und Statistik</h3>
        <p>Der Server verarbeitet die zur Auslieferung dieser Seite erforderlichen Verbindungsdaten auf Grundlage von
            Art. 6 Abs. 1 lit. f DSGVO. Das berechtigte Interesse liegt darin, Ihnen die von Ihnen aufgerufene Seite
            und ihre Inhalte bereitzustellen.</p>
    @endif
    @unless ($instance)
    <h4>Seitenaufrufe und Linkklicks</h4>
    <p>Die Statistik wird auf dem Server gespeichert. Sie verwendet keine Trackingcookies, dauerhaften
        Besucherkennungen oder geräteübergreifenden Profile.</p>
    <ul>
        <li>Bei einem Seitenaufruf werden Datum und Uhrzeit sowie die aufgerufene Seite gespeichert. Hinzu kommen
            die Herkunftswebsite, soweit Ihr Browser sie übermittelt, und das Land, soweit es ermittelt werden kann.
        </li>
        <li>Bei einem Linkklick werden Datum und Uhrzeit, diese Seite und der angeklickte Link gespeichert.
            Herkunftswebsite und Land werden im Klickdatensatz nicht erfasst.</li>
    </ul>
    <p>Von der Herkunftswebsite wird der vollständige Hostname gespeichert, also beispielsweise
        „news.beispiel.de“ einschließlich der Subdomain „news“. Pfade und URL-Parameter der Herkunftsadresse werden
        nicht übernommen. Das Land wird anhand Ihrer IP-Adresse mit einer lokalen Datenbank ermittelt.
        Die IP-Adresse wird nicht in der Statistik gespeichert.</p>
    <p>Klicks auf Links dieser Seite meldet Ihr Browser an den Server. Auch Aufrufe über die Weiterleitungsadresse
        eines Links werden als Klick erfasst.</p>
    <p>Die Basisstatistik ohne Kampagnenparameter einschließlich der Länderbestimmung beruht auf
        Art. 6 Abs. 1 lit. f DSGVO. Das berechtigte Interesse besteht darin, Reichweite und Nutzung dieser Seite
        nach Herkunftswebsites und Ländern zu verstehen und die angebotenen Inhalte zu verbessern.</p>
    <h4>Kampagnenstatistik</h4>
    <p>UTM-Kampagnenparameter sind Zusätze in der aufgerufenen Internetadresse. Sie kennzeichnen die Herkunft
        eines Aufrufs für eine Kampagne. Berücksichtigt werden die mitgelieferten Angaben zu Quelle
        (utm_source), Medium (utm_medium), Kampagne (utm_campaign), Suchbegriff (utm_term) und Inhaltsvariante
        (utm_content).</p>
    @if ($strictEuCompliance)
        <p>Erst nach Ihrer Einwilligung zur Kampagnenstatistik werden diese Angaben in den Statistikdaten
            gespeichert und ausgewertet. Bei Seitenaufrufen werden sie mit der Herkunftswebsite und dem Land
            verknüpft, bei Klicks mit dieser Seite und dem angeklickten Link.
            Rechtsgrundlage ist Ihre Einwilligung nach Art. 6 Abs. 1 lit. a DSGVO. Ihr Browser liest die
            Kampagnenparameter für diese Auswertung erst nach Ihrer Einwilligung aus.
            Ohne diese Einwilligung werden Besuche und Klicks ohne die eingehenden Kampagnenangaben gezählt.</p>
        <h4>Zuordnung nach Ihrer Einwilligung</h4>
        <p>Wenn Sie die Seite mit Kampagnenparametern aufrufen, legt der Server bereits vor Ihrer Einwilligung
            eine vorübergehende Zuordnungshilfe an. Sie verweist auf diesen Seitenaufruf oder die Tagesstatistik,
            in die er eingeflossen ist. Sie enthält einen mit einem geheimen Serverschlüssel berechneten Prüfwert
            der Kampagnenangaben, aber keine Kampagnenwerte im Klartext.</p>
        <p>Die geöffnete Seite erhält dazu eine nur diesem Aufruf zugeordnete Kennung. Nach Ihrer Einwilligung
            zur Kampagnenstatistik sendet Ihr Browser diese Kennung zusammen mit den Kampagnenangaben an den Server.
            So können die Angaben dem bereits gezählten Aufruf einmalig hinzugefügt werden. Die Kennung wird nicht
            an Linkziele weitergegeben oder dauerhaft im Browser gespeichert.</p>
        <p>Rechtsgrundlage für diese vorübergehende Zuordnungshilfe ist Art. 6 Abs. 1 lit. f DSGVO.
            Das berechtigte Interesse besteht darin, eine von Ihnen erlaubte Kampagnenauswertung dem richtigen
            Aufruf zuzuordnen und Mehrfachzuordnungen zu verhindern.</p>
        <h4>Marketing Präferenzen</h4>
        <p>Sie entscheiden getrennt über die Kampagnenstatistik und die Weitergabe von Kampagnenparametern.
            Ihre Auswahl und die Version der dazu angezeigten Hinweise werden im Browserspeicher (localStorage)
            ohne festes Ablaufdatum gespeichert. Dort werden keine Kampagnenwerte oder Kennungen einzelner Aufrufe
            abgelegt. Die Auswahl gilt in diesem Browser für alle öffentlichen Seiten unter derselben Website-Adresse.
        </p>
        <p>Das Speichern und Auslesen dieser Auswahl ist erforderlich, um Ihre gewählten Präferenzen umzusetzen. Rechtsgrundlage für die damit verbundene Verarbeitung
            personenbezogener Daten ist Art. 6 Abs. 1 lit. f DSGVO. Das berechtigte Interesse liegt darin,
            Ihre Auswahl bei weiteren Seitenaufrufen zuverlässig zu berücksichtigen.</p>
        <p>Über „Marketing Präferenzen“ im Seitenfuß können Sie Ihre Auswahl jederzeit ändern und Einwilligungen
            für die Zukunft widerrufen. Der Widerruf berührt die Rechtmäßigkeit der vorherigen Verarbeitung nicht.
            Auch durch das Löschen des Browserspeichers wird die gespeicherte Auswahl entfernt. Kann Ihr Browser
            die Auswahl nicht speichern, gilt sie nur für die aktuell geöffnete Seite.</p>
    @else
        <p>Die mitgelieferten Kampagnenangaben werden zusammen mit den Seitenaufrufen und Linkklicks gespeichert
            und ausgewertet. Bei Seitenaufrufen werden sie mit der Herkunftswebsite und dem Land verknüpft,
            bei Klicks mit dieser Seite und dem angeklickten Link.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO.
            Das berechtigte Interesse besteht darin, Kampagnen auszuwerten und zu erkennen, über welche Kampagnen
            Besucher diese Seite erreichen.</p>
    @endif
    @if ($forwardUtms ?? false)
        <h4>Weitergabe von Kampagnenparametern</h4>
        <p>Diese Seite übernimmt Kampagnenparameter aus der aufgerufenen Internetadresse in die verlinkten
            Zieladressen. Beim Öffnen eines Links erhält der Zielbetreiber diese Angaben und kann den Aufruf
            einer Kampagne zuordnen.
            @if ($strictEuCompliance)
                Ihr Browser fügt die Kampagnenparameter erst nach Ihrer gesonderten Einwilligung zu den Zieladressen hinzu.
                Rechtsgrundlage ist Art. 6 Abs. 1 lit. a DSGVO.
            @endif
            Der Zielbetreiber verantwortet die anschließende Verarbeitung.
            Vom Seitenbetreiber bereits im Linkziel hinterlegte Parameter bleiben erhalten.
        </p>
    @endif
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Website-Symbole und Medien</h3>
    <p>Damit Sie Linkziele leichter erkennen, zeigt die Seite deren Website-Symbole an. Ihr Browser lädt die Symbole
        aus dem Speicher dieser Website. Zum Beschaffen oder Aktualisieren eines Symbols sendet der Server den
        Domainnamen des Linkziels an Googles S2-Dienst. Google erhält dabei die Verbindungsdaten des Servers.
        Ihre IP-Adresse wird bei diesem Abruf nicht an Google übermittelt.</p>
    <p>Ist ein Symbol mindestens {{ config('madlink.favicon_cache_days') }} Tage alt, versucht der Server beim nächsten Abruf,
        es zu aktualisieren. Der Ablauf dieser Frist löscht die gespeicherte Datei nicht.</p>
    <p>Der Seitenbetreiber wählt Bilder und Videos aus, um Inhalte auf dieser Seite zu zeigen. Veröffentlichte Medien
        können alle Besucher der Seite abrufen. Hochgeladene Dateien bleiben in der Medienbibliothek gespeichert,
        bis sie dort gelöscht werden. Das Entfernen eines Bildes von der Seite allein löscht die Datei nicht aus der
        Medienbibliothek.</p>
    <p>Bei neu erstellten PNG- und WebP-Bildausgaben werden eingebettete Metadaten entfernt. GIFs, Videos, bereits
        vorhandene Dateien und für den Zuschnitt gespeicherte Originale können weiterhin Metadaten enthalten.</p>
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Aufbewahrung</h3>
    <p>Täglich um 03:00 Uhr fasst der Server die Seitenaufrufe und Linkklicks abgeschlossener Kalendertage
        zu Tageswerten zusammen. Anschließend löscht er die zusammengefassten Einzelereignisse.</p>
    @if ($strictEuCompliance)
        <p>Offene Zuordnungshilfen bleiben auch nach der Tagesaggregation dem einzelnen Aufruf zugeordnet. Sie werden
            nach erfolgreicher Zuordnung oder mit der Löschung der zugehörigen Statistiken beziehungsweise Seite
            gelöscht. Zusätzlich entfernt ein täglicher Bereinigungslauf um 03:00 Uhr alle Zuordnungshilfen, die älter
            als fünf Minuten sind. Bis zu diesem Lauf können offene Zuordnungshilfen knapp 24 Stunden und fünf Minuten
            bestehen bleiben. Die bereits gezählten Besuche bleiben durch diese Bereinigung unverändert.</p>
    @endif
    @if ($retentionDays !== null)
        <p>Jeden Sonntag um 04:00 Uhr löscht der Server Tageswerte, deren Datum mehr als {{ $retentionDays }}
            {{ (int) $retentionDays === 1 ? 'Tag' : 'Tage' }} zurückliegt. Bis zu diesem wöchentlichen Lauf bleiben die Werte gespeichert.
        </p>
    @else
        <p>Für Tageswerte ist keine automatische Löschung nach Alter eingerichtet.</p>
    @endif
    @endunless
    @if ($instance)
        @include('legal.partials.privacy-dashboard-de', ['sectionNumber' => ++$section])
    @endif
    @if ($hasInfrastructure)
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Infrastruktur</h3>
        @foreach ($categories as $key => $label)
            <section class="privacy-category">
                <h4 class="privacy-category__title">{{ $label }}</h4>
                @foreach ($infrastructure[$key]['services'] ?? [] as $service)
                    @php
                        $details = [
                            'Adresse' => $service['address'] ?? null,
                            'Wo der Dienst Daten verarbeitet' => is_array($service['countries'] ?? null)
                                ? implode(', ', $service['countries'])
                                : $service['countries'] ?? null,
                            'Wofür der Dienst eingesetzt wird' => $service['purpose'] ?? null,
                            'Welche Daten der Dienst erhält' => is_array($service['data_categories'] ?? null)
                                ? implode(', ', $service['data_categories'])
                                : $service['data_categories'] ?? null,
                            'In welcher Rolle der Dienst die Daten verarbeitet' => $service['recipient_role'] ?? null,
                            'Wie lange der Dienst Daten speichert' => $service['retention'] ?? null,
                            'Übermittlung außerhalb des Europäischen Wirtschaftsraums (EWR)' => match ($service['third_country_status'] ?? 'unknown') {
                                'yes' => 'Bei diesem Dienst werden Daten außerhalb des EWR übermittelt.',
                                'no' => 'Bei diesem Dienst erfolgt keine Übermittlung außerhalb des EWR.',
                                default => null,
                            },
                        ];
                        if (($service['third_country_status'] ?? 'unknown') !== 'no') {
                            $details['Zielland der Übermittlung'] = $service['target_country'] ?? null;
                            $details['Grundlage der Übermittlung und Zugang zu den Garantien'] = $service['transfer_mechanism'] ?? null;
                        }
                        $details = array_filter($details, fn(?string $value): bool => filled($value));
                    @endphp
                    @if (filled($service['provider'] ?? null) || $details !== [])
                        <section class="privacy-service">
                            @if (filled($service['provider'] ?? null))
                                <h5 class="privacy-service__title">{{ $service['provider'] }}</h5>
                            @endif
                            @if ($details !== [])
                                <dl class="privacy-service__details">
                                    @foreach ($details as $detailLabel => $value)
                                        <dt>{{ $detailLabel }}</dt>
                                        <dd>
                                            @if ($detailLabel === 'Adresse')
                                                {!! nl2br(e($value)) !!}
                                            @else
                                                {{ $value }}
                                            @endif
                                        </dd>
                                    @endforeach
                                </dl>
                            @endif
                            @if (($service['third_country_status'] ?? 'unknown') === 'yes' && filled($legal->email))
                                <p>Wenn die Übermittlung auf Garantien beruht, können Sie eine Kopie unter
                                    {{ $legal->email }} anfordern.</p>
                            @endif
                        </section>
                    @endif
                @endforeach
            </section>
        @endforeach
    @endif
    @if (filled($config['additional_processing'] ?? null))
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Ergänzende Datenschutzhinweise</h3>
        <p>{{ $config['additional_processing'] }}</p>
    @endif
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Rechte und Kontakt</h3>
    @if ($instance)
        <p>Verbindungsdaten sind erforderlich, um das Dashboard und die von Ihnen aufgerufenen Seiten bereitzustellen.
            Ohne diese Daten können sie nicht ausgeliefert werden. Für ein Konto sind ein Name, eine E-Mail-Adresse und
            ein Passwort erforderlich. Ohne diese Angaben kann kein Konto angelegt werden.</p>
    @else
        <p>Verbindungsdaten sind erforderlich, um die von Ihnen angeforderte Seite bereitzustellen.
            Ohne diese Daten kann die Seite nicht ausgeliefert werden.</p>
    @endif
    @if (filled($legal->email))
        <h4>Kontakt per E-Mail</h4>
        <p>Wenn Sie an {{ $legal->email }} schreiben, erhält der {{ $instance ? 'Betreiber' : 'Seitenbetreiber' }} Ihre E-Mail-Adresse, Ihre Nachricht
            und die Angaben, die Sie mitsenden. Bei allgemeinen Anfragen verarbeitet er diese Daten, um Ihr Anliegen
            zu klären und Ihnen zu antworten. Darin liegt sein berechtigtes Interesse nach Art. 6 Abs. 1 lit. f DSGVO.
            Bei Anfragen zu Ihren Datenschutzrechten dient die Bearbeitung der Erfüllung seiner gesetzlichen Pflichten
            nach Art. 6 Abs. 1 lit. c in Verbindung mit Art. 12 DSGVO.</p>
    @endif
    <h4>Ihre Rechte</h4>
    <p>Sie können vom oben genannten Verantwortlichen Auskunft über Ihre personenbezogenen Daten verlangen. Unter den
        gesetzlichen Voraussetzungen können Sie Ihre Daten berichtigen oder löschen lassen, die Verarbeitung
        einschränken lassen oder Ihr Recht auf Datenübertragbarkeit ausüben. Sie können sich bei einer
        Datenschutzaufsichtsbehörde beschweren.</p>
    <p>Haben Sie eine Einwilligung erteilt, können Sie diese jederzeit mit Wirkung für die Zukunft widerrufen.
        Der Widerruf berührt die Rechtmäßigkeit der Verarbeitung bis zum Widerruf nicht.</p>
    <h4>Ihr Widerspruchsrecht nach Art. 21 DSGVO</h4>
    <p>Beruht eine Verarbeitung auf Art. 6 Abs. 1 lit. e oder f DSGVO, können Sie ihr jederzeit aus Gründen
        widersprechen, die sich aus Ihrer besonderen Situation ergeben. Wenden Sie sich dazu an den oben genannten
        Verantwortlichen.</p>
</div>
