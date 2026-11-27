<?php
/**
 * Template Name: Live Tracker
 *
 * Every player in today's live NBA and NFL games against his line, grouped by whether he's tracking over or under:
 * stat so far vs the line and projected final, playing time, his last 10 games against today's line, pace, the
 * over price (linking to that prop on the Props page), and warnings (injury tag, back from injury, hurt in game,
 * not playing, foul trouble, blowout). Highlights and pinned players on top. Data: inc/live-tracker.php (every 30 s,
 * no Odds API calls of its own). Design: Claude Design "Live Tracker v2". Pro.
 */

statsight_require_plan_redirect( 'pro' );

wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );

get_header();
?>

<div class="lvt">

    <div class="lvt-head">
        <h1 class="lvt-title"><span class="lvt-pulse"></span>Live Tracker</h1>
        <p class="lvt-sub">Every player in today's live games against his line: where he is, where he's projected to finish, and
            how he's done against this number lately. Star anyone to keep them on top.</p>
    </div>

    <div class="lvt-sports" role="tablist" aria-label="Sport">
        <?php $first = array_key_first( STATSIGHT_LIVE_SPORTS ); ?>
        <?php foreach ( STATSIGHT_LIVE_SPORTS as $key => $cfg ) : ?>
            <button class="lvt-sport<?php echo $first === $key ? ' is-on' : ''; ?>" data-sport="<?php echo esc_attr( $key ); ?>"
                    role="tab" aria-selected="<?php echo $first === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $cfg['label'] ); ?></button>
        <?php endforeach; ?>
    </div>

    <div id="lvt-body" aria-live="polite"><p class="lvt-empty">Loading&hellip;</p></div>

    <p class="lvt-fine">Projections blend each player's rate so far today with his last 10 games and the time left — estimates,
        not promises. NBA highlights lean on one month of live results; NFL has no live record yet. 21+. Bet only what you can
        afford to lose. Problem gambling? Call 1-800-GAMBLER.</p>
</div>

<script>
var statsightLive = { url: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?> };
</script>

<script>
(function () {
    'use strict';

    const body  = document.getElementById('lvt-body');
    const tabs  = [...document.querySelectorAll('.lvt-sport')];
    const state = { sport: tabs[0].dataset.sport, market: null, game: 'all', q: '', sort: 'line', data: null };
    const seen  = {};                                   // "sport|pid|market" => last value shown, to flash increases
    let timer   = null;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const store = {
        get() { try { return JSON.parse(localStorage.getItem('lvt-pins') || '[]'); } catch (e) { return []; } },
        set(v) { try { localStorage.setItem('lvt-pins', JSON.stringify(v)); } catch (e) { /* private mode */ } },
    };
    let pins = new Set(store.get().map(String));
    const pinKey = p => `${state.sport}:${p.pid}`;
    const COLOR = { over: '#22c55e', under: '#f87171', even: '#9aa0aa' };
    const pct = (v, max) => (Math.max(0, Math.min(max > 0 ? v / max : 0, 1)) * 100).toFixed(1) + '%';
    const num = v => (v == null ? '–' : Number.isInteger(+v) ? String(v) : (+v).toFixed(1));

    // ?demo=1: a made-up slate so the layout can be checked when no games are on (nothing is read or written)
    const DEMO = new URLSearchParams(location.search).has('demo');
    function demoData(sport) {
        const series = (mean, seed) => Array.from({ length: 10 }, (_, i) => Math.max(0, Math.round(mean * (0.55 + ((seed * (i + 3) * 7919) % 97) / 97 * 0.9))));
        const m = (now, proj, usual, pace, line, extra) => ({ now, proj, usual, pace, line: line == null ? null : { line, over: '-115', under: '-105' },
            pre: line, series: usual ? series(usual, Math.round(usual * 13) + now) : [], gain: 0, link: line == null ? null : '#', ...extra });
        if (sport === 'nfl') {
            const P = (pid, name, pos, team, snap, flags, markets) => ({ pid, game: 1, name, pos, team, headshot: '', min: null, usual_min: null, min_left: null, snap, out: false,
                role: '', done: 0.38, time: '', game_left: 37.3, game_total: 60, flags, markets });
            const z = m(0, 0, 0, null, null);
            const base = { rec_yds: z, rec: z, rush_yds: z, rush_att: z, pass_yds: z, pass_att: z, pass_cmp: z, pass_td: z, td: z };
            return {
                sport, label: 'NFL', tested: false, next_tip: '1:00 PM ET',
                markets: { rec_yds: 'Rec yds', rec: 'Receptions', rush_yds: 'Rush yds', rush_att: 'Carries', pass_yds: 'Pass yds', pass_att: 'Pass att', pass_cmp: 'Completions', pass_td: 'Pass TDs', td: 'Anytime TD' },
                games: [ { id: 1, away: 'DEN', as: 0, home: 'PIT', hs: 14, clock: 'Q2 · 7:49', left: 37.3, total: 60 } ],
                players: [
                    P(31, 'DK Metcalf', 'WR', 'PIT', 90, [], { ...base, rec_yds: m(27, 59.4, 43.4, 1.68, 39.5, { gain: 18 }) }),
                    P(32, 'Germie Bernard', 'WR', 'PIT', 77, [], { ...base, rec_yds: m(58, 101.2, 36, 4.35, 79.5) }),
                    P(33, 'Jonah Coleman', 'RB', 'DEN', 63, [], { ...base, rec_yds: m(10, 34.4, 29.2, 0.91, 39.5) }),
                    P(34, 'Jaylen Waddle', 'WR', 'DEN', 58, [], { ...base, rec_yds: m(11, 42.6, 39.8, 1.11, 49.5) }),
                    P(35, 'Pat Bryant', 'WR', 'DEN', 50, [ { kind: 'returning', label: 'Back from injury', detail: 'Listed Out on Nov 9: hamstring.' } ], { ...base, rec_yds: m(4, 26.1, 30.1, 0.49, 39.5) }),
                    P(36, 'Evan Engram', 'TE', 'DEN', 53, [], { ...base, rec_yds: m(0, 14.6, 24.3, 0, 39.5) }),
                ],
                highlights: [ { pid: 31, market: 'rec_yds', kind: 'hot' } ],
            };
        }
        const P = (pid, game, name, pos, team, min, usual_min, min_left, left, flags, markets) => ({ pid, game, name, pos, team, headshot: '', min, usual_min, min_left, snap: null, out: false,
            role: 'starter', done: min / (min + min_left), time: '', game_left: left, game_total: 48, flags, markets });
        const nba = (pts, reb, ast, fg3m, pra) => ({ pts, reb, ast, fg3m, pra });
        return {
            sport, label: 'NBA', tested: true, next_tip: '7:30 PM ET',
            markets: { pts: 'Points', reb: 'Rebounds', ast: 'Assists', fg3m: '3PM', pra: 'PRA' },
            games: [ { id: 1, away: 'NYK', as: 61, home: 'MIA', hs: 58, clock: 'Q3 · 6:20', left: 18.3, total: 48 },
                     { id: 2, away: 'BOS', as: 27, home: 'MIL', hs: 31, clock: 'Q2 · 2:05', left: 26.1, total: 48 } ],
            players: [
                P(11, 1, 'Jalen Brunson', 'G', 'NYK', 24, 35, 9.6, 18.3, [ { kind: 'fouls', label: '4 fouls', detail: 'Foul trouble.' } ],
                    nba(m(19, 31.2, 27.1, 1.24, 28.5, { gain: 7 }), m(3, 4, 3.3, 1.3, null), m(4, 5.9, 7.2, 0.8, 6.5), m(3, 4, 2.8, 1.5, 3.5), m(26, 41.1, 37.6, 1.1, 39.5))),
                P(12, 1, 'Karl-Anthony Towns', 'C', 'NYK', 22, 33, 9.4, 18.3, [],
                    nba(m(11, 18.4, 24.6, 0.82, 21.5), m(2, 6.1, 11.8, 0.25, 9.5), m(2, 3.1, 3, 1, null), m(1, 2, 2.4, 0.6, 2.5), m(15, 27.6, 39.4, 0.7, 33.5))),
                P(13, 1, 'Tyler Herro', 'G', 'MIA', 25, 34, 8.8, 18.3, [],
                    nba(m(17, 23.1, 21.4, 1.08, 22.5), m(3, 4.4, 4.9, 0.8, 4.5), m(3, 4.6, 4.8, 0.9, 4.5), m(2, 3.2, 2.9, 1, 2.5), m(23, 32.1, 31.1, 1, 31.5))),
                P(14, 1, 'Bam Adebayo', 'C', 'MIA', 21, 34, 9.1, 18.3, [ { kind: 'injury', label: 'Questionable', detail: 'Back soreness; listed questionable, playing.' } ],
                    nba(m(6, 11.9, 18.1, 0.58, 17.5), m(9, 12.4, 10.2, 1.25, 10.5), m(3, 4.2, 4, 1.1, null), m(0, 0.1, 0.3, null, null), m(18, 28.5, 32.3, 0.9, 31.5))),
                P(21, 2, 'Jayson Tatum', 'F', 'BOS', 15, 36, 19.5, 26.1, [],
                    nba(m(14, 29.8, 26.9, 1.21, 27.5, { gain: 9 }), m(4, 8.9, 8.6, 1, 8.5), m(3, 5.1, 5, 1, 5.5), m(2, 3.4, 3.1, 1.1, 3.5), m(21, 43.8, 40.5, 1.1, 41.5))),
                P(22, 2, 'Giannis Antetokounmpo', 'F', 'MIL', 14, 34, 18.8, 26.1, [],
                    nba(m(12, 30.6, 31.2, 0.94, 31.5), m(6, 12.5, 11.7, 1.1, 11.5), m(3, 6, 6.2, 0.9, 6.5), m(0, 0.2, 0.4, null, null), m(21, 49.1, 49.1, 1, 49.5))),
                P(23, 2, 'Jrue Holiday', 'G', 'BOS', 6, 28, 16.2, 26.1, [ { kind: 'returning', label: 'Back from injury', detail: 'Missed 3 of the last 10 games.' } ],
                    nba(m(0, 9.7, 12.4, 0, 11.5), m(1, 4.6, 4.8, 0.6, 4.5), m(1, 4.1, 4.6, 0.6, 4.5), m(0, 1.2, 1.6, 0, 1.5), m(2, 18.4, 21.8, 0.5, 21.5))),
            ],
            highlights: [ { pid: 21, market: 'pts', kind: 'hot' } ],
        };
    }

    function load() {
        clearTimeout(timer);
        const sport = state.sport;
        const done  = data => {
            if (sport !== state.sport) return;                          // switched tabs meanwhile
            if (!state.data || state.data.sport !== data.sport) { state.market = Object.keys(data.markets)[0]; state.game = 'all'; }
            state.data = data;
            render();
        };
        if (DEMO) { done(demoData(sport)); return; }
        fetchSport(sport)
            .then(res => {
                if (!res.success) { body.innerHTML = `<p class="lvt-empty">${esc(res.data?.message || 'Could not load live games.')}</p>`; return; }
                done(res.data);
            })
            .catch(() => { if (!state.data) body.innerHTML = '<p class="lvt-empty">Could not load live games. Retrying&hellip;</p>'; })
            .finally(() => { if (sport === state.sport) timer = setTimeout(load, 30000); });
    }

    const fetchSport = sport => fetch(`${statsightLive.url}?action=statsight_live_tracker&sport=${encodeURIComponent(sport)}`, { credentials: 'same-origin' })
        .then(r => r.json());

    function select(sport) {
        tabs.forEach(b => { b.classList.toggle('is-on', b.dataset.sport === sport); b.setAttribute('aria-selected', b.dataset.sport === sport); });
        state.sport = sport;
        state.data  = null;
    }

    // Opening tab: the only sport with live games if just one has them; otherwise (both or neither) the first tab.
    function start() {
        Promise.all(tabs.map(b => DEMO ? Promise.resolve({ success: true, data: demoData(b.dataset.sport) }) : fetchSport(b.dataset.sport).catch(() => null)))
            .then(results => {
                const live = tabs.filter((b, i) => results[i]?.success && results[i].data.games.length);
                if (live.length === 1 && state.data === null && state.sport === tabs[0].dataset.sport) select(live[0].dataset.sport);
                load();                                                 // the chosen sport's data is cached for 30 s, so this is quick
            });
    }

    // status (same rule as the server): d = (projected - line) / line; nothing yet today or within 5% = even
    function status(m) {
        const ref = m.line ? m.line.line : null;
        if (!ref) return { k: 'none', d: null, low: m.now <= 0 };
        const d = (m.proj - ref) / ref;
        if (m.now <= 0) return { k: 'even', d, low: true };
        return { k: Math.abs(d) < 0.05 ? 'even' : d > 0 ? 'over' : 'under', d, low: false };
    }

    function badges(p, m, lean, st) {
        const out = [];
        if (lean) out.push(`<span class="lvt-pill lvt-pill--lean">${lean === 'hot' ? 'Running hot' : 'Too late to catch up'}${state.data.tested ? (lean === 'hot' ? ' · lean over' : ' · lean under') : ''}</span>`);
        if (m.gain > 0 && !st.low) out.push(`<span class="lvt-pill lvt-pill--hot">▲ ${esc(num(m.gain))} last 5 min</span>`);
        const cls = { injury: 'warn', returning: 'warn', sitting: 'bad', fouls: 'bad', blowout: 'dim' };
        p.flags.forEach(f => out.push(`<span class="lvt-pill lvt-pill--${cls[f.kind] || 'dim'}" title="${esc(f.detail)}">${esc(f.label)}</span>`));
        if (out.length <= 2) return out.join('');
        // one row only: two pills, the rest behind "+N" (its tooltip lists them)
        const rest = out.slice(2).map(h => h.replace(/<[^>]+>/g, '')).join(' · ');
        return out.slice(0, 2).join('') + `<span class="lvt-pill" title="${esc(rest)}">+${out.length - 2}</span>`;
    }

    function timeBlock(p) {
        if (state.sport === 'nba') {
            const usual = p.usual_min ? Math.round(p.usual_min) : null;
            return `<div class="lvt-row"><span>Minutes</span><span class="lvt-mono">${esc(Math.round(p.min))}${usual ? ` / ~${usual}` : ''}</span></div>
                <div class="lvt-tbar"><span class="lvt-tbar__fill" style="width:${pct(p.min, 48)}"></span>${usual ? `<span class="lvt-tbar__tick" style="left:${pct(usual, 48)}"></span>` : ''}</div>
                <div class="lvt-note">${p.out ? 'Out for the rest of the game' : `~${esc(Math.round(p.min_left || 0))} min likely left (game script and fouls included)`}</div>`;
        }
        const game = (state.data.games || []).find(g => String(g.id) === String(p.game)) || {};
        return `<div class="lvt-row"><span>Game clock</span><span class="lvt-mono">${esc(game.clock || '')}${game.clock ? ' · ' : ''}${esc(Math.round(p.game_left))}m left</span></div>
            <div class="lvt-tbar"><span class="lvt-tbar__fill" style="width:${pct(p.game_total - p.game_left, p.game_total)}"></span></div>
            <div class="lvt-note">${p.out ? 'Out for the rest of the game' : p.snap ? `Usually on the field for ${esc(p.snap)}% of snaps` : 'No snap history yet'}</div>`;
    }

    function lastTen(m) {
        const vals = m.series || [];
        if (!vals.length) return '<div class="lvt-note">No recent games</div>';
        const line = m.line ? m.line.line : m.usual;
        const top  = Math.max(...vals, line || 0, 1) * 1.1;
        const hits = line != null ? vals.filter(v => v > line).length : null;
        const avg  = vals.reduce((a, b) => a + b, 0) / vals.length;
        const hc   = hits == null ? '' : hits >= vals.length * 0.6 ? ' is-good' : hits <= vals.length * 0.4 ? ' is-bad' : '';
        return `<div class="lvt-row"><span>Last ${vals.length}${hits != null ? ` · <strong class="lvt-hits${hc}">Over ${hits}/${vals.length}</strong>` : ''}</span>
                <span>avg <span class="lvt-mono lvt-strong">${esc(num(avg))}</span></span></div>
            <div class="lvt-spark">${vals.map(v => `<span title="${esc(v)}" style="height:${Math.max(v / top * 100, 4).toFixed(1)}%" class="${line != null && v > line ? 'is-over' : ''}"></span>`).join('')}
                ${line != null ? `<i style="bottom:${(line / top * 100).toFixed(1)}%"></i>` : ''}</div>`;
    }

    function card(p, market, lean) {
        const d    = state.data;
        const m    = p.markets[market];
        const st   = status(m);
        const k    = st.k === 'none' ? 'even' : st.k;
        const line = m.line ? m.line.line : null;
        const max  = line ? Math.max(line * 1.5, m.proj * 1.05) : Math.max(m.proj * 1.2, 1);
        const diff = line != null ? m.proj - line : null;
        const key  = `${d.sport}|${p.pid}|${market}`;
        const flash = seen[key] != null && m.now > seen[key];
        seen[key] = m.now;
        const pinned = pins.has(pinKey(p));
        const initials = p.name.split(' ').map(w => w[0]).slice(0, 2).join('');
        // best over and under at the live line (either can be missing: books often post over-only lines in-game);
        // the side the card is tracking is highlighted, both link to the same Props row
        const side = (label, price, on) => !price ? '' : m.link
            ? `<a class="lvt-odds${on ? ' is-on' : ''}" href="${esc(m.link)}">${label} ${esc(price)} ›</a>`
            : `<span class="lvt-odds${on ? ' is-on' : ''}">${label} ${esc(price)}</span>`;
        const odds = m.line ? `<span class="lvt-odds-pair">${side('O', m.line.over, k === 'over')}${side('U', m.line.under, k === 'under')}</span>` : '';
        return `<article class="lvt-card lvt-card--${k}">
            <div class="lvt-band">
                <div class="lvt-shot">${p.headshot ? `<img src="${esc(p.headshot)}" alt="" loading="lazy" onerror="this.remove()">` : ''}<span>${esc(initials)}</span></div>
                <div class="lvt-who"><div class="lvt-name">${esc(p.name)}</div><div class="lvt-pos">${esc([p.pos, p.team].filter(Boolean).join(' · '))}</div></div>
                <div class="lvt-pills">${badges(p, m, lean, st)}</div>
                <button class="lvt-star${pinned ? ' is-on' : ''}" data-pin="${esc(pinKey(p))}" aria-pressed="${pinned}" aria-label="${pinned ? 'Unpin' : 'Pin'} ${esc(p.name)}">${pinned ? '★' : '☆'}</button>
            </div>
            <div class="lvt-body">
                <div class="lvt-score">
                    <div><span class="lvt-cur${flash ? ' is-flash' : ''}">${esc(num(m.now))}</span>
                        <span class="lvt-of">/ ${line != null ? esc(line) : `avg ${esc(num(m.usual))}`} ${esc(d.markets[market].toLowerCase())}</span></div>
                    <div class="lvt-proj"><div class="lvt-proj__v">${esc(num(m.proj))}</div>
                        <div class="lvt-proj__l">proj${diff != null ? ` · <b>${diff >= 0 ? '+' : ''}${diff.toFixed(1)} vs line</b>` : ''}</div></div>
                </div>
                <div class="lvt-bar">
                    <span class="lvt-bar__proj" style="width:${pct(m.proj, max)}"></span>
                    <span class="lvt-bar__cur" style="width:${pct(m.now, max)}"></span>
                    ${line != null ? `<span class="lvt-bar__line" style="left:${pct(line, max)}"></span>` : ''}
                </div>
                ${st.low && !p.out ? '<div class="lvt-low"><i></i>Low confidence — projection based on history only</div>' : ''}
                ${m.pre != null && line != null && m.pre !== line ? `<div class="lvt-note">Pregame line ${esc(m.pre)}</div>` : ''}
                <div class="lvt-sect">${timeBlock(p)}</div>
                <div class="lvt-sect">${lastTen(m)}</div>
                <div class="lvt-foot"><span>Today's pace <span class="lvt-mono lvt-strong">${m.pace != null ? Math.round(m.pace * 100) + '%' : '–'}</span> of avg</span>${odds}</div>
            </div>
        </article>`;
    }

    function group(title, color, players, market, note, leans) {
        if (!players.length) return '';
        return `<section class="lvt-group"><div class="lvt-group__head"><i style="background:${color}"></i><h2>${esc(title)}</h2><span class="lvt-mono">${players.length}</span></div>
            ${note ? `<p class="lvt-note lvt-note--group">${note}</p>` : ''}
            <div class="lvt-grid">${players.map(p => card(p, leans ? leans[p.pid].market : market, leans ? leans[p.pid].kind : null)).join('')}</div></section>`;
    }

    function render() {
        const d = state.data;
        const tabs = `<div class="lvt-chips" role="tablist" aria-label="Stat">${Object.entries(d.markets).map(([k, l]) =>
                `<button class="lvt-chip${state.market === k ? ' is-on' : ''}" data-market="${k}" role="tab" aria-selected="${state.market === k}">${esc(l)}</button>`).join('')}</div>
            <div class="lvt-tools">
                <input type="search" class="lvt-search" placeholder="Find a player" value="${esc(state.q)}" aria-label="Find a player">
                <label class="lvt-sort">Sort <select aria-label="Sort">
                    ${[['line', 'Closest to the line'], ['ahead', 'Furthest over'], ['behind', 'Furthest under'], ['name', 'Name']].map(([v, l]) =>
                        `<option value="${v}"${state.sort === v ? ' selected' : ''}>${l}</option>`).join('')}
                </select></label>
            </div>`;
        if (!d.games.length) {
            body.innerHTML = `<p class="lvt-empty">No ${esc(d.label)} games are live right now.${d.next_tip ? ` Next start: ${esc(d.next_tip)}.` : ''}
                This page fills in once games start and updates every 30 seconds.</p>`;
            return;
        }
        const mk  = state.market;
        const strip = `<div class="lvt-games">
            <button class="lvt-game lvt-game--all${state.game === 'all' ? ' is-on' : ''}" data-game="all">All games</button>
            ${d.games.map(g => `<button class="lvt-game${String(state.game) === String(g.id) ? ' is-on' : ''}" data-game="${g.id}">
                <span class="lvt-game__live"><i></i>LIVE<span>${esc(g.clock || g.detail || '')}</span></span>
                <span class="lvt-game__score"><span>${esc(g.away)}</span><b>${esc(g.as)}</b><em>–</em><b>${esc(g.hs)}</b><span>${esc(g.home)}</span>
                    <small>~${esc(Math.round(g.left))}m left</small></span></button>`).join('')}</div>`;

        const byId = Object.fromEntries(d.players.map(p => [p.pid, p]));
        const inGame = p => state.game === 'all' || String(p.game) === String(state.game);
        const match  = p => !state.q || p.name.toLowerCase().includes(state.q.toLowerCase());
        const rel    = p => { const m = p.markets[mk]; return m && (m.line || m.usual || m.now); };
        const dist   = p => status(p.markets[mk]).d;
        const sorters = {
            line:   (a, b) => Math.abs(dist(a) ?? 9) - Math.abs(dist(b) ?? 9),
            ahead:  (a, b) => (dist(b) ?? -9) - (dist(a) ?? -9),
            behind: (a, b) => (dist(a) ?? 9) - (dist(b) ?? 9),
            name:   (a, b) => a.name.localeCompare(b.name),
        };
        const list = d.players.filter(p => inGame(p) && match(p) && rel(p)).sort(sorters[state.sort]);
        const by   = k => list.filter(p => status(p.markets[mk]).k === k);

        // Highlights sit above the filters and ignore them: the strongest spots right now across every stat and game,
        // one per player (the server sends them strongest first).
        const seenHl = new Set();
        const hl = (d.highlights || []).filter(h => byId[h.pid] && !seenHl.has(h.pid) && seenHl.add(h.pid)).slice(0, 6);
        let top = '';
        if (hl.length) {
            const note = d.tested
                ? 'The strongest spots right now, across every stat and game: running well ahead of his usual pace and projected over the line, or a slow starter late in the game projected under it. Since Oct 20, overs in the first spot beat our promised hit rate by 2–5 points, and slow starters with under 24 minutes left mostly stayed under. One month of data.'
                : `The strongest spots right now, across every stat and game, using the same two rules as basketball. There's no graded live record for ${esc(d.label)} yet, so treat these as a heads-up, not a lean.`;
            top = group('Highlights', '#4c8dff', hl.map(h => byId[h.pid]), mk, note, Object.fromEntries(hl.map(h => [h.pid, h])));
        }
        // below the filters: pinned players, then the status groups (a player shown above for this same stat isn't repeated)
        const above = new Set([...hl.filter(h => h.market === mk).map(h => h.pid), ...list.filter(p => pins.has(pinKey(p))).map(p => p.pid)]);
        const rest  = k => by(k).filter(p => !above.has(p.pid));
        let html = strip;
        html += group('Your players', '#4c8dff', list.filter(p => pins.has(pinKey(p))), mk);
        html += group('Tracking over', COLOR.over, rest('over'), mk);
        html += group('On the line / too early', COLOR.even, rest('even'), mk);
        html += group('Tracking under', COLOR.under, rest('under'), mk);
        html += group('No live line', '#3a3f49', rest('none'), mk);
        if (!list.length) html += '<p class="lvt-empty">No players match.</p>';

        const focused = document.activeElement && document.activeElement.classList.contains('lvt-search');
        body.innerHTML = `${top}<div class="lvt-filters">${tabs}</div>${html}`;
        wire();
        if (focused) { const s = body.querySelector('.lvt-search'); s.focus(); s.setSelectionRange(s.value.length, s.value.length); }
    }

    function wire() {
        body.querySelectorAll('[data-market]').forEach(b => b.addEventListener('click', () => { state.market = b.dataset.market; render(); }));
        body.querySelectorAll('[data-game]').forEach(b => b.addEventListener('click', () => { state.game = b.dataset.game; render(); }));
        body.querySelector('.lvt-search')?.addEventListener('input', e => { state.q = e.target.value; render(); });
        body.querySelector('.lvt-sort select')?.addEventListener('change', e => { state.sort = e.target.value; render(); });
        body.querySelectorAll('[data-pin]').forEach(b => b.addEventListener('click', () => {
            const id = b.dataset.pin;
            pins.has(id) ? pins.delete(id) : pins.add(id);
            store.set([...pins]);
            render();
        }));
    }

    tabs.forEach(btn => btn.addEventListener('click', () => {
        select(btn.dataset.sport);
        body.innerHTML = '<p class="lvt-empty">Loading&hellip;</p>';
        load();
    }));
    start();
})();
</script>

<?php get_footer(); ?>
