<?php
/**
 * Template Name: Best Value
 *
 * Props whose best price beats the no-vig fair price, across every active sport and book. Each row is scored for
 * confidence (edge weighed against how many books quote it, how far the best price sits from the rest, and whether
 * the best book is lagging the market), with sport tabs, market chips, filters and a per-row market chart.
 */

statsight_require_plan_redirect( 'pro' );

// Numbers use JetBrains Mono, as on the Props and Live Tracker pages.
wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );

get_header();

$result = statsight_get_sports();
$sports = $result['sports'];
$active_books  = statsight_get_active_books( get_current_user_id() );
$book_labels   = statsight_get_book_labels();
$myaccount_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
?>

<div class="bvx">

    <div class="bvx-title">
        <div class="bvx-title__text">
            <h1 class="bvx-title__h">Best value</h1>
            <p class="bvx-title__sub">Prices beating the no-vig fair line, across the books we track. Refreshed every 5 min.</p>
        </div>
        <div class="bvx-title__right">
            <span class="bvx-updated" id="bvx-updated"></span>
            <button type="button" class="bvx-refresh" id="bvx-refresh">&#x21BB; Refresh</button>
        </div>
    </div>

    <?php if ( empty( $sports ) ) : ?>
        <div class="empty-state">
            <div class="empty-state__icon">&#x26A0;</div>
            <p class="empty-state__title">No sports available</p>
        </div>
    <?php else : ?>

        <div class="bvx-tabs" id="bvx-tabs" role="tablist" aria-label="Sport"></div>

        <div class="bvx-row1">
            <div class="bvx-markets" id="bvx-markets" role="group" aria-label="Market"></div>
            <div class="bvx-sort">
                <button type="button" class="bvx-sort__btn" id="bvx-sort-btn" aria-haspopup="listbox" aria-expanded="false">Sort <b id="bvx-sort-name">Confidence</b><span class="bvx-caret" aria-hidden="true"></span></button>
                <div class="bvx-menu" id="bvx-sort-menu" role="listbox" hidden>
                    <button type="button" class="bvx-menu__opt" data-sort="conf" role="option"><b>Confidence</b><span>Edge weighed against books, outliers &amp; price age</span></button>
                    <button type="button" class="bvx-menu__opt" data-sort="edge" role="option"><b>Edge</b><span>Raw edge vs. fair price, highest first</span></button>
                </div>
            </div>
        </div>

        <div class="bvx-row2">
            <label class="bvx-search">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" id="bvx-search" placeholder="Search player, game, market" aria-label="Search">
            </label>
            <div class="bvx-filters">
                <button type="button" class="bvx-filters__btn" id="bvx-filters-btn" aria-expanded="false">
                    <span class="bvx-filters__icon" aria-hidden="true"><i></i><i></i><i></i></span>Filters<span class="bvx-filters__count" id="bvx-filters-count" hidden></span>
                </button>
                <div class="bvx-panel" id="bvx-panel" hidden>
                    <div class="bvx-panel__grab" aria-hidden="true"></div>
                    <div class="bvx-panel__head"><b>Filters</b><button type="button" class="bvx-panel__x" id="bvx-panel-x" aria-label="Close filters">&#10005;</button></div>
                    <div class="bvx-panel__body" id="bvx-panel-body"></div>
                    <div class="bvx-panel__foot">
                        <button type="button" class="bvx-link" data-reset>Reset</button>
                        <button type="button" class="bvx-primary" id="bvx-show">Show props</button>
                    </div>
                </div>
            </div>
            <div class="bvx-chips" id="bvx-chips"></div>
        </div>
        <div class="bvx-backdrop" id="bvx-backdrop" hidden></div>

        <div class="bvx-summary" id="bvx-summary" hidden>
            <span id="bvx-summary-text"></span>
            <span class="bvx-legend"><span><i class="bvx-dot bvx-dot--best"></i>best price</span><span><i class="bvx-dot"></i>other books</span><span><i class="bvx-tick"></i>fair</span></span>
        </div>

        <div id="bvx-list"><div class="empty-state empty-state--loading"><p class="empty-state__title">Loading&hellip;</p></div></div>

        <p class="bvx-foot">Edge = how much the best price beats the no-vig fair price. Confidence weighs edge against how many books quote it, how far the best price sits from the others, and whether the best book has fallen behind the market (the time next to the book is how long its price has stood). Props quoted by only a couple of books are often stale or limited — verify before betting. 21+ · Bet responsibly.</p>

    <?php endif; ?>
</div>

<script>
var statsightAjax = {
    url:         <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
    nonce:       <?php echo wp_json_encode( wp_create_nonce( 'statsight_events' ) ); ?>,
    plan:        <?php echo wp_json_encode( statsight_get_user_plan() ); ?>,
    homeUrl:     <?php echo wp_json_encode( home_url( '/#pricing' ) ); ?>,
    propsUrl:    <?php echo wp_json_encode( home_url( '/props/' ) ); ?>,
    booksUrl:    <?php echo wp_json_encode( $myaccount_url . '#acct-books' ); ?>,
    activeBooks: <?php echo wp_json_encode( $active_books ); ?>,
    bookLabels:  <?php echo wp_json_encode( $book_labels ); ?>
};
var bvSports = <?php echo wp_json_encode( array_map( fn( $s ) => [ 'key' => $s['key'], 'title' => $s['title'] ], $sports ?: [] ) ); ?>;
</script>

<script>
(function () {
    'use strict';
    if (!document.getElementById('bvx-list')) return;

    // ── State (filters persist per browser) ─────────────────────────────────
    const DEFAULTS = { edge: 1, odds: 'all', books: 3 };
    const store = {
        get(k, d) { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
        set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } },
    };
    const saved = store.get('xs_bv_filters', {});
    const S = {
        sport:  'all',
        market: 'all',
        sort:   saved.sort === 'edge' ? 'edge' : 'conf',
        edge:   [1, 5, 10].includes(saved.edge) ? saved.edge : DEFAULTS.edge,
        odds:   ['all', 'fav', 'plus', 'long'].includes(saved.odds) ? saved.odds : DEFAULTS.odds,
        books:  [1, 3, 5].includes(saved.books) ? saved.books : DEFAULTS.books,
        q:      '',
        open:   {},
        filtersOpen: false,
        sortOpen: false,
    };
    const persist = () => store.set('xs_bv_filters', { sort: S.sort, edge: S.edge, odds: S.odds, books: S.books });

    let allRows = [];          // server rows across sports
    let sideRows = [];         // one row per prop side, valued
    let lastUpdated = null;
    let refreshTimer = null;
    const watchlistMap = {};   // "player|market|event|line|side" => watchlist id

    const $ = id => document.getElementById(id);
    const listEl = $('bvx-list');
    const mobile = window.matchMedia('(max-width: 719px)');

    // ── Helpers ────────────────────────────────────────────────────────────
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const fmtOdds = v => { const n = parseInt(v, 10); return isNaN(n) ? '—' : (n >= 0 ? '+' + n : String(n)); };
    const bookName = k => statsightAjax.bookLabels[k] || String(k || '').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
    const impl = o => o > 0 ? 100 / (o + 100) : Math.abs(o) / (Math.abs(o) + 100);
    const toAmerican = p => p >= 0.5 ? -Math.round(100 * p / (1 - p)) : Math.round(100 * (1 - p) / p);
    const median = xs => { const s = [...xs].sort((a, b) => a - b), n = s.length; return n % 2 ? s[(n - 1) / 2] : (s[n / 2 - 1] + s[n / 2]) / 2; };
    const sportTitle = k => (bvSports.find(s => s.key === k) || {}).title || k;
    const sportShort = k => {
        const t = sportTitle(k);
        return /^[A-Z0-9]{2,6}$/.test(t) ? t : t.replace(/^(.*\s)?/, '').toUpperCase().slice(0, 6);
    };
    const ageText = m => m == null ? '' : m < 60 ? m + 'm' : m < 1440 ? Math.round(m / 60) + 'h' : Math.round(m / 1440) + 'd';
    const timeText = iso => {
        if (!iso) return '';
        const d = new Date(iso), now = new Date();
        const day = d.toDateString() === now.toDateString() ? '' : d.toLocaleDateString(undefined, { weekday: 'short' }) + ' ';
        return day + d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    };

    /** Market chip a prop belongs to, from its label. */
    const MARKET_GROUPS = [
        ['Touchdowns', /TD|Touchdown/i], ['Yards', /Yds|Yards/i], ['Receptions', /Reception/i], ['Shots', /Shot/i],
        ['Cards', /Card/i], ['Goals', /Goal/i], ['Points', /Points|Pts/i], ['Rebounds', /Rebound|Reb\b/i],
        ['Assists', /Assist|Ast\b/i], ['Threes', /3-Pointer|Threes/i], ['Hits', /Hits|Total Bases|Home Run|RBI|Runs/i],
        ['Strikeouts', /Strikeout/i], ['Saves', /Save/i], ['Attempts', /Attempt|Carries|Completions/i],
    ];
    const marketGroup = label => (MARKET_GROUPS.find(([, re]) => re.test(label)) || ['Other'])[0];

    // ── Valuing one side of a prop (mirrors statsight_calc_value() in functions.php) ─────────────────
    const ONE_SIDED_MARGIN = 1.07;
    const STALE_RATIO      = 0.5;
    function valueSide(odds) {
        if (odds.length < 2) return null;
        const margins  = odds.filter(o => o.other != null).map(o => impl(o.price) + impl(o.other));
        const oneSided = margins.length ? median(margins) : ONE_SIDED_MARGIN;
        const best = odds.reduce((a, b) => (b.price > a.price ? b : a));
        const fair = median(odds.filter(o => o !== best).map(o => impl(o.price) / (o.other != null ? impl(o.price) + impl(o.other) : oneSided)));
        return {
            edge: Math.round((fair - impl(best.price)) * 10000) / 100,
            ev:   Math.round((fair * (best.price > 0 ? 1 + best.price / 100 : 1 + 100 / Math.abs(best.price)) - 1) * 10000) / 100,
            fair, best: best.price, stale: impl(best.price) < STALE_RATIO * fair,
        };
    }

    /**
     * Confidence: edge discounted for thin markets (few books), an outlier best price (far from the next price) and a
     * lagging best book (its price has stood while other books moved). Tune against CLV once there's a record.
     */
    function confidence(r) {
        const n = r.odds.length;
        const others = r.odds.filter(o => o.price !== r.best);
        const next = others.length ? others.reduce((a, b) => (b.price > a.price ? b : a)).price : null;
        const gap = next != null ? impl(next) - impl(r.best) : 0.12;
        // Lag: how long the best price has stood while some other book changed its price after it.
        const bestAge = Math.min(...r.odds.filter(o => o.price === r.best).map(o => o.age ?? Infinity));
        const newestOther = Math.min(...others.map(o => o.age ?? Infinity));
        const lag = isFinite(bestAge) && isFinite(newestOther) && newestOther < bestAge ? bestAge - newestOther : 0;
        const fDepth = [0, 0.45, 0.7, 0.85][n] ?? 1;
        const fGap   = Math.min(1, Math.max(0.4, 1 - gap * 3));
        const fAge   = lag < 15 ? 1 : lag < 60 ? 0.85 : 0.6;
        const score  = r.edge * fDepth * fGap * fAge;
        let lvl = score >= 9 ? 3 : score >= 5 ? 2 : 1;
        if (gap > 0.1 || lag >= 60) lvl = Math.min(lvl, 2);
        if (n <= 2) lvl = 1;
        const why = [n <= 2 ? n + ' books' : null, gap > 0.1 && n > 1 ? 'outlier price' : null, lag >= 60 ? 'stale ' + ageText(lag) : null].filter(Boolean).join(' · ') || 'consensus';
        return { score, lvl, why, bestAge: isFinite(bestAge) ? bestAge : null, lagging: lag >= 60 };
    }

    /** Every prop side with at least two of the user's books, valued and scored. */
    function buildSides() {
        const active = statsightAjax.activeBooks;
        sideRows = allRows.flatMap(r => ['over', 'under'].map(side => {
            const odds = (r.all_odds || [])
                .filter(o => !active || active.includes(o.book))
                .map(o => ({ book: o.book, price: side === 'over' ? o.odds : o.under, other: side === 'over' ? o.under : o.odds, age: side === 'over' ? o.age_o : o.age_u }))
                .filter(o => o.price != null);
            const v = valueSide(odds);
            if (!v || v.stale || v.edge <= 0) return null;
            const row = { ...r, side, odds, edge: v.edge, ev: v.ev, fair: v.fair, best: v.best, group: marketGroup(r.market) };
            row.conf = confidence(row);
            row.key = `${r.player}|${r.market_key}|${r.event_id}|${r.line}|${side}`;
            return row;
        })).filter(Boolean);
    }

    // ── Filtering ───────────────────────────────────────────────────────────
    const ODDS_OK = { all: () => true, fav: o => o < 100, plus: o => o >= 100 && o <= 300, long: o => o > 300 };
    function passes(r, opts = {}) {
        if (!opts.ignoreSport && S.sport !== 'all' && r.sport !== S.sport) return false;
        if (!opts.ignoreMarket && S.market !== 'all' && r.group !== S.market) return false;
        if (r.edge < S.edge) return false;
        if (!ODDS_OK[S.odds](r.best)) return false;
        if (S.q) {
            const q = S.q.toLowerCase();
            if (![r.player, r.matchup, r.market].some(x => String(x || '').toLowerCase().includes(q))) return false;
        }
        return true;
    }
    const enoughBooks = r => S.books <= 1 || r.odds.length >= S.books;

    function visibleRows() {
        const base = sideRows.filter(r => passes(r));
        const rows = base.filter(enoughBooks);
        rows.sort((a, b) => S.sort === 'conf' ? b.conf.score - a.conf.score || b.edge - a.edge : b.edge - a.edge);
        return { rows, hidden: base.length - rows.length };
    }

    // ── Rendering ───────────────────────────────────────────────────────────
    const RENDER_LIMIT = 250;
    const CONF = [null, ['Low', '#f87171'], ['Medium', '#f5b83d'], ['High', '#22c55e']];

    function meter(lvl, cls = '') {
        const c = CONF[lvl][1];
        return `<span class="bvx-meter ${cls}" aria-hidden="true">${[1, 2, 3].map(i => `<i style="background:${i <= lvl ? c : '#2a2f38'}"></i>`).join('')}</span>`;
    }
    function sideText(r) {
        // Yes/no props (anytime TD, cards) come through at 0.5 with no unders.
        const yesNo = r.line === 'Yes' || r.line === 'yn' || (parseFloat(r.line) === 0.5 && !(r.all_odds || []).some(o => o.under != null));
        if (yesNo) return r.side === 'over' ? 'Yes' : 'No';
        return (r.side === 'over' ? 'O ' : 'U ') + String(r.line).replace(/\.0$/, '');
    }
    function bestBooks(r) {
        return r.odds.filter(o => o.price === r.best).map(o => bookName(o.book)).join(', ');
    }
    function propLink(r) {
        const p = new URLSearchParams({ sport: r.sport, event: r.event_id, market: r.market_key, player: r.player });
        if (r.cat) p.set('cat', r.cat);
        return statsightAjax.propsUrl + '?' + p.toString();
    }
    function watchBtn(r) {
        const on = watchlistMap[r.key] != null;
        return `<button type="button" class="bvx-icon bvx-watch${on ? ' is-on' : ''}" data-watch="${esc(r.key)}" aria-label="${on ? 'Remove from watchlist' : 'Add to watchlist'}" aria-pressed="${on}">${on ? '♥' : '♡'}</button>`;
    }
    function chartHtml(r) {
        const ps = r.odds.map(o => impl(o.price)).concat(r.fair);
        const lo = Math.min(...ps), hi = Math.max(...ps), span = Math.max(hi - lo, 0.0001);
        const x = p => (8 + (hi - p) / span * 84).toFixed(1) + '%';     // better price (lower implied) to the right
        const dots = [...r.odds].sort((a, b) => (a.price === r.best) - (b.price === r.best))
            .map(o => `<i class="bvx-chart__dot${o.price === r.best ? ' is-best' : ''}" style="left:${x(impl(o.price))}" title="${esc(bookName(o.book))} ${esc(fmtOdds(o.price))}"></i>`).join('');
        const n = r.odds.length;
        return `<div class="bvx-chart"><div class="bvx-chart__strip"><span class="bvx-chart__track"></span>${dots}<i class="bvx-chart__fair" style="left:${x(r.fair)}" title="Fair ${esc(fmtOdds(toAmerican(r.fair)))}"></i></div>
            <span class="bvx-chart__n${n <= 2 ? ' is-thin' : ''}">${n} books${n <= 2 ? ' · verify' : ''}</span></div>`;
    }
    function allBooksHtml(r) {
        return [...r.odds].sort((a, b) => impl(a.price) - impl(b.price)).map(o => `<span class="bvx-bk${o.price === r.best ? ' is-best' : ''}"><span>${esc(bookName(o.book))}</span><b>${esc(fmtOdds(o.price))}</b>${o.age != null ? `<em>${esc(ageText(o.age))}</em>` : ''}</span>`).join('');
    }

    function rowHtml(r) {
        const open = !!S.open[r.key];
        const [lvlName, lvlColor] = CONF[r.conf.lvl];
        const age = r.conf.bestAge;
        const ageHtml = age != null ? ` · <span class="${r.conf.lagging ? 'is-stale' : ''}">${esc(ageText(age))}</span>` : '';
        const meta = `<b>${esc(sportShort(r.sport))}</b> · ${esc(r.matchup)} · ${esc(timeText(r.game_time))}`;
        if (mobile.matches) {
            return `<article class="bvx-card${open ? ' is-open' : ''}" data-row="${esc(r.key)}" tabindex="0" aria-expanded="${open}">
                <div class="bvx-card__top">
                    <div class="bvx-card__prop"><span class="bvx-name">${esc(r.player)}</span><span class="bvx-mkt">${esc(r.market)} <b>${esc(sideText(r))}</b></span><span class="bvx-meta">${meta}</span></div>
                    <div class="bvx-card__best"><b>${esc(fmtOdds(r.best))}</b><span>${esc(bestBooks(r))}${ageHtml}</span></div>
                </div>
                <div class="bvx-card__bot">
                    <b class="bvx-edge">+${r.edge.toFixed(1)}%</b>
                    <span class="bvx-conf">${meter(r.conf.lvl)}<span style="color:${lvlColor}">${lvlName}</span></span>
                    <span class="bvx-why">${esc(r.conf.why)}</span>
                    <span class="bvx-fairtxt">fair ${esc(fmtOdds(toAmerican(r.fair)))}</span>
                </div>
                ${open ? `<div class="bvx-books">${allBooksHtml(r)}<a class="bvx-open" href="${esc(propLink(r))}">Open prop ›</a>${watchBtn(r)}</div>` : ''}
            </article>`;
        }
        return `<div class="bvx-tr${open ? ' is-open' : ''}">
            <div class="bvx-grid bvx-tr__main" data-row="${esc(r.key)}" tabindex="0" aria-expanded="${open}">
                <div class="bvx-prop"><div class="bvx-prop__l1"><span class="bvx-name">${esc(r.player)}</span><span class="bvx-mkt">${esc(r.market)} <b>${esc(sideText(r))}</b></span></div><div class="bvx-meta">${meta}</div></div>
                <div class="bvx-confcell" title="${esc(r.conf.why)}"><span class="bvx-conf">${meter(r.conf.lvl)}<span style="color:${lvlColor}">${lvlName}</span></span><span class="bvx-why">${esc(r.conf.why)}</span></div>
                <div class="bvx-edgecell"><b class="bvx-edge">+${r.edge.toFixed(1)}%</b><span class="bvx-edgebar"><i style="width:${Math.min(r.edge / 25 * 100, 100).toFixed(1)}%"></i></span></div>
                <div class="bvx-bestcell"><b>${esc(fmtOdds(r.best))}</b><span>${esc(bestBooks(r))}${ageHtml}</span></div>
                <span class="bvx-faircell">${esc(fmtOdds(toAmerican(r.fair)))}</span>
                ${chartHtml(r)}
                <div class="bvx-actions">${watchBtn(r)}<span class="bvx-icon bvx-chev" aria-hidden="true"><i></i></span></div>
            </div>
            ${open ? `<div class="bvx-books bvx-books--table">${allBooksHtml(r)}<a class="bvx-open" href="${esc(propLink(r))}">Open prop ›</a></div>` : ''}
        </div>`;
    }

    function renderTabs() {
        const counts = { all: 0 };
        sideRows.forEach(r => { if (passes(r, { ignoreSport: true, ignoreMarket: true }) && enoughBooks(r)) { counts.all++; counts[r.sport] = (counts[r.sport] || 0) + 1; } });
        const tabs = [{ key: 'all', title: 'All sports' }, ...bvSports.filter(s => counts[s.key])];
        if (S.sport !== 'all' && !counts[S.sport]) tabs.push({ key: S.sport, title: sportTitle(S.sport) });
        $('bvx-tabs').innerHTML = tabs.map(t => `<button type="button" class="bvx-tab${t.key === S.sport ? ' is-on' : ''}" role="tab" aria-selected="${t.key === S.sport}" data-sport="${esc(t.key)}">${esc(t.key === 'all' ? t.title : sportShort(t.key))}<span>${counts[t.key] || 0}</span></button>`).join('');
        fades($('bvx-tabs'));
    }

    function renderMarkets() {
        const counts = {};
        let all = 0;
        sideRows.forEach(r => { if (passes(r, { ignoreMarket: true }) && enoughBooks(r)) { all++; counts[r.group] = (counts[r.group] || 0) + 1; } });
        const groups = Object.keys(counts).sort((a, b) => (a === 'Other') - (b === 'Other') || counts[b] - counts[a]);
        if (S.market !== 'all' && !counts[S.market]) S.market = 'all';
        $('bvx-markets').innerHTML = [['all', 'All markets', all], ...groups.map(g => [g, g, counts[g]])]
            .map(([k, l, n]) => `<button type="button" class="bvx-mchip${k === S.market ? ' is-on' : ''}" data-market="${esc(k)}" aria-pressed="${k === S.market}">${esc(l)}<span>${n}</span></button>`).join('');
        fades($('bvx-markets'));
    }

    function seg(key, opts) {
        return `<div class="bvx-seg" role="radiogroup">${opts.map(([v, l]) => `<button type="button" role="radio" aria-checked="${S[key] === v}" class="${S[key] === v ? 'is-on' : ''}" data-set="${key}" data-val="${esc(String(v))}">${esc(l)}</button>`).join('')}</div>`;
    }
    function renderFilters(shown) {
        const nBooks = statsightAjax.activeBooks ? statsightAjax.activeBooks.length : Object.keys(statsightAjax.bookLabels).length;
        $('bvx-panel-body').innerHTML = `
            <div class="bvx-fgroup"><span class="bvx-flabel">MIN EDGE</span>${seg('edge', [[1, '1%+'], [5, '5%+'], [10, '10%+']])}</div>
            <div class="bvx-fgroup"><span class="bvx-flabel">ODDS RANGE</span>${seg('odds', [['all', 'All'], ['fav', 'Favorites'], ['plus', '+100 to +300'], ['long', '+300+']])}</div>
            <div class="bvx-fgroup"><span class="bvx-flabel">BOOKS QUOTING</span>${seg('books', [[1, 'Any'], [3, '3+'], [5, '5+']])}</div>
            <div class="bvx-fgroup"><span class="bvx-flabel">MY BOOKS</span><a class="bvx-mybooks" href="${esc(statsightAjax.booksUrl)}">${statsightAjax.activeBooks ? nBooks + ' books' : 'All ' + nBooks + ' books'}<span>Edit ›</span></a></div>`;
        $('bvx-show').textContent = `Show ${shown} props`;

        const chips = [];
        if (S.edge !== DEFAULTS.edge) chips.push(['edge', `Edge ${S.edge}%+`]);
        if (S.odds !== DEFAULTS.odds) chips.push(['odds', { fav: 'Favorites', plus: '+100 to +300', long: '+300+' }[S.odds]]);
        if (S.books !== DEFAULTS.books) chips.push(['books', S.books === 1 ? 'Any # of books' : S.books + '+ books']);
        $('bvx-chips').innerHTML = chips.map(([k, l]) => `<button type="button" class="bvx-chip" data-clear="${k}">${esc(l)}<span aria-hidden="true">×</span><span class="screen-reader-text">Clear</span></button>`).join('')
            + (chips.length || S.market !== 'all' ? '<button type="button" class="bvx-link bvx-link--sm" data-reset>Reset</button>' : '');
        const count = $('bvx-filters-count');
        count.hidden = !chips.length;
        count.textContent = chips.length;
        $('bvx-filters-btn').classList.toggle('is-active', S.filtersOpen || chips.length > 0);
    }

    function render() {
        renderTabs();
        renderMarkets();
        const { rows, hidden } = visibleRows();
        renderFilters(rows.length);
        $('bvx-sort-name').textContent = S.sort === 'conf' ? 'Confidence' : 'Edge';
        document.querySelectorAll('.bvx-menu__opt').forEach(o => o.classList.toggle('is-on', o.dataset.sort === S.sort));

        const summary = $('bvx-summary');
        summary.hidden = false;
        $('bvx-summary-text').innerHTML = `<b>${rows.length}</b> prop${rows.length === 1 ? '' : 's'} · sorted by ${S.sort === 'conf' ? 'confidence' : 'edge'}`
            + (rows.length > RENDER_LIMIT ? ` · showing the top ${RENDER_LIMIT}` : '')
            + (hidden ? ` <span class="bvx-nowrap">· ${hidden} hidden (too few books) · <button type="button" class="bvx-link bvx-link--inline" data-showall>Show</button></span>` : '');

        if (!rows.length) {
            listEl.innerHTML = `<div class="empty-state"><div class="empty-state__icon">&#x1F50D;</div><p class="empty-state__title">No edges found</p><p class="empty-state__desc">Try a lower minimum edge, another market or sport, or a broader search.</p></div>`;
            return;
        }
        const body = rows.slice(0, RENDER_LIMIT).map(rowHtml).join('');
        listEl.innerHTML = mobile.matches
            ? `<div class="bvx-cards">${body}</div>`
            : `<div class="bvx-table"><div class="bvx-table__in">
                <div class="bvx-grid bvx-thead"><span>PROP</span><button type="button" data-sorthead="conf" class="${S.sort === 'conf' ? 'is-on' : ''}">CONFIDENCE${S.sort === 'conf' ? ' ▾' : ''}</button><button type="button" data-sorthead="edge" class="${S.sort === 'edge' ? 'is-on' : ''}">EDGE${S.sort === 'edge' ? ' ▾' : ''}</button><span>BEST</span><span>FAIR</span><span>MARKET</span><span></span></div>
                ${body}</div></div>`;
    }

    function updated() {
        if (!lastUpdated) return;
        const m = Math.round((Date.now() - lastUpdated) / 60000);
        $('bvx-updated').textContent = m < 1 ? 'Updated just now' : `Updated ${m} min ago`;
    }

    /** Edge fades on a horizontally scrolling row: whichever side has more to scroll to. */
    function fades(el) {
        const upd = () => {
            el.classList.toggle('fade-l', el.scrollLeft > 2);
            el.classList.toggle('fade-r', el.scrollLeft + el.clientWidth < el.scrollWidth - 2);
        };
        if (!el.dataset.fades) { el.dataset.fades = '1'; el.addEventListener('scroll', upd, { passive: true }); }
        upd();
    }

    // ── Data ────────────────────────────────────────────────────────────────
    function load() {
        const btn = $('bvx-refresh');
        btn.disabled = true;
        btn.textContent = '↻ Loading…';
        Promise.all(bvSports.map(s => fetch(statsightAjax.url + '?' + new URLSearchParams({ action: 'statsight_get_best_value', nonce: statsightAjax.nonce, sport: s.key }))
            .then(r => r.json())
            .then(j => j.success ? (Array.isArray(j.data) ? j.data : []).map(row => ({ ...row, sport: s.key })) : (j.data?.plan_required ? { plan: true } : []))
            .catch(() => [])))
            .then(function (results) {
                btn.disabled = false;
                btn.textContent = '↻ Refresh';
                if (results.some(r => r && r.plan)) {
                    listEl.innerHTML = `<div class="bv-upgrade-prompt"><div class="bv-upgrade-prompt__icon">&#9889;</div><p class="bv-upgrade-prompt__title">Pro feature</p>
                        <p class="bv-upgrade-prompt__desc">Best Value is available on the Pro plan and above.</p><a href="${esc(statsightAjax.homeUrl)}" class="modal-upgrade-btn">View plans &rarr;</a></div>`;
                    return;
                }
                allRows = results.flat();
                buildSides();
                lastUpdated = Date.now();
                updated();
                render();
                clearTimeout(refreshTimer);
                refreshTimer = setTimeout(load, 5 * 60 * 1000);
            });
    }

    // ── Events ──────────────────────────────────────────────────────────────
    function setFiltersOpen(open) {
        S.filtersOpen = open;
        S.sortOpen = false;
        $('bvx-sort-menu').hidden = true;
        $('bvx-panel').hidden = !open;
        $('bvx-panel').classList.toggle('is-sheet', open && mobile.matches);
        $('bvx-backdrop').hidden = !(open && mobile.matches);
        document.body.classList.toggle('bvx-lock', open && mobile.matches);
        $('bvx-filters-btn').setAttribute('aria-expanded', String(open));
        render();
    }
    function resetAll() {
        Object.assign(S, DEFAULTS, { market: 'all' });
        persist();
        render();
    }

    document.addEventListener('click', function (e) {
        const t = e.target;
        if (t.closest('#bvx-filters-btn')) { setFiltersOpen(!S.filtersOpen); return; }
        if (t.closest('#bvx-panel-x') || t.closest('#bvx-show') || t.closest('#bvx-backdrop')) { setFiltersOpen(false); return; }
        if (t.closest('#bvx-sort-btn')) {
            S.sortOpen = !S.sortOpen;
            $('bvx-sort-menu').hidden = !S.sortOpen;
            $('bvx-sort-btn').setAttribute('aria-expanded', String(S.sortOpen));
            if (S.sortOpen && S.filtersOpen) { S.filtersOpen = false; $('bvx-panel').hidden = true; $('bvx-backdrop').hidden = true; }
            return;
        }
        const opt = t.closest('.bvx-menu__opt, [data-sorthead]');
        if (opt) {
            S.sort = opt.dataset.sort || opt.dataset.sorthead;
            S.sortOpen = false;
            $('bvx-sort-menu').hidden = true;
            persist(); render(); return;
        }
        const setter = t.closest('[data-set]');
        if (setter) {
            const v = setter.dataset.val;
            S[setter.dataset.set] = /^\d+$/.test(v) ? parseInt(v, 10) : v;
            persist(); render(); return;
        }
        const clear = t.closest('[data-clear]');
        if (clear) { S[clear.dataset.clear] = DEFAULTS[clear.dataset.clear]; persist(); render(); return; }
        if (t.closest('[data-reset]')) { resetAll(); return; }
        if (t.closest('[data-showall]')) { S.books = 1; persist(); render(); return; }
        const tab = t.closest('.bvx-tab');
        if (tab) { S.sport = tab.dataset.sport; S.market = 'all'; S.open = {}; render(); return; }
        const chip = t.closest('.bvx-mchip');
        if (chip) { S.market = chip.dataset.market; render(); return; }
        const watch = t.closest('[data-watch]');
        if (watch) { toggleWatch(watch.dataset.watch); return; }
        if (t.closest('a')) return;
        const row = t.closest('[data-row]');
        if (row) { S.open[row.dataset.row] = !S.open[row.dataset.row]; render(); return; }

        // Clicks outside close the menus.
        if (S.sortOpen && !t.closest('.bvx-sort')) { S.sortOpen = false; $('bvx-sort-menu').hidden = true; $('bvx-sort-btn').setAttribute('aria-expanded', 'false'); }
        if (S.filtersOpen && !t.closest('.bvx-filters')) setFiltersOpen(false);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (S.filtersOpen) setFiltersOpen(false);
            if (S.sortOpen) { S.sortOpen = false; $('bvx-sort-menu').hidden = true; }
        }
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-row]')) {
            e.preventDefault();
            S.open[e.target.dataset.row] = !S.open[e.target.dataset.row];
            render();
        }
    });
    let searchTimer = null;
    $('bvx-search').addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { S.q = this.value.trim(); render(); }, 150);
    });
    $('bvx-refresh').addEventListener('click', load);
    mobile.addEventListener('change', () => { if (S.filtersOpen) setFiltersOpen(false); else if (allRows.length) render(); });
    window.addEventListener('resize', () => { fades($('bvx-markets')); fades($('bvx-tabs')); });
    setInterval(updated, 30000);

    // ── Watchlist ───────────────────────────────────────────────────────────
    function toggleWatch(key) {
        if (statsightAjax.plan === 'free') { window.location.href = statsightAjax.homeUrl; return; }
        const r = sideRows.find(x => x.key === key);
        if (!r) return;
        if (watchlistMap[key] != null) {
            const id = watchlistMap[key];
            delete watchlistMap[key];
            fetch(statsightAjax.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_watchlist_remove', nonce: statsightAjax.nonce, id }) });
            render();
            return;
        }
        watchlistMap[key] = 'pending';
        render();
        const best = r.odds.find(o => o.price === r.best);
        fetch(statsightAjax.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'statsight_watchlist_add', nonce: statsightAjax.nonce, event_id: r.event_id, sport: r.sport, player: r.player,
                market_key: r.market_key, market_label: r.market, line: r.line, direction: r.side, odds: r.best, book: best ? best.book : '',
                matchup: r.matchup, game_start_time: r.game_time || '', all_books: JSON.stringify(r.odds.map(o => ({ book: o.book, odds: o.price }))),
            }),
        }).then(x => x.json()).then(function (j) {
            if (j.success && j.data?.id) watchlistMap[key] = j.data.id;
            else delete watchlistMap[key];
            render();
        }).catch(() => { delete watchlistMap[key]; render(); });
    }

    load();
}());
</script>

<?php get_footer(); ?>
