<?php
/**
 * Template Name: AI Picks
 *
 * The AI's locked picks per game and its graded record (inc/ai-picks.php). Free for everyone once published;
 * admins only until then. Ask AI stays Pro.
 */

if ( ! statsight_ai_picks_visible() ) {
    global $wp_query;
    $wp_query->set_404();
    status_header( 404 );
    nocache_headers();
    include get_query_template( '404' );
    exit;
}

get_header();
$is_preview = ! get_option( 'statsight_ai_picks_public', false );
?>

<div class="bv-page aip-page">

    <div class="bv-page-header">
        <div>
            <h1 class="bv-page-title">&#10022; AI Picks</h1>
            <p class="bv-page-subtitle">Five player props per game, picked by our model and locked an hour before tip.
                Every pick is tracked live and graded against the box score, wins and losses alike.</p>
        </div>
    </div>

    <?php if ( $is_preview ) : ?>
        <p class="aip-preview">Admin preview: hidden from visitors until published
            (<code>wp option update statsight_ai_picks_public 1</code>).</p>
    <?php endif; ?>

    <div class="bv-sport-tabs" role="tablist" aria-label="Sport">
        <?php foreach ( STATSIGHT_AI_PICKS_SPORTS as $key => $label ) : ?>
            <button class="bv-sport-tab<?php echo 'nba' === $key ? ' is-active' : ''; ?>" data-sport="<?php echo esc_attr( $key ); ?>"
                    role="tab" aria-selected="<?php echo 'nba' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
        <?php endforeach; ?>
    </div>

    <div class="aip-views" role="tablist" aria-label="View">
        <button class="aip-view is-active" data-view="pregame" role="tab" aria-selected="true">Pregame</button>
        <button class="aip-view" data-view="halftime" role="tab" aria-selected="false">Halftime</button>
        <button class="aip-view" data-view="record" role="tab" aria-selected="false">Record</button>
    </div>

    <div id="aip-body" aria-live="polite"><p class="aip-empty">Loading&hellip;</p></div>

    <p class="ask-fine">Picks are model probabilities, not promises, and odds are as of lock time. 21+. Bet only what you can
        afford to lose. Problem gambling? Call 1-800-GAMBLER.
        Want to dig into a pick? <a href="<?php echo esc_url( home_url( '/ask/' ) ); ?>">Ask AI</a> (Pro).</p>
</div>

<script>
var statsightAiPicks = { url: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?> };
</script>

<script>
(function () {
    'use strict';

    const body  = document.getElementById('aip-body');
    let sport   = 'nba';
    let view    = 'pregame';
    let timer   = null;
    let recPage = 1;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // ?demo=1 (admins previewing the design): fake games and record, nothing read from or written to the database
    const DEMO = new URLSearchParams(location.search).has('demo');
    const P = (player, side, line, market, odds, prob, extra) => ({ player, side, line, market, odds, prob, reason: null, actual: null, result: null, now: null, ...extra });
    const DEMO_CARDS = {
        day: 'Sunday, November 1',
        games: [
            { matchup: 'Knicks at Heat', start: '1:00 PM ET', start_utc: '2026-11-01 18:00:00', score: '112 – 104', state: 'post', detail: 'Final', picks: [
                P('Jalen Brunson', 'over', 6.5, 'ast', '-115', 57, { actual: 9, result: 'win' }),
                P('Bam Adebayo', 'under', 18.5, 'pts', '-110', 55, { actual: 22, result: 'loss' }),
                P('Karl-Anthony Towns', 'over', 10.5, 'reb', '-120', 58, { actual: 13, result: 'win' }),
                P('Tyler Herro', 'under', 3.5, '3PM', '+105', 54, { actual: 3, result: 'win' }),
                P('Mikal Bridges', 'over', 16.5, 'pts', '-108', 53, { actual: 16, result: 'loss' }) ] },
            { matchup: 'Celtics at Magic', start: '3:30 PM ET', start_utc: '2026-11-01 20:30:00', score: '68 – 71', state: 'in', detail: 'Q3 6:12', picks: [
                P('Derrick White', 'under', 14.5, 'pts', '-120', 56, { now: 9 }),
                P('Jayson Tatum', 'under', 26.5, 'pts', '-110', 52, { now: 21 }),
                P('Paolo Banchero', 'over', 7.5, 'reb', '-105', 55, { now: 6 }),
                P('Franz Wagner', 'over', 1.5, '3PM', '+105', 54, { now: 3 }),
                P('Jrue Holiday', 'over', 4.5, 'ast', '+102', 53, { now: 2 }) ] },
            { matchup: 'Raptors at Lakers', start: '9:00 PM ET', start_utc: '2026-11-02 02:00:00', score: '', state: 'pre', detail: '', picks: [
                P('Luka Doncic', 'under', 34.5, 'pts', '-118', 56),
                P('Scottie Barnes', 'over', 8.5, 'reb', '-112', 55),
                P('Austin Reaves', 'over', 2.5, '3PM', '+100', 54),
                P('RJ Barrett', 'under', 21.5, 'pts', '-110', 53),
                P('LeBron James', 'over', 7.5, 'ast', '-105', 53) ] },
        ],
        waiting: [ { matchup: 'Clippers at Warriors', start: '10:30 PM ET', start_utc: '2026-11-02 03:30:00', locks: '9:30 PM ET' } ],
    };
    const DEMO_ROWS = (() => {
        const games = ['Knicks at Heat', 'Bucks at Bulls', 'Suns at Nuggets', 'Hawks at Nets', 'Kings at Jazz', 'Spurs at Rockets'];
        const legs  = [['Jalen Brunson', 'over', 6.5, 'ast'], ['Bam Adebayo', 'under', 18.5, 'pts'], ['Giannis Antetokounmpo', 'over', 11.5, 'reb'],
                       ['Nikola Jokic', 'over', 9.5, 'ast'], ['Trae Young', 'under', 3.5, '3PM'], ['Victor Wembanyama', 'over', 24.5, 'pts']];
        const out = [];
        for (let i = 0; i < 64; i++) {
            const [player, side, line, market] = legs[i % legs.length];
            const win = (i * 7) % 10 < 6, actual = side === 'over' ? (win ? line + 2.5 : line - 1.5) : (win ? line - 2.5 : line + 1.5);
            out.push({ date: `Oct ${31 - Math.floor(i / 8)}`, game: games[Math.floor(i / 5) % games.length], player, side, line, market,
                       odds: i % 3 ? '-110' : '+102', kind: i % 4 === 3 ? 'halftime' : 'pregame', actual, result: win ? 'win' : 'loss' });
        }
        return out;
    })();
    function demoRecord(page) {
        const per = 10, pages = Math.ceil(DEMO_ROWS.length / per), tally = k => {
            const r = DEMO_ROWS.filter(x => x.kind === k);
            return { total: r.length + (k === 'pregame' ? 15 : 0), wins: r.filter(x => x.result === 'win').length,
                     losses: r.filter(x => x.result === 'loss').length, pending: k === 'pregame' ? 15 : 0 };
        };
        return { totals: { pregame: tally('pregame'), halftime: tally('halftime') }, page, pages,
                 rows: DEMO_ROWS.slice((page - 1) * per, page * per) };
    }

    function load() {
        clearTimeout(timer);
        if (view === 'halftime' && !['nba', 'nfl'].includes(sport)) { renderHalftime(); return; }
        if (DEMO) { view === 'record' ? renderRecord(demoRecord(recPage)) : renderPregame(DEMO_CARDS); return; }
        const url = `${statsightAiPicks.url}?action=statsight_ai_picks&sport=${encodeURIComponent(sport)}&view=${view}&page=${recPage}`;
        fetch(url, { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res.success) { body.innerHTML = `<p class="aip-empty">${esc(res.data?.message || 'Could not load picks.')}</p>`; return; }
                if (!res.data.ready) { body.innerHTML = '<p class="aip-empty">The first picks lock an hour before the next game.</p>'; return; }
                view === 'record' ? renderRecord(res.data) : renderPregame(res.data);
            })
            .catch(() => { body.innerHTML = '<p class="aip-empty">Could not load picks. Try again in a minute.</p>'; });
    }

    const SIDE_SHORT = { over: 'Over', under: 'Under' };

    function pickFoot(p, g) {
        if (p.result) {
            const label = { win: 'Hit', loss: 'Miss', push: 'Push', void: 'Void' }[p.result];
            const fin   = p.actual === null ? '' : `Final ${esc(p.actual)} · `;
            return `<span class="aip-pick__foot${p.result === 'win' ? ' is-strong' : ''}">${fin}${label}</span>`;
        }
        if (g.state === 'in' || g.state === 'post') {
            if (p.now === null) return `<span class="aip-pick__foot">Not in the box score yet</span>`;
            const pct  = Math.max(0, Math.min(100, Math.round(100 * p.now / p.line)));
            const done = p.side === 'over' && p.now > p.line;
            const tail = g.state === 'post' ? ' · grading overnight' : (done ? ' · hit' : '');
            return `<div class="aip-pick__bar"><span style="width:${pct}%"></span></div>
                    <span class="aip-pick__foot"><strong>${esc(p.now)}</strong> / ${esc(p.line)}${tail}</span>`;
        }
        return `<span class="aip-pick__foot"><strong>${esc(p.prob)}%</strong> to hit</span>`;
    }

    function renderPregame(d) {
        const tab   = document.querySelector('.bv-sport-tab.is-active');
        const label = tab ? tab.textContent.trim() : sport.toUpperCase();
        const all   = [...(d.games || []).map(g => ({ ...g, locked: true })), ...(d.waiting || []).map(w => ({ ...w, locked: false }))]
                        .sort((x, y) => String(x.start_utc).localeCompare(String(y.start_utc)));
        let html = `<div class="aip-day"><span class="aip-day__sport">${esc(label)}</span>
                    <span class="aip-day__meta">${esc(d.day || '')} · ${all.length} game${all.length === 1 ? '' : 's'}</span></div>`;
        if (!all.length) {
            body.innerHTML = html + (view === 'halftime'
                ? '<p class="aip-note">No games under way or later today. Halftime picks lock at the half of each game.</p>'
                : '<p class="aip-note">No games in the next 24 hours. Picks populate an hour before each game starts.</p>');
            return;
        }
        all.forEach(g => {
            const score  = g.score ? ` <span class="aip-game__score">${esc(g.score)}</span>` : '';
            const status = !g.locked ? esc(g.start)
                         : g.state === 'in'   ? `<span class="aip-live-dot"></span>Live · ${esc(g.detail)}`
                         : g.state === 'post' ? 'Final'
                         : esc(g.start);
            html += `<section class="aip-game"><div class="aip-game__head">
                <h2 class="aip-game__title">${esc(g.matchup || 'Game')}${score}</h2>
                <span class="aip-game__status">${status}</span></div>`;
            if (!g.locked && view === 'halftime') {
                html += `<p class="aip-note">${g.started ? 'Under way. ' : ''}Five picks lock at halftime, from each player's first half and the live odds.</p></section>`;
                return;
            }
            if (!g.locked) {
                const lockAt = Date.parse(String(g.start_utc).replace(' ', 'T') + 'Z') - 3600e3;
                html += Date.now() < lockAt
                    ? `<p class="aip-note">Picks populate an hour before the game starts, at ${esc(g.locks)}.</p></section>`
                    : '<p class="aip-note">Picks lock once five qualify, or with the best that do by 15 minutes before the start.</p></section>';
                return;
            }
            html += `<div class="aip-picks">${g.picks.map(p => `<div class="aip-pick"${p.reason ? ` title="${esc(p.reason)}"` : ''}>
                <span class="aip-pick__player">${esc(p.player)}</span>
                <span class="aip-pick__line">${SIDE_SHORT[p.side] || esc(p.side)} ${esc(p.line)} ${esc(p.market)} · ${esc(p.odds)}${p.half != null ? ` · ${esc(p.half)} at the half` : ''}</span>
                ${pickFoot(p, g)}</div>`).join('')}</div></section>`;
        });
        body.innerHTML = html;
        if (all.some(g => g.locked && g.state === 'in')) timer = setTimeout(load, 60000);
    }

    function renderHalftime() {
        body.innerHTML = '<p class="aip-note">Halftime picks cover NBA and NFL for now.</p>';
    }

    function renderRecord(d) {
        const t = d.totals, RES = { win: 'Hit', loss: 'Miss', push: 'Push', void: 'Void' };
        const block = (name, x) => `<div class="aip-sum"><span class="aip-sum__name">${name}</span>
            <div class="aip-sum__nums"><span><strong>${x.total}</strong> picks</span><span><strong>${x.wins}</strong> hit</span>
            <span><strong>${x.losses}</strong> missed</span></div>
            ${x.pending ? `<span class="aip-sum__note">${x.pending} still to be graded</span>` : ''}</div>`;
        let html = `<div class="aip-sums">${block('Pregame', t.pregame)}${block('Live', t.halftime)}</div>`;
        if (!d.rows.length) {
            body.innerHTML = html + '<p class="aip-note">Graded picks will appear here the morning after each game.</p>';
            return;
        }
        html += `<div class="aip-table-wrap"><table class="aip-table"><thead><tr>
            <th>Date</th><th>Game</th><th>Player</th><th>Pick</th><th>Type</th><th>Final</th><th>Result</th></tr></thead><tbody>
            ${d.rows.map(r => `<tr><td>${esc(r.date)}</td><td>${esc(r.game)}</td><td class="aip-table__player">${esc(r.player)}</td>
                <td>${r.side === 'over' ? 'Over' : 'Under'} ${esc(r.line)} ${esc(r.market)} <span class="aip-table__odds">${esc(r.odds)}</span></td>
                <td>${r.kind === 'halftime' ? 'Live' : 'Pregame'}</td><td>${r.actual === null ? '&ndash;' : esc(r.actual)}</td>
                <td><span class="aip-res aip-res--${esc(r.result)}">${RES[r.result] || ''}</span></td></tr>`).join('')}
            </tbody></table></div>`;
        if (d.pages > 1) {
            html += `<nav class="aip-pager" aria-label="Pages">
                <button class="aip-pager__btn" data-go="${d.page - 1}" ${d.page <= 1 ? 'disabled' : ''}>Previous</button>
                <span>Page ${d.page} of ${d.pages}</span>
                <button class="aip-pager__btn" data-go="${d.page + 1}" ${d.page >= d.pages ? 'disabled' : ''}>Next</button></nav>`;
        }
        body.innerHTML = html;
        body.querySelectorAll('.aip-pager__btn').forEach(b => b.addEventListener('click', () => { recPage = Number(b.dataset.go); load(); }));
    }

    function tabs(selector, attr, set) {
        document.querySelectorAll(selector).forEach(btn => btn.addEventListener('click', () => {
            document.querySelectorAll(selector).forEach(b => { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-selected', b === btn); });
            set(btn.dataset[attr]);
            load();
        }));
    }
    tabs('.bv-sport-tab', 'sport', v => { sport = v; recPage = 1; });
    tabs('.aip-view', 'view', v => { view = v; recPage = 1; });
    load();
})();
</script>

<?php
get_footer();
