<?php
/**
 * Template Name: Community
 *
 * Discover bettors with graded public records, follow them, see their open picks with live prices and add them to
 * your watchlist; leaderboard and bettor profiles (/community/user/{id}/). Data: inc/community.php.
 */

// Hidden until there are public bettors (statsight_community_on()); admins can still open it.
if ( ! statsight_community_on() ) {
    wp_safe_redirect( home_url( '/props/' ) );
    exit;
}
statsight_require_plan_redirect( 'sharp' );

// Numbers use JetBrains Mono, as on the Props, Best Value, AI Picks and Watchlist pages.
wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );
get_header();

$profile_user_id = (int) get_query_var( 'community_user_id', 0 );
?>

<div class="cmx" id="cmx" data-profile="<?php echo esc_attr( $profile_user_id ); ?>">
    <div id="cmx-app"><div class="cmx-empty">Loading&hellip;</div></div>
    <p class="cmx-foot">Community records are graded automatically at the odds each pick was saved, and only picks saved before the game started count. Past results don't guarantee future ones. 21+ · Bet responsibly.</p>
    <div class="cmx-toast" id="cmx-toast" role="status" hidden></div>
</div>

<script>
(function () {
    const AJAX      = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    const NONCE     = <?php echo wp_json_encode( wp_create_nonce( 'statsight_account' ) ); ?>;
    const EV_NONCE  = <?php echo wp_json_encode( wp_create_nonce( 'statsight_events' ) ); ?>;
    const PROPS     = <?php echo wp_json_encode( home_url( '/props/' ) ); ?>;
    const COMMUNITY = <?php echo wp_json_encode( home_url( '/community/' ) ); ?>;
    const BOOKS     = <?php echo wp_json_encode( statsight_get_book_labels() ); ?>;
    const SPORTS    = <?php echo wp_json_encode( STATSIGHT_CM_SPORTS ); ?>;
    const PROFILE   = +document.getElementById('cmx').dataset.profile || 0;
    /** Sportsbook sites (licensed US books). The odds feed has no bet-slip links, so the book opens on its site. */
    const BOOK_URLS = {
        fanduel: 'https://sportsbook.fanduel.com/', draftkings: 'https://sportsbook.draftkings.com/', betmgm: 'https://sports.betmgm.com/',
        williamhill_us: 'https://sportsbook.caesars.com/', caesars: 'https://sportsbook.caesars.com/', bet365: 'https://www.bet365.com/',
        fanatics: 'https://sportsbook.fanatics.com/', espnbet: 'https://thescore.bet/', betrivers: 'https://www.betrivers.com/',
        hardrockbet: 'https://app.hardrock.bet/', ballybet: 'https://www.ballybet.com/', betparx: 'https://www.betparx.com/',
        fliff: 'https://www.getfliff.com/', circasports: 'https://www.circasports.com/', superbook: 'https://www.superbook.com/',
    };
    const SPORT_CHIPS = [['', 'All sports'], ['basketball_nba', 'NBA'], ['americanfootball_nfl', 'NFL'], ['icehockey_nhl', 'NHL'], ['baseball_mlb', 'MLB']];

    const $ = id => document.getElementById(id);
    const app = $('cmx-app');
    const root = $('cmx');

    // ── State ────────────────────────────────────────────────────────────
    const qs = new URLSearchParams(location.search);
    const S = {
        tab: ['discover', 'following', 'leaderboard'].includes(qs.get('tab')) ? qs.get('tab') : 'discover',
        q: '', sport: '', qual: true, sort: 'clv',
        period: '30d', rank: 'clv',
        pTab: 'open', cOpen: {}, copied: false,
    };
    let HUB = null, PEOPLE = null, BOARD = null, FEED = null, PROF = null;
    const FOLLOW = {};        // user id => following (overrides loaded rows after a click)
    const FOLLOWERS = {};     // user id => follower count after a click

    // ── Helpers ──────────────────────────────────────────────────────────
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const fmtO = o => o == null || isNaN(o) ? '—' : (o > 0 ? '+' + o : String(o));
    const dec = o => o > 0 ? 1 + o / 100 : 1 + 100 / -o;
    const sg = (x, d = 1) => x == null ? '—' : (x >= 0 ? '+' : '−') + Math.abs(x).toFixed(d);
    const pos = v => v == null ? 'is-mid' : v > 0 ? 'is-pos' : v < 0 ? 'is-neg' : 'is-mid';
    const utc = s => s ? new Date(String(s).replace(' ', 'T') + 'Z') : null;
    const bookName = k => !k ? '—' : (BOOKS[k] || k.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()));
    const lineText = l => String(l).replace(/\.0+$/, '');
    const isMobile = () => window.matchMedia('(max-width: 719px)').matches;
    const av = (p, size) => `<span class="cmx-av cmx-av--${size}" style="background:oklch(0.32 0.07 ${p.hue});color:oklch(0.85 0.1 ${p.hue})" aria-hidden="true">${esc((p.name || '?').trim().charAt(0).toUpperCase())}</span>`;
    const following = p => FOLLOW[p.id] ?? p.following;
    const followers = p => FOLLOWERS[p.id] ?? p.followers;
    const profileUrl = id => COMMUNITY + 'user/' + id + '/';
    const pickText = p => p.yesno ? `${p.side === 'over' ? 'Yes' : 'No'} · ${p.label}` : `${p.side === 'over' ? 'Over' : 'Under'} ${lineText(p.line)} ${p.label}`;
    const propHref = p => PROPS + '?' + new URLSearchParams({ sport: p.sport, event: p.event, market: String(p.market || '').replace(/_alternate$/, ''), player: p.player }).toString();
    function when(start) {
        const d = utc(start);
        if (!d || isNaN(d)) return '';
        const t = d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
        const day = x => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
        const diff = Math.round((day(d) - day(new Date())) / 864e5);
        if (diff === 0) return (d.getHours() >= 17 ? 'Tonight ' : 'Today ') + t;
        if (diff === 1) return 'Tomorrow ' + t;
        return d.toLocaleDateString('en-US', { weekday: 'short' }) + ' ' + t;
    }
    function ago(added) {
        const d = utc(added);
        if (!d) return '';
        const m = Math.max(1, Math.round((Date.now() - d.getTime()) / 60000));
        return m < 60 ? m + 'm ago' : m < 1440 ? Math.round(m / 60) + 'h ago' : Math.round(m / 1440) + 'd ago';
    }
    const shortDate = s => { const d = utc(s); return d && !isNaN(d) ? d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) : '—'; };
    const monthYear = s => { const d = utc(s); return d && !isNaN(d) ? d.toLocaleDateString('en-US', { month: 'short', year: 'numeric' }) : ''; };

    function post(action, data, nonce) {
        return fetch(AJAX, {
            method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action, nonce: nonce || NONCE, ...data }).toString(),
        }).then(r => r.json());
    }
    let toastTimer = null;
    function toast(text) {
        const el = $('cmx-toast');
        el.textContent = text; el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.hidden = true; }, 3000);
    }

    // ── Pieces ───────────────────────────────────────────────────────────
    function followBtn(p, style) {
        const on = following(p);
        const cls = style === 'quiet' ? `cmx-fbtn cmx-fbtn--quiet${on ? ' is-on' : ''}` : `cmx-fbtn${on ? ' is-on' : ''}`;
        return `<button type="button" class="${cls}" data-act="follow" data-id="${p.id}" aria-pressed="${on}">${on ? 'Following ✓' : 'Follow'}</button>`;
    }
    function spark(p) {
        const v = p.spark && p.spark.length ? p.spark : [0, 0];
        const lo = Math.min(0, ...v), hi = Math.max(0, ...v), sp = Math.max(hi - lo, 0.001);
        const y = x => (30 - (x - lo) / sp * 28).toFixed(1);
        const d = v.map((x, i) => (i ? 'L' : 'M') + (i * 96 / (v.length - 1)).toFixed(1) + ' ' + y(x)).join(' ');
        const c = p.units >= 0 ? '#4ade80' : '#f87171';
        return `<svg class="cmx-spark" width="96" height="32" viewBox="0 0 96 32" aria-hidden="true"><path d="M0 ${y(0)} L96 ${y(0)}" stroke="#2a2f38" stroke-width="1" stroke-dasharray="2 3" fill="none"/><path d="${d}" stroke="${c}" stroke-width="1.75" fill="none" stroke-linejoin="round" stroke-linecap="round"/></svg>`;
    }
    function card(p) {
        const latest = p.latest;
        const foot = latest
            ? `<span class="cmx-card__flabel">${p.open > 1 ? 'LATEST · ' + p.open + ' OPEN' : 'LATEST'}</span><span class="cmx-card__ftxt">${esc(latest.player + ' ' + pickText(latest))}</span>${latest.now != null ? `<b class="cmx-mono">${fmtO(latest.now)}</b>` : ''}`
            : `<span class="cmx-card__flabel">FOCUS</span><span class="cmx-card__ftxt">${esc(p.focus || 'No picks yet')}</span>`;
        return `<div class="cmx-card" data-href="${esc(profileUrl(p.id))}">
            <div class="cmx-card__top">${av(p, 40)}
                <a class="cmx-card__who" href="${esc(profileUrl(p.id))}"><b>${esc(p.name)}</b><span>${followers(p).toLocaleString()} follower${followers(p) === 1 ? '' : 's'}${p.focus ? ' · ' + esc(p.focus) : ''}</span></a>
                ${followBtn(p, 'quiet')}</div>
            <div class="cmx-card__main" title="Units over the last 30 days, 1 unit per pick at saved odds">
                <div><b class="cmx-mono ${p.units >= 0 ? 'is-pos' : 'is-neg'}">${sg(p.units)}u</b>
                    <span><span class="cmx-mono cmx-wl">${p.w}–${p.l}</span> · <span class="cmx-mono ${pos(p.clv)}">${p.clv == null ? '—' : sg(p.clv) + '%'}</span> CLV</span></div>
                ${spark(p)}</div>
            <div class="cmx-card__foot">${foot}<span class="cmx-chev">›</span></div>
        </div>`;
    }
    function pickRow(f, withUser) {
        const better = f.now != null && dec(f.now) > dec(f.odds), same = f.now === f.odds;
        const move = f.now == null ? ['no price now', '#8b9099'] : same ? ['same as pick', '#8b9099'] : better ? [`better than their ${fmtO(f.odds)}`, '#4ade80'] : [`was ${fmtO(f.odds)}`, '#f5b83d'];
        const url = BOOK_URLS[f.nbook];
        const price = f.now == null ? '<b class="cmx-mono cmx-pick__now">—</b>'
            : url ? `<a class="cmx-mono cmx-pick__now" href="${esc(url)}" target="_blank" rel="noopener" title="Open ${esc(bookName(f.nbook))}">${fmtO(f.now)}</a>` : `<b class="cmx-mono cmx-pick__now">${fmtO(f.now)}</b>`;
        const who = withUser ? `<a class="cmx-pick__user" href="${esc(profileUrl(f.user))}">${esc(f.name)}</a> <span class="cmx-dim">picked</span> ` : '';
        const on = !!f.mine;
        return `<div class="cmx-pick">
            ${withUser ? `<a href="${esc(profileUrl(f.user))}" tabindex="-1">${av({ name: f.name, hue: f.hue }, 32)}</a>` : ''}
            <div class="cmx-pick__text"><span>${who}<a class="cmx-pick__player" href="${esc(propHref(f))}">${esc(f.player)}</a> <span class="cmx-pick__what">${esc(pickText(f))}</span>${withUser ? '' : ` <span class="cmx-mono cmx-dim">${fmtO(f.odds)}</span>`}</span>
                <small>${esc(f.matchup)} · ${esc(when(f.start))} · picked ${esc(ago(f.added))}</small></div>
            <div class="cmx-pick__price">${price}<small style="color:${move[1]}">${esc(f.nbook ? bookName(f.nbook) + ' · ' : '')}${esc(move[0])}</small></div>
            <button type="button" class="cmx-tail${on ? ' is-on' : ''}" data-act="tail" data-id="${f.id}" aria-pressed="${on}" title="${on ? 'Remove from your watchlist' : 'Add to your watchlist at the best price now'}">${on ? '✓ On watchlist' : '+ Watchlist'}</button>
        </div>`;
    }
    const seg = (cur, act, opts) => `<div class="cmx-seg">${opts.map(([v, l]) => `<button type="button" class="${v === cur ? 'is-on' : ''}" data-act="${act}" data-v="${v}">${l}</button>`).join('')}</div>`;

    // ── Hub ──────────────────────────────────────────────────────────────
    function hubHead() {
        const pub = HUB && HUB.me.public;
        const nF = HUB ? Object.keys(FOLLOW).length ? countFollowing() : HUB.following : 0;
        const tab = (k, l, n) => `<button type="button" class="cmx-tab${S.tab === k ? ' is-on' : ''}" role="tab" aria-selected="${S.tab === k}" data-act="tab" data-v="${k}">${l}${n ? `<span>${n}</span>` : ''}</button>`;
        return `<div class="cmx-head">
                <div class="cmx-head__text"><h1 class="cmx-title">Community</h1><p class="cmx-sub">Follow bettors with a real, graded record — and add their picks to your watchlist.</p></div>
                ${HUB ? `<div class="cmx-priv"><span>Your record is <b class="${pub ? 'is-pos' : ''}">${pub ? 'public' : 'private'}</b></span><button type="button" data-act="privacy" title="${pub ? 'Hide your watchlist and record from Community' : 'Show your watchlist and record in Community, so people can follow you and you can be ranked'}">${pub ? 'Make private' : 'Make public'}</button></div>` : ''}
            </div>
            <div class="cmx-tabs" role="tablist">${tab('discover', 'Discover')}${tab('following', 'Following', nF)}${tab('leaderboard', 'Leaderboard')}</div>`;
    }
    function countFollowing() {
        // The server count, adjusted by follows/unfollows made on this page.
        let n = HUB.following;
        Object.entries(FOLLOW).forEach(([id, on]) => { if (on !== BASE_FOLLOW[id]) n += on ? 1 : -1; });
        return Math.max(0, n);
    }
    const BASE_FOLLOW = {};   // follow state as first loaded, for the tab count
    function noteFollow(rows) { (rows || []).forEach(p => { if (!(p.id in BASE_FOLLOW)) BASE_FOLLOW[p.id] = !!p.following; }); }

    function renderDiscover() {
        if (!HUB) return '<div class="cmx-empty">Loading…</div>';
        const searching = S.q.trim() !== '' || S.sport !== '';
        const chips = SPORT_CHIPS.map(([v, l]) => `<button type="button" class="cmx-chip${S.sport === v ? ' is-on' : ''}" data-act="sport" data-v="${v}">${l}</button>`).join('');
        let h = `<div class="cmx-controls">
            <input type="search" id="cmx-q" class="cmx-search" value="${esc(S.q)}" placeholder="Search bettors by name, sport, player or market — e.g. “rebounds”" autocomplete="off" aria-label="Search bettors">
            <div class="cmx-filters"><div class="cmx-chips">${chips}</div>
                <button type="button" class="cmx-qual${S.qual ? ' is-on' : ''}" data-act="qual" role="checkbox" aria-checked="${S.qual}" title="Bettors with ${HUB.me.min}+ graded picks in the last 30 days"><span class="cmx-box">${S.qual ? '✓' : ''}</span>${HUB.me.min}+ graded picks only</button>
                <span class="cmx-count">${HUB.bettors.toLocaleString()} bettor${HUB.bettors === 1 ? '' : 's'} · ${HUB.ranked.toLocaleString()} ranked</span></div></div>`;
        if (!searching) {
            h += HUB.sections.map(sec => `<section class="cmx-sec">
                <div class="cmx-sec__head"><span class="cmx-sec__title">${esc(sec.title)}</span><span class="cmx-sec__sub">${esc(sec.sub)}</span>
                    ${sec.more === 'board' ? `<button type="button" data-act="tab" data-v="leaderboard">See all ›</button>` : sec.more.startsWith('sport:') ? `<button type="button" data-act="sport" data-v="${esc(sec.more.slice(6))}">See all ${esc(SPORTS[sec.more.slice(6)] || '')} ›</button>` : ''}</div>
                <div class="cmx-grid">${sec.people.map(card).join('')}</div></section>`).join('');
            if (!HUB.sections.length) h += `<div class="cmx-empty">No public records yet. Make yours public and be the first on the board.</div>`;
            h += `<button type="button" class="cmx-cta" data-act="tab" data-v="leaderboard"><span><b>${HUB.ranked ? `Browse all ${HUB.ranked.toLocaleString()} ranked bettors` : 'See the leaderboard'}</b> <span class="cmx-dim">— filter by period and stat</span></span><span class="cmx-link">Leaderboard ›</span></button>`;
        } else {
            const rows = PEOPLE ? PEOPLE.rows : null;
            h += `<div class="cmx-results">
                <div class="cmx-results__head"><span><b>${PEOPLE ? PEOPLE.total : '…'}</b> result${PEOPLE && PEOPLE.total === 1 ? '' : 's'}</span>
                    ${seg(S.sort, 'sort', [['clv', 'Top CLV'], ['units', 'Most units'], ['followers', 'Most followed']])}</div>
                <div class="cmx-table"><div class="cmx-table__in cmx-table__in--600">
                    <div class="cmx-trow cmx-thead cmx-cols-search"><span>BETTOR</span><span>PICKS</span><span>RECORD</span><span>UNITS</span><span>CLV</span><span></span></div>
                    ${rows == null ? '<div class="cmx-tnote">Searching…</div>' : rows.map(p => `<div class="cmx-trow cmx-cols-search">
                        <a class="cmx-bettor" href="${esc(profileUrl(p.id))}">${av(p, 28)}<span><b>${esc(p.name)}</b><small>${esc(p.focus || '—')} · ${followers(p).toLocaleString()} followers</small></span></a>
                        <span class="cmx-mono ${p.n < HUB.me.min ? 'is-amber' : 'cmx-dim2'}" title="${p.n < HUB.me.min ? 'Fewer than ' + HUB.me.min + ' graded picks — small sample' : ''}">${p.n}</span>
                        <span class="cmx-mono">${p.w}–${p.l}</span>
                        <span class="cmx-mono cmx-b ${p.units >= 0 ? 'is-pos' : 'is-neg'}">${sg(p.units)}u</span>
                        <span class="cmx-mono ${pos(p.clv)}">${p.clv == null ? '—' : sg(p.clv) + '%'}</span>
                        ${followBtn(p)}</div>`).join('')}
                    ${rows && !rows.length ? `<div class="cmx-tnote">No bettors match. Try a player, market or sport${S.qual ? ' — or untick “' + HUB.me.min + '+ graded picks only”' : ''}.</div>` : ''}
                </div></div>
                ${rows && PEOPLE.total > rows.length ? '<button type="button" class="cmx-more" data-act="people-more">Load more</button>' : ''}</div>`;
        }
        h += `<p class="cmx-note">Stats are last 30 days, graded at each bettor's saved odds. Only public records are shown.</p>`;
        return h;
    }

    function renderFollowing() {
        if (!FEED) return '<div class="cmx-empty">Loading…</div>';
        const nF = countFollowing();
        if (FEED.feed.length) {
            return `<div class="cmx-feedhead"><span class="cmx-sec__title">OPEN PICKS FROM PEOPLE YOU FOLLOW · ${FEED.feed.length}</span><span class="cmx-sec__sub">Newest first · prices are live</span></div>
                <div class="cmx-feed">${FEED.feed.map(f => pickRow(f, true)).join('')}</div>${followingList()}`;
        }
        if (nF > 0) {
            return `<div class="cmx-emptycard"><div><b>No open picks right now</b><span>When the ${nF === 1 ? 'bettor' : nF + ' bettors'} you follow save a pick for an upcoming game, it shows up here with a live price.</span></div></div>${followingList()}`;
        }
        const sug = FEED.suggest.map(s => `<div class="cmx-sug">${av(s, 28)}<a href="${esc(profileUrl(s.id))}"><b>${esc(s.name)}</b><small class="cmx-mono ${s.units >= 0 ? 'is-pos' : 'is-neg'}">${sg(s.units)}u · ${s.clv == null ? '—' : sg(s.clv) + '%'} CLV</small></a>${followBtn(s)}</div>`).join('');
        return `<div class="cmx-emptycard"><div><b>You're not following anyone yet</b><span>Follow a few bettors and their open picks land here, with live prices.</span></div>${sug ? `<div class="cmx-sugs">${sug}</div>` : `<button type="button" class="cmx-link" data-act="tab" data-v="discover">Discover bettors ›</button>`}</div>`;
    }
    function followingList() {
        const people = FEED.people.filter(p => following(p));
        if (!people.length) return '';
        return `<div class="cmx-flist"><span class="cmx-sec__title">YOU FOLLOW · ${people.length}</span><div class="cmx-flist__row">${people.map(p => `<span class="cmx-fperson"><a href="${esc(profileUrl(p.id))}">${av(p, 28)}<b>${esc(p.name)}</b></a>${followBtn(p, 'quiet')}</span>`).join('')}</div></div>`;
    }

    function renderBoard() {
        const B = BOARD;
        const hd = (k, l) => S.rank === k ? l + ' ▾' : l;
        let h = `<div class="cmx-boardbar">${seg(S.period, 'period', [['7d', '7d'], ['30d', '30d'], ['season', 'Season']])}
            ${seg(S.rank, 'rank', [['clv', 'Rank by CLV'], ['units', 'Rank by Units'], ['roi', 'Rank by ROI']])}
            <span class="cmx-count" title="${S.period === 'season' ? 'Season = the last 12 months' : ''}">Min. ${B ? B.min : '…'} graded picks · public records only</span></div>`;
        if (!B) return h + '<div class="cmx-empty">Loading…</div>';
        const you = !B.me.public ? 'Your record is private — make it public to be ranked'
            : B.me.rank ? `You're ranked #${B.me.rank}` : `Not ranked yet — ${B.me.n} of ${B.min} graded picks`;
        const pct = Math.min(100, B.me.n / B.min * 100);
        h += `<div class="cmx-table"><div class="cmx-table__in cmx-table__in--640">
            <div class="cmx-trow cmx-thead cmx-cols-board"><span>#</span><span>BETTOR</span><span>PICKS</span><span>RECORD</span><span>${hd('units', 'UNITS')}</span><span>${hd('roi', 'ROI')}</span><span title="Closing line value — the best long-run skill signal">${hd('clv', 'CLV')}</span><span></span></div>
            ${B.rows.map(p => `<div class="cmx-trow cmx-cols-board${following(p) ? ' is-followed' : ''}">
                <span class="cmx-mono cmx-b" style="color:${p.rank <= 3 ? '#e8eaed' : '#6b717c'}">${p.rank}</span>
                <a class="cmx-bettor" href="${esc(profileUrl(p.id))}">${av(p, 28)}<span><b>${esc(p.name)}</b><small>${esc(p.focus || '—')}</small></span></a>
                <span class="cmx-mono cmx-dim2">${p.n}</span><span class="cmx-mono">${p.w}–${p.l}</span>
                <span class="cmx-mono cmx-b ${p.units >= 0 ? 'is-pos' : 'is-neg'}">${sg(p.units)}u</span>
                <span class="cmx-mono ${pos(p.roi)}">${p.roi == null ? '—' : sg(p.roi) + '%'}</span>
                <span class="cmx-mono ${pos(p.clv)}">${p.clv == null ? '—' : sg(p.clv) + '%'}</span>
                ${p.id === HUB_ME_ID ? '<span></span>' : followBtn(p)}</div>`).join('')}
            ${!B.rows.length ? `<div class="cmx-tnote">Nobody has ${B.min}+ graded picks in this period yet.</div>` : ''}
            <div class="cmx-tfoot"><span>${B.total ? `Showing 1–${B.rows.length} of ${B.total} ranked` : ''}</span>${B.total > B.rows.length ? '<button type="button" data-act="board-more">Load more</button>' : ''}</div>
            <div class="cmx-you"><span class="cmx-mono cmx-dim">${B.me.rank || '—'}</span><span><b>You</b><small>${esc(you)}</small></span>
                ${B.me.public && !B.me.rank ? `<span class="cmx-you__prog"><i><em style="width:${pct}%"></em></i><span class="cmx-mono">${B.me.n} / ${B.min}</span></span>` : !B.me.public ? '<button type="button" class="cmx-link" data-act="privacy">Make public</button>' : '<span></span>'}</div>
        </div></div>`;
        return h;
    }
    const HUB_ME_ID = <?php echo (int) get_current_user_id(); ?>;

    // ── Profile ──────────────────────────────────────────────────────────
    function renderProfile() {
        const back = `<a class="cmx-back" href="${esc(COMMUNITY)}">← Community</a>`;
        if (!PROF) return back + '<div class="cmx-empty">Loading…</div>';
        if (PROF.error) return back + `<div class="cmx-empty">${esc(PROF.error)}</div>`;
        const p = PROF.person;
        const tile = (k, v, sub, cls, tip) => `<div class="cmx-tile" title="${esc(tip)}"><span>${k}</span><b class="cmx-mono ${cls}">${v}</b><small>${sub}</small></div>`;
        const hit = p.n ? Math.round(p.w / p.n * 100) + '% hit rate' : 'No graded picks';
        const tiles = PROF.record ? `<div class="cmx-tiles">
            ${tile('Record · 30d', p.n || p.p ? `${p.w}–${p.l}` : '—', hit, '', 'Graded at saved odds; pushes count neither way')}
            ${tile('Units', p.n ? sg(p.units) + 'u' : '—', '1u per pick', p.n ? (p.units >= 0 ? 'is-pos' : 'is-neg') : '', 'Profit at 1 unit per pick, last 30 days')}
            ${tile('ROI', p.roi == null ? '—' : sg(p.roi) + '%', 'Per unit risked', pos(p.roi), 'Units ÷ picks')}
            ${tile('Avg CLV', p.clv == null ? '—' : sg(p.clv) + '%', 'Saved odds vs. closing', pos(p.clv), 'Closing line value: the best long-run skill signal')}</div>`
            : `<div class="cmx-emptycard"><div><b>Record is private</b><span>${esc(p.name)} shares picks but not their graded record.</span></div></div>`;
        const tabs = [['open', 'Open picks', PROF.open.length], ['history', 'History', PROF.history_n], ['collections', 'Collections', PROF.collections.length]]
            .map(([k, l, n]) => `<button type="button" class="cmx-tab${S.pTab === k ? ' is-on' : ''}" role="tab" aria-selected="${S.pTab === k}" data-act="ptab" data-v="${k}">${l}<span>${n}</span></button>`).join('');
        let body = '';
        if (S.pTab === 'open') {
            const tailable = PROF.open.filter(f => !f.mine).length;
            body = PROF.open.length
                ? `${!PROF.own ? `<div class="cmx-tailall"><button type="button" class="cmx-primary${tailable ? '' : ' is-done'}" data-act="tail-all">${tailable ? 'Add all to watchlist' : '✓ All on your watchlist'}</button></div>` : ''}
                   <div class="cmx-feed">${PROF.open.map(f => pickRow(f, false)).join('')}</div>`
                : `<div class="cmx-empty">No open picks right now.</div>`;
        } else if (S.pTab === 'history') {
            const rows = PROF.history.rows;
            const res = r => r.result === 'win' ? ['Hit', 'is-win'] : r.result === 'loss' ? ['Miss', 'is-loss'] : ['Push', ''];
            const fin = r => r.actual == null ? '' : r.yesno ? (r.actual >= 1 ? 'Yes' : 'No') : lineText(r.actual);
            body = !PROF.record ? '' : rows.length ? `<div class="cmx-table"><div class="cmx-table__in cmx-table__in--640">
                <div class="cmx-trow cmx-thead cmx-cols-hist"><span>DATE</span><span>PICK</span><span>GAME</span><span>ODDS</span><span>BOOK</span><span class="cmx-r">RESULT</span></div>
                ${rows.map(r => `<div class="cmx-trow cmx-cols-hist"><span class="cmx-dim">${shortDate(r.start)}</span>
                    <span class="cmx-hpick"><a href="${esc(propHref(r))}">${esc(r.player)}</a><small>${esc(pickText(r))}</small></span>
                    <span class="cmx-ell cmx-dim2">${esc(r.matchup)}</span><span class="cmx-mono">${fmtO(r.odds)}</span><span class="cmx-dim2 cmx-ell">${esc(bookName(r.book))}</span>
                    <span class="cmx-res"><b class="cmx-mono">${esc(fin(r))}</b><i class="cmx-pill ${res(r)[1]}">${res(r)[0]}</i></span></div>`).join('')}
                </div></div>${PROF.history.more ? '<button type="button" class="cmx-more" data-act="hist-more">Load more</button>' : ''}`
                : `<div class="cmx-empty">No graded picks yet.</div>`;
        } else {
            body = PROF.collections.length ? PROF.collections.map(c => {
                const graded = c.legs.filter(l => l.result && l.result !== 'void' && l.result !== 'push');
                const hits = graded.filter(l => l.result === 'win').length;
                const open = !!S.cOpen[c.id];
                const pill = graded.length ? `<i class="cmx-pill ${hits * 2 > graded.length ? 'is-win' : 'is-loss'} cmx-mono">${hits}/${graded.length} hit</i>` : '<i class="cmx-pill">Pending</i>';
                return `<div class="cmx-coll">
                    <button type="button" class="cmx-coll__head" data-act="coll" data-id="${c.id}" aria-expanded="${open}"><b>${esc(c.name)}</b><span>${shortDate(c.created)} · ${c.legs.length} prop${c.legs.length === 1 ? '' : 's'}</span>${pill}<span class="cmx-coll__share" data-act="share">Share</span><i class="cmx-chevd${open ? ' is-open' : ''}"></i></button>
                    ${open ? c.legs.map(l => `<div class="cmx-coll__leg"><a href="${esc(propHref(l))}">${esc(l.player)}</a><span>${esc(pickText(l))} <span class="cmx-mono cmx-dim">${fmtO(l.odds)}</span></span>
                        <b class="cmx-mono">${l.actual == null ? '' : l.yesno ? (l.actual >= 1 ? 'Yes' : 'No') : esc(lineText(l.actual))}</b>${l.result === 'win' ? '<i class="cmx-pill is-win">Hit</i>' : l.result === 'loss' ? '<i class="cmx-pill is-loss">Miss</i>' : l.result === 'push' ? '<i class="cmx-pill">Push</i>' : '<i class="cmx-pill">Open</i>'}</div>`).join('') : ''}
                </div>`;
            }).join('') : `<div class="cmx-empty">${PROF.own ? 'No collections yet — make them on your Watchlist.' : 'No public collections.'}</div>`;
        }
        return `${back}
            <div class="cmx-phead">${av(p, 64)}
                <div class="cmx-phead__text"><h1>${esc(p.name)}</h1><span>${followers(p).toLocaleString()} follower${followers(p) === 1 ? '' : 's'}${p.focus ? ' · ' + esc(p.focus) : ''} · joined ${esc(monthYear(p.joined))}</span></div>
                <div class="cmx-phead__acts">${PROF.own ? '' : followBtn(p, 'primary')}<button type="button" class="cmx-ghost" data-act="share">${S.copied ? '✓ Link copied' : 'Share'}</button></div></div>
            ${tiles}
            <div class="cmx-tabs" role="tablist">${tabs}</div>
            <div class="cmx-pbody">${body}</div>`;
    }

    // ── Render + load ────────────────────────────────────────────────────
    function render() {
        const a = document.activeElement, keep = a && a.id === 'cmx-q' ? [a.selectionStart, a.selectionEnd] : null;
        if (PROFILE) app.innerHTML = renderProfile();
        else app.innerHTML = hubHead() + `<div class="cmx-body">${S.tab === 'discover' ? renderDiscover() : S.tab === 'following' ? renderFollowing() : renderBoard()}</div>`;
        if (keep && $('cmx-q')) { $('cmx-q').focus(); $('cmx-q').setSelectionRange(keep[0], keep[1]); }
    }
    function loadHub() {
        return post('statsight_cm_hub', {}).then(j => { if (j.success) { HUB = j.data; HUB.sections.forEach(s => noteFollow(s.people)); } render(); });
    }
    let peopleSeq = 0;
    function loadPeople(more) {
        const seq = ++peopleSeq;
        if (!more) { PEOPLE = null; render(); }
        return post('statsight_cm_people', { q: S.q.trim(), sport: S.sport, qual: S.qual ? 1 : '', sort: S.sort, offset: more ? PEOPLE.rows.length : 0 }).then(j => {
            if (seq !== peopleSeq || !j.success) return;
            noteFollow(j.data.rows);
            PEOPLE = more ? { total: j.data.total, rows: PEOPLE.rows.concat(j.data.rows) } : j.data;
            render();
        });
    }
    function loadBoard(more) {
        if (!more) { BOARD = null; render(); }
        return post('statsight_cm_board', { period: S.period, rank: S.rank, offset: more ? BOARD.rows.length : 0 }).then(j => {
            if (!j.success) return;
            noteFollow(j.data.rows);
            BOARD = more ? { ...j.data, rows: BOARD.rows.concat(j.data.rows) } : j.data;
            render();
        });
    }
    function loadFeed() {
        return post('statsight_cm_feed', {}).then(j => { if (j.success) { FEED = j.data; noteFollow(FEED.people); noteFollow(FEED.suggest); } render(); });
    }
    function loadProfile() {
        return post('statsight_cm_profile', { user: PROFILE }).then(j => {
            PROF = j.success ? j.data : { error: j.data?.message || 'This profile is private or doesn’t exist.' };
            if (j.success) noteFollow([PROF.person]);
            render();
        }).catch(() => { PROF = { error: 'Couldn’t load this profile. Please refresh.' }; render(); });
    }
    function loadTab() {
        if (S.tab === 'following' && !FEED) loadFeed();
        if (S.tab === 'leaderboard' && !BOARD) loadBoard();
        if (S.tab === 'discover' && (S.q.trim() || S.sport) && !PEOPLE) loadPeople();
    }

    // ── Actions ──────────────────────────────────────────────────────────
    function findPerson(id) {
        const lists = [PROF && [PROF.person], HUB && HUB.sections.flatMap(s => s.people), PEOPLE && PEOPLE.rows, BOARD && BOARD.rows, FEED && FEED.people, FEED && FEED.suggest];
        for (const l of lists) { const p = (l || []).find(x => x && x.id === id); if (p) return p; }
        return null;
    }
    function toggleFollow(id) {
        const p = findPerson(id);
        if (!p) return;
        const on = !following(p);
        FOLLOW[id] = on;
        FOLLOWERS[id] = Math.max(0, followers(p) + (on ? 1 : -1));
        render();
        post('statsight_cm_follow', { user: id, on: on ? 1 : '' }).then(j => {
            if (j.success) { FOLLOWERS[id] = j.data.followers; if (S.tab === 'following' && !PROFILE) loadFeed(); else FEED = null; render(); }
            else { FOLLOW[id] = !on; toast(j.data?.message || 'Couldn’t update follow.'); render(); }
        });
    }
    function allPicks() { return [...(FEED ? FEED.feed : []), ...(PROF ? PROF.open : [])]; }
    function setMine(srcId, mine) { allPicks().forEach(f => { if (f.id === srcId) f.mine = mine; }); }
    function tail(ids) {
        ids = ids.filter(id => !allPicks().find(f => f.id === id && f.mine));
        if (!ids.length) return;
        ids.forEach(id => setMine(id, -1));   // optimistic
        render();
        post('statsight_cm_tail', { ids: JSON.stringify(ids) }).then(j => {
            if (!j.success) { ids.forEach(id => setMine(id, null)); toast(j.data?.message || 'Couldn’t add to your watchlist.'); render(); return; }
            const map = j.data.tailed || {};
            ids.forEach(id => setMine(id, map[id] || null));
            const n = Object.keys(map).length;
            toast(n === ids.length ? (n === 1 ? 'Added to your watchlist at the best price now' : `Added ${n} picks to your watchlist`) : `Added ${n} of ${ids.length} — some games have started or have no price`);
            render();
        }).catch(() => { ids.forEach(id => setMine(id, null)); render(); });
    }
    function untail(srcId) {
        const f = allPicks().find(x => x.id === srcId);
        if (!f || !f.mine || f.mine < 0) return;
        const mine = f.mine;
        setMine(srcId, null); render();
        post('statsight_wl_remove', { ids: JSON.stringify([mine]) }, EV_NONCE).then(j => {
            if (j.success) toast('Removed from your watchlist'); else { setMine(srcId, mine); render(); }
        });
    }
    let qTimer = null;
    root.addEventListener('input', e => {
        if (e.target.id !== 'cmx-q') return;
        S.q = e.target.value;
        clearTimeout(qTimer);
        if (!S.q.trim() && !S.sport) { PEOPLE = null; render(); return; }
        qTimer = setTimeout(() => loadPeople(), 250);
    });
    root.addEventListener('click', e => {
        const b = e.target.closest('[data-act]');
        if (!b) {
            // Whole card opens the profile.
            const c = e.target.closest('.cmx-card');
            if (c && !e.target.closest('a,button')) location.href = c.dataset.href;
            return;
        }
        const act = b.dataset.act, v = b.dataset.v, id = b.dataset.id != null ? +b.dataset.id : null;
        if (act === 'share') { e.stopPropagation(); }
        switch (act) {
            case 'tab':
                if (PROFILE) { location.href = COMMUNITY + '?tab=' + v; break; }
                S.tab = v; history.replaceState(null, '', v === 'discover' ? COMMUNITY : COMMUNITY + '?tab=' + v);
                render(); loadTab(); break;
            case 'sport': S.tab = 'discover'; S.sport = S.sport === v && v ? '' : v; PEOPLE = null; (S.q.trim() || S.sport) ? loadPeople() : render(); window.scrollTo({ top: 0, behavior: 'smooth' }); break;
            case 'qual': S.qual = !S.qual; if (S.q.trim() || S.sport) loadPeople(); else render(); break;
            case 'sort': S.sort = v; loadPeople(); break;
            case 'people-more': loadPeople(true); break;
            case 'period': S.period = v; loadBoard(); break;
            case 'rank': S.rank = v; loadBoard(); break;
            case 'board-more': loadBoard(true); break;
            case 'follow': e.stopPropagation(); toggleFollow(id); break;
            case 'privacy': {
                const on = !(HUB ? HUB.me.public : BOARD && BOARD.me.public);
                post('statsight_cm_privacy', { public: on ? 1 : '' }).then(j => {
                    if (!j.success) return;
                    if (HUB) HUB.me.public = j.data.public;
                    if (BOARD) BOARD.me.public = j.data.public;
                    toast(j.data.public ? 'Your watchlist and record are public' : 'Your watchlist and record are private');
                    render();
                });
                break;
            }
            case 'tail': { const f = allPicks().find(x => x.id === id); if (f && f.mine) untail(id); else tail([id]); break; }
            case 'tail-all': tail(PROF.open.filter(f => !f.mine).map(f => f.id)); break;
            case 'ptab': S.pTab = v; render(); break;
            case 'coll': if (e.target.closest('[data-act="share"]')) break; S.cOpen[id] = !S.cOpen[id]; render(); break;
            case 'hist-more':
                post('statsight_cm_profile', { user: PROFILE, offset: PROF.history.rows.length }).then(j => {
                    if (j.success) { PROF.history = { rows: PROF.history.rows.concat(j.data.rows), more: j.data.more }; render(); }
                });
                break;
        }
        if (act === 'share') {
            const url = PROFILE ? profileUrl(PROFILE) : location.href;
            (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(() => {
                S.copied = true; toast('Link copied'); render();
                setTimeout(() => { S.copied = false; render(); }, 1800);
            }).catch(() => toast(url));
        }
    });

    if (PROFILE) { render(); loadProfile(); }
    else { render(); loadHub().then(loadTab); }
}());
</script>

<?php get_footer(); ?>
