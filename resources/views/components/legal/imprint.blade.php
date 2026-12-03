@props(['legal', 'locale' => 'en'])

<div class="legal-imprint">
    @if($legal->company)
        <p><strong>{{ $legal->company }}</strong></p>
    @endif

    @if($legal->contact_persons)
        <p>{!! nl2br(e($legal->contact_persons)) !!}</p>
    @endif

    @if($legal->address)
        <p>{!! nl2br(e($legal->address)) !!}</p>
    @endif

    @if($legal->email)
        <p>{{ $locale === 'de' ? 'E-Mail' : 'Email' }}: <a href="mailto:{{ $legal->email }}">{{ $legal->email }}</a></p>
    @endif

    @if($legal->phone)
        <p>{{ $locale === 'de' ? 'Telefon' : 'Phone' }}: {{ $legal->phone }}</p>
    @endif

    @if($legal->vat_id)
        <p>{{ $locale === 'de' ? 'USt-IdNr.' : 'VAT ID' }}: {{ $legal->vat_id }}</p>
    @endif

    @foreach([
        'legal_form' => ['Rechtsform', 'Legal form'],
        'representative' => ['Vertretungsberechtigte', 'Authorized representatives'],
        'register_type' => ['Registerart', 'Register type'],
        'register_court' => ['Registergericht', 'Register court'],
        'register_number' => ['Registernummer', 'Register number'],
        'supervisory_authority' => ['Aufsichtsbehörde', 'Supervisory authority'],
        'professional_chamber' => ['Berufskammer', 'Professional chamber'],
        'professional_title' => ['Berufsbezeichnung', 'Professional title'],
        'professional_country' => ['Verleihungsstaat', 'Awarding country'],
        'professional_rules' => ['Berufsrechtliche Regelungen', 'Professional rules'],
    ] as $field => $labels)
        @if(filled($legal->{$field}))
            <p>{{ $labels[$locale === 'de' ? 0 : 1] }}: {!! nl2br(e($legal->{$field})) !!}</p>
        @endif
    @endforeach
    @if($legal->professional_rules_url)
        <p><a href="{{ $legal->professional_rules_url }}" target="_blank" rel="noopener">{{ $locale === 'de' ? 'Berufsrechtliche Regelungen einsehen' : 'Read professional rules' }}</a></p>
    @endif

    @if($legal->additional_info)
        <div class="legal-imprint__additional">{!! nl2br(e($legal->additional_info)) !!}</div>
    @endif

    @if($legal->is_active)
        <hr class="legal-imprint__divider">
        @if($legal->dispute_resolution_participating)
            <p>
                {{ $locale === 'de'
                    ? 'Wir nehmen an einem Streitbeilegungsverfahren vor folgender Verbraucherschlichtungsstelle teil:'
                    : 'We participate in dispute resolution proceedings before the following consumer arbitration board:' }}
            </p>
            @if($legal->dispute_resolution_name)
                <p><strong>{{ $legal->dispute_resolution_name }}</strong></p>
            @endif
            @if($legal->dispute_resolution_address)
                <p>{!! nl2br(e($legal->dispute_resolution_address)) !!}</p>
            @endif
            @if($legal->dispute_resolution_url)
                <p>
                    <a href="{{ $legal->dispute_resolution_url }}"
                        @unless(Str::startsWith($legal->dispute_resolution_url, 'mailto:')) target="_blank" rel="noopener" @endunless>
                        {{ $legal->dispute_resolution_url }}
                    </a>
                </p>
            @endif
        @else
            <p>
                {{ $locale === 'de'
                    ? 'Wir sind nicht bereit oder verpflichtet, an Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teilzunehmen.'
                    : 'We are neither willing nor obligated to participate in dispute resolution proceedings before a consumer arbitration board.' }}
            </p>
        @endif
    @endif
</div>
