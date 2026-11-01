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
    let windowK = '30d';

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
    const W = (wins, losses, be, roi, perfect, cards) => ({ pregame: { wins, losses, pushes: 2, voids: 1, graded: wins + losses,
        hit: Math.round(1000 * wins / (wins + losses)) / 10, breakeven: be, roi, units: Math.round((wins + losses) * roi / 10) / 10 },
        halftime: { wins: 0, losses: 0, pushes: 0, voids: 0, graded: 0, hit: null, breakeven: null, roi: null, units: null },
        cards: { graded: cards, perfect } });
    const DEMO_RECORD = { min: 50,
        windows: { '7d': W(41, 29, 53.1, 4.2, 2, 14), '30d': W(162, 128, 53.4, 3.1, 6, 58), season: W(162, 128, 53.4, 3.1, 6, 58) },
        calibration: [ { bucket: 50, n: 84, model: 52.6, hit: 51.2 }, { bucket: 55, n: 121, model: 56.9, hit: 57.9 },
                       { bucket: 60, n: 58, model: 61.8, hit: 60.3 }, { bucket: 65, n: 27, model: 66.4, hit: 70.4 } ] };

    function load() {
        clearTimeout(timer);
        if (view === 'halftime') { renderHalftime(); return; }
        if (DEMO) { view === 'record' ? renderRecord(DEMO_RECORD) : renderPregame(DEMO_CARDS); return; }
        const url = `${statsightAiPicks.url}?action=statsight_ai_picks&sport=${encodeURIComponent(sport)}&view=${view}`;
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
            body.innerHTML = html + '<p class="aip-note">No games in the next 24 hours. Picks populate an hour before each game starts.</p>';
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
            if (!g.locked) {
                html += `<p class="aip-note">Picks populate an hour before the game starts, at ${esc(g.locks)}.</p></section>`;
                return;
            }
            html += `<div class="aip-picks">${g.picks.map(p => `<div class="aip-pick"${p.reason ? ` title="${esc(p.reason)}"` : ''}>
                <span class="aip-pick__player">${esc(p.player)}</span>
                <span class="aip-pick__line">${SIDE_SHORT[p.side] || esc(p.side)} ${esc(p.line)} ${esc(p.market)} · ${esc(p.odds)}</span>
                ${pickFoot(p, g)}</div>`).join('')}</div></section>`;
        });
        body.innerHTML = html;
        if (all.some(g => g.locked && g.state === 'in')) timer = setTimeout(load, 60000);
    }

    function renderHalftime() {
        body.innerHTML = '<p class="aip-note">Halftime picks are coming: five legs per game, locked at the half from each player\'s first half and the live odds.</p>';
    }

    function tile(label, value, sub) {
        return `<div class="aip-tile"><span class="aip-tile__label">${esc(label)}</span><span class="aip-tile__value">${value}</span>
                <span class="aip-tile__sub">${sub}</span></div>`;
    }

    function renderRecord(d) {
        const w = d.windows[windowK], pre = w.pregame, min = d.min;
        const pct = v => v === null ? '&ndash;' : `${v}%`;
        const tabs = [['7d', 'Last 7 days'], ['30d', 'Last 30 days'], ['season', 'Season']].map(([k, l]) =>
            `<button class="aip-window${k === windowK ? ' is-active' : ''}" data-window="${k}">${l}</button>`).join('');
        let html = `<div class="aip-windows">${tabs}</div>`;
        if (pre.graded < min) {
            html += `<p class="aip-building">Building record: ${pre.graded} graded pregame leg${pre.graded === 1 ? '' : 's'} so far
                (${pre.wins} hit, ${pre.losses} missed). Percentages appear after ${min}.</p>`;
        } else {
            const beat = pre.hit - pre.breakeven;
            html += `<div class="aip-tiles">
                ${tile('Leg hit rate', pct(pre.hit), `${pre.wins}&ndash;${pre.losses} on ${pre.graded} graded legs`)}
                ${tile('Needed to break even', pct(pre.breakeven), `${beat >= 0 ? '+' : ''}${beat.toFixed(1)} pts vs. the odds`)}
                ${tile('Return, flat 1 unit', `${pre.units >= 0 ? '+' : ''}${pre.units}u`, `${pre.roi >= 0 ? '+' : ''}${pre.roi}% ROI`)}
                ${tile('Perfect cards', String(w.cards.perfect), `of ${w.cards.graded} games, every graded leg hit`)}
            </div>`;
        }
        if (d.calibration.length) {
            html += `<h3 class="aip-sub">Does "70%" mean 70%?</h3><p class="aip-card__meta">Every graded pregame leg, grouped by the model's probability.</p>
                <div class="aip-calib">${d.calibration.map(c => `<div class="aip-calib__row">
                    <span class="aip-calib__label">${c.bucket}&ndash;${c.bucket + 5}%</span>
                    <span class="aip-calib__track"><span class="aip-calib__model" style="left:${c.model}%"></span>
                    <span class="aip-calib__hit" style="width:${c.hit}%"></span></span>
                    <span class="aip-calib__num">${c.hit}% hit &middot; ${c.n}</span></div>`).join('')}</div>
                <p class="aip-card__meta">Bar: how often legs in that group hit. Tick: what the model expected.</p>`;
        }
        body.innerHTML = html;
        body.querySelectorAll('.aip-window').forEach(b => b.addEventListener('click', () => { windowK = b.dataset.window; renderRecord(d); }));
    }

    function tabs(selector, attr, set) {
        document.querySelectorAll(selector).forEach(btn => btn.addEventListener('click', () => {
            document.querySelectorAll(selector).forEach(b => { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-selected', b === btn); });
            set(btn.dataset[attr]);
            load();
        }));
    }
    tabs('.bv-sport-tab', 'sport', v => { sport = v; });
    tabs('.aip-view', 'view', v => { view = v; });
    load();
})();
</script>

<?php
get_footer();
