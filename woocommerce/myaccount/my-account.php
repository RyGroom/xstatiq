<?php
/**
 * My Account page — xstatiq theme override (WooCommerce myaccount/my-account.php v3.5.0).
 *
 * The dashboard is one Account page with five sections: Plan & billing, Notifications, Sportsbooks, Privacy &
 * community, Profile & security (data and endpoints: inc/account.php). Store pages it replaced redirect here;
 * the rest (order and subscription detail, billing form, adding a payment method) render WooCommerce's own output.
 */

defined( 'ABSPATH' ) || exit;

if ( WC()->query->get_current_endpoint() ) {
    ?>
    <div class="acx acx--wc">
        <a class="acx-back" href="<?php echo esc_url( add_query_arg( 'section', 'billing', wc_get_page_permalink( 'myaccount' ) ) ); ?>">&larr; Account</a>
        <div class="woocommerce-MyAccount-content"><?php do_action( 'woocommerce_account_content' ); ?></div>
    </div>
    <?php
    return;
}

wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );

$user    = wp_get_current_user();
$billing = statsight_acct_billing( $user->ID );
$plan    = $billing['plan'];
$record  = statsight_get_user_pick_record( $user->ID );
$cm30    = function_exists( 'statsight_cm_stats' ) ? ( statsight_cm_stats( '30d' )[ $user->ID ]['n'] ?? 0 ) : 0;
$pw_at   = (int) get_user_meta( $user->ID, 'statsight_password_changed', true );
$pending = get_user_meta( $user->ID, 'statsight_pending_email', true );
$rules   = json_decode( (string) get_user_meta( $user->ID, 'statsight_notif_rules', true ) ?: '[]', true ) ?: [];

$data = [
    'user' => [
        'id' => $user->ID, 'name' => $user->display_name ?: $user->user_login, 'login' => $user->user_login, 'email' => $user->user_email,
        'first' => $user->first_name, 'last' => $user->last_name,
        'since' => wp_date( 'F Y', strtotime( $user->user_registered . ' UTC' ) ),
        'pw' => $pw_at ? human_time_diff( $pw_at ) . ' ago' : '',
        'pendingEmail' => is_array( $pending ) && time() - (int) $pending['time'] < DAY_IN_SECONDS ? $pending['email'] : '',
    ],
    'billing'  => $billing,
    'summary'  => statsight_acct_plan_summary( $plan ),
    'rules'    => array_values( $rules ),
    'books'    => statsight_acct_books( $user->ID, (string) ( $billing['address']['state'] ?? '' ) ),
    'privacy'  => [
        'watch'  => (bool) get_user_meta( $user->ID, 'statsight_watchlist_public', true ),
        'record' => (bool) get_user_meta( $user->ID, 'statsight_record_public', true ),
        'colls'  => (bool) get_user_meta( $user->ID, 'statsight_collections_public', true ),
    ],
    'record'   => [ 'w' => (int) ( $record['wins'] ?? 0 ), 'l' => (int) ( $record['losses'] ?? 0 ), 'p' => (int) ( $record['pushes'] ?? 0 ), 'n30' => (int) $cm30, 'min' => 25 ],
    'states'   => WC()->countries->get_states( 'US' ) ?: [],
    'urls'     => [
        'pricing' => home_url( '/pricing/' ), 'profile' => home_url( '/community/user/' . $user->ID . '/' ), 'community' => home_url( '/community/' ),
        'watchlist' => home_url( '/watchlist/' ), 'logout' => wc_logout_url(), 'account' => wc_get_page_permalink( 'myaccount' ),
    ],
    'community' => statsight_community_on(),
    'vapid'    => defined( 'STATSIGHT_VAPID_PUBLIC' ) ? STATSIGHT_VAPID_PUBLIC : '',
];
?>

<div class="acx" id="acx">
    <div class="acx-head">
        <span class="acx-av" aria-hidden="true"><?php echo esc_html( strtoupper( mb_substr( $data['user']['name'], 0, 1 ) ) ); ?></span>
        <div class="acx-head__text">
            <h1><?php echo esc_html( $data['user']['name'] ); ?> <span class="acx-badge acx-badge--<?php echo esc_attr( $plan ); ?>"><?php echo esc_html( strtoupper( $plan ) ); ?></span></h1>
            <span><?php echo esc_html( $user->user_email ); ?> · member since <?php echo esc_html( $data['user']['since'] ); ?></span>
        </div>
        <a class="acx-btn" href="<?php echo esc_url( wc_logout_url() ); ?>">Sign out</a>
    </div>
    <div class="acx-layout">
        <nav class="acx-nav" id="acx-nav" aria-label="Account sections"></nav>
        <div class="acx-main" id="acx-main"></div>
    </div>
    <div class="acx-modal" id="acx-modal" hidden></div>
    <div class="acx-toast" id="acx-toast" role="status" hidden></div>
</div>

<script>
(function () {
    const D       = <?php echo wp_json_encode( $data ); ?>;
    const AJAX    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    const NONCE   = <?php echo wp_json_encode( wp_create_nonce( 'statsight_account' ) ); ?>;
    const EV_NONCE = <?php echo wp_json_encode( wp_create_nonce( 'statsight_events' ) ); ?>;
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const fmtO = o => o == null ? '—' : (o > 0 ? '+' + o : String(o));
    const PLAN = D.billing.plan, SHARP = PLAN === 'sharp';
    const SECTIONS = [['billing', 'Plan & billing'], ['notifications', 'Notifications'], ['books', 'Sportsbooks'], ['privacy', 'Privacy & community'], ['profile', 'Profile & security']].filter(s => s[0] !== 'privacy' || D.community);

    const RULE_TYPES = {
        arbitrage:        { label: 'Arbitrage', verb: 'is at least', unit: '%', min: 1, max: 100, step: 1, def: 3, sport: true },
        best_value:       { label: 'Best Value edge', verb: 'is at least', unit: '%', min: 0.5, max: 20, step: 0.5, def: 3, sport: true },
        ev_threshold:     { label: 'EV', verb: 'is at least', unit: '%', min: 1, max: 50, step: 1, def: 5, sport: true },
        line_move:        { label: 'A watchlist line', verb: 'moves by at least', unit: ' pts', min: 0.5, max: 10, step: 0.5, def: 1, sport: false },
        watchlist_result: { label: 'A watchlist prop settles', verb: null, sport: false, outcome: true },
        daily_digest:     { label: 'The daily Best Value digest', verb: null, sport: true },
    };
    const SPORTS = [['all', 'All sports'], ['basketball_nba', 'NBA'], ['americanfootball_nfl', 'NFL'], ['icehockey_nhl', 'NHL'], ['baseball_mlb', 'MLB'],
        ['basketball_wnba', 'WNBA'], ['basketball_ncaab', 'NCAAB'], ['americanfootball_ncaaf', 'NCAAF'], ['mma_mixed_martial_arts', 'MMA'], ['soccer_epl', 'EPL'], ['soccer_usa_mls', 'MLS']];
    const CHANNELS = [['push', 'Push'], ['email', 'Email'], ['both', 'Push + email']];

    const qs = new URLSearchParams(location.search);
    const S = {
        sec: SECTIONS.some(s => s[0] === qs.get('section')) ? qs.get('section') : 'billing',
        rules: D.rules.map((r, i) => ({ id: r.id || String(i + 1), type: r.type, threshold: r.threshold, sport: r.sport || 'all', outcome: r.outcome || 'any', channel: r.channel || 'both' })),
        alerts: null, following: null, push: null, saved: '', editAddr: false, profileMsg: qs.get('email') === 'confirmed' ? 'Email updated.' : qs.get('email') === 'invalid' ? 'That confirmation link is invalid or expired.' : '',
    };

    function post(action, data, nonce) {
        return fetch(AJAX, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action, nonce: nonce || NONCE, ...data }).toString() }).then(r => r.json());
    }
    let toastT = null;
    function toast(t) { const el = $('acx-toast'); el.textContent = t; el.hidden = false; clearTimeout(toastT); toastT = setTimeout(() => { el.hidden = true; }, 3000); }
    let savedT = null;
    function flashSaved(ok) { S.saved = ok ? 'saved' : 'error'; renderSavedNote(); clearTimeout(savedT); savedT = setTimeout(() => { S.saved = ''; renderSavedNote(); }, 1600); }
    function renderSavedNote() {
        document.querySelectorAll('.acx-autosave').forEach(el => {
            el.textContent = S.saved === 'saved' ? '✓ Saved' : S.saved === 'error' ? 'Couldn’t save — try again' : 'Changes save automatically';
            el.className = 'acx-autosave' + (S.saved === 'saved' ? ' is-ok' : S.saved === 'error' ? ' is-err' : '');
        });
    }
    const check = `<span class="acx-ok"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#4ade80" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>`;
    const card = (inner, cls = '') => `<section class="acx-card ${cls}">${inner}</section>`;
    const head = (title, right = '', sub = '') => `<div class="acx-card__head"><h2>${title}</h2>${right}</div>${sub ? `<p class="acx-help">${sub}</p>` : ''}`;
    const cardName = c => ({ VISA: 'Visa', MASTERCARD: 'Mastercard', AMEX: 'Amex', 'AMERICAN EXPRESS': 'Amex', DISCOVER: 'Discover' })[c.brand] || c.brand;
    const booksOn = () => D.books.reduce((n, g) => n + g.books.filter(b => b.on).length, 0);
    const booksAll = () => D.books.reduce((n, g) => n + g.books.length, 0);

    // ── Nav ──────────────────────────────────────────────────────────────
    function renderNav() {
        const badge = { notifications: SHARP ? S.rules.length + (S.alerts ? S.alerts.length : 0) : (S.alerts ? S.alerts.length : null), books: booksOn() };
        $('acx-nav').innerHTML = SECTIONS.map(([k, l]) => `<button type="button" class="acx-nav__item${S.sec === k ? ' is-on' : ''}" data-act="sec" data-v="${k}" aria-current="${S.sec === k ? 'page' : 'false'}">${l}${badge[k] != null ? `<span class="acx-mono">${badge[k]}</span>` : ''}</button>`).join('');
        // Mobile: keep the open section's tab in view, then fade whichever edge has more tabs past it.
        const nav = $('acx-nav'), on = nav.querySelector('.is-on');
        if (on && nav.scrollWidth > nav.clientWidth) {
            const r = on.getBoundingClientRect(), b = nav.getBoundingClientRect();
            if (r.left < b.left) nav.scrollLeft += r.left - b.left - 24;
            else if (r.right > b.right) nav.scrollLeft += r.right - b.right + 24;
        }
        navFade();
    }

    function navFade() {
        const el = $('acx-nav');
        el.classList.toggle('fade-l', el.scrollLeft > 2);
        el.classList.toggle('fade-r', el.scrollLeft + el.clientWidth < el.scrollWidth - 2);
    }
    $('acx-nav').addEventListener('scroll', navFade, { passive: true });
    window.addEventListener('resize', navFade);

    // ── Plan & billing ───────────────────────────────────────────────────
    function renderBilling() {
        const B = D.billing;
        const name = { sharp: 'Sharp', pro: 'Pro', free: 'Free' }[PLAN];
        const cancelling = B.status === 'pending-cancel';
        let status, buttons = '';
        if (B.source === 'subscription') {
            status = cancelling ? `Cancels on ${esc(B.ends || B.renews)} — you keep ${name} until then.`
                : B.status === 'on-hold' ? 'On hold — your last payment didn’t go through. Update your payment method to keep your plan.'
                : `${B.renews ? `Renews ${esc(B.renews)}` : 'Active'} · ${B.card ? `billed ${esc(B.interval)} to ${esc(cardName(B.card))} •••• ${esc(B.card.last4)}` : /manual/i.test(B.method || '') ? `billed ${esc(B.interval)}, paid manually each time` : B.method ? `billed ${esc(B.interval)} ${esc(B.method.replace(/^via\s+/i, 'via '))}` : `billed ${esc(B.interval)}`}`;
            buttons = `<a class="acx-btn acx-btn--primary" href="${esc(D.urls.pricing)}">Change plan</a>`
                + (cancelling ? `<button type="button" class="acx-btn" data-act="plan-resume">Resume plan</button>` : B.status === 'active' ? `<button type="button" class="acx-btn" data-act="plan-cancel">Cancel plan</button>` : '');
        } else if (B.source === 'admin') {
            status = 'Included with your admin account — there’s no subscription or billing.';
        } else {
            status = 'You’re on the free plan. Upgrade for all the sportsbooks we track, alternate lines, alerts and more.';
            buttons = `<a class="acx-btn acx-btn--primary" href="${esc(D.urls.pricing)}">See plans</a>`;
        }
        const planCard = card(`<div class="acx-plan">
                <div class="acx-plan__text"><span class="acx-label">CURRENT PLAN</span>
                    <span class="acx-plan__name">${name}${B.price ? `<span class="acx-mono">${esc(B.price)}<em>/${esc(B.per)}</em></span>` : ''}${cancelling ? '<i class="acx-pill is-amber">Cancelling</i>' : B.status === 'on-hold' ? '<i class="acx-pill is-red">On hold</i>' : ''}</span>
                    <span class="acx-help">${status}</span></div>
                ${buttons ? `<div class="acx-plan__btns">${buttons}</div>` : ''}</div>
            ${D.summary.length ? `<div class="acx-included"><div class="acx-card__head"><span class="acx-label">INCLUDED IN ${name.toUpperCase()}</span><a href="${esc(D.urls.pricing)}">Compare plans ›</a></div>
                <div class="acx-feats">${D.summary.map(f => `<div>${check}<span>${esc(f)}</span></div>`).join('')}</div></div>` : ''}`);
        const a = B.address;
        const states = Object.entries(D.states);
        const addrLines = [[a.first_name, a.last_name].filter(Boolean).join(' '), [a.address_1, a.address_2].filter(Boolean).join(', '),
            [a.city, [a.state, a.postcode].filter(Boolean).join(' ')].filter(Boolean).join(', ')].filter(Boolean);
        const addrCard = S.editAddr
            ? card(`${head('Billing address')}<form class="acx-form" id="acx-addr">
                ${[['first_name', 'First name'], ['last_name', 'Last name'], ['address_1', 'Street address'], ['address_2', 'Apt, suite (optional)'], ['city', 'City']].map(([k, l]) => `<label>${l}<input name="${k}" value="${esc(a[k])}" autocomplete="${{ first_name: 'given-name', last_name: 'family-name', address_1: 'address-line1', address_2: 'address-line2', city: 'address-level2' }[k]}"></label>`).join('')}
                <label>State<select name="state"><option value="">—</option>${states.map(([c, n]) => `<option value="${esc(c)}"${a.state === c ? ' selected' : ''}>${esc(n)}</option>`).join('')}</select></label>
                <label>ZIP<input name="postcode" value="${esc(a.postcode)}" autocomplete="postal-code" inputmode="numeric"></label>
                <input type="hidden" name="country" value="${esc(a.country || 'US')}">
                <div class="acx-form__btns"><button type="submit" class="acx-btn acx-btn--primary">Save address</button><button type="button" class="acx-btn" data-act="addr-cancel">Cancel</button></div></form>`)
            : card(`${head('Billing address', `<button type="button" class="acx-link" data-act="addr-edit">${addrLines.length ? 'Edit' : 'Add'}</button>`)}
                ${addrLines.length ? `<span class="acx-addr">${addrLines.map(esc).join('<br>')}</span>` : '<span class="acx-help">No billing address yet.</span>'}
                <span class="acx-note">Also sets your state for sportsbook availability.</span>`);
        const pm = B.card
            ? `<div class="acx-pm"><span class="acx-cardchip">${esc(B.card.brand.slice(0, 4))}</span><span><b class="acx-mono">•••• ${esc(B.card.last4)}</b><small>Expires ${esc(B.card.exp)}</small></span></div>`
            : `<span class="acx-help">${B.method && !/manual/i.test(B.method) ? esc(B.method) : 'No saved payment method.'}</span>`;
        const pmCard = card(`${head('Payment method', B.source !== 'admin' ? `<a href="${esc(B.payment_url)}">${B.card ? 'Update' : 'Add'}</a>` : '')}${pm}`);
        const inv = B.invoices;
        const pill = s => `<i class="acx-pill ${s === 'Paid' ? 'is-green' : s === 'Trial' ? 'is-blue' : s === 'Refunded' || s === 'Cancelled' ? '' : 'is-red'}">${esc(s)}</i>`;
        const invCard = `<section class="acx-table"><div class="acx-table__head">Billing history</div>
            ${inv.length ? inv.map(i => `<div class="acx-inv"><span>${esc(i.date)}</span><span class="acx-ell acx-dim">${esc(i.desc)}</span><span class="acx-mono acx-r">${esc(i.amt)}</span>${pill(i.status)}<a href="${esc(i.url)}">Receipt</a></div>`).join('')
                : '<div class="acx-inv acx-inv--empty">No payments yet.</div>'}</section>`;
        return planCard + `<div class="acx-pair">${pmCard}${addrCard}</div>` + invCard;
    }

    // ── Notifications ────────────────────────────────────────────────────
    function ruleRow(r, i) {
        const t = RULE_TYPES[r.type] || RULE_TYPES.arbitrage;
        const opt = (list, cur) => list.map(([v, l]) => `<option value="${v}"${v === cur ? ' selected' : ''}>${l}</option>`).join('');
        const val = r.threshold != null && r.threshold >= t.min && r.threshold <= t.max ? r.threshold : t.def;
        return `<div class="acx-rule" data-i="${i}"><div class="acx-rule__sentence">
            <span class="acx-dim">When</span>
            <select class="acx-pillsel" data-f="type" aria-label="Rule type">${opt(Object.entries(RULE_TYPES).map(([k, v]) => [k, v.label]), r.type)}</select>
            ${t.verb ? `<span class="acx-dim">${t.verb}</span><span class="acx-step"><button type="button" data-act="rule-step" data-d="-1" aria-label="Lower">−</button><b class="acx-mono">${val}${t.unit}</b><button type="button" data-act="rule-step" data-d="1" aria-label="Raise">+</button></span>` : ''}
            ${t.outcome ? `<span class="acx-dim">as</span><select class="acx-pillsel" data-f="outcome" aria-label="Result">${opt([['any', 'Any result'], ['win', 'A win'], ['loss', 'A loss']], r.outcome)}</select>` : ''}
            ${t.sport ? `<span class="acx-dim">${r.type === 'daily_digest' ? 'for' : 'in'}</span><select class="acx-pillsel" data-f="sport" aria-label="Sport">${opt(SPORTS, r.sport)}</select>` : ''}
            <span class="acx-nowrap"><span class="acx-dim">via</span> <select class="acx-pillsel" data-f="channel" aria-label="Send by">${opt(CHANNELS, r.channel)}</select></span>
            </div><button type="button" class="acx-x" data-act="rule-del" title="Delete rule" aria-label="Delete rule">×</button></div>`;
    }
    function renderNotifications() {
        const pushOn = S.push === true;
        const pushTxt = S.push === 'unsupported' ? 'Push notifications aren’t supported in this browser.'
            : S.push === 'denied' ? 'Notifications are blocked for this site. Allow them in your browser settings, then try again.'
            : pushOn ? 'On for this browser. Alerts arrive even when xstatiq is closed.' : 'Get alerts instantly on this device, even when xstatiq is closed.';
        let h = `<section class="acx-card acx-push${pushOn ? ' is-on' : ''}"><div><h2>Push notifications</h2><span class="acx-help">${pushTxt}</span></div>
            ${S.push === 'unsupported' ? '' : `<button type="button" class="acx-btn ${pushOn ? '' : 'acx-btn--primary'}" data-act="push" ${S.push == null ? 'disabled' : ''}>${pushOn ? 'Turn off' : 'Enable on this device'}</button>`}</section>`;
        h += card(SHARP
            ? `${head('Rules', '', 'Get notified when any prop hits your threshold. Each rule fires at most once per prop per day.')}
               ${S.rules.map(ruleRow).join('')}
               <div class="acx-rules__foot"><button type="button" class="acx-dashed" data-act="rule-add">+ Add rule</button><span class="acx-autosave">Changes save automatically</span></div>`
            : `${head('Rules', '', 'Get notified when any prop hits an arbitrage, Best Value, EV or line-move threshold.')}<div class="acx-upsell">Notification rules are part of the Sharp plan. <a href="${esc(D.urls.pricing)}">See plans ›</a></div>`);
        const al = S.alerts;
        const alertRow = a => `<div class="acx-alert"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" fill="none"/></svg>
            <span class="acx-ell"><b>${esc(a.player)}</b> <span class="acx-dim2">${esc(a.yesno ? (a.side === 'over' ? 'Yes · ' : 'No · ') + a.label : (a.side === 'over' ? 'Over ' : 'Under ') + String(a.line).replace(/\.0+$/, '') + ' ' + a.label)}</span></span>
            <span class="acx-alert__at">at <b class="acx-mono">${fmtO(a.target)}</b>${a.line_move ? ' or a line move' : ''} · now <span class="acx-mono">${fmtO(a.now)}</span></span>
            <button type="button" class="acx-x" data-act="alert-del" data-id="${a.id}" aria-label="Delete alert for ${esc(a.player)}">×</button></div>`;
        h += card(`${head(`Prop alerts <span class="acx-mono acx-count">${al ? al.length : ''}</span>`, `<a href="${esc(D.urls.watchlist)}">Manage in Watchlist ›</a>`, 'Price alerts you’ve set on individual props. Each fires once when the target is reached.')}
            ${al == null ? '<span class="acx-help">Loading…</span>' : al.length ? al.map(alertRow).join('') : '<span class="acx-help">No active alerts. Tap the bell on a saved prop to set one.</span>'}`);
        return h;
    }

    // ── Sportsbooks ──────────────────────────────────────────────────────
    function renderBooks() {
        const stateGroup = D.books.find(g => g.key === 'state');
        const presets = [stateGroup ? ['state', `Legal in ${esc(D.billing.address.state)} only`] : ['licensed', 'US-licensed only'], ['all', 'Select all'], ['none', 'Clear']];
        return card(`${head(`My sportsbooks <span class="acx-mono acx-count">${booksOn()} of ${booksAll()}</span>`, '', 'Choose which books show as odds columns and links. Edge, EV and fair odds always use every book we track.')}
            <div class="acx-presets">${presets.map(([k, l]) => `<button type="button" class="acx-preset" data-act="books-preset" data-v="${k}">${l}</button>`).join('')}</div>
            ${D.books.map((g, gi) => `<div class="acx-bgroup"><div><span class="acx-label">${esc(g.title)}</span> <span class="acx-help acx-help--sm">${esc(g.sub)}</span></div>
                <div class="acx-bgrid">${g.books.map((b, bi) => `<button type="button" class="acx-bchip${b.on ? ' is-on' : ''}" data-act="book" data-g="${gi}" data-b="${bi}" role="checkbox" aria-checked="${b.on}"><span class="acx-box">${b.on ? '✓' : ''}</span><span class="acx-ell">${esc(b.name)}</span></button>`).join('')}</div></div>`).join('')}
            ${!stateGroup ? `<span class="acx-note">Availability differs by state. Set your billing address to see the books licensed where you are once we have your state’s list.</span>` : ''}
            <span class="acx-autosave">Changes save automatically</span>`);
    }
    let booksT = null;
    function saveBooks() {
        clearTimeout(booksT);
        booksT = setTimeout(() => {
            const all = D.books.every(g => g.books.every(b => b.on));
            const keys = D.books.flatMap(g => g.books.filter(b => b.on).map(b => b.key));
            post('statsight_save_active_books', { books: all ? 'null' : JSON.stringify(keys) }).then(j => flashSaved(!!j.success)).catch(() => flashSaved(false));
        }, 400);
    }

    // ── Privacy & community ──────────────────────────────────────────────
    const PRIV = [['watch', 'Public watchlist', 'Others can follow you and see the props you track.', 'statsight_set_public_watchlist'],
        ['record', 'Public pick record', `Show your W/L and appear on the leaderboard (${D.record.min}+ graded picks).`, 'statsight_set_record_public'],
        ['colls', 'Public collections', 'Show your saved groups on your profile.', 'statsight_set_collections_public']];
    function renderPrivacy() {
        const r = D.record, pct = Math.min(100, r.n30 / r.min * 100);
        const f = S.following;
        return `<section class="acx-card acx-toggles">${PRIV.map(([k, l, sub]) => `<button type="button" class="acx-toggle" data-act="priv" data-v="${k}" role="switch" aria-checked="${D.privacy[k]}"><span><b>${l}</b><small>${sub}</small></span><i class="acx-switch${D.privacy[k] ? ' is-on' : ''}"></i></button>`).join('')}</section>
            <div class="acx-pair">
            ${card(`${head('Your pick record', `<a href="${esc(D.urls.profile)}">View profile ›</a>`)}
                <span class="acx-rec"><b class="acx-mono">${r.w}–${r.l}${r.p ? ` <small>· ${r.p}P</small>` : ''}</b><span class="acx-help">${r.w + r.l + r.p} graded pick${r.w + r.l + r.p === 1 ? '' : 's'}</span></span>
                <div class="acx-progress"><div><span>Progress to the leaderboard (last 30 days)</span><span class="acx-mono">${Math.min(r.n30, r.min)} / ${r.min}</span></div><i><em style="width:${pct}%"></em></i>
                <span class="acx-note">Only props saved before game start count toward your record.</span></div>`)}
            ${card(`${head(`Following <span class="acx-mono acx-count">${f ? f.length : ''}</span>`, `<a href="${esc(D.urls.community)}">Discover ›</a>`)}
                ${f == null ? '<span class="acx-help">Loading…</span>' : f.length ? f.map(u => `<div class="acx-follow"><a href="${esc(D.urls.community + 'user/' + u.user_id + '/')}"><span class="acx-av acx-av--sm">${esc(String(u.display_name || '?').charAt(0).toUpperCase())}</span><b>${esc(u.display_name)}</b></a><button type="button" class="acx-link acx-link--dim" data-act="unfollow" data-id="${u.user_id}">Unfollow</button></div>`).join('') : '<span class="acx-help">You’re not following anyone.</span>'}`)}
            </div>`;
    }

    // ── Profile & security ───────────────────────────────────────────────
    function renderProfile() {
        const u = D.user;
        const field = (name, label, val, hint, attrs = '') => `<label>${label}<input name="${name}" value="${esc(val)}" ${attrs}>${hint ? `<small>${hint}</small>` : ''}</label>`;
        return card(`${head('Profile')}<form class="acx-form acx-form--grid" id="acx-profile">
                ${field('first_name', 'First name', u.first, '', 'autocomplete="given-name"')}
                ${field('last_name', 'Last name', u.last, '', 'autocomplete="family-name"')}
                ${field('display_name', 'Display name', u.name, 'Shown on your public profile and leaderboard', 'maxlength="60" required')}
                ${field('login', 'Username', u.login, 'Used to sign in · can’t be changed', 'readonly aria-readonly="true"')}
                ${field('email', 'Email', u.email, u.pendingEmail ? `Waiting for you to confirm ${esc(u.pendingEmail)} — check that inbox` : 'Used for login, receipts and email alerts. Changing it sends a confirmation link.', 'type="email" autocomplete="email" required')}
                <div class="acx-form__btns"><button type="submit" class="acx-btn acx-btn--primary">Save changes</button><span class="acx-help" id="acx-profile-msg">${esc(S.profileMsg)}</span></div></form>`)
            + `<section class="acx-card acx-row"><div><h2>Password</h2><span class="acx-help">${u.pw ? 'Last changed ' + esc(u.pw) : 'Use a long password you don’t use elsewhere.'}</span></div><button type="button" class="acx-btn" data-act="pw">Change password</button></section>`
            + `<section class="acx-card acx-row acx-danger"><div><h2>Delete account</h2><span class="acx-help">Scheduled for 30 days, reversible from your confirmation email.${PLAN !== 'free' && D.billing.source === 'subscription' ? ` Your ${PLAN === 'sharp' ? 'Sharp' : 'Pro'} plan stops renewing immediately.` : ''}</span></div><button type="button" class="acx-btn acx-btn--danger" data-act="delete">Delete account…</button></section>`;
    }

    // ── Render ───────────────────────────────────────────────────────────
    function render() {
        renderNav();
        $('acx-main').innerHTML = { billing: renderBilling, notifications: renderNotifications, books: renderBooks, privacy: renderPrivacy, profile: renderProfile }[S.sec]();
        renderSavedNote();
    }
    function go(sec) {
        S.sec = sec;
        history.replaceState(null, '', D.urls.account + (sec === 'billing' ? '' : '?section=' + sec));
        render(); load();
        if (window.matchMedia('(max-width: 759px)').matches) $('acx-main').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function load() {
        if (S.sec === 'notifications') {
            if (S.alerts == null) post('statsight_acct_alerts', {}).then(j => { S.alerts = j.success ? j.data : []; render(); });
            if (S.push == null) checkPush();
        }
        if (S.sec === 'privacy' && S.following == null) {
            fetch(AJAX + '?' + new URLSearchParams({ action: 'statsight_get_following', nonce: NONCE }), { credentials: 'same-origin' }).then(r => r.json())
                .then(j => { S.following = j.success ? j.data : []; render(); });
        }
    }

    // ── Rules autosave ───────────────────────────────────────────────────
    let rulesT = null;
    function saveRules() {
        clearTimeout(rulesT);
        rulesT = setTimeout(() => {
            const rules = S.rules.map(r => { const t = RULE_TYPES[r.type]; return { id: r.id, type: r.type, threshold: t.verb ? (r.threshold != null && r.threshold >= t.min && r.threshold <= t.max ? r.threshold : t.def) : null, sport: r.sport, outcome: r.outcome, channel: r.channel }; });
            fetch(AJAX + '?' + new URLSearchParams({ action: 'statsight_save_notifications', nonce: NONCE, rules: JSON.stringify(rules) }), { credentials: 'same-origin' })
                .then(r => r.json()).then(j => flashSaved(!!j.success)).catch(() => flashSaved(false));
        }, 350);
    }

    // ── Push ─────────────────────────────────────────────────────────────
    function checkPush() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) { S.push = 'unsupported'; render(); return; }
        if (Notification.permission === 'denied') { S.push = 'denied'; render(); return; }
        navigator.serviceWorker.getRegistration().then(reg => reg ? reg.pushManager.getSubscription() : null)
            .then(sub => { S.push = !!sub; render(); }).catch(() => { S.push = false; render(); });
    }
    const b64 = s => { const p = '='.repeat((4 - s.length % 4) % 4); const raw = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...raw].map(c => c.charCodeAt(0))); };
    async function togglePush() {
        try {
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();
            if (sub) {
                await post('statsight_push_unsubscribe', { endpoint: sub.endpoint }, EV_NONCE);
                await sub.unsubscribe(); S.push = false; toast('Push notifications are off for this device');
            } else {
                if (!D.vapid) { toast('Push notifications aren’t set up yet.'); return; }
                const ns = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(D.vapid) });
                await post('statsight_push_subscribe', { endpoint: ns.endpoint, p256dh: btoa(String.fromCharCode(...new Uint8Array(ns.getKey('p256dh')))), auth: btoa(String.fromCharCode(...new Uint8Array(ns.getKey('auth')))) }, EV_NONCE);
                S.push = true; toast('Push notifications are on for this device');
            }
        } catch (err) {
            if (err && err.name === 'NotAllowedError') S.push = 'denied'; else toast('Something went wrong: ' + (err && err.message || 'try again'));
        }
        render();
    }

    // ── Modals ───────────────────────────────────────────────────────────
    function modal(html) { const m = $('acx-modal'); m.innerHTML = `<div class="acx-dialog" role="dialog" aria-modal="true">${html}</div>`; m.hidden = false; m.querySelector('input,button')?.focus(); }
    function closeModal() { $('acx-modal').hidden = true; $('acx-modal').innerHTML = ''; }
    $('acx-modal').addEventListener('click', e => { if (e.target.id === 'acx-modal' || e.target.closest('[data-act="modal-close"]')) closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('acx-modal').hidden) closeModal(); });

    // ── Events ───────────────────────────────────────────────────────────
    const root = $('acx');
    root.addEventListener('change', e => {
        const row = e.target.closest('.acx-rule');
        if (!row || !e.target.dataset.f) return;
        const r = S.rules[+row.dataset.i];
        r[e.target.dataset.f] = e.target.value;
        if (e.target.dataset.f === 'type') { const t = RULE_TYPES[r.type]; r.threshold = t.verb ? t.def : null; }
        render(); saveRules();
    });
    root.addEventListener('submit', e => {
        e.preventDefault();
        const f = new FormData(e.target);
        const btn = e.target.querySelector('[type="submit"]');
        btn.disabled = true;
        if (e.target.id === 'acx-addr') {
            post('statsight_acct_address', Object.fromEntries(f)).then(j => {
                btn.disabled = false;
                if (!j.success) { toast(j.data?.message || 'Couldn’t save the address.'); return; }
                D.billing = j.data.billing; D.books = j.data.books; S.editAddr = false; toast('Billing address saved'); render();
            });
        } else if (e.target.id === 'acx-profile') {
            post('statsight_acct_profile', { first_name: f.get('first_name'), last_name: f.get('last_name'), display_name: f.get('display_name'), email: f.get('email') }).then(j => {
                btn.disabled = false;
                if (!j.success) { S.profileMsg = j.data?.message || 'Couldn’t save.'; render(); return; }
                D.user.first = f.get('first_name'); D.user.last = f.get('last_name'); D.user.name = f.get('display_name');
                if (j.data.pending_email) D.user.pendingEmail = j.data.pending_email;
                S.profileMsg = j.data.pending_email ? `Saved. We sent a confirmation link to ${j.data.pending_email}.` : 'Saved.';
                render();
            });
        } else if (e.target.id === 'acx-pw') {
            if (f.get('new') !== f.get('confirm')) { $('acx-pw-err').textContent = 'The new passwords don’t match.'; btn.disabled = false; return; }
            post('statsight_acct_password', { current: f.get('current'), new: f.get('new') }).then(j => {
                btn.disabled = false;
                if (!j.success) { $('acx-pw-err').textContent = j.data?.message || 'Couldn’t change your password.'; return; }
                D.user.pw = 'just now'; closeModal(); toast('Password changed'); render();
            });
        }
    });
    root.addEventListener('input', e => {
        if (e.target.id === 'acx-del-input') $('acx-del-go').disabled = e.target.value.trim() !== 'DELETE';
    });
    root.addEventListener('click', e => {
        const b = e.target.closest('[data-act]');
        if (!b) return;
        const act = b.dataset.act;
        if (act === 'sec') return go(b.dataset.v);
        if (act === 'addr-edit') { S.editAddr = true; render(); return; }
        if (act === 'addr-cancel') { S.editAddr = false; render(); return; }
        if (act === 'plan-cancel' || act === 'plan-resume') {
            const cancel = act === 'plan-cancel';
            if (cancel) {
                modal(`<h3>Cancel your plan?</h3><p>Your plan stops renewing. You keep every feature until ${esc(D.billing.renews || 'the end of this billing period')}, and you can resume any time before then.</p>
                    <div class="acx-dialog__btns"><button type="button" class="acx-btn" data-act="modal-close">Keep plan</button><button type="button" class="acx-btn acx-btn--danger" data-act="plan-cancel-go">Cancel plan</button></div>`);
                return;
            }
        }
        if (act === 'plan-cancel-go' || act === 'plan-resume') {
            post('statsight_acct_plan', { op: act === 'plan-resume' ? 'resume' : 'cancel' }).then(j => {
                closeModal();
                if (!j.success) { toast(j.data?.message || 'Couldn’t update your plan.'); return; }
                D.billing = j.data.billing; toast(act === 'plan-resume' ? 'Your plan will renew as normal' : 'Your plan won’t renew'); render();
            });
            return;
        }
        if (act === 'push') return togglePush();
        if (act === 'rule-add') { S.rules.push({ id: String(Date.now()), type: 'ev_threshold', threshold: 5, sport: 'all', outcome: 'any', channel: 'push' }); render(); saveRules(); return; }
        if (act === 'rule-del') { S.rules.splice(+b.closest('.acx-rule').dataset.i, 1); render(); saveRules(); return; }
        if (act === 'rule-step') {
            const r = S.rules[+b.closest('.acx-rule').dataset.i], t = RULE_TYPES[r.type];
            const cur = r.threshold != null && r.threshold >= t.min && r.threshold <= t.max ? r.threshold : t.def;
            r.threshold = Math.round(Math.min(t.max, Math.max(t.min, cur + t.step * +b.dataset.d)) * 10) / 10;
            render(); saveRules(); return;
        }
        if (act === 'alert-del') {
            const id = +b.dataset.id;
            S.alerts = S.alerts.filter(a => a.id !== id); render();
            post('statsight_prop_alert_delete', { id }).then(j => { if (!j.success) toast('Couldn’t delete the alert.'); });
            return;
        }
        if (act === 'book') { const bk = D.books[+b.dataset.g].books[+b.dataset.b]; bk.on = !bk.on; render(); saveBooks(); return; }
        if (act === 'books-preset') {
            const v = b.dataset.v;
            D.books.forEach(g => g.books.forEach(bk => { bk.on = v === 'all' ? true : v === 'none' ? false : g.key === v; }));
            render(); saveBooks(); return;
        }
        if (act === 'priv') {
            const k = b.dataset.v, row = PRIV.find(p => p[0] === k), on = !D.privacy[k];
            D.privacy[k] = on; render();
            fetch(AJAX + '?' + new URLSearchParams({ action: row[3], nonce: NONCE, public: on ? 1 : 0 }), { method: 'POST', credentials: 'same-origin' })
                .then(r => r.json()).then(j => { if (!j.success) { D.privacy[k] = !on; render(); toast('Couldn’t update that setting.'); } else toast(`${row[1]} ${on ? 'on' : 'off'}`); });
            return;
        }
        if (act === 'unfollow') {
            const id = +b.dataset.id;
            S.following = S.following.filter(u => +u.user_id !== id); render();
            fetch(AJAX + '?' + new URLSearchParams({ action: 'statsight_follow', nonce: NONCE, user_id: id, action_type: 'unfollow' }), { method: 'POST', credentials: 'same-origin' });
            return;
        }
        if (act === 'pw') {
            modal(`<h3>Change password</h3><form id="acx-pw" class="acx-form">
                <label>Current password<input type="password" name="current" autocomplete="current-password" required></label>
                <label>New password<input type="password" name="new" autocomplete="new-password" minlength="8" required><small>At least 8 characters.</small></label>
                <label>Confirm new password<input type="password" name="confirm" autocomplete="new-password" minlength="8" required></label>
                <label class="acx-show"><input type="checkbox" data-act="pw-show"> Show passwords</label>
                <span class="acx-err" id="acx-pw-err"></span>
                <div class="acx-dialog__btns"><button type="button" class="acx-btn" data-act="modal-close">Cancel</button><button type="submit" class="acx-btn acx-btn--primary">Change password</button></div></form>`);
            return;
        }
        if (act === 'pw-show') { document.querySelectorAll('#acx-pw input[name]').forEach(i => { i.type = b.checked ? 'text' : 'password'; }); return; }
        if (act === 'delete') {
            modal(`<h3>Delete your account?</h3><p>Your account will be deleted in 30 days. Until then your data is kept, and the email we send you has a link to undo this.${PLAN !== 'free' && D.billing.source === 'subscription' ? ' Your plan stops renewing right away.' : ''} You’ll be signed out.</p>
                <label class="acx-form">Type <b>DELETE</b> to confirm<input id="acx-del-input" autocomplete="off" spellcheck="false" placeholder="DELETE"></label>
                <span class="acx-err" id="acx-del-err"></span>
                <div class="acx-dialog__btns"><button type="button" class="acx-btn" data-act="modal-close">Cancel</button><button type="button" class="acx-btn acx-btn--danger-solid" id="acx-del-go" data-act="delete-go" disabled>Delete account</button></div>`);
            return;
        }
        if (act === 'delete-go') {
            b.disabled = true;
            fetch(AJAX + '?' + new URLSearchParams({ action: 'statsight_delete_account', nonce: NONCE }), { method: 'POST', credentials: 'same-origin' }).then(r => r.json()).then(j => {
                if (!j.success) { $('acx-del-err').textContent = j.data?.message || 'Couldn’t schedule the deletion.'; b.disabled = false; return; }
                $('acx-modal').querySelector('.acx-dialog').innerHTML = `<h3>Deletion scheduled</h3><p>Your account will be deleted on <b>${esc(j.data?.deletion_date || 'in 30 days')}</b>. Check your email for a link to reactivate it. You’ve been signed out.</p>
                    <div class="acx-dialog__btns"><a class="acx-btn acx-btn--primary" href="${esc(<?php echo wp_json_encode( home_url( '/' ) ); ?>)}">Go to xstatiq</a></div>`;
            });
        }
    });

    render(); load();
}());
</script>
