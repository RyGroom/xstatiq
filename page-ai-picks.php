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
    const SIDE = { over: 'Over', under: 'Under' };
    const RESULT = { win: 'Hit', loss: 'Miss', push: 'Push', void: 'Void' };

    function load() {
        clearTimeout(timer);
        if (view === 'halftime') { renderHalftime(); return; }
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

    function legStatus(p, state) {
        if (p.result) {
            const act = p.actual === null ? '' : ` &middot; ${esc(p.actual)}`;
            return `<span class="aip-chip aip-chip--${p.result}">${RESULT[p.result]}${act}</span>`;
        }
        if (p.now !== null && state === 'in') {
            const over = p.side === 'over';
            const done = over ? p.now > p.line : false;
            const pct  = Math.max(0, Math.min(100, Math.round(100 * p.now / p.line)));
            return `<span class="aip-live${done ? ' is-hit' : ''}"><span class="aip-live__num">${esc(p.now)} / ${esc(p.line)}</span>`
                 + `<span class="aip-live__bar"><span style="width:${pct}%"></span></span></span>`;
        }
        if (p.now !== null && state === 'post') {
            return `<span class="aip-chip">Final ${esc(p.now)} &middot; grading tonight</span>`;
        }
        return `<span class="aip-prob">${esc(p.prob)}%</span>`;
    }

    function renderPregame(d) {
        const games = d.games || [], waiting = d.waiting || [];
        if (!games.length && !waiting.length) {
            body.innerHTML = '<p class="aip-empty">No games in the next 24 hours. Picks appear an hour before tip.</p>';
            return;
        }
        let html = '';
        games.forEach(g => {
            const graded = g.picks.filter(p => p.result === 'win' || p.result === 'loss');
            const hits   = graded.filter(p => p.result === 'win').length;
            const status = g.state === 'in' ? `<span class="aip-state aip-state--live">Live &middot; ${esc(g.detail)}</span>`
                         : graded.length ? `<span class="aip-state">${hits} of ${graded.length} hit</span>`
                         : g.state === 'post' ? '<span class="aip-state">Final &middot; grading tonight</span>'
                         : `<span class="aip-state">Tip ${esc(g.start)}</span>`;
            html += `<section class="aip-card">
                <header class="aip-card__head"><div><h2 class="aip-card__title">${esc(g.matchup || 'Game')}</h2>
                <p class="aip-card__meta">Locked ${esc(g.locked)}</p></div>${status}</header>
                <ol class="aip-legs">${g.picks.map(p => `<li class="aip-leg">
                    <div class="aip-leg__main"><span class="aip-leg__player">${esc(p.player)}</span>
                        <span class="aip-leg__pick">${SIDE[p.side] || esc(p.side)} ${esc(p.line)} ${esc(p.market)}
                        <span class="aip-leg__odds">${esc(p.odds)} &middot; ${esc(p.book)}</span></span>
                        ${p.reason ? `<p class="aip-leg__why">${esc(p.reason)}</p>` : ''}</div>
                    <div class="aip-leg__status">${legStatus(p, g.state)}</div></li>`).join('')}</ol></section>`;
        });
        waiting.forEach(w => {
            html += `<section class="aip-card aip-card--waiting"><header class="aip-card__head"><div>
                <h2 class="aip-card__title">${esc(w.matchup || 'Game')}</h2><p class="aip-card__meta">Tip ${esc(w.start)}</p></div>
                <span class="aip-state">Picks lock ${esc(w.locks)}</span></header></section>`;
        });
        body.innerHTML = html;
        if (games.some(g => g.state === 'in')) timer = setTimeout(load, 60000);
    }

    function renderHalftime() {
        body.innerHTML = `<section class="aip-card aip-card--waiting"><header class="aip-card__head"><div>
            <h2 class="aip-card__title">Halftime picks are coming</h2>
            <p class="aip-card__meta">Five legs locked at the half, using each player's first half and the live odds. Pregame picks come first.</p>
            </div></header></section>`;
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
