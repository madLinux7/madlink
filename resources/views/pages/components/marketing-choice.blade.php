<p>{{ $locale === 'de'
    ? 'Diese Seite setzt keine Cookies, legt kein biometrisches Profil von dir an und verfolgt dich nicht quer durchs Internet. Dafür würden wir gerne die UTM-Parameter (utm_source, utm_medium, utm_campaign, utm_term, utm_content) lesen, um das Interesse unserer Besucher besser nachvollziehen zu können. Diese Zustimmung gilt für alle '.rtrim(config('app.url'), '/').'/* Seiten'
    : 'This page sets no cookies, creates no biometric profile of you, and does not track you across the internet. However, we would like to read UTM parameters (utm_source, utm_medium, utm_campaign, utm_term, utm_content) in order to better understand our visitors’ interests. This consent applies to all '.rtrim(config('app.url'), '/').'/* pages.' }}</p>
<label class="marketing-option">
    <input type="checkbox" x-model="statistics">
    <span>{{ $locale === 'de' ? 'UTM-Parameter für interne Statistiken auswerten' : 'Use UTM parameters for internal statistics' }}</span>
</label>
<label class="marketing-option">
    <input type="checkbox" x-model="forwarding">
    <span>{{ $locale === 'de' ? 'UTM-Parameter an angeklickte Linkziele weitergeben' : 'Forward UTM parameters to clicked link destinations' }}</span>
</label>
<p class="marketing-note">{{ $locale === 'de'
    ? 'Deine Auswahl wird in deinem Browser gespeichert. Über „Marketing Präferenzen“ kannst du sie jederzeit ändern oder für die Zukunft widerrufen.'
    : 'Your choice is stored in your browser. Change or withdraw it for future processing at any time under “Marketing preferences”.' }}</p>
<div class="marketing-actions">
    <button type="button" class="marketing-accept" @click="saveChoice('all')">{{ $locale === 'de' ? 'Allem zustimmen' : 'Accept all' }}</button>
    <button type="button" @click="saveChoice('selected')">{{ $locale === 'de' ? 'Ausgewähltem zustimmen' : 'Accept selected' }}</button>
    <button type="button" @click="saveChoice('none')">{{ $locale === 'de' ? 'Alles ablehnen' : 'Reject all' }}</button>
</div>
