<?php
/**
 * Template Name: AI Picks
 *
 * The AI's locked picks per game, tracked live, and its graded record (inc/ai-picks.php). Free for everyone once
 * published; admins only until then. Ask AI stays Pro.
 */

if ( ! statsight_ai_picks_visible() ) {
    global $wp_query;
    $wp_query->set_404();
    status_header( 404 );
    nocache_headers();
    include get_query_template( '404' );
    exit;
}

// Numbers use JetBrains Mono, as on the Props, Live Tracker and Best Value pages.
wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );
get_header();
$is_preview = ! get_option( 'statsight_ai_picks_public', false );
?>

<div class="aipx">

    <div class="aipx-head">
        <div class="aipx-head__text">
            <div class="aipx-head__title">
                <span class="aipx-spark" aria-hidden="true">&#10022;</span>
                <h1 class="aipx-title">AI Picks</h1>
                <?php if ( $is_preview && current_user_can( 'manage_options' ) ) : ?>
                    <span class="aipx-admin" title="Hidden from visitors until published (wp option update statsight_ai_picks_public 1)">Admin preview · unpublished</span>
                <?php endif; ?>
            </div>
            <p class="aipx-sub">Up to five player props per game, locked an hour before start. Every pick is tracked live and graded — wins and losses.</p>
        </div>
        <div class="aipx-rec30" id="aipx-rec30" hidden></div>
    </div>

    <div class="aipx-bar">
        <div class="aipx-tabs" role="tablist" aria-label="Sport">
            <?php foreach ( STATSIGHT_AI_PICKS_SPORTS as $key => $label ) : ?>
                <button type="button" class="aipx-tab<?php echo 'nba' === $key ? ' is-on' : ''; ?>" data-sport="<?php echo esc_attr( $key ); ?>" role="tab"
                        aria-selected="<?php echo 'nba' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?><span data-count></span></button>
            <?php endforeach; ?>
        </div>
        <div class="aipx-seg" role="tablist" aria-label="View">
            <button type="button" class="is-on" data-view="pregame" role="tab" aria-selected="true">Pregame</button>
            <button type="button" data-view="halftime" role="tab" aria-selected="false">Halftime</button>
            <button type="button" data-view="record" role="tab" aria-selected="false">Record</button>
        </div>
    </div>

    <div id="aipx-body" aria-live="polite"><p class="aipx-empty">Loading&hellip;</p></div>

    <p class="aipx-fine">Picks are model probabilities, not promises; odds are as of lock time. Units assume 1u per pick at lock odds.
        21+ · Bet only what you can afford to lose · 1-800-GAMBLER. Want to dig into a pick?
        <a href="<?php echo esc_url( home_url( '/ask/' ) ); ?>">Ask AI</a> (Pro).</p>
</div>

<script>
var statsightAiPicks = {
    url:      <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
    askUrl:   <?php echo wp_json_encode( home_url( '/ask/' ) ); ?>,
    loginUrl: <?php echo wp_json_encode( wp_login_url( get_permalink() ) ); ?>,
    loggedIn: <?php echo wp_json_encode( is_user_logged_in() ); ?>,
    nonce:    <?php echo wp_json_encode( is_user_logged_in() ? wp_create_nonce( 'statsight_aip' ) : '' ); ?>,
    labels:   <?php echo wp_json_encode( STATSIGHT_AI_PICKS_SPORTS ); ?>
};
</script>

<script>
(function () {
    'use strict';

    const A     = statsightAiPicks;
    const body  = document.getElementById('aipx-body');
    const mob   = window.matchMedia('(max-width: 719px)');
    const S = { sport: 'nba', view: 'pregame', range: '30d', type: 'all', page: 1, data: null, why: {}, notify: null };
    let timer = null;

    // Which game cards are open, kept for the session (first live game and the next game to start open by default).
    const OPEN_KEY = 'xs_aip_open';
    let opened = (function () { try { return JSON.parse(sessionStorage.getItem(OPEN_KEY) || 'null'); } catch (e) { return null; } })();
    const saveOpen = () => { try { sessionStorage.setItem(OPEN_KEY, JSON.stringify(opened)); } catch (e) { /* private mode */ } };

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = v => v == null ? '—' : String(Math.round(v * 10) / 10);
    const signed = (v, d = 1) => (v >= 0 ? '+' : '−') + Math.abs(v).toFixed(d);
    const sideWord = s => s === 'over' ? 'Over' : s === 'under' ? 'Under' : esc(s);
    const initials = n => String(n).split(' ').map(w => w[0] || '').join('').slice(0, 2);
    const inText = utc => {
        const m = Math.round((Date.parse(String(utc).replace(' ', 'T') + 'Z') - Date.now()) / 60000);
        return m <= 0 ? null : m < 60 ? m + 'm' : Math.floor(m / 60) + 'h ' + (m % 60) + 'm';
    };
    const minsTo = utc => Math.round((Date.parse(String(utc).replace(' ', 'T') + 'Z') - Date.now()) / 60000);

    /** Sportsbook sites by the odds feed's book title (licensed US books only). */
    const BOOK_URLS = {
        'FanDuel': 'https://sportsbook.fanduel.com/', 'DraftKings': 'https://sportsbook.draftkings.com/', 'BetMGM': 'https://sports.betmgm.com/',
        'Caesars': 'https://sportsbook.caesars.com/', 'Fanatics': 'https://sportsbook.fanatics.com/', 'BetRivers': 'https://www.betrivers.com/',
        'ESPN BET': 'https://thescore.bet/', 'theScore Bet': 'https://thescore.bet/', 'Hard Rock Bet': 'https://app.hardrock.bet/', 'bet365': 'https://www.bet365.com/',
        'Bally Bet': 'https://www.ballybet.com/', 'betPARX': 'https://www.betparx.com/', 'Fliff': 'https://www.getfliff.com/',
    };

    // ?demo=1: sample slate and record for previewing the design; nothing read from or written to the database.
    const DEMO = new URLSearchParams(location.search).has('demo');
    const DP = (player, team, pos, side, line, market, odds, prob, extra) => ({ player, team, pos, side, line, market, odds, prob,
        reason: 'Model projection and recent form favor this side; see Ask AI for the full breakdown.', actual: null, result: null, now: null, best_now: null, headshot: '', ...extra });
    const iso = m => new Date(Date.now() + m * 60000).toISOString().slice(0, 19).replace('T', ' ');
    const DEMO_CARDS = () => ({
        day: 'Friday, November 27', now: '7:35 PM ET', next: null,
        games: [
            { game_id: 1, matchup: 'Heat at Knicks', start: '7:00 PM ET', start_utc: iso(-35), started: true, state: 'in', clock: 'Q2 · 9:40', frac: 0.3, score: 'MIA 31 – 34 NYK', picks: [
                DP('Jalen Brunson', 'NYK', 'PG', 'over', 26.5, 'pts', '-115', 64, { now: 10 }), DP('Karl-Anthony Towns', 'NYK', 'C', 'over', 11.5, 'reb', '-108', 59, { now: 4 }),
                DP('Tyler Herro', 'MIA', 'SG', 'under', 3.5, '3PM', '-122', 61, { now: 1 }), DP('Bam Adebayo', 'MIA', 'C', 'over', 8.5, 'reb', '-110', 57, { now: 2 }),
                DP('Josh Hart', 'NYK', 'SF', 'over', 7.5, 'ast', '+102', 54, { now: 2 }) ] },
            { game_id: 2, matchup: 'Bucks at Pistons', start: '8:00 PM ET', start_utc: iso(25), started: false, state: 'pre', picks: [
                DP('Cade Cunningham', 'DET', 'PG', 'over', 9.5, 'ast', '-118', 62, { best_now: { odds: '-125', book: 'DraftKings', dec: 1.8 } }),
                DP('Giannis Antetokounmpo', 'MIL', 'PF', 'over', 30.5, 'pts', '-112', 58, { best_now: { odds: '-108', book: 'FanDuel', dec: 1.926 } }),
                DP('Jalen Duren', 'DET', 'C', 'over', 11.5, 'reb', '-105', 57, { best_now: { odds: '-115', book: 'BetMGM', dec: 1.87 } }),
                DP('Damian Lillard', 'MIL', 'PG', 'under', 4.5, '3PM', '+100', 55, { best_now: { odds: '-104', book: 'Caesars', dec: 1.96 } }) ] },
            { game_id: 4, matchup: 'Celtics at Magic', start: '1:00 PM ET', start_utc: iso(-400), started: true, state: 'post', clock: 'Final', score: 'BOS 108 – 101 ORL', picks: [
                DP('Derrick White', 'BOS', 'G', 'under', 14.5, 'pts', '-120', 56, { actual: 12, result: 'win' }), DP('Jayson Tatum', 'BOS', 'F', 'under', 26.5, 'pts', '-110', 52, { actual: 32, result: 'loss' }) ] },
        ],
        waiting: [ { game_id: 3, matchup: 'Mavericks at Suns', start: '9:00 PM ET', start_utc: iso(85), lock_utc: iso(25), locks: '8:00 PM ET' },
                   { game_id: 5, matchup: 'Lakers at Spurs', start: '9:30 PM ET', start_utc: iso(115), lock_utc: iso(55), locks: '8:30 PM ET' } ],
        counts: { nba: 11, nfl: 1, mlb: 0 }, rec30: { w: 61, l: 48, units: 7.4 },
    });

    function load(quiet) {
        clearTimeout(timer);
        if (!quiet) body.innerHTML = '<p class="aipx-empty">Loading&hellip;</p>';
        if (DEMO && S.view !== 'record') { S.data = DEMO_CARDS(); draw(); return; }
        const q = new URLSearchParams({ action: 'statsight_ai_picks', sport: S.sport, view: S.view, page: S.page, range: S.range, type: S.type });
        fetch(`${A.url}?${q}`, { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res.success) { body.innerHTML = `<p class="aipx-empty">${esc(res.data?.message || 'Could not load picks.')}</p>`; return; }
                if (!res.data.ready) { body.innerHTML = '<p class="aipx-empty">The first picks lock an hour before the next game.</p>'; return; }
                S.data = res.data;
                draw();
            })
            .catch(() => { if (!quiet) body.innerHTML = '<p class="aipx-empty">Could not load picks. Try again in a minute.</p>'; });
    }

    function drawChrome(d) {
        document.querySelectorAll('.aipx-tab').forEach(t => {
            const n = d.counts?.[t.dataset.sport];
            t.querySelector('[data-count]').textContent = n == null ? '' : n;
        });
        const rec = document.getElementById('aipx-rec30'), r = d.rec30;
        if (r && r.w + r.l > 0) {
            rec.hidden = false;
            rec.innerHTML = `<span>${esc(A.labels[S.sport] || S.sport.toUpperCase())} · last 30 days</span><b>${r.w}–${r.l}</b><em class="${r.units >= 0 ? 'is-pos' : 'is-neg'}">${signed(r.units)}u</em>`;
        } else rec.hidden = true;
    }

    function draw() {
        const d = S.data;
        drawChrome(d);
        if (S.view === 'record') return drawRecord(d);
        if (S.view === 'halftime' && !['nba', 'nfl'].includes(S.sport)) {
            body.innerHTML = '<div class="aipx-card aipx-note"><b>Halftime picks cover NBA and NFL for now.</b></div>';
            return;
        }
        drawSlate(d);
    }

    // ── Pregame / halftime slate ───────────────────────────────────────────────
    const ST = { on: ['ON PACE', '#22c55e'], close: ['CLOSE', '#9aa0aa'], off: ['BEHIND', '#f87171'], hit: ['HIT', '#22c55e'], lost: ['MISSED', '#f87171'] };

    /** Live status for a pick from its current number and the share of the game played. */
    function pace(p, g) {
        const now = p.now, line = p.line, over = p.side === 'over';
        if (now == null) return null;
        if (over && now > line) return { st: 'hit', proj: now };
        if (!over && now > line) return { st: 'lost', proj: now };
        const frac = g.frac && g.frac > 0.05 ? g.frac : null;
        const proj = frac ? now / frac : null;
        if (proj == null) return { st: 'close', proj: null };
        const st = over ? (proj >= line * 1.03 ? 'on' : proj < line * 0.97 ? 'off' : 'close')
                        : (proj <= line * 0.97 ? 'on' : proj > line * 1.03 ? 'off' : 'close');
        return { st, proj };
    }

    function liveCell(p, g) {
        if (p.result) {
            const hit = p.result === 'win', label = { win: 'HIT', loss: 'MISS', push: 'PUSH', void: 'VOID' }[p.result] || '';
            return `<div class="aipx-live"><span class="aipx-live__nums"><b>${esc(num(p.actual))}</b><span> / ${esc(p.line)} final</span></span><span class="aipx-live__st" style="color:${hit ? '#22c55e' : '#f87171'}">${label}</span></div>`;
        }
        const pc = pace(p, g);
        if (!pc) return `<div class="aipx-live aipx-live--na">${g.state === 'post' ? 'Grading after the final' : 'Not in the box score yet'}</div>`;
        const [label, color] = ST[pc.st];
        const max = Math.max(p.line * 1.5, (pc.proj || 0) * 1.05, p.now * 1.05, 1);
        const pct = v => (Math.min(Math.max(v, 0) / max, 1) * 100).toFixed(1) + '%';
        return `<div class="aipx-live" style="--st:${color}">
            <div class="aipx-live__row"><span class="aipx-live__nums"><b>${esc(num(p.now))}</b><span> / ${esc(p.line)}</span></span><span class="aipx-live__st">${label}</span></div>
            <div class="aipx-bar5">${pc.proj != null ? `<i class="aipx-bar5__proj" style="width:${pct(pc.proj)}"></i>` : ''}<i class="aipx-bar5__now" style="width:${pct(p.now)}"></i><i class="aipx-bar5__tick" style="left:${pct(p.line)}"></i></div>
        </div>`;
    }

    function bestNow(p) {
        const b = p.best_now;
        if (!b) return '<span class="aipx-nobest">No price right now</span>';
        const better = b.dec && p.dec ? b.dec > p.dec : false;
        const url = BOOK_URLS[b.book];
        const inner = `<span class="aipx-best__book">${mob.matches ? 'Best now · ' : ''}${esc(b.book)}</span><b class="${better ? 'is-better' : ''}">${esc(b.odds)}</b>`;
        return url ? `<a class="aipx-best" href="${esc(url)}" target="_blank" rel="noopener" title="Best price now · ${esc(b.book)}${better ? ' — better than at lock' : ''}">${inner}</a>`
                   : `<span class="aipx-best">${inner}</span>`;
    }

    function pickRow(p, g, key) {
        const open = !!S.why[key];
        const team = [p.team, p.pos].filter(Boolean).join(' · ');
        const shot = p.headshot ? `<img src="${esc(p.headshot)}" alt="" loading="lazy" onerror="this.remove()">` : '';
        const ask = `${A.askUrl}?q=${encodeURIComponent(`Why ${sideWord(p.side)} ${p.line} ${p.market} for ${p.player} tonight?`)}`;
        const tracking = g.state === 'in' || g.state === 'post' || p.result;
        const right = tracking ? liveCell(p, g) : bestNow(p);
        const why = p.reason ? `<button type="button" class="aipx-why" data-why="${esc(key)}" aria-expanded="${open}">${open ? 'Less' : 'Why ›'}</button>` : '<span></span>';
        const reason = open ? `<div class="aipx-reason"><p>${esc(p.reason)}</p><a href="${esc(ask)}">Ask AI ›</a></div>` : '';
        const avatar = `<span class="aipx-shot">${shot}<span>${esc(initials(p.player))}</span></span>`;
        if (mob.matches) {
            return `<div class="aipx-pick">
                <div class="aipx-pick__top">${avatar}
                    <div class="aipx-pick__who"><b>${esc(p.player)} <span>${esc(team)}</span></b><span class="aipx-pick__line">${sideWord(p.side)} <b>${esc(p.line)}</b> ${esc(p.market)} <em>${esc(p.odds)}</em>${p.half != null ? ` · ${esc(p.half)} at the half` : ''}</span></div>
                    <div class="aipx-pick__prob"><b>${esc(p.prob)}%</b><span>model</span></div></div>
                ${right}${why}${reason}</div>`;
        }
        return `<div class="aipx-pick">
            <div class="aipx-grid aipx-pick__row">
                <div class="aipx-player">${avatar}<div><b>${esc(p.player)}</b><span>${esc(team)}</span></div></div>
                <div class="aipx-pickcol"><b>${sideWord(p.side)} <span class="aipx-mono">${esc(p.line)}</span> ${esc(p.market)}</b><span><em>${esc(p.odds)}</em> at lock${p.half != null ? ` · ${esc(p.half)} at the half` : ''}</span></div>
                <div class="aipx-prob"><b>${esc(p.prob)}%</b><span class="aipx-prob__bar"><i style="width:${Math.min(100, p.prob)}%"></i></span></div>
                <div class="aipx-right">${right}</div>
                ${why}
            </div>${reason}</div>`;
    }

    function gameCard(g, kind) {
        const key = S.sport + ':' + S.view + ':' + g.game_id;
        if (kind === 'later') {
            const when = inText(g.lock_utc);
            const soon = minsTo(g.lock_utc) <= 30;
            const half = S.view === 'halftime';
            const nOn = half ? S.notify?.half?.[g.game_id] : S.notify?.games?.[g.game_id];
            const what = half ? 'half' : 'game';
            const status = half
                ? (g.clock ? `<span class="aipx-livetag"><i></i>LIVE ${esc(g.clock)}</span>${g.score ? `<span class="aipx-score">${esc(g.score)}</span>` : ''}<span class="aipx-meta">${g.to_half != null ? `halftime picks in <b class="aipx-mono">~${g.to_half} min</b>` : 'picks lock at the half'}</span>`
                          : `<span class="aipx-meta">${esc(g.start)} · picks lock at the half</span>`)
                : `<span class="aipx-meta">${esc(g.start)} · picks at ${esc(g.locks)}${when ? ` <span class="${soon ? 'is-soon' : ''}">(in ${when})</span>` : ' (any minute now)'}</span>`;
            return `<section class="aipx-game is-later"><div class="aipx-game__head">
                <div class="aipx-game__title"><h3>${esc(g.matchup)}</h3>${status}</div>
                ${A.loggedIn ? `<button type="button" class="aipx-notify${nOn ? ' is-on' : ''}" data-notify="${what}" data-id="${esc(g.game_id)}">${nOn ? '✓ Notifying' : half ? 'Notify me at the half' : 'Notify me'}</button>`
                             : `<a class="aipx-notify" href="${esc(A.loginUrl)}">Log in to get notified</a>`}
            </div></section>`;
        }
        const live = g.state === 'in', fin = g.state === 'post';
        const open = opened[key] ?? false;
        const dots = g.picks.map(p => {
            if (p.result) return p.result === 'win' ? '#22c55e' : p.result === 'loss' ? '#f87171' : '#9aa0aa';
            if (!live && !fin) return '#3a3f49';
            const pc = pace(p, g);
            return pc ? ST[pc.st][1] : '#3a3f49';
        });
        let summary;
        if (live || fin) {
            const graded = g.picks.filter(p => p.result);
            summary = graded.length === g.picks.length && graded.length
                ? `${graded.filter(p => p.result === 'win').length} of ${graded.length} hit`
                : `${g.picks.filter(p => { const pc = pace(p, g); return p.result === 'win' || (pc && (pc.st === 'on' || pc.st === 'hit')); }).length} of ${g.picks.length} on pace`;
        } else summary = g.picks.length < 5 ? `${g.picks.length} of 5 qualified` : '5 picks';
        const status = live
            ? `<span class="aipx-livetag"><i></i>LIVE ${esc(g.clock || g.detail || '')}</span>${g.score ? `<span class="aipx-score">${esc(g.score)}</span>` : ''}`
            : fin ? `<span class="aipx-meta">Final${g.score ? ` · <span class="aipx-mono">${esc(g.score)}</span>` : ''}</span>`
            : `<span class="aipx-meta">Locked · starts ${esc(g.start)}${inText(g.start_utc) ? ` <span>(in ${inText(g.start_utc)})</span>` : ''}</span>`;
        const head = mob.matches ? '' : `<div class="aipx-grid aipx-colhead"><span>PLAYER</span><span>PICK</span><span title="Model probability this pick hits">MODEL %</span><span>${live || fin ? 'LIVE' : 'BEST PRICE NOW'}</span><span></span></div>`;
        return `<section class="aipx-game${open ? ' is-open' : ''}">
            <button type="button" class="aipx-game__head" data-game="${esc(key)}" aria-expanded="${open}">
                <div class="aipx-game__title"><h3>${esc(g.matchup)}</h3>${status}</div>
                <span class="aipx-dots">${dots.map(c => `<i style="background:${c}"></i>`).join('')}<span>${esc(summary)}</span></span>
                <span class="aipx-chev" aria-hidden="true"><i></i></span>
            </button>
            ${open ? `<div class="aipx-game__body">${head}${g.picks.map((p, i) => pickRow(p, g, key + ':' + i)).join('')}</div>` : ''}
        </section>`;
    }

    function drawSlate(d) {
        const half = S.view === 'halftime';
        const games = d.games || [];
        const live = games.filter(g => g.state === 'in'), locked = games.filter(g => g.state === 'pre'), fin = games.filter(g => g.state === 'post');
        const later = d.waiting || [];
        // Default open: the first live game and the next game to start.
        if (!opened) opened = {};
        const k = g => S.sport + ':' + S.view + ':' + g.game_id;
        if (!(S.sport + S.view in (opened.__seen || {}))) {
            opened.__seen = { ...(opened.__seen || {}), [S.sport + S.view]: 1 };
            if (live[0]) opened[k(live[0])] = true;
            if (locked[0]) opened[k(locked[0])] = true;
            if (!live[0] && !locked[0] && fin[0]) opened[k(fin[0])] = true;
            saveOpen();
        }
        const sec = (title, color, note, list, kind) => list.length ? `<div class="aipx-sec">
            <div class="aipx-sec__head"><span class="aipx-sec__title"><i style="background:${color}"></i>${title} <span class="aipx-mono">${list.length}</span></span><span class="aipx-sec__note">${esc(note)}</span></div>
            ${list.map(g => gameCard(g, kind)).join('')}</div>` : '';
        let html = '';
        if (half) {
            html += `<div class="aipx-card aipx-intro"><b>Halftime picks drop at the half</b><span>Second-half props picked from first-half usage, pace and foul trouble. Graded at the final buzzer and tracked separately in the record.</span></div>`;
        }
        if (!games.length && !later.length) {
            const n = d.next, label = A.labels[S.sport] || S.sport.toUpperCase();
            const on = S.notify?.slate?.[S.sport];
            html += `<div class="aipx-card aipx-nogames"><div><b>${half ? 'No games under way' : `No ${esc(label)} games today`}</b>
                ${n ? `<span>Next slate: <em>${esc(n.day)}</em> · ${n.games} game${n.games === 1 ? '' : 's'} · first picks lock ${esc(n.lock)}</span>` : '<span>No games scheduled yet.</span>'}</div>
                ${half ? '' : A.loggedIn ? `<button type="button" class="aipx-notify${on ? ' is-on' : ''}" data-notify="slate" data-id="${esc(S.sport)}">${on ? '✓ We\'ll notify you' : 'Notify me when picks lock'}</button>`
                                        : `<a class="aipx-notify" href="${esc(A.loginUrl)}">Log in to get notified</a>`}</div>`;
        }
        html += sec('LIVE', '#f87171', 'Tracking every pick in real time', live, 'live');
        html += sec('LOCKED', '#4c8dff', 'Picks are final — prices still move', locked, 'locked');
        html += sec(half ? 'WAITING FOR THE HALF' : 'LATER', '#3a3f49', half ? 'Picks lock at halftime of each game' : `Now ${d.now || ''} · picks lock 1 hour before start`, later, 'later');
        html += sec('FINAL', '#5b606a', 'Graded overnight from the box score', fin, 'final');
        body.innerHTML = html;
        if (live.length || later.some(w => minsTo(w.lock_utc) < 60)) timer = setTimeout(() => load(true), 60000);
    }

    // ── Record ───────────────────────────────────────────────────────────────
    function drawRecord(d) {
        const s = d.stats || { w: 0, l: 0, n: 0, units: 0 };
        const seg = (key, opts) => `<div class="aipx-seg aipx-seg--sm">${opts.map(([v, l]) => `<button type="button" class="${S[key] === v ? 'is-on' : ''}" data-rec="${key}" data-val="${v}">${l}</button>`).join('')}</div>`;
        const tile = (k, v, sub, cls, tip) => `<div class="aipx-tile" title="${esc(tip)}"><span>${k}</span><b class="${cls}">${v}</b><em>${sub}</em></div>`;
        const col = v => v > 0 ? 'is-pos' : v < 0 ? 'is-neg' : '';
        let html = `<div class="aipx-recfilters">${seg('range', [['7d', '7d'], ['30d', '30d'], ['season', 'Season']])}${seg('type', [['all', 'All'], ['pregame', 'Pregame'], ['halftime', 'Halftime']])}</div>
            <div class="aipx-tiles">
                ${tile('Record', s.n ? `${s.w}–${s.l}` : '—', s.n ? `${Math.round(s.w / s.n * 100)}% hit rate` : 'No graded picks', '', 'Wins–losses (pushes excluded)')}
                ${tile('Units', s.n ? `${signed(s.units)}u` : '—', '1u flat stake at lock odds', col(s.units), 'Profit if you bet 1 unit on every pick at the lock price')}
                ${tile('ROI', s.roi != null ? `${signed(s.roi)}%` : '—', 'Return per unit risked', col(s.roi || 0), 'Units ÷ units risked')}
                ${tile('Beat closing line', s.clv != null ? `${signed(s.clv)}%` : '—', s.clv != null ? `Avg CLV over ${s.clv_n} pregame pick${s.clv_n === 1 ? '' : 's'}` : 'Avg CLV — best long-run signal', col(s.clv || 0), 'How much better the lock odds were than the closing odds, in implied-probability points')}
            </div>`;
        if (s.n > 0 && s.n < 100) html += `<div class="aipx-warn">Small sample — ${s.n} graded pick${s.n === 1 ? '' : 's'}. Records under ~100 picks swing a lot; judge by CLV first.</div>`;
        const MKT = { pts: 'Points', reb: 'Rebounds', ast: 'Assists', '3PM': '3-pointers', PRA: 'Pts + Reb + Ast', 'pass yds': 'Pass yards', 'pass TDs': 'Pass TDs',
            'pass att': 'Pass attempts', completions: 'Completions', 'rush yds': 'Rush yards', 'rush att': 'Rush attempts', receptions: 'Receptions', 'rec yds': 'Receiving yards',
            'anytime TD': 'Anytime TD', hits: 'Hits', 'total bases': 'Total bases', HR: 'Home runs', RBI: 'RBIs', runs: 'Runs', 'H+R+RBI': 'Hits + runs + RBIs',
            strikeouts: 'Strikeouts', outs: 'Pitcher outs', 'hits allowed': 'Hits allowed', 'earned runs': 'Earned runs' };
        if ((d.markets || []).length) {
            html += `<div class="aipx-markets"><span class="aipx-label">BY MARKET</span><div class="aipx-markets__grid">${d.markets.map(m => {
                const n = m.w + m.l;
                return `<div class="aipx-mkt"><div><b>${esc(MKT[m.market] || m.market)}</b><span class="aipx-mono">${m.w}–${m.l} · <em class="${col(m.u)}">${signed(m.u)}u</em></span></div><span class="aipx-mkt__bar"><i style="width:${n ? Math.round(m.w / n * 100) : 0}%"></i></span></div>`;
            }).join('')}</div></div>`;
        }
        if (!(d.rows || []).length) {
            body.innerHTML = html + '<div class="aipx-card aipx-note"><span>Graded picks appear here the morning after each game.</span></div>';
            return;
        }
        const RES = { win: ['Hit', 'is-hit'], loss: ['Miss', 'is-miss'], push: ['Push', ''], void: ['Void', ''] };
        html += `<div class="aipx-table"><div class="aipx-table__in">
            <div class="aipx-rgrid aipx-rhead"><span>DATE</span><span>GAME</span><span>PLAYER</span><span>PICK</span><span>PROB</span><span title="Closing line value: the lock odds vs the closing odds">CLV</span><span>FINAL</span><span>RESULT</span></div>
            ${d.rows.map(r => `<div class="aipx-rgrid aipx-rrow">
                <span class="aipx-dim">${esc(r.date)}</span><span class="aipx-ell aipx-dim">${esc(r.game)}</span><span class="aipx-ell aipx-strong">${esc(r.player)}</span>
                <span class="aipx-ell">${sideWord(r.side)} ${esc(r.line)} ${esc(r.market)} <em class="aipx-mono">${esc(r.odds)}</em>${r.kind === 'halftime' ? ' <span class="aipx-kind">2H</span>' : ''}</span>
                <span class="aipx-mono aipx-dim">${esc(r.prob)}%</span>
                <span class="aipx-mono ${r.clv == null ? 'aipx-dim' : col(r.clv)}">${r.clv == null ? '—' : signed(r.clv) + '%'}</span>
                <span class="aipx-mono aipx-strong">${esc(num(r.actual))}</span>
                <span class="aipx-res ${(RES[r.result] || ['', ''])[1]}">${(RES[r.result] || [''])[0]}</span></div>`).join('')}
        </div></div>`;
        if (d.pages > 1) {
            html += `<nav class="aipx-pager" aria-label="Pages"><button type="button" data-page="${d.page - 1}" ${d.page <= 1 ? 'disabled' : ''}>Previous</button>
                <span>Page ${d.page} of ${d.pages}</span><button type="button" data-page="${d.page + 1}" ${d.page >= d.pages ? 'disabled' : ''}>Next</button></nav>`;
        }
        body.innerHTML = html;
    }

    // ── Events ───────────────────────────────────────────────────────────────
    document.querySelectorAll('.aipx-tab').forEach(t => t.addEventListener('click', () => {
        document.querySelectorAll('.aipx-tab').forEach(b => { b.classList.toggle('is-on', b === t); b.setAttribute('aria-selected', String(b === t)); });
        S.sport = t.dataset.sport; S.page = 1; load();
    }));
    document.querySelectorAll('.aipx-bar .aipx-seg button').forEach(t => t.addEventListener('click', () => {
        document.querySelectorAll('.aipx-bar .aipx-seg button').forEach(b => { b.classList.toggle('is-on', b === t); b.setAttribute('aria-selected', String(b === t)); });
        S.view = t.dataset.view; S.page = 1; load();
    }));
    body.addEventListener('click', function (e) {
        const g = e.target.closest('[data-game]');
        if (g) { opened[g.dataset.game] = !opened[g.dataset.game]; saveOpen(); draw(); return; }
        const w = e.target.closest('[data-why]');
        if (w) { S.why[w.dataset.why] = !S.why[w.dataset.why]; draw(); return; }
        const r = e.target.closest('[data-rec]');
        if (r) { S[r.dataset.rec] = r.dataset.val; S.page = 1; load(); return; }
        const pg = e.target.closest('[data-page]');
        if (pg) { S.page = parseInt(pg.dataset.page, 10); load(); return; }
        const n = e.target.closest('[data-notify]');
        if (n) {
            const what = n.dataset.notify, id = n.dataset.id, bucket = { game: 'games', half: 'half', slate: 'slate' }[what];
            const on = !(S.notify?.[bucket]?.[id]);
            S.notify = S.notify || { games: {}, half: {}, slate: {} };
            S.notify[bucket] = { ...(S.notify[bucket] || {}) };
            if (on) S.notify[bucket][id] = Math.floor(Date.now() / 1000); else delete S.notify[bucket][id];
            draw();
            fetch(A.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_aip_notify', nonce: A.nonce, op: on ? 'set' : 'unset', what, id }) })
                .then(r => r.json()).then(j => { if (j.success) { S.notify = j.data; draw(); } });
        }
    });
    mob.addEventListener('change', () => { if (S.data) draw(); });

    if (A.loggedIn && !DEMO) {
        fetch(`${A.url}?${new URLSearchParams({ action: 'statsight_aip_notify', nonce: A.nonce })}`, { credentials: 'same-origin' })
            .then(r => r.json()).then(j => { if (j.success) { S.notify = j.data; if (S.data) draw(); } }).catch(() => {});
    }
    load();
})();
</script>

<?php
get_footer();
