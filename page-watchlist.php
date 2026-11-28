<?php
/**
 * Template Name: Watchlist
 *
 * Saved props for Sharp-tier users: Live now and Upcoming sections with live progress and price movement since
 * saving, price alerts, collections, bulk Select mode with undo, and a graded History tab (inc/watchlist.php).
 */

statsight_require_plan_redirect( 'sharp' );

// Numbers use JetBrains Mono, as on the Props, Best Value and AI Picks pages.
wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );
get_header();

$plan        = statsight_get_user_plan();
$is_sharp    = ( $plan === 'sharp' );
$is_loggedin = is_user_logged_in();
?>

<div class="wlx">

    <div class="wlx-head">
        <h1 class="wlx-title">Watchlist</h1>
        <p class="wlx-sub">Props you're eyeing. Prices update live; finished games move to History.</p>
    </div>

    <?php if ( ! $is_loggedin ) : ?>
        <div class="wl-gate">
            <p>You need to be logged in to use the watchlist.</p>
            <a class="wl-gate-btn" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Log in</a>
        </div>
    <?php elseif ( ! $is_sharp ) : ?>
        <div class="wl-gate">
            <p>The watchlist is available on the <strong>Sharp</strong> plan.</p>
            <a class="wl-gate-btn" href="<?php echo esc_url( home_url( '/#pricing' ) ); ?>">Upgrade</a>
        </div>
    <?php else : ?>

    <div class="wlx-tabbar">
        <div class="wlx-tabs" role="tablist">
            <button type="button" class="wlx-tab is-on" role="tab" aria-selected="true" data-act="tab" data-tab="watch">Watchlist<span id="wlx-n-watch"></span></button>
            <button type="button" class="wlx-tab" role="tab" aria-selected="false" data-act="tab" data-tab="hist">History<span id="wlx-n-hist"></span></button>
        </div>
    </div>

    <div class="wlx-controls">
        <input type="search" id="wlx-q" class="wlx-search" placeholder="Search player, market or matchup" autocomplete="off" aria-label="Search saved props">
        <div class="wlx-chips" id="wlx-chips"></div>
        <span class="wlx-spacer"></span>
        <button type="button" class="wlx-select" id="wlx-select" data-act="select" aria-pressed="false">Select</button>
    </div>

    <div id="wlx-body" aria-live="polite"><div class="wlx-empty">Loading your watchlist&hellip;</div></div>

    <p class="wlx-foot">Odds refresh every minute during games and every 10 minutes before. Alerts fire when a saved prop reaches your target price or the line moves. 21+ · Bet responsibly.</p>

    <div class="wlx-bulk" id="wlx-bulk" hidden></div>
    <div class="wlx-toast" id="wlx-toast" role="status" hidden></div>

    <script>
    (function () {
        const AJAX   = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        const NONCE  = <?php echo wp_json_encode( wp_create_nonce( 'statsight_events' ) ); ?>;
        const PROPS  = <?php echo wp_json_encode( home_url( '/props/' ) ); ?>;
        const BOOKS  = <?php echo wp_json_encode( statsight_get_book_labels() ); ?>;
        const ESPN_SPORTS = ['basketball_nba', 'basketball_wnba', 'basketball_ncaab', 'americanfootball_nfl', 'americanfootball_ncaaf', 'baseball_mlb', 'icehockey_nhl', 'soccer_epl', 'soccer_usa_mls'];
        /** Sportsbook sites (licensed US books). The odds feed has no bet-slip links, so the book opens on its site. */
        const BOOK_URLS = {
            fanduel: 'https://sportsbook.fanduel.com/', draftkings: 'https://sportsbook.draftkings.com/', betmgm: 'https://sports.betmgm.com/',
            williamhill_us: 'https://sportsbook.caesars.com/', caesars: 'https://sportsbook.caesars.com/', bet365: 'https://www.bet365.com/',
            fanatics: 'https://sportsbook.fanatics.com/', espnbet: 'https://thescore.bet/', betrivers: 'https://www.betrivers.com/',
            hardrockbet: 'https://app.hardrock.bet/', ballybet: 'https://www.ballybet.com/', betparx: 'https://www.betparx.com/',
            fliff: 'https://www.getfliff.com/', circasports: 'https://www.circasports.com/', superbook: 'https://www.superbook.com/',
        };

        const $ = id => document.getElementById(id);
        const root = document.querySelector('.wlx');
        const mob = window.matchMedia('(max-width: 719px)');

        // ── State ────────────────────────────────────────────────────────────
        let D = { props: [], history: [], collections: [] };   // from statsight_wl_data
        let G = {};                                             // event id => game state (statsight_wl_games)
        let loaded = false;
        const SHOTS = {};                                       // normalised name => headshot URL
        const rostersAsked = new Set();
        const S = {
            tab: 'watch', q: '', coll: 0, selecting: false, sel: new Set(),
            naming: null, nameVal: '', pendingAdd: null, addMenu: false,
            alertOpen: null, draft: null,
            removed: new Set(), hidden: new Set(), collGone: new Set(),
        };

        // ── Helpers ──────────────────────────────────────────────────────────
        const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const fmtO = o => o == null || isNaN(o) ? '—' : (o > 0 ? '+' + o : String(o));
        const dec = o => o > 0 ? 1 + o / 100 : 1 + 100 / -o;
        const bookName = k => !k ? '—' : (BOOKS[k] || k.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()));
        const signed = (v, digits, unit) => (v > 0 ? '+' : v < 0 ? '−' : '') + Math.abs(v).toFixed(digits) + unit;
        const utc = s => s ? new Date(String(s).replace(' ', 'T') + 'Z') : null;
        const normName = n => String(n).normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/-/g, ' ').replace(/[^a-z0-9 ]/gi, '')
            .replace(/\b(jr|sr|ii|iii|iv)\s*$/i, '').trim().toLowerCase();
        const initials = n => String(n).split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase();
        const baseMarket = m => String(m || '').replace(/_alternate$/, '');
        const lineText = l => String(l).replace(/\.0+$/, '');
        /** One step better than a price: +20 under +500, +100 from +500, +10 on negatives (−105 → +105). */
        function bump(o) {
            let n = o > 0 ? o + (o >= 500 ? 100 : 20) : o + 10;
            if (n > -100 && n < 100) n = 200 + n;
            return n;
        }
        function parseOdds(v) {
            const n = parseInt(String(v).replace(/[^\d+-]/g, ''), 10);
            return isNaN(n) || Math.abs(n) < 100 ? null : n;
        }

        function post(action, data) {
            return fetch(AJAX, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action, nonce: NONCE, ...data }).toString(),
            }).then(r => r.json());
        }

        function fmtWhen(start) {
            const d = utc(start);
            if (!d || isNaN(d)) return '';
            return d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }) + ' · ' +
                d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
        }
        /** ESPN short status ("9:40 - 2nd") as "Q2 9:40" / "P2 9:40"; anything else as given. */
        function fmtClock(detail, sport) {
            const m = /^([\d:.]+)\s*-\s*(\d)(?:st|nd|rd|th)/i.exec(detail || '');
            if (!m) return detail || '';
            const pre = sport.startsWith('icehockey') ? 'P' : sport === 'basketball_ncaab' ? 'H' : 'Q';
            return pre + m[2] + ' ' + m[1];
        }
        function propHref(p) {
            return PROPS + '?' + new URLSearchParams({ sport: p.sport, event: p.event, market: baseMarket(p.market), player: p.player }).toString();
        }
        function teamsOf(p) {
            const g = G[p.event];
            if (g && g.away && g.home) return g;
            const parts = String(p.matchup).split(/\s+(?:vs\.?|@|at)\s+/i);
            return { names: parts };
        }
        function gameLabel(p) {
            const t = teamsOf(p);
            return t.away ? `${t.away.name} @ ${t.home.name}` : String(p.matchup);
        }
        /** Pre-game state until the games call answers: live once the start time has passed. */
        function stateOf(p) {
            const g = G[p.event];
            if (g) return g.state;
            const d = utc(p.start);
            return d && d.getTime() <= Date.now() ? 'in' : 'pre';
        }
        function propText(p) {
            if (p.yesno) return `${p.side === 'over' ? 'Yes' : 'No'} · ${esc(p.label)}`;
            return `${p.side === 'over' ? 'Over' : 'Under'} <b class="wlx-mono">${esc(lineText(p.line))}</b> ${esc(p.label)}`;
        }
        function propPlain(p) {
            return p.yesno ? `${p.side === 'over' ? 'Yes' : 'No'} · ${p.label}` : `${p.side === 'over' ? 'Over' : 'Under'} ${lineText(p.line)} ${p.label}`;
        }
        function avatar(p) {
            const url = SHOTS[normName(p.player)];
            return `<span class="wlx-shot">${url ? `<img src="${esc(url)}" alt="" loading="lazy" onerror="this.remove()">` : ''}<span>${esc(initials(p.player))}</span></span>`;
        }

        // ── Filters ──────────────────────────────────────────────────────────
        const activeColl = () => S.coll ? D.collections.find(c => c.id === S.coll && !S.collGone.has(c.id)) || null : null;
        function matchesQ(p) {
            const q = S.q.trim().toLowerCase();
            if (!q) return true;
            return (p.player + ' ' + p.label + ' ' + p.matchup + ' ' + gameLabel(p) + ' ' + bookName(p.book)).toLowerCase().includes(q);
        }
        function inColl(p) {
            const c = activeColl();
            return !c || c.ids.includes(p.id);
        }
        // Open props: not removed, game not over. Finished ones wait in History as "Grading" until settled.
        const openProps = () => D.props.filter(p => !S.removed.has(p.id) && stateOf(p) !== 'post');
        const gradingProps = () => D.props.filter(p => !S.removed.has(p.id) && stateOf(p) === 'post');
        const historyRows = () => [...gradingProps().map(p => ({ ...p, grading: true })), ...D.history.filter(h => !S.hidden.has(h.id))];

        // ── Live progress ────────────────────────────────────────────────────
        function lookupStat(box, player, market) {
            if (!box) return null;
            let row = box[player];
            if (!row) {
                const want = normName(player);
                const k = Object.keys(box).find(n => normName(n) === want);
                row = k ? box[k] : null;
            }
            if (!row) return Object.keys(box).length ? 0 : null;   // not in the box score yet: hasn't played
            const v = row[baseMarket(market)];
            return typeof v === 'number' ? v : 0;
        }
        function progress(p) {
            const g = G[p.event] || {};
            const cur = lookupStat(g.box, p.player, p.market);
            const line = parseFloat(p.line);
            if (cur == null || isNaN(line)) return null;
            const over = p.side === 'over';
            const C = { on: '#22c55e', off: '#f87171', even: '#9aa0aa' };
            let st, label, proj = null;
            if (cur > line) { st = over ? 'on' : 'off'; label = over ? 'HIT' : 'LOST'; }
            else if (p.yesno) { st = 'even'; label = 'NOT YET'; }
            else if (g.frac == null || g.frac < 0.05) { st = 'even'; label = 'EARLY'; }
            else {
                proj = cur / g.frac;
                const ahead = over ? proj >= line * 1.03 : proj <= line * 0.97;
                const behind = over ? proj < line * 0.97 : proj > line * 1.03;
                st = ahead ? 'on' : behind ? 'off' : 'even';
                label = ahead ? 'ON PACE' : behind ? 'BEHIND' : 'CLOSE';
            }
            const max = Math.max(line * 1.5, (proj || 0) * 1.05, cur * 1.05, 1);
            const pct = v => (Math.min(v / max, 1) * 100).toFixed(1) + '%';
            const tip = proj != null ? `On track for ${proj.toFixed(1)} at this rate` : '';
            return { cur, line, label, color: C[st], curW: pct(cur), projW: proj != null ? pct(proj) : '0%', lineX: pct(line), tip };
        }
        function movement(p) {
            if (p.now == null) return { text: 'no price now', color: '#8b9099' };
            if (p.now === p.odds) return { text: 'unchanged', color: '#8b9099' };
            return dec(p.now) > dec(p.odds) ? { text: 'better now', color: '#4ade80' } : { text: 'worse now', color: '#f87171' };
        }

        // ── Render: tabs, chips ──────────────────────────────────────────────
        function renderTabs() {
            const nW = openProps().length, nH = historyRows().length;
            $('wlx-n-watch').textContent = loaded ? nW : '';
            $('wlx-n-hist').textContent = loaded ? nH : '';
            root.querySelectorAll('.wlx-tab').forEach(t => {
                const on = t.dataset.tab === S.tab;
                t.classList.toggle('is-on', on);
                t.setAttribute('aria-selected', on);
            });
            const sel = $('wlx-select');
            sel.hidden = S.tab !== 'watch';
            sel.textContent = S.selecting ? 'Done' : 'Select';
            sel.classList.toggle('is-on', S.selecting);
            sel.setAttribute('aria-pressed', S.selecting);
        }
        function collCount(c) {
            const ids = new Set([...openProps(), ...historyRows()].map(p => p.id));
            return c.ids.filter(id => ids.has(id)).length;
        }
        function renderChips() {
            const all = openProps().length + historyRows().length;
            const chip = (id, label, n) => `<button type="button" class="wlx-chip${S.coll === id ? ' is-on' : ''}" data-act="coll" data-id="${id}">${esc(label)}<span>${n}</span></button>`;
            const colls = D.collections.filter(c => !S.collGone.has(c.id));
            let h = chip(0, 'All saved', all) + colls.map(c => chip(c.id, c.name, collCount(c))).join('');
            if (S.naming) {
                h += `<span class="wlx-naming"><input id="wlx-name" type="text" maxlength="100" placeholder="Collection name" value="${esc(S.nameVal)}" aria-label="Collection name">
                    <button type="button" class="wlx-naming__save" data-act="name-save">Save</button><button type="button" class="wlx-naming__cancel" data-act="name-cancel">Cancel</button></span>`;
            } else {
                h += `<button type="button" class="wlx-chip wlx-chip--new" data-act="name-new">+ New collection</button>`;
                if (activeColl()) h += `<span class="wlx-collacts"><button type="button" data-act="coll-rename">Rename</button><button type="button" class="is-red" data-act="coll-delete">Delete</button></span>`;
            }
            $('wlx-chips').innerHTML = h;
        }

        // ── Render: watchlist ────────────────────────────────────────────────
        const BELL = fill => `<svg width="14" height="14" viewBox="0 0 24 24" fill="${fill ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>`;
        function alertTip(a) {
            return a ? `Alert at ${fmtO(a.target)} or better${a.line ? ', or if the line moves' : ''} — click to edit` : 'Set a price alert';
        }
        function bookCell(p) {
            if (!p.nbook) return `<span class="wlx-book is-none">—</span>`;
            const url = BOOK_URLS[p.nbook];
            const label = esc(bookName(p.nbook));
            return url ? `<a class="wlx-book" href="${esc(url)}" target="_blank" rel="noopener" title="Open ${label}">${label} ›</a>` : `<span class="wlx-book">${label}</span>`;
        }
        function evCell(p) {
            if (p.ev == null) return `<span class="wlx-ev is-none" title="Needs two books quoting both sides">–</span>`;
            return `<span class="wlx-ev ${p.ev > 0 ? 'is-pos' : 'is-neg'}">${p.ev > 0 ? '+' : ''}${p.ev.toFixed(1)}%</span>`;
        }
        function checkbox(p) {
            const on = S.sel.has(p.id);
            return `<button type="button" class="wlx-check${on ? ' is-on' : ''}" data-act="sel" data-id="${p.id}" role="checkbox" aria-checked="${on}" aria-label="Select ${esc(p.player)}">${on ? '✓' : ''}</button>`;
        }
        function bar(pr, withProj) {
            return `<span class="wlx-bar">${withProj ? `<i class="wlx-bar__proj" style="width:${pr.projW};background:${pr.color}"></i>` : ''}<i style="width:${pr.curW};background:${pr.color}"></i><em style="left:${pr.lineX}"></em></span>`;
        }
        function alertPanel(p) {
            const d = S.draft || {};
            return `<div class="wlx-alertp">
                <label for="wlx-target">Alert me when odds reach</label>
                <input id="wlx-target" class="wlx-mono" type="text" inputmode="numeric" value="${esc(d.target)}" aria-label="Target odds">
                <span class="wlx-alertp__or">or better</span>
                <button type="button" class="wlx-alertp__line" data-act="alert-line" role="checkbox" aria-checked="${!!d.line}"><span class="wlx-check wlx-check--sm${d.line ? ' is-on' : ''}">${d.line ? '✓' : ''}</span>or the line moves</button>
                <span class="wlx-spacer"></span>
                <span class="wlx-alertp__err" id="wlx-alert-err"></span>
                ${p.alert ? `<button type="button" class="wlx-alertp__off" data-act="alert-off" data-id="${p.id}">Turn off</button>` : ''}
                <button type="button" class="wlx-alertp__cancel" data-act="alert-cancel">Cancel</button>
                <button type="button" class="wlx-alertp__save" data-act="alert-save" data-id="${p.id}">Save alert</button>
            </div>`;
        }
        function rowHtml(p, live) {
            const a = p.alert, open = S.alertOpen === p.id;
            const mv = movement(p);
            const pr = live ? progress(p) : null;
            const bellCls = `wlx-bell${a ? ' is-set' : ''}${open ? ' is-open' : ''}`;
            const name = `<a class="wlx-name" href="${esc(propHref(p))}">${esc(p.player)}</a>`;
            const sub = `<span class="wlx-prop" title="${esc(propPlain(p))}">${propText(p)}</span>`;
            let inner;
            if (mob.matches) {
                inner = `<div class="wlx-card">
                    <div class="wlx-card__top">${S.selecting ? checkbox(p) : ''}
                        <div class="wlx-card__who">${name}${sub}</div>
                        <div class="wlx-card__odds"><b class="wlx-mono">${fmtO(p.now)}</b><span>${esc(p.nbook ? bookName(p.nbook) : '')}</span></div>
                    </div>
                    ${pr ? `<div class="wlx-card__prog"><span class="wlx-mono"><b>${pr.cur}</b><span> / ${esc(lineText(p.line))}</span></span>${bar(pr, false)}<span class="wlx-status" style="color:${pr.color}">${pr.label}</span></div>` : ''}
                    <div class="wlx-card__foot"><span>Saved <span class="wlx-mono">${fmtO(p.odds)}</span> · <span style="color:${mv.color}">${mv.text}</span></span>
                        <span class="wlx-spacer"></span>
                        <button type="button" class="wlx-card__bell${a || open ? ' is-set' : ''}" data-act="alert" data-id="${p.id}" title="${esc(alertTip(a))}">${BELL(!!a)}${a ? fmtO(a.target) : 'Alert'}</button>
                        <button type="button" class="wlx-card__rm" data-act="remove" data-id="${p.id}">Remove</button></div>
                </div>`;
            } else {
                const status = live
                    ? (pr ? `<div class="wlx-progress" title="${esc(pr.tip)}"><div class="wlx-progress__top"><span class="wlx-mono"><b>${pr.cur}</b> <span>/ ${esc(lineText(p.line))}</span></span><span class="wlx-status" style="color:${pr.color}">${pr.label}</span></div>${bar(pr, true)}</div>`
                          : `<span class="wlx-since">No live stats yet</span>`)
                    : `<span class="wlx-since">Saved at <span class="wlx-mono">${fmtO(p.odds)}</span> · <b style="color:${mv.color}">${mv.text}</b></span>`;
                inner = `<div class="wlx-grid wlx-row__main">
                    ${S.selecting ? checkbox(p) : ''}
                    <div class="wlx-player">${avatar(p)}<div class="wlx-player__text">${name}${sub}</div></div>
                    <div class="wlx-statuscol">${status}</div>
                    <div class="wlx-now"><b class="wlx-mono">${fmtO(p.now)}</b>${live ? `<span style="color:${mv.color}">saved ${fmtO(p.odds)}</span>` : ''}</div>
                    ${bookCell(p)}
                    ${evCell(p)}
                    <div class="wlx-acts">
                        <button type="button" class="${bellCls}" data-act="alert" data-id="${p.id}" title="${esc(alertTip(a))}" aria-label="${esc(alertTip(a))}">${BELL(!!a)}</button>
                        <button type="button" class="wlx-x" data-act="remove" data-id="${p.id}" title="Remove" aria-label="Remove ${esc(p.player)}">×</button>
                    </div>
                </div>`;
            }
            return `<div class="wlx-row${S.sel.has(p.id) ? ' is-sel' : ''}" data-row="${p.id}">${inner}${open ? alertPanel(p) : ''}</div>`;
        }
        function gameStrip(p) {
            const g = G[p.event] || {};
            const t = teamsOf(p);
            const logo = u => `<span class="wlx-logo"${u ? ` style="background-image:url('${esc(u)}')"` : ''}></span>`;
            const teams = t.away
                ? `${logo(t.away.logo)}<span class="wlx-game__name">${esc(t.away.name)} <span>@</span> ${esc(t.home.name)}</span>${logo(t.home.logo)}`
                : `<span class="wlx-game__name">${esc(p.matchup)}</span>`;
            const live = stateOf(p) === 'in'
                ? `<span class="wlx-live"><i></i>LIVE${g.detail ? ' ' + esc(fmtClock(g.detail, p.sport)) : ''}</span>${g.score ? `<span class="wlx-score wlx-mono">${esc(g.score)}</span>` : ''}`
                : '';
            return `<div class="wlx-game"><span class="wlx-game__teams">${teams}</span>${live}<span class="wlx-game__when">${esc(fmtWhen(p.start))}</span></div>`;
        }
        function section(title, color, head, props, live) {
            if (!props.length) return '';
            const byGame = new Map();
            props.forEach(p => { if (!byGame.has(p.event)) byGame.set(p.event, []); byGame.get(p.event).push(p); });
            const games = [...byGame.values()].sort((a, b) => (utc(a[0].start) || 0) - (utc(b[0].start) || 0));
            const header = mob.matches ? '' : `<div class="wlx-grid wlx-colhead">${S.selecting ? '<span></span>' : ''}<span>PROP</span><span>${head}</span><span>ODDS NOW</span><span>BEST BOOK</span><span title="Expected value vs. the no-vig fair price">EV</span><span></span></div>`;
            return `<section class="wlx-sec">
                <div class="wlx-sec__label"><i style="background:${color}"></i>${title} <span class="wlx-mono">${props.length}</span></div>
                <div class="wlx-sec__box${S.selecting ? ' is-selecting' : ''}">${header}
                    ${games.map(ps => `<div class="wlx-gamegrp">${gameStrip(ps[0])}${ps.map(p => rowHtml(p, live)).join('')}</div>`).join('')}
                </div></section>`;
        }
        function renderWatch() {
            const list = openProps().filter(p => matchesQ(p) && inColl(p));
            const live = list.filter(p => stateOf(p) === 'in');
            const pre = list.filter(p => stateOf(p) === 'pre');
            let h = '';
            // Note on "All saved" when props from recent games have moved to History.
            const recent = historyRows().filter(r => { const d = utc(r.start); return r.grading || (d && Date.now() - d.getTime() < 36 * 3600e3); }).length;
            if (!activeColl() && recent) {
                h += `<div class="wlx-note"><span><b>${recent} prop${recent === 1 ? '' : 's'}</b> from finished games moved to History.</span><button type="button" data-act="tab" data-tab="hist">See results ›</button></div>`;
            }
            h += section('LIVE NOW', '#f87171', 'PROGRESS', live, true);
            h += section('UPCOMING', '#4c8dff', 'SINCE SAVED', pre, false);
            if (!live.length && !pre.length) {
                h += `<div class="wlx-empty">${S.q || activeColl() ? 'Nothing matches.' : 'Nothing here. Tap ♡ on any prop to save it.'}</div>`;
            }
            return `<div class="wlx-watch">${h}</div>`;
        }

        // ── Render: history ──────────────────────────────────────────────────
        function renderHist() {
            const rows = historyRows().filter(r => matchesQ(r) && inColl(r));
            const graded = rows.filter(r => !r.grading);
            const w = graded.filter(r => r.result === 'win').length, l = graded.filter(r => r.result === 'loss').length, pu = graded.filter(r => r.result === 'push').length;
            const units = graded.reduce((s, r) => s + (r.result === 'win' ? dec(r.odds) - 1 : r.result === 'loss' ? -1 : 0), 0);
            const clvs = graded.filter(r => r.clv != null);
            const avgClv = clvs.length ? clvs.reduce((s, r) => s + r.clv, 0) / clvs.length : null;
            const tile = (k, v, sub, cls, tip) => `<div class="wlx-tile" title="${esc(tip)}"><span>${k}</span><b class="wlx-mono ${cls}">${v}</b><small>${sub}</small></div>`;
            const tiles = `<div class="wlx-tiles">
                ${tile('Record', graded.length ? `${w}–${l}${pu ? `<small> · ${pu}P</small>` : ''}` : '—', 'Saved props, graded', '', 'Wins–losses of props you saved (pushes count neither way)')}
                ${tile('If you bet 1u each', graded.length ? signed(units, 2, 'u') : '—', 'At your saved odds', units > 0 ? 'is-pos' : units < 0 ? 'is-neg' : '', 'Profit at the odds when you saved each prop')}
                ${tile('Avg CLV', avgClv != null ? signed(avgClv, 1, '%') : '—', 'Saved odds vs. closing', avgClv > 0 ? 'is-pos' : avgClv < 0 ? 'is-neg' : '', 'Closing line value: positive means you got a better price than the market closed at')}
            </div>`;
            if (!rows.length) {
                return `<div class="wlx-hist">${tiles}<div class="wlx-empty">${S.q || activeColl() ? 'Nothing matches.' : 'No graded props yet. Props you save show up here once their game finishes.'}</div></div>`;
            }
            const fmtDate = s => { const d = utc(s); return d && !isNaN(d) ? d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) : '—'; };
            const pill = r => r.grading ? `<i class="wlx-pill">Grading</i>`
                : `<i class="wlx-pill is-${esc(r.result)}">${esc(r.result.charAt(0).toUpperCase() + r.result.slice(1))}</i>`;
            const finalVal = r => r.grading || r.actual == null ? '' : r.yesno ? (r.actual >= 1 ? 'Yes' : 'No') : lineText(r.actual);
            const body = rows.map(r => `<div class="wlx-hgrid wlx-hrow">
                <span class="wlx-hrow__date">${fmtDate(r.start || r.added)}</span>
                <span class="wlx-hrow__prop"><a href="${esc(propHref(r))}">${esc(r.player)}</a><span title="${esc(propPlain(r))}">${esc(propPlain(r))}${r.live ? ' · <em title="Saved after the game started, so it doesn\'t count toward your public record">live save</em>' : ''}</span></span>
                <span class="wlx-hrow__game" title="${esc(gameLabel(r))}">${esc(gameLabel(r))}</span>
                <span class="wlx-mono">${fmtO(r.odds)}</span>
                <span class="wlx-hrow__book">${esc(bookName(r.book))}</span>
                <span class="wlx-hrow__final"><b class="wlx-mono">${esc(finalVal(r))}</b>${pill(r)}</span>
                <span class="wlx-mono ${r.clv > 0 ? 'is-pos' : r.clv < 0 ? 'is-neg' : 'is-mid'}">${r.clv != null ? signed(r.clv, 1, '%') : '—'}</span>
                ${r.grading ? '<span></span>' : `<button type="button" class="wlx-hrow__x" data-act="hide" data-id="${r.id}" title="Remove from History (still counts toward your record)" aria-label="Remove ${esc(r.player)} from History">×</button>`}
            </div>`).join('');
            return `<div class="wlx-hist">${tiles}<div class="wlx-htable"><div class="wlx-htable__in">
                <div class="wlx-hgrid wlx-hhead"><span>DATE</span><span>PROP</span><span>GAME</span><span>ODDS</span><span>BOOK</span><span>FINAL</span><span title="Closing line value: your saved odds vs. closing odds">CLV</span><span></span></div>
                ${body}</div></div></div>`;
        }

        // ── Render: bulk bar, toast ──────────────────────────────────────────
        function renderBulk() {
            const el = $('wlx-bulk');
            const n = S.sel.size;
            if (!(S.selecting && n && S.tab === 'watch')) { el.hidden = true; el.innerHTML = ''; return; }
            const colls = D.collections.filter(c => !S.collGone.has(c.id));
            const ac = activeColl();
            el.hidden = false;
            el.innerHTML = `<span class="wlx-bulk__n">${n} selected</span>
                <span class="wlx-bulk__add"><button type="button" class="wlx-bulk__primary" data-act="add-menu" aria-expanded="${S.addMenu}">Add to collection <i></i></button>
                ${S.addMenu ? `<div class="wlx-menu">${colls.map(c => `<button type="button" data-act="add-to" data-id="${c.id}"><span>${esc(c.name)}</span><span class="wlx-mono">${collCount(c)}</span></button>`).join('')}
                    <button type="button" class="wlx-menu__new" data-act="add-new">+ New collection…</button></div>` : ''}</span>
                ${ac ? `<button type="button" data-act="coll-remove">Remove from ${esc(ac.name)}</button>` : ''}
                <button type="button" data-act="alert-bulk">Set alerts</button>
                <button type="button" class="is-red" data-act="remove-bulk">Remove</button>
                <button type="button" class="wlx-bulk__cancel" data-act="sel-clear">Cancel</button>`;
        }

        let toast = null, toastTimer = null;
        function renderToast() {
            const el = $('wlx-toast');
            if (!toast || S.addMenu) { el.hidden = true; el.innerHTML = ''; return; }
            el.hidden = false;
            el.classList.toggle('is-raised', !$('wlx-bulk').hidden);
            el.innerHTML = `<span>${esc(toast.text)}</span>${toast.undo ? '<button type="button" data-act="undo">Undo</button>' : ''}`;
        }
        function commitToast(beacon) {
            if (!toast) return;
            const t = toast;
            toast = null;
            clearTimeout(toastTimer);
            if (t.action) {
                if (beacon && navigator.sendBeacon) {
                    const f = new FormData();
                    f.append('action', t.action); f.append('nonce', NONCE);
                    Object.entries(t.data).forEach(([k, v]) => f.append(k, v));
                    navigator.sendBeacon(AJAX, f);
                } else {
                    post(t.action, t.data).then(t.after || (() => {})).catch(() => {});
                }
            }
        }
        /** Show a toast; with an action, it's sent when the toast expires (5 s) unless undone. */
        function showToast(text, opts = {}) {
            commitToast(false);
            toast = { text, ...opts };
            toastTimer = setTimeout(() => { commitToast(false); renderToast(); }, opts.action ? 5000 : 3000);
            renderToast();
        }
        window.addEventListener('pagehide', () => commitToast(true));

        // ── Render all ───────────────────────────────────────────────────────
        function render() {
            // Keep focus and caret in the field being typed in (polling re-renders under it).
            const a = document.activeElement, fid = a && a.id && root.contains(a) ? a.id : null;
            const caret = fid && typeof a.selectionStart === 'number' ? [a.selectionStart, a.selectionEnd] : null;
            renderTabs();
            renderChips();
            $('wlx-body').innerHTML = !loaded ? '<div class="wlx-empty">Loading your watchlist…</div>' : S.tab === 'watch' ? renderWatch() : renderHist();
            renderBulk();
            renderToast();
            if (fid && fid !== 'wlx-q') {
                const el = $(fid);
                if (el) { el.focus(); if (caret) try { el.setSelectionRange(caret[0], caret[1]); } catch (e) { /* not a text field */ } }
            }
        }

        // ── Actions ──────────────────────────────────────────────────────────
        const propById = id => D.props.find(p => p.id === id);
        function removeProps(ids) {
            ids = ids.filter(id => !S.removed.has(id));
            if (!ids.length) return;
            ids.forEach(id => { S.removed.add(id); S.sel.delete(id); });
            if (ids.includes(S.alertOpen)) { S.alertOpen = null; S.draft = null; }
            S.addMenu = false;
            const one = ids.length === 1 ? propById(ids[0]) : null;
            showToast(one ? `Removed ${one.player}` : `Removed ${ids.length} props`, {
                action: 'statsight_wl_remove', data: { ids: JSON.stringify(ids) },
                undo: () => ids.forEach(id => S.removed.delete(id)),
            });
            render();
        }
        function hideHistory(id) {
            const r = D.history.find(h => h.id === id);
            S.hidden.add(id);
            showToast(`Removed ${r ? r.player : 'prop'} from History`, {
                action: 'statsight_wl_hide', data: { ids: JSON.stringify([id]) },
                undo: () => S.hidden.delete(id),
            });
            render();
        }
        function setCollections(json) {
            if (json && json.success) D.collections = json.data.collections || [];
            return json;
        }
        function saveName() {
            const nm = ($('wlx-name')?.value || S.nameVal).trim();
            if (!nm) { S.naming = null; render(); return; }
            const mode = S.naming, ids = S.pendingAdd || [];
            const req = mode === 'rename'
                ? post('statsight_wl_collection', { op: 'rename', id: S.coll, name: nm })
                : post('statsight_wl_collection', { op: 'create', name: nm, ids: JSON.stringify(ids) });
            req.then(setCollections).then(json => {
                if (!json.success) { showToast(json.data?.message || 'Couldn’t save the collection.'); return; }
                if (mode !== 'rename') { S.coll = json.data.id; if (ids.length) { S.sel.clear(); showToast(`Added ${ids.length} prop${ids.length === 1 ? '' : 's'} to ${nm}`); } }
                S.naming = null; S.nameVal = ''; S.pendingAdd = null;
                render();
            }).catch(() => showToast('Couldn’t save the collection.'));
        }
        function openAlert(id) {
            if (S.alertOpen === id) { S.alertOpen = null; S.draft = null; render(); return; }
            const p = propById(id);
            if (!p) return;
            S.alertOpen = id;
            S.draft = { target: fmtO(p.alert ? p.alert.target : bump(p.now ?? p.odds)), line: p.alert ? p.alert.line : true };
            render();
            $('wlx-target')?.select();
        }
        function saveAlert(id) {
            const t = parseOdds($('wlx-target')?.value ?? S.draft.target);
            if (t == null) { const e = $('wlx-alert-err'); if (e) e.textContent = 'Use odds like +150 or −110'; return; }
            post('statsight_wl_alert', { op: 'set', items: JSON.stringify([{ id, target: t }]), line: S.draft.line ? 1 : 0 }).then(json => {
                if (!json.success) { showToast(json.data?.message || 'Couldn’t save the alert.'); return; }
                applyAlerts(json.data.alerts);
                S.alertOpen = null; S.draft = null;
                showToast(`Alert set at ${fmtO(t)}`);
                render();
            }).catch(() => showToast('Couldn’t save the alert.'));
        }
        function applyAlerts(map) {
            Object.entries(map || {}).forEach(([id, a]) => { const p = propById(+id); if (p) p.alert = a; });
        }

        root.addEventListener('click', function (e) {
            const b = e.target.closest('[data-act]');
            if (!b || !root.contains(b)) {
                if (S.addMenu && !e.target.closest('.wlx-bulk__add')) { S.addMenu = false; renderBulk(); }
                return;
            }
            const act = b.dataset.act, id = b.dataset.id != null ? +b.dataset.id : null;
            switch (act) {
                case 'tab':
                    S.tab = b.dataset.tab; S.selecting = false; S.sel.clear(); S.addMenu = false; S.alertOpen = null;
                    render(); window.scrollTo({ top: 0, behavior: 'smooth' }); break;
                case 'select': S.selecting = !S.selecting; S.sel.clear(); S.addMenu = false; render(); break;
                case 'sel': S.sel.has(id) ? S.sel.delete(id) : S.sel.add(id); render(); break;
                case 'sel-clear': S.sel.clear(); S.addMenu = false; render(); break;
                case 'coll': S.coll = id; S.naming = null; render(); break;
                case 'name-new': S.naming = 'new'; S.nameVal = ''; S.pendingAdd = null; render(); $('wlx-name')?.focus(); break;
                case 'coll-rename': S.naming = 'rename'; S.nameVal = activeColl()?.name || ''; render(); $('wlx-name')?.select(); break;
                case 'name-save': saveName(); break;
                case 'name-cancel': S.naming = null; S.nameVal = ''; S.pendingAdd = null; render(); break;
                case 'coll-delete': {
                    const c = activeColl();
                    if (!c) break;
                    S.collGone.add(c.id); S.coll = 0;
                    showToast(`Deleted ${c.name}`, { action: 'statsight_wl_collection', data: { op: 'delete', id: c.id },
                        undo: () => { S.collGone.delete(c.id); S.coll = c.id; }, after: setCollections });
                    render(); break;
                }
                case 'add-menu': S.addMenu = !S.addMenu; renderBulk(); renderToast(); break;
                case 'add-to': {
                    const ids = [...S.sel], c = D.collections.find(x => x.id === id);
                    post('statsight_wl_collection', { op: 'add', id, ids: JSON.stringify(ids) }).then(setCollections).then(json => {
                        if (json.success) showToast(`Added ${ids.length} prop${ids.length === 1 ? '' : 's'} to ${c ? c.name : 'collection'}`);
                        S.sel.clear(); S.addMenu = false; render();
                    });
                    break;
                }
                case 'add-new': S.pendingAdd = [...S.sel]; S.addMenu = false; S.naming = 'new'; S.nameVal = ''; render();
                    $('wlx-name')?.focus(); window.scrollTo({ top: 0, behavior: 'smooth' }); break;
                case 'coll-remove': {
                    const ids = [...S.sel], c = activeColl();
                    if (!c) break;
                    c.ids = c.ids.filter(x => !ids.includes(x));
                    S.sel.clear(); render();
                    post('statsight_wl_collection', { op: 'remove', id: c.id, ids: JSON.stringify(ids) }).then(setCollections).then(() => {
                        showToast(`Removed ${ids.length} prop${ids.length === 1 ? '' : 's'} from ${c.name}`); render();
                    });
                    break;
                }
                case 'alert-bulk': {
                    const items = [...S.sel].map(propById).filter(p => p && !p.alert).map(p => ({ id: p.id, target: bump(p.now ?? p.odds) }));
                    S.sel.clear();
                    if (!items.length) { showToast('Those props already have alerts'); render(); break; }
                    post('statsight_wl_alert', { op: 'set', items: JSON.stringify(items), line: 1 }).then(json => {
                        if (json.success) { applyAlerts(json.data.alerts); showToast(`Alerts set on ${items.length} prop${items.length === 1 ? '' : 's'}`); }
                        else showToast(json.data?.message || 'Couldn’t set alerts.');
                        render();
                    });
                    break;
                }
                case 'remove-bulk': removeProps([...S.sel]); break;
                case 'remove': removeProps([id]); break;
                case 'hide': hideHistory(id); break;
                case 'undo': if (toast && toast.undo) toast.undo(); clearTimeout(toastTimer); toast = null; render(); break;
                case 'alert': openAlert(id); break;
                case 'alert-line': S.draft.target = $('wlx-target')?.value ?? S.draft.target; S.draft.line = !S.draft.line; render(); break;
                case 'alert-cancel': S.alertOpen = null; S.draft = null; render(); break;
                case 'alert-save': saveAlert(id); break;
                case 'alert-off':
                    post('statsight_wl_alert', { op: 'off', ids: JSON.stringify([id]) }).then(json => {
                        const p = propById(id); if (p) p.alert = null;
                        S.alertOpen = null; S.draft = null; showToast('Alert turned off'); render();
                    });
                    break;
            }
        });
        root.addEventListener('input', function (e) {
            if (e.target.id === 'wlx-q') { S.q = e.target.value; render(); }
            else if (e.target.id === 'wlx-name') S.nameVal = e.target.value;
            else if (e.target.id === 'wlx-target' && S.draft) S.draft.target = e.target.value;
        });
        root.addEventListener('keydown', function (e) {
            if (e.target.id === 'wlx-name') {
                if (e.key === 'Enter') { e.preventDefault(); saveName(); }
                if (e.key === 'Escape') { S.naming = null; S.nameVal = ''; S.pendingAdd = null; render(); }
            } else if (e.target.id === 'wlx-target') {
                if (e.key === 'Enter') { e.preventDefault(); saveAlert(S.alertOpen); }
                if (e.key === 'Escape') { S.alertOpen = null; S.draft = null; render(); }
            } else if (e.key === 'Escape' && S.addMenu) { S.addMenu = false; renderBulk(); }
        });
        mob.addEventListener('change', render);

        // ── Load ─────────────────────────────────────────────────────────────
        function loadData() {
            return post('statsight_wl_data', {}).then(json => {
                if (!json.success) throw new Error(json.data?.message || 'error');
                D = json.data;
                loaded = true;
                if (S.coll && !D.collections.some(c => c.id === S.coll)) S.coll = 0;
                render();
                loadShots();
            }).catch(err => {
                if (!loaded) $('wlx-body').innerHTML = `<div class="wlx-empty">Couldn’t load your watchlist. Please refresh. (${esc(err.message)})</div>`;
            });
        }
        let gamesLoading = false;
        function loadGames() {
            if (gamesLoading || !D.props.length) return Promise.resolve();
            gamesLoading = true;
            return post('statsight_wl_games', {}).then(json => {
                if (json.success) { G = json.data.games || {}; render(); }
            }).catch(() => {}).finally(() => { gamesLoading = false; });
        }
        /** Headshots from the game rosters (the Props page's endpoint), one request per game. */
        function loadShots() {
            const seen = new Set();
            D.props.concat(D.history.slice(0, 40)).forEach(p => {
                if (seen.has(p.event) || rostersAsked.has(p.event) || !ESPN_SPORTS.includes(p.sport)) return;
                seen.add(p.event);
            });
            [...seen].slice(0, 12).forEach(ev => {
                rostersAsked.add(ev);
                const p = D.props.find(x => x.event === ev) || D.history.find(x => x.event === ev);
                const [a, b] = String(p.matchup).split(/\s+(?:vs\.?|@|at)\s+/i);
                if (!a || !b) return;
                const q = new URLSearchParams({ action: 'statsight_get_rosters', nonce: NONCE, sport: p.sport, home: b, away: a });
                fetch(AJAX + '?' + q.toString(), { credentials: 'same-origin' }).then(r => r.json()).then(json => {
                    if (!json.success || !json.data) return;
                    let added = false;
                    ['home', 'away'].forEach(s => Object.entries(json.data[s]?.headshots || {}).forEach(([n, u]) => { if (u) { SHOTS[normName(n)] = u; added = true; } }));
                    if (added) render();
                }).catch(() => {});
            });
        }

        loadData().then(loadGames);
        // Odds every 30 s; live game state on the same beat while a game is on or about to start.
        setInterval(function () {
            if (document.hidden) return;
            loadData().then(function () {
                const soon = D.props.some(p => { const d = utc(p.start); return d && d.getTime() - Date.now() < 15 * 60e3; });
                if (soon) loadGames();
            });
        }, 30000);
    }());
    </script>

    <?php endif; ?>

</div><!-- .wlx -->

<?php get_footer(); ?>
