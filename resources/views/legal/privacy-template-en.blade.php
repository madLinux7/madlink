@php
    $config = $config ?? ($legal->privacy_config ?? []);
    $section = 0;
    $categories = [
        'hosting' => 'Hosting',
        'database' => 'Database',
        'storage' => 'File storage',
        'backups' => 'Backups',
        'mail' => 'Email',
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
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Controller and scope</h3>
    <p>
        @if ($instance)
            This privacy policy applies to the dashboard of this website: to your account, your sign-in, invitations,
            password resets and your work in the dashboard. It also applies when you open this website’s legal texts,
            which include this policy. It does not apply to visits to the public pages published through the
            dashboard. The privacy policy of the respective page, where one exists, provides that information.
        @else
            This privacy policy applies when you visit this public page.
        @endif
        The following controller is responsible for processing your personal data:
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
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Data protection officer</h3>
        <p>{{ $config['dsb_contact'] }}</p>
    @endif
    @if ($instance)
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Delivery</h3>
        <p>The server processes the connection data needed to deliver the dashboard and this website’s legal texts
            under Article 6(1)(f) GDPR. This includes your IP address, the address requested and information your
            browser sends, such as the preferred language. The legitimate interest is to provide the dashboard and
            the pages you requested.</p>
    @else
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Page delivery and analytics</h3>
        <p>The server processes the connection data needed to deliver this page under Article 6(1)(f) GDPR. The
            legitimate interest is to provide the page and content you requested.</p>
    @endif
    @unless ($instance)
    <h4>Page views and link clicks</h4>
    <p>The server stores the statistics without using tracking cookies, persistent visitor identifiers or
        cross-device profiles.</p>
    <ul>
        <li>For a page view, the server records the date, time and page visited. It also records the referring website
            if your browser sends it, and the country if the server can determine it.</li>
        <li>For a link click, the server records the date, time, this page and the link you clicked. The click
            record does not include the referring website or the country.</li>
    </ul>
    <p>The server stores the full hostname of the referring website, such as “news.example.com”, including the “news”
        subdomain. It omits paths and URL parameters from the referring address. The server uses your IP address
        to look up the country in a local database. It does not store your IP address in the statistics.</p>
    <p>Your browser reports clicks on links on this page to the server. The server also counts visits to a link’s
        redirect address as clicks.</p>
    <p>Basic statistics without campaign parameters, including the country lookup, are based on Article 6(1)(f) GDPR.
        The legitimate interest is to understand this page’s reach and use by referring website and country and to
        improve its content.</p>
    <h4>Campaign statistics</h4>
    <p>UTM campaign parameters are fields in the web address you visit. They identify where a visit came from
        for a particular campaign. The fields used, when supplied, are source (utm_source), medium (utm_medium),
        campaign (utm_campaign), search term (utm_term) and content variant (utm_content).</p>
    @if ($strictEuCompliance)
        <p>The server stores and analyses these values in the statistics only after you consent to campaign
            statistics. For page views, it links them to the referring website and country. For clicks, it links
            them to this page and the link you clicked. The legal basis is your consent under Article 6(1)(a) GDPR.
            Your browser reads the campaign parameters for this analysis only after you consent. Without this consent, the
            server counts visits and clicks without the incoming campaign values.</p>
        <h4>Matching campaign data to your visit after consent</h4>
        <p>When you open this page with campaign parameters, the server creates a temporary record before you give
            consent. It points to this page view or to the daily total that includes it. The record contains a
            verification value calculated from the campaign parameters using a secret server key. It contains no
            campaign values in plain text.</p>
        <p>The page receives an identifier specific to this visit. After you consent to campaign statistics, your
            browser sends the identifier and campaign parameters to the server. This lets the server add the
            parameters to the visit it has already counted, once only. The identifier is neither forwarded to link
            destinations nor stored persistently in your browser.</p>
        <p>The legal basis for this temporary record is Article 6(1)(f) GDPR. The legitimate interest is to match
            the campaign data you have agreed to share for analysis to the correct visit and prevent duplicate
            matches.</p>
        <h4>Marketing preferences</h4>
        <p>You choose separately whether to allow campaign statistics and whether to allow forwarding of campaign
            parameters. Your browser stores your choice and the version of the notice shown to you in localStorage
            with no fixed expiry date. It stores no campaign values or individual visit identifiers there. Your
            choice applies in this browser to all public pages at the same website address.</p>
        <p>Storing and reading your choice is necessary to apply your preferences on subsequent visits. The legal basis for the associated processing of personal data is Article 6(1)(f) GDPR. The
            legitimate interest is to respect your choice on subsequent visits.</p>
        <p>You can change your choice and withdraw consent for future processing at any time under “Marketing
            preferences” in the page footer. Withdrawal does not affect the lawfulness of earlier processing.
            Clearing your browser storage also removes your saved choice. If your browser cannot save your choice,
            it applies only to the page currently open.</p>
    @else
        <p>The server stores and analyses the supplied campaign values together with page views and link clicks.
            For page views, it links the values to the referring website and country. For clicks, it links them
            to this page and the link you clicked. The legal basis is Article 6(1)(f) GDPR.
            The legitimate interest is to evaluate campaigns and see which campaigns bring visitors to this page.</p>
    @endif
    @if ($forwardUtms ?? false)
        <h4>Forwarding campaign parameters</h4>
        <p>This page forwards incoming UTM campaign parameters from the address you visited to linked destinations.
            When you open a link, the destination operator receives these values and can attribute the visit to a campaign.
            @if ($strictEuCompliance)
                Your browser adds campaign parameters to link destinations only after you give separate consent.
                The legal basis is Article 6(1)(a) GDPR.
            @endif
            The destination operator is responsible for subsequent processing. Parameters the page operator has
            already included in a link destination are preserved.
        </p>
    @endif
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Website icons and media</h3>
    <p>This page displays website icons to help you recognise link destinations. Your browser loads the icons from
        this website’s storage. To obtain or update an icon, the server sends the link destination’s domain name
        to Google’s S2 service. Google receives the server’s connection data. This request does not send your IP
        address to Google.</p>
    <p>The icon refresh interval in days is {{ config('madlink.favicon_cache_days') }}. Once that interval has
        passed, the server tries to update the icon the next time it is requested. Reaching this age does not
        delete the stored file.</p>
    <p>The page operator selects images and videos to show on this page. All visitors can access published media.
        Uploaded files stay in the media library until they are deleted there. Removing an image from the page
        alone does not delete it from the library.</p>
    <p>Embedded metadata is removed from newly generated PNG and WebP images. GIFs, videos, existing files and
        originals kept for cropping may still contain metadata.</p>
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Retention</h3>
    <p>Every day at 03:00 the server combines page views and link clicks from completed calendar days into daily
        totals. It then deletes the individual events included in those totals.</p>
    @if ($strictEuCompliance)
        <p>Pending temporary records remain linked to individual visits even after daily aggregation. The server
            deletes a record after a successful match or when the associated statistics or page are deleted. A
            daily cleanup at 03:00 also removes records older than five minutes. Until that cleanup, pending records
            can remain for just under 24 hours and five minutes. The cleanup preserves the visits already counted.</p>
    @endif
    @if ($retentionDays !== null)
        <p>Every Sunday at 04:00 the server deletes daily totals dated more than {{ $retentionDays }}
            {{ (int) $retentionDays === 1 ? 'day' : 'days' }} ago. The totals remain in storage until that weekly run.</p>
    @else
        <p>Daily totals are not automatically deleted based on their age.</p>
    @endif
    @endunless
    @if ($instance)
        @include('legal.partials.privacy-dashboard-en', ['sectionNumber' => ++$section])
    @endif
    @if ($hasInfrastructure)
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Infrastructure</h3>
        @foreach ($categories as $key => $label)
            <section class="privacy-category">
                <h4 class="privacy-category__title">{{ $label }}</h4>
                @foreach ($infrastructure[$key]['services'] ?? [] as $service)
                    @php
                        $details = [
                            'Address' => $service['address'] ?? null,
                            'Where the service processes data' => is_array($service['countries'] ?? null)
                                ? implode(', ', $service['countries'])
                                : $service['countries'] ?? null,
                            'What the service is used for' => $service['purpose'] ?? null,
                            'What data the service receives' => is_array($service['data_categories'] ?? null)
                                ? implode(', ', $service['data_categories'])
                                : $service['data_categories'] ?? null,
                            'The service’s role in processing the data' => $service['recipient_role'] ?? null,
                            'How long the service stores data' => $service['retention'] ?? null,
                            'Transfers outside the European Economic Area (EEA)' => match ($service['third_country_status'] ?? 'unknown') {
                                'yes' => 'This service transfers data outside the EEA.',
                                'no' => 'This service does not transfer data outside the EEA.',
                                default => null,
                            },
                        ];
                        if (($service['third_country_status'] ?? 'unknown') !== 'no') {
                            $details['Destination country'] = $service['target_country'] ?? null;
                            $details['Basis for the transfer and how to access the safeguards'] = $service['transfer_mechanism'] ?? null;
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
                                            @if ($detailLabel === 'Address')
                                                {!! nl2br(e($value)) !!}
                                            @else
                                                {{ $value }}
                                            @endif
                                        </dd>
                                    @endforeach
                                </dl>
                            @endif
                            @if (($service['third_country_status'] ?? 'unknown') === 'yes' && filled($legal->email))
                                <p>If the transfer relies on safeguards, you can request a copy by emailing
                                    {{ $legal->email }}.</p>
                            @endif
                        </section>
                    @endif
                @endforeach
            </section>
        @endforeach
    @endif
    @if (filled($config['additional_processing'] ?? null))
        <h3 class="privacy-policy__section-title">{{ ++$section }}. Supplementary data protection notices</h3>
        <p>{{ $config['additional_processing'] }}</p>
    @endif
    <h3 class="privacy-policy__section-title">{{ ++$section }}. Rights and contact</h3>
    @if ($instance)
        <p>Connection data is necessary to provide the dashboard and the pages you requested. Without it, the server
            cannot deliver them. An account requires a name, an email address and a password. Without them, no
            account can be created.</p>
    @else
        <p>Connection data is necessary to provide the page you requested. Without it, the server cannot deliver the page.</p>
    @endif
    @if (filled($legal->email))
        <h4>Contact by email</h4>
        <p>If you write to {{ $legal->email }}, the {{ $instance ? 'operator' : 'page operator' }} receives your email address, your message and any
            information you send with it. For general enquiries, the operator processes these data to address your
            enquiry and respond to you. This is the operator’s legitimate interest under Article 6(1)(f) GDPR.
            For enquiries about your data protection rights, the operator processes these data to fulfil its legal
            obligations under Article 6(1)(c) GDPR in conjunction with Article 12 GDPR.</p>
    @endif
    <h4>Your rights</h4>
    <p>You can ask the controller named above for access to your personal data. Subject to the statutory conditions,
        you can have your data rectified or erased, request restriction of processing or exercise your right to
        data portability. You can lodge a complaint with a data protection supervisory authority.</p>
    <p>If you have given consent, you can withdraw it at any time with effect for the future. Withdrawal does not
        affect the lawfulness of processing before you withdrew consent.</p>
    <h4>Your right to object under Article 21 GDPR</h4>
    <p>Where processing is based on Article 6(1)(e) or (f) GDPR, you can object at any time on grounds relating
        to your particular situation. To do so, contact the controller named above.</p>
</div>
