<h3 class="privacy-policy__section-title">{{ $sectionNumber }}. Account and dashboard</h3>
@php
    $sessionMinutes = (int) config('session.lifetime');
    $sessionLifetime = $sessionMinutes . ' ' . ($sessionMinutes === 1 ? 'minute' : 'minutes');
    if ($sessionMinutes >= 1440 && $sessionMinutes % 1440 === 0) {
        $sessionDays = intdiv($sessionMinutes, 1440);
        $sessionLifetime = $sessionDays . ' ' . ($sessionDays === 1 ? 'day' : 'days') . ' (' . $sessionLifetime . ')';
    }
    $resetMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');
    $auditDays = config('madlink.audit_retention_days');
@endphp
<p>Signed-in users manage their pages in the dashboard. This section describes the data the server processes for your
    account, your sign-in and your work in the dashboard. “Operator” means the controller named above.</p>
<h4>Account data</h4>
<p>An account is created during the initial setup of the website, when an invitation is accepted or when the
    superadmin creates it. The superadmin is the main administrator of the dashboard. If the superadmin creates
    your account, your name, your email address and your first password come from the superadmin.</p>
<p>For your account, the server stores your name, your email address and your password. It keeps the password only
    as a hash, not in plain text. It also stores the language, your role, for employee accounts the owner account
    they belong to, your permissions, any limits set for the account, the account status and the page you last
    opened in the dashboard. The server also records when the account was created and last changed and when an
    invitation was accepted.</p>
<p>The server also stores which pages and uploaded files belong to an account and which account uploaded a file.
    From this, it calculates how much of its limits an account uses, for example the number of pages and the
    storage used.</p>
<p>When you save changes to a page, the server records which account saved them and when. It deletes these records
    when the page or the account is deleted or the page changes its owner. They are not automatically deleted after
    a period of time. When you upload or select a file for a page, the server first stores a temporary record that
    links the file to your account and the page. If the file is not saved with the page, the record expires one day
    after it was last used. An hourly cleanup run removes expired records.</p>
<p>As soon as you start setting up two-factor authentication, the server generates a secret key for your account
    and stores it in encrypted form. When you confirm the setup, it stores the time and the recovery codes as
    hashes. It deletes a recovery code once it has been used. It also records the time step in which a code was
    last used, so that the same code cannot be used twice.</p>
<p>For each passkey, the server stores the passkey’s name, identifier and public key. It also stores technical
    details of the device or password manager used, for example a model identifier, the transports and a counter,
    and when the passkey was registered and last used. During registration, the server sends your device or
    password manager the account’s name and email address and a pseudonymous identifier, so that the passkey can be
    assigned to your account.</p>
<p>The superadmin has access to the name, email address, role, status and permissions of every account and to when
    it was created and last changed. The superadmin can also retrieve whether two-factor authentication is active,
    how many passkeys are registered and how much of its limits an owner’s account uses. Account owners have access
    to the name, email address, status and page permissions of their employee accounts.</p>
<p>The legal basis is Article 6(1)(f) GDPR. The legitimate interest is to give authorised people access to the
    dashboard, manage their permissions and their use of the dashboard, and protect accounts against unauthorised
    access.</p>
<p>Account data stays stored until the account is deleted. This also applies to a deactivated account. The
    superadmin deletes accounts. Account owners can also delete their employee accounts. The superadmin’s account
    cannot be deleted. Accounts are not automatically deleted after a period of time. Two-factor authentication
    data and your passkeys stay stored until you remove them, until the superadmin resets them for your account or
    until you reset your password by email. The periods stated further below apply to the security log, to
    invitations and to password reset links.</p>
<h4>Sign-in and session</h4>
<p>As soon as you open the dashboard, the server sets two cookies. This already applies to the sign-in page and to
    the pages for accepting an invitation and resetting the password.</p>
<ul>
    <li>“{{ config('session.cookie') }}” is the session cookie. It contains the encrypted identifier of your
        session. The server uses it to recognise your session when the dashboard sends a request.</li>
    <li>“XSRF-TOKEN” contains a random, encrypted value that belongs to your session. The dashboard sends it with
        its requests to the server. For requests that change something, the server first checks your browser’s
        indication that the request comes from the same website. If this indication does not confirm the origin,
        the server checks this value instead.</li>
</ul>
<p>In the session, the server records which account is signed in and when it last received a request from the
    signed-in session. It also keeps verification values that protect the session. During a sign-in, it also stores
    details of the current step there, such as the two-factor prompt or a passkey sign-in. The session also
    contains the address the dashboard last requested from the server. If you open a link from an invitation or a
    password reset link, this is at first that link.</p>
<p>
    @if (config('session.expire_on_close'))
        The session cookie has no expiry date. Browsers usually discard it when you close them. The server renews
        the “XSRF-TOKEN” cookie with every request from the dashboard. It expires {{ $sessionLifetime }} after the
        last request.
    @else
        The server renews both cookies with every request from the dashboard. They expire {{ $sessionLifetime }}
        after the last request.
    @endif
    If the server receives no request from your signed-in session for {{ $sessionLifetime }}, your sign-in ends.
    When you sign out, the server deletes the session and replaces both cookies with new values for a session that
    is not signed in. The server removes expired sessions in a later cleanup run. There is no fixed time for this.
</p>
<p>The session cookie is required for signing in: without it, the server cannot recognise you after you sign in.
    The “XSRF-TOKEN” cookie serves to protect your account against forged requests from other websites. The legal
    basis for the associated processing of personal data is Article 6(1)(f) GDPR. The legitimate interest is to
    keep you signed in across requests and to protect the dashboard against misuse.</p>
<h4>Settings in the browser</h4>
<p>The dashboard stores three settings in your device’s browser storage (localStorage): the appearance (light, dark
    or system setting), the preview size and the device whose screen the preview imitates. It stores the appearance
    when you select one. It stores the two preview settings as soon as you open the dashboard after signing in, at
    first with the default setting. The entries contain only the setting itself and no identifier of your account
    or your device. They apply to all accounts that use the dashboard in this browser. They have no expiry date and
    remain until you clear the browser storage.</p>
<p>The dashboard reads the appearance every time it opens, including on the sign-in page, and the preview settings
    after you sign in. This is how it restores the view as it was last set. The legal basis for the associated
    processing of personal data is Article 6(1)(f) GDPR. The legitimate interest is to keep your settings in the
    dashboard.</p>
<h4>Sign-in protection</h4>
<p>The server limits how often sign-ins, two-factor prompts, passkey sign-ins and password reset requests can be
    attempted within one minute. It keeps separate counters for this: for your IP address and, depending on the
    action, for the email address entered, the account identifier or the session identifier. As the key of a
    counter, it does not store the value itself but a hash that it calculates using a secret server key. These
    counters therefore contain neither your IP address nor your email address. Each counter is valid for one
    minute. After that, the server no longer evaluates it. Depending on how the cache is set up, it is removed from
    the cache only later.</p>
<p>Other actions without sign-in are limited in the same way, such as opening and accepting an invitation. For
    these, the server calculates the hash from your IP address without a secret server key. Some functions in the
    signed-in dashboard are limited per account. For these, a hash of the account identifier serves as the key.</p>
<p>The server keeps a security log. It records successful sign-ins, failed sign-in attempts with a password or
    two-factor code for existing accounts, and changes to name, email address, password, two-factor authentication,
    passkeys, invitations, accounts, permissions and the assignment of pages. It does not record a password reset
    by email. An entry contains the type of event, the time and, where present, the internal identifiers of the
    acting account and the affected account. It also contains additional details, for example the sign-in method,
    the reason for a failure, the names of changed fields or the identifiers of affected pages, invitations,
    passkeys and accounts. The log contains no IP addresses, passwords or codes. Only the superadmin can view it.
    The superadmin then has access to the name and email address of the accounts involved, as long as these
    accounts exist.</p>
<p>
    @if ($auditDays !== null)
        A daily cleanup run deletes security log entries that are more than {{ $auditDays }}
        {{ (int) $auditDays === 1 ? 'day' : 'days' }} old.
    @else
        Security log entries are not automatically deleted based on their age.
    @endif
    If an account is deleted, the entries remain in the log. The log then no longer shows the name and email address
    of the deleted account. Its internal identifier can remain in the additional details.
</p>
<p>The legal basis is Article 6(1)(f) GDPR. The legitimate interest is to protect accounts against unauthorised
    access and to be able to trace security-relevant changes.</p>
<h4>Invitation and password reset by email</h4>
<p>If the operator has enabled invitations by email, the superadmin and account owners can invite people. Account
    owners can only invite employees for their own account. Your email address then comes from the person who
    invites you. For the invitation, the server stores your email address, the intended role, the language, the
    inviting account, for employees the account they will belong to and the intended page permissions, and the
    times of creation, expiry and any revocation.</p>
<p>The server sends you an email with a link that contains a secret key. For the invitation, it stores only a hash
    of this key. The link is valid for at most seven days. It becomes invalid earlier when you accept the
    invitation or when the invitation is revoked or sent again. Anyone who opens the link can retrieve the details
    of the invitation as long as it is valid.</p>
<p>When you accept the invitation, you provide your name and a password. The server uses them to create your
    account, signs you in and deletes the invitation. Expired and revoked invitations stay stored. They are not
    automatically deleted. The superadmin and the owner of the account the invitation belongs to have access to
    them.</p>
<p>If the operator has enabled password reset by email and a link is requested for your active account, the server
    sends it to the account’s email address. This link also contains a secret key. For it, the server stores your
    email address, a hash of the key and the time the link was issued. The link is valid for at most
    {{ $resetMinutes }} {{ $resetMinutes === 1 ? 'minute' : 'minutes' }}. A newly issued link replaces the previous
    one. The server deletes the record of a used link immediately and the record of an expired link in a cleanup
    run that takes place every 15 minutes.</p>
<p>When the password is reset, the server removes two-factor authentication and all passkeys from the account.
    After that, you have 15 minutes in the same session to set up new sign-in factors before you sign in again. For
    this, the server stores a temporary record for your account. It deletes the record when you finish the setup,
    or otherwise after it expires in an hourly cleanup run.</p>
<p>The server sends these emails through the email service the operator has set up. This service receives your
    email address and the message containing the link. The legal basis is Article 6(1)(f) GDPR. The legitimate
    interest is to be able to invite people to collaborate and to restore access for people who have an account.</p>
<h4>Server logs</h4>
<p>The application writes operational and error messages to the server log. It does not include your IP address in
    these entries. An entry about an error can contain the internal identifier of your account and details of the
    failed operation, for example an address (URL) that you entered in the dashboard. Whether the server also logs
    individual requests and how long logs are kept depends on how the server is set up. Upstream systems, such as a
    proxy or the hosting provider, may keep their own logs containing your IP address.</p>
<p>The legal basis is Article 6(1)(f) GDPR. The legitimate interest is to detect and fix faults.</p>
