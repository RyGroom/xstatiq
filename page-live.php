<?php
/**
 * Template Name: Live Tracker
 *
 * Every player in today's live NBA and NFL games against his line: stat so far, game time left, playing time vs his
 * usual, projected final, and warnings (injury tag, back from injury, foul trouble, blowout). Highlights on top; any
 * player can be pinned. Data: inc/live-tracker.php (refreshes every 30 s, no Odds API calls of its own). Pro.
 */

statsight_require_plan_redirect( 'pro' );

get_header();
?>

<div class="bv-page lvt-page">

    <div class="bv-page-header">
        <div>
            <h1 class="bv-page-title"><span class="aip-live-dot lvt-title-dot"></span>Live Tracker</h1>
            <p class="bv-page-subtitle">Every player in today's live games against his line: where he is, how much time is left,
                and where he's projected to finish. Pin anyone you're following.</p>
        </div>
    </div>

    <div class="bv-sport-tabs" role="tablist" aria-label="Sport">
        <?php foreach ( STATSIGHT_LIVE_SPORTS as $key => $cfg ) : ?>
            <button class="bv-sport-tab<?php echo 'nba' === $key ? ' is-active' : ''; ?>" data-sport="<?php echo esc_attr( $key ); ?>"
                    role="tab" aria-selected="<?php echo 'nba' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $cfg['label'] ); ?></button>
        <?php endforeach; ?>
    </div>

    <div id="lvt-body" aria-live="polite"><p class="aip-empty">Loading&hellip;</p></div>

    <p class="ask-fine">Projections blend each player's rate so far today with his last 10 games and the time left; they're
        estimates, not promises. NBA highlights lean on one month of live results; NFL has no live record yet. 21+. Bet only
        what you can afford to lose. Problem gambling? Call 1-800-GAMBLER.</p>
</div>

<script>
var statsightLive = { url: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?> };
</script>

<script>
(function () {
    'use strict';

    const body  = document.getElementById('lvt-body');
    const state = { sport: 'nba', market: null, game: 'all', q: '', sort: 'line', data: null };
    let timer   = null;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const store = {
        get() { try { return JSON.parse(localStorage.getItem('lvt-pins') || '[]'); } catch (e) { return []; } },
        set(v) { try { localStorage.setItem('lvt-pins', JSON.stringify(v)); } catch (e) { /* private mode */ } },
    };
    let pins = new Set(store.get().map(String));
    const pinKey = p => `${state.sport}:${p.pid}`;

    // ?demo=1: a made-up slate so the layout can be checked when no games are on (nothing is read or written)
    const DEMO = new URLSearchParams(location.search).has('demo');
    function demoData(sport) {
        const m = (now, proj, usual, pace, line, pre) => ({ now, proj, usual, pace, line: line == null ? null : { line, over: '-115', under: '-105' }, pre });
        const P = (pid, game, name, team, role, done, time, left, total, flags, markets) =>
            ({ pid, game, name, team, role, done, time, game_left: left, game_total: total, flags, markets });
        if (sport === 'nfl') {
            const z = m(0, 0, 0, null, null, null);
            return {
                sport, label: 'NFL', tested: false, next_tip: '1:00 PM ET',
                markets: { rec_yds: 'Rec yds', rec: 'Receptions', rush_yds: 'Rush yds', rush_att: 'Carries', pass_yds: 'Pass yds', pass_att: 'Pass att', pass_cmp: 'Completions', pass_td: 'Pass TDs', td: 'Anytime TD' },
                games: [ { id: 1, label: 'KC 10 – BUF 24', detail: '8:14 - 3rd', left: 23.2, total: 60 } ],
                players: [
                    P(31, 1, 'Travis Kelce', 'KC', '', 0.61, 'Usually plays 82% of snaps', 23.2, 60, [],
                        { rec_yds: m(31, 62.4, 58.1, 0.87, 54.5, 54.5), rec: m(4, 7.1, 5.6, 1.17, 5.5, 5.5), rush_yds: z, rush_att: z, pass_yds: z, pass_att: z, pass_cmp: z, pass_td: z, td: m(0, 0.31, 0.4, null, 0.5, 0.5) }),
                    P(32, 1, 'Patrick Mahomes', 'KC', '', 0.61, 'Usually plays 100% of snaps', 23.2, 60, [],
                        { rec_yds: z, rec: z, rush_yds: m(18, 27.0, 21.3, 1.38, 19.5, 19.5), rush_att: m(4, 6.2, 4.6, 1.42, 4.5, 4.5), pass_yds: m(214, 368.5, 251.2, 1.39, 289.5, 254.5), pass_att: m(29, 48.6, 36.0, 1.32, 44.5, 35.5), pass_cmp: m(19, 31.7, 24.1, 1.29, 28.5, 23.5), pass_td: m(1, 1.8, 1.9, 0.86, 1.5, 1.5), td: m(0, 0.1, 0.12, null, null, null) }),
                    P(33, 1, 'James Cook', 'BUF', '', 0.61, 'Usually plays 64% of snaps', 23.2, 60, [ { kind: 'returning', label: 'Back from injury', detail: 'Listed Out on Nov 9: hamstring.' } ],
                        { rec_yds: m(6, 14.0, 18.2, 0.54, null, 14.5), rec: m(1, 2.4, 2.9, 0.56, 2.5, 2.5), rush_yds: m(22, 41.3, 81.0, 0.45, 68.5, 74.5), rush_att: m(8, 17.6, 16.2, 0.81, 17.5, 16.5), pass_yds: z, pass_att: z, pass_cmp: z, pass_td: z, td: m(1, 1.3, 0.7, null, 0.5, 0.5) }),
                ],
                highlights: [ { pid: 32, market: 'pass_yds', kind: 'hot' }, { pid: 33, market: 'rush_yds', kind: 'late' } ],
            };
        }
        return {
            sport, label: 'NBA', tested: true, next_tip: '7:30 PM ET',
            markets: { pts: 'PTS', reb: 'REB', ast: 'AST', fg3m: '3PM', pra: 'PRA' },
            games: [ { id: 1, label: 'NYK 58 – MIA 61', detail: '6:12 - 3rd', left: 18.2, total: 48 },
                     { id: 2, label: 'BOS 81 – ORL 79', detail: '9:40 - 4th', left: 9.7, total: 48 } ],
            players: [
                P(11, 1, 'Karl-Anthony Towns', 'NYK', 'starter', 0.68, '22 min of his usual 35 · ~10 left', 18.2, 48, [],
                    { pts: m(14, 21.8, 24.6, 0.9, 25.5, 26.5), reb: m(2, 6.1, 11.8, 0.25, 6.5, 11.5), ast: m(2, 3.1, 3.0, 1.0, null, 2.5), fg3m: m(1, 2.0, 2.4, 0.6, 2.5, 2.5), pra: m(18, 31.0, 39.4, 0.7, 33.5, 39.5) }),
                P(12, 1, 'Jalen Brunson', 'NYK', 'starter', 0.72, '25 min of his usual 35 · ~10 left', 18.2, 48, [ { kind: 'fouls', label: '4 fouls', detail: 'Foul trouble: his minutes may be cut.' } ],
                    { pts: m(23, 31.4, 27.1, 1.2, 29.5, 27.5), reb: m(3, 4.0, 3.3, 1.3, null, 3.5), ast: m(4, 5.9, 7.2, 0.8, 6.5, 6.5), fg3m: m(3, 4.0, 2.8, 1.5, 3.5, 2.5), pra: m(30, 41.3, 37.6, 1.1, 39.5, 37.5) }),
                P(13, 1, 'Bam Adebayo', 'MIA', 'starter', 0.72, '24 min of his usual 34 · ~9 left', 18.2, 48, [ { kind: 'injury', label: 'Questionable', detail: 'Adebayo (back) was listed questionable but is playing.' } ],
                    { pts: m(16, 22.6, 18.1, 1.25, 19.5, 18.5), reb: m(9, 12.4, 10.2, 1.25, 10.5, 10.5), ast: m(3, 4.2, 4.0, 1.1, null, 3.5), fg3m: m(0, 0.1, 0.3, null, null, null), pra: m(28, 39.2, 32.3, 1.2, 33.5, 32.5) }),
                P(21, 2, 'Jayson Tatum', 'BOS', 'starter', 0.84, '31 min of his usual 36 · ~6 left', 9.7, 48, [ { kind: 'returning', label: 'Back from injury', detail: 'Missed 3 of his team\'s last 10 games (Right ankle sprain); 2 games back before tonight.' } ],
                    { pts: m(13, 15.8, 26.9, 0.56, 19.5, 26.5), reb: m(6, 7.4, 8.6, 0.8, 8.5, 8.5), ast: m(3, 3.7, 5.0, 0.7, 4.5, 5.5), fg3m: m(1, 1.3, 3.1, 0.38, 2.5, 3.5), pra: m(22, 26.9, 40.5, 0.62, 30.5, 40.5) }),
                P(22, 2, 'Paolo Banchero', 'ORL', 'starter', 0.81, '29 min of his usual 35 · ~7 left', 9.7, 48, [],
                    { pts: m(27, 32.6, 24.2, 1.35, 30.5, 24.5), reb: m(8, 9.6, 7.4, 1.3, 9.5, 7.5), ast: m(4, 4.9, 5.1, 0.95, 5.5, 5.5), fg3m: m(2, 2.4, 1.4, 1.7, 2.5, 1.5), pra: m(39, 47.1, 36.7, 1.3, 44.5, 37.5) }),
            ],
            highlights: [ { pid: 22, market: 'pts', kind: 'hot' }, { pid: 21, market: 'pts', kind: 'late' }, { pid: 13, market: 'reb', kind: 'hot' } ],
        };
    }

    function load() {
        clearTimeout(timer);
        const sport = state.sport;
        const done  = data => {
            if (sport !== state.sport) return;                        // switched tabs meanwhile
            if (!state.data || state.data.sport !== data.sport) { state.market = Object.keys(data.markets)[0]; state.game = 'all'; }
            state.data = data;
            render();
        };
        if (DEMO) { done(demoData(sport)); return; }
        fetch(`${statsightLive.url}?action=statsight_live_tracker&sport=${encodeURIComponent(sport)}`, { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res.success) { body.innerHTML = `<p class="aip-empty">${esc(res.data?.message || 'Could not load live games.')}</p>`; return; }
                done(res.data);
            })
            .catch(() => { if (!state.data) body.innerHTML = '<p class="aip-empty">Could not load live games. Retrying&hellip;</p>'; })
            .finally(() => { if (sport === state.sport) timer = setTimeout(load, 30000); });
    }

    // where he stands against the line (or his last-10 average when no line is posted)
    function standing(m, market) {
        const ref = m.line ? m.line.line : (m.usual ? m.usual : null);
        if (ref == null) return { ref: null, label: 'No line', cls: '' };
        if (m.now > ref) return { ref, label: m.line ? 'Over the line' : 'Past his average', cls: 'is-over' };
        const gap  = m.proj - ref;
        const step = market.includes('yds') ? Math.max(1, ref * 0.08) : 1;   // yardage needs a wider "on the line" band
        if (gap >= step) return { ref, label: 'Projected over', cls: 'is-ahead' };
        if (gap <= -step) return { ref, label: 'Projected under', cls: 'is-behind' };
        return { ref, label: 'On the line', cls: 'is-even' };
    }

    function flagsHtml(flags) {
        return flags.map(f => `<span class="lvt-flag lvt-flag--${esc(f.kind)}" title="${esc(f.detail)}">${esc(f.label)}</span>`).join('');
    }

    function card(p, market, lean) {
        const d       = state.data;
        const m       = p.markets[market];
        const st      = standing(m, market);
        const statPct = st.ref ? Math.min(100, 100 * m.now / st.ref) : 0;
        const byNow   = st.ref ? Math.min(100, 100 * p.done) : null;
        const timePct = p.game_total ? Math.min(100, 100 * (1 - p.game_left / p.game_total)) : 0;
        const pinned  = pins.has(pinKey(p));
        const game    = (d.games || []).find(g => String(g.id) === String(p.game)) || {};
        const leanTag = !lean ? '' : `<span class="lvt-lean">${lean === 'hot' ? 'Running hot' : 'Too late to catch up'}${d.tested ? (lean === 'hot' ? ' · lean over' : ' · lean under') : ''}</span>`;
        const fmt     = v => (Number.isInteger(v) ? v : Number(v).toFixed(market === 'td' ? 2 : 1));
        const lineTxt = m.line
            ? `Line <strong>${esc(m.line.line)}</strong>${m.pre != null && m.pre !== m.line.line ? ` <span class="lvt-dim">(pregame ${esc(m.pre)})</span>` : ''}`
            : (m.usual ? `No live line · avg <strong>${esc(m.usual)}</strong>` : 'No live line');
        const odds    = m.line && (m.line.over || m.line.under) ? `<span class="lvt-dim">O ${esc(m.line.over || '–')} / U ${esc(m.line.under || '–')}</span>` : '';
        const who     = [p.team, p.role].filter(Boolean).join(' · ');
        return `<article class="lvt-card ${st.cls}">
            <header class="lvt-card__head">
                <button class="lvt-pin${pinned ? ' is-on' : ''}" data-pin="${esc(pinKey(p))}" aria-pressed="${pinned}" aria-label="${pinned ? 'Unpin' : 'Pin'} ${esc(p.name)}">${pinned ? '★' : '☆'}</button>
                <div class="lvt-card__who"><span class="lvt-card__name">${esc(p.name)}</span><span class="lvt-dim">${esc(who)}</span></div>
                <span class="lvt-status">${esc(st.label)}</span>
            </header>
            ${leanTag}
            ${p.flags.length ? `<div class="lvt-flags">${flagsHtml(p.flags)}</div>` : ''}
            <div class="lvt-stat"><span class="lvt-stat__now">${esc(m.now)}</span><span class="lvt-stat__mk">${esc(d.markets[market])}</span>
                <span class="lvt-stat__line">${lineTxt}</span></div>
            <div class="lvt-bar" title="Stat so far vs the line; the tick is where he'd be if he finishes right on it">
                <span class="lvt-bar__fill" style="width:${statPct}%"></span>
                ${byNow != null ? `<span class="lvt-bar__tick" style="left:${byNow}%"></span>` : ''}</div>
            <div class="lvt-time"><div class="lvt-bar lvt-bar--time" title="Game time played"><span class="lvt-bar__fill" style="width:${timePct}%"></span></div>
                <span>${esc(game.detail || '')}${game.detail ? ' · ' : ''}${esc(Math.round(p.game_left))} min left in the game</span></div>
            <div class="lvt-meta">
                <span>Projected <strong>${esc(fmt(m.proj))}</strong></span>
                ${m.pace != null ? `<span>${Math.round(m.pace * 100)}% of usual pace</span>` : ''}
                <span>${esc(p.time)}</span>
                ${odds}
            </div>
        </article>`;
    }

    function render() {
        const d = state.data;
        if (!d.games.length) {
            body.innerHTML = `<p class="aip-note">No ${esc(d.label)} games are live right now.${d.next_tip ? ` Next start: ${esc(d.next_tip)}.` : ''}
                This page fills in once games start and updates every 30 seconds.</p>`;
            return;
        }
        const byId = Object.fromEntries(d.players.map(p => [p.pid, p]));
        const mk   = state.market;

        let html = '';
        if (d.highlights.length) {
            const note = d.tested
                ? `Players running well ahead of their usual pace with a projection over the live line, and slow starters late in
                   the game projected under it. Since Oct 20, overs in the first spot beat our promised hit rate by 2&ndash;5
                   points and slow starters with under 24 minutes left mostly stayed under. One month of data.`
                : `The same two spots as basketball: running well ahead of his usual pace with a projection over the line, and
                   a slow start in the second half projected under it. There's no graded live record for ${esc(d.label)} yet,
                   so treat these as a heads-up, not a lean.`;
            html += `<section class="lvt-section"><h2 class="lvt-h2">Highlights</h2><p class="aip-note">${note}</p>
                <div class="lvt-grid">${d.highlights.filter(h => byId[h.pid]).map(h => card(byId[h.pid], h.market, h.kind)).join('')}</div></section>`;
        }

        html += `<div class="lvt-controls">
            <div class="aip-views" role="tablist" aria-label="Stat">${Object.entries(d.markets).map(([k, l]) =>
                `<button class="aip-view${mk === k ? ' is-active' : ''}" data-market="${k}" role="tab" aria-selected="${mk === k}">${esc(l)}</button>`).join('')}</div>
            <div class="aip-views" role="tablist" aria-label="Game">
                <button class="aip-view${state.game === 'all' ? ' is-active' : ''}" data-game="all">All games</button>
                ${d.games.map(g => `<button class="aip-view${String(state.game) === String(g.id) ? ' is-active' : ''}" data-game="${g.id}">${esc(g.label)} <span class="lvt-dim">${esc(g.detail)}</span></button>`).join('')}</div>
            <div class="lvt-tools">
                <input type="search" class="lvt-search" placeholder="Find a player" value="${esc(state.q)}" aria-label="Find a player">
                <select class="lvt-sort" aria-label="Sort">
                    ${[['line', 'Closest to the line'], ['ahead', 'Furthest ahead'], ['behind', 'Furthest behind'], ['name', 'Name']].map(([v, l]) =>
                        `<option value="${v}"${state.sort === v ? ' selected' : ''}>${l}</option>`).join('')}
                </select>
            </div></div>`;

        const gap = p => { const m = p.markets[mk], ref = m.line ? m.line.line : m.usual; return ref ? (m.proj - ref) / Math.max(1, ref) : null; };
        // only players this stat applies to: a line, a usual number, or something already on the board
        let list  = d.players.filter(p => { const m = p.markets[mk]; return m && (m.line || m.usual || m.now); })
                             .filter(p => (state.game === 'all' || String(p.game) === String(state.game))
                                        && (!state.q || p.name.toLowerCase().includes(state.q.toLowerCase())));
        const sorters = {
            line:   (a, b) => Math.abs(gap(a) ?? 99) - Math.abs(gap(b) ?? 99),
            ahead:  (a, b) => (gap(b) ?? -99) - (gap(a) ?? -99),
            behind: (a, b) => (gap(a) ?? 99) - (gap(b) ?? 99),
            name:   (a, b) => a.name.localeCompare(b.name),
        };
        list.sort(sorters[state.sort]);
        list = [...list.filter(p => p.markets[mk].line), ...list.filter(p => !p.markets[mk].line)];   // with a line first

        const pinned = d.players.filter(p => pins.has(pinKey(p)));
        if (pinned.length) {
            html += `<section class="lvt-section"><h2 class="lvt-h2">Your players</h2>
                <div class="lvt-grid">${pinned.map(p => card(p, mk)).join('')}</div></section>`;
        }
        html += `<section class="lvt-section"><h2 class="lvt-h2">All players <span class="lvt-dim">${list.length}</span></h2>
            ${list.length ? `<div class="lvt-grid">${list.map(p => card(p, mk)).join('')}</div>` : '<p class="aip-note">No players match.</p>'}</section>`;

        const focused = document.activeElement && document.activeElement.classList.contains('lvt-search');
        body.innerHTML = html;
        wire();
        if (focused) { const s = body.querySelector('.lvt-search'); s.focus(); s.setSelectionRange(s.value.length, s.value.length); }
    }

    function wire() {
        body.querySelectorAll('[data-market]').forEach(b => b.addEventListener('click', () => { state.market = b.dataset.market; render(); }));
        body.querySelectorAll('[data-game]').forEach(b => b.addEventListener('click', () => { state.game = b.dataset.game; render(); }));
        body.querySelector('.lvt-search')?.addEventListener('input', e => { state.q = e.target.value; render(); });
        body.querySelector('.lvt-sort')?.addEventListener('change', e => { state.sort = e.target.value; render(); });
        body.querySelectorAll('[data-pin]').forEach(b => b.addEventListener('click', () => {
            const id = b.dataset.pin;
            pins.has(id) ? pins.delete(id) : pins.add(id);
            store.set([...pins]);
            render();
        }));
    }

    document.querySelectorAll('.bv-sport-tab').forEach(btn => btn.addEventListener('click', () => {
        document.querySelectorAll('.bv-sport-tab').forEach(b => { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-selected', b === btn); });
        state.sport = btn.dataset.sport;
        state.data  = null;
        body.innerHTML = '<p class="aip-empty">Loading&hellip;</p>';
        load();
    }));
    load();
})();
</script>

<?php get_footer(); ?>
