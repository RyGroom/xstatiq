<?php
/**
 * Template Name: Props App
 *
 * Page template for the main props aggregator app (/props).
 * Fetches the available sports list from The Odds API and renders
 * a tab for each active sport.
 */

wp_enqueue_style( 'statsight-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&display=swap', [], null );

get_header();

$result    = statsight_get_sports();
$sports    = $result['sports'];
$api_error = $result['error'];

$first_key = ! empty( $sports ) ? $sports[0]['key'] : '';

?>

<div class="props-aggregator" data-plan="<?php echo esc_attr( statsight_get_user_plan() ); ?>">

    <?php if ( empty( $sports ) ) : ?>

        <div class="empty-state">
            <div class="empty-state__icon">&#x26A0;</div>
            <p class="empty-state__title">Could not load sports</p>
            <?php if ( ! empty( $api_error ) ) : ?>
                <p class="api-error-block"><?php echo wp_kses_post( $api_error ); ?></p>
            <?php endif; ?>
        </div>

    <?php else : ?>

        <!-- Sport tabs and the view switcher share one row; the switcher drives the active panel's own
             (hidden) view buttons, so each panel keeps its view logic. -->
        <div class="props-topbar">
        <div class="league-tabs" role="tablist" aria-label="Sports leagues">
            <?php foreach ( $sports as $sport ) :
                $key   = $sport['key'];
                $title = $sport['title'];
            ?>
                <button
                    class="league-tab-btn"
                    role="tab"
                    aria-selected="false"
                    aria-controls="panel-<?php echo esc_attr( $key ); ?>"
                    data-tab="<?php echo esc_attr( $key ); ?>"
                    title="<?php echo esc_attr( $sport['description'] ?? $title ); ?>"
                    hidden
                >
                    <?php echo esc_html( $title ); ?>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="props-modes" role="tablist" aria-label="View"></div>
        </div>

        <!-- League Tab Panels -->
        <?php
        $sport_context = [
            'basketball_nba'             => 'Points, rebounds, assists, 3-pointers & more — compare player prop odds across the books we track.',
            'americanfootball_nfl'       => 'Passing yards, rushing yards, receiving yards, TDs & more — find the best line before kickoff.',
            'americanfootball_ncaaf'     => 'College football player props — passing, rushing, and receiving markets across major sportsbooks.',
            'basketball_ncaab'           => 'College basketball player props — points, rebounds, assists & more.',
            'baseball_mlb'              => 'Strikeouts, hits, runs, home runs & more — shop the sharpest lines in baseball.',
            'icehockey_nhl'             => 'Goals, assists, shots on goal & more — find the best hockey prop odds.',
            'basketball_wnba'           => 'Points, rebounds, assists, 3-pointers & more — compare WNBA player prop odds across the books we track.',
            'mma_mixed_martial_arts'       => 'Moneyline and round total odds for upcoming UFC & MMA cards — compare lines across major sportsbooks.',
            'basketball_nba_summer_league' => 'NBA Summer League player props — early looks at emerging talent.',
            'soccer_epl'                   => 'Premier League anytime scorers, shots on target, assists & more — compare EPL prop odds across FanDuel, DraftKings & BetRivers.',
            'soccer_usa_mls'               => 'MLS anytime scorers, shots on target, assists & more — find the best lines for Major League Soccer matches.',
        ];
        foreach ( $sports as $sport ) :
            $key         = $sport['key'];
            $title       = $sport['title'];
            $context_line = $sport_context[ $key ]
                ?? ( str_starts_with( $key, 'golf_' ) ? 'Outright winner odds, head-to-head matchups, 3-ball betting & make-cut props — compare PGA Tour lines across major sportsbooks.' : null )
                ?? ( $sport['description'] ?? '' );
        ?>
        <div
            id="panel-<?php echo esc_attr( $key ); ?>"
            class="league-panel<?php echo $key === $first_key ? ' is-active' : ''; ?>"
            role="tabpanel"
            aria-labelledby="tab-<?php echo esc_attr( $key ); ?>"
            data-sport-key="<?php echo esc_attr( $key ); ?>"
        >
            <?php if ( ! empty( $context_line ) ) : ?>
                <p class="panel-context"><?php echo esc_html( $context_line ); ?></p>
            <?php endif; ?>
            <div class="panel-toolbar">
                <div class="panel-view-toggle">
                    <button class="panel-view-btn is-active" data-view="games" aria-pressed="true">By Game</button>
                    <button class="panel-view-btn" data-view="market" aria-pressed="false">By Market</button>
                    <button class="panel-view-btn" data-view="futures" aria-pressed="false">Futures</button>
                    <button class="panel-view-btn" data-view="sharp" aria-pressed="false">Sharp Moves</button>
                    <button class="panel-view-btn" data-view="arb" aria-pressed="false">Arbitrage</button>
                </div>
                <div class="panel-search-wrap">
                    <input
                        class="panel-search"
                        type="search"
                        placeholder="Search team or player&hellip;"
                        aria-label="Search teams"
                    >
                </div>
            </div>
            <div class="panel-market-controls" hidden>
                <label class="panel-market-control-group">
                    <span class="panel-market-control-label">Market</span>
                    <select class="panel-market-select" aria-label="Select market">
                        <option value="">— Select a market —</option>
                    </select>
                </label>
                <label class="panel-market-control-group">
                    <span class="panel-market-control-label">Sort by</span>
                    <select class="panel-market-sort" aria-label="Sort by">
                        <option value="default">Default</option>
                        <option value="ev">Highest EV%</option>
                        <option value="best_odds">Best Odds</option>
                        <option value="line_desc">Line (High → Low)</option>
                        <option value="line_asc">Line (Low → High)</option>
                    </select>
                </label>
            </div>
            <div class="panel-events" data-loaded="false">
                <div class="empty-state empty-state--loading">
                    <p class="empty-state__title">Loading&hellip;</p>
                </div>
            </div>
            <div class="panel-market-view" hidden></div>
            <div class="panel-futures-view" hidden></div>
            <div class="panel-sharp-view" hidden></div>
            <div class="panel-arb-view" hidden></div>
        </div>
        <?php endforeach; ?>

    <?php endif; ?>

</div><!-- .props-aggregator -->

<?php
$active_books = statsight_get_active_books( get_current_user_id() );
?>

<script>
var statsightAjax = {
    url:          <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
    nonce:        <?php echo wp_json_encode( wp_create_nonce( 'statsight_events' ) ); ?>,
    plan:         <?php echo wp_json_encode( statsight_get_user_plan() ); ?>,
    userId:       <?php echo wp_json_encode( get_current_user_id() ); ?>,
    homeUrl:      <?php echo wp_json_encode( home_url( '/#pricing' ) ); ?>,
    loginUrl:     <?php echo wp_json_encode( wp_login_url( get_permalink() ) ); ?>,
    watchlistUrl: <?php echo wp_json_encode( get_permalink( get_page_by_path( 'watchlist' ) ) ); ?>,
    accountUrl:   <?php echo wp_json_encode( ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' ) ) . '#alerts' ); ?>,
    activeBooks:  <?php echo wp_json_encode( $active_books ); ?>
};

// ── Shared display maps ────────────────────────────────────────────────────
var BOOK_LABELS = <?php echo wp_json_encode( statsight_get_book_labels() ); ?>;

// Fallback labels; the server's statsight_market_labels() (merged in below) wins, so the Arbitrage, Sharp and
// Market views name markets exactly as the main props table does.
var MARKET_LABELS = {
    // Basketball
    player_points:                   'Points',
    player_rebounds:                 'Rebounds',
    player_assists:                  'Assists',
    player_threes:                   '3-Pointers',
    player_blocks:                   'Blocks',
    player_steals:                   'Steals',
    player_turnovers:                'Turnovers',
    player_points_rebounds_assists:  'Pts+Reb+Ast',
    player_points_rebounds:          'Pts+Reb',
    player_points_assists:           'Pts+Ast',
    player_rebounds_assists:         'Reb+Ast',
    player_blocks_steals:            'Blk+Stl',
    player_double_double:            'Double-Double',
    player_triple_double:            'Triple-Double',
    // Football
    player_pass_yds:                 'Pass Yards',
    player_pass_tds:                 'Pass TDs',
    player_pass_attempts:            'Pass Attempts',
    player_pass_completions:         'Completions',
    player_pass_interceptions:       'Interceptions',
    player_rush_yds:                 'Rush Yards',
    player_rush_attempts:            'Rush Attempts',
    player_rush_tds:                 'Rush TDs',
    player_reception_yds:            'Rec Yards',
    player_receptions:               'Receptions',
    player_receiving_tds:            'Rec TDs',
    player_reception_longest:        'Longest Reception',
    player_anytime_td:               'Anytime TD',
    player_first_td:                 'First TD Scorer',
    player_kicking_points:           'Kicking Points',
    player_field_goals:              'Field Goals',
    // Baseball
    batter_hits:                     'Hits',
    batter_home_runs:                'Home Runs',
    batter_rbis:                     'RBIs',
    batter_runs_scored:              'Runs Scored',
    batter_total_bases:              'Total Bases',
    batter_singles:                  'Singles',
    batter_doubles:                  'Doubles',
    batter_triples:                  'Triples',
    batter_walks:                    'Walks',
    batter_strikeouts:               'Batter Strikeouts',
    batter_stolen_bases:             'Stolen Bases',
    batter_hits_runs_rbis:           'H+R+RBI',
    pitcher_strikeouts:              'Pitcher Strikeouts',
    pitcher_hits_allowed:            'Hits Allowed',
    pitcher_walks:                   'Walks Allowed',
    pitcher_earned_runs:             'Earned Runs',
    pitcher_outs:                    'Outs Recorded',
    // Hockey
    player_goals:                    'Goals',
    player_shots_on_goal:            'Shots on Goal',
    player_blocked_shots:            'Blocked Shots',
    player_saves:                    'Saves',
    player_power_play_points:        'PP Points',
    // MMA
    fighter_win_method_ko_tko:       'Win by KO/TKO',
    fighter_win_method_submission:   'Win by Submission',
    fighter_win_method_decision:     'Win by Decision',
    fighter_total_rounds:            'Total Rounds',
    fighter_goes_distance:           'Goes the Distance',
    // Soccer
    player_goal_scorer_anytime:      'Anytime Goalscorer',
    player_goal_scorer_first:        'First Goalscorer',
    player_first_goal_scorer:        'First Goalscorer',
    player_last_goal_scorer:         'Last Goalscorer',
    player_shots_on_target:          'Shots on Target',
    // Golf
    player_win_tournament:           'To Win',
    player_top_5_finish:             'Top 5',
    player_top_10_finish:            'Top 10',
    player_top_20_finish:            'Top 20',
    player_top_40_finish:            'Top 40',
    player_make_cut:                 'Make Cut',
    player_first_round_leader:       'FRL',
    player_head_to_head:             'H2H',
    h2h_3_balls:                     '3-Ball',
};
Object.assign(MARKET_LABELS, <?php echo wp_json_encode( statsight_market_labels() ); ?>);

function fmtBook(key) {
    if (!key) return '—';
    return BOOK_LABELS[key] || key.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function fmtMarket(key) {
    if (!key) return '—';
    return MARKET_LABELS[key] || MARKET_LABELS[key.replace(/_alternate$/, '')]
        || key.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

// Game start in Eastern time ("Sun 1:00 PM ET"), for views that list props from many games. Uses the given ISO
// time, else the game row's data-commence for that event. '' when unknown.
function fmtGameWhen(eventId, iso) {
    iso = iso || document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId || '')}"]`)?.dataset.commence || '';
    const d = iso ? new Date(iso) : null;
    if (!d || isNaN(d)) return '';
    return d.toLocaleString('en-US', { timeZone: 'America/New_York', weekday: 'short', hour: 'numeric', minute: '2-digit' }) + ' ET';
}
</script>

<!-- ── Alert Popover ──────────────────────────────────────────────────── -->
<div id="alert-popover" class="alert-popover" hidden role="dialog" aria-label="Set odds alert">
    <div class="alert-popover__header">
        <span class="alert-popover__title">Odds Alert</span>
        <button class="alert-popover__close" aria-label="Close">&times;</button>
    </div>
    <p class="alert-popover__player"></p>
    <div class="alert-popover__row">
        <label class="alert-popover__label" for="alert-direction">Direction</label>
        <select class="alert-popover__select" id="alert-direction">
            <option value="over">Over</option>
            <option value="under">Under</option>
        </select>
    </div>
    <div class="alert-popover__row">
        <label class="alert-popover__label" for="alert-odds">Notify when odds reach</label>
        <div class="alert-popover__odds-wrap">
            <input class="alert-popover__odds-input" id="alert-odds" type="number" value="100" min="-1000" max="2000" step="5">
            <span class="alert-popover__odds-unit">or better</span>
        </div>
    </div>
    <div class="alert-popover__actions">
        <button class="alert-popover__save" id="alert-popover-save">Set Alert</button>
        <button class="alert-popover__delete" id="alert-popover-delete" hidden>Remove Alert</button>
    </div>
</div>

<!-- ── Player Stats Modal ─────────────────────────────────────────────── -->
<div id="player-stats-modal" class="odds-modal player-modal" role="dialog" aria-modal="true" aria-labelledby="player-modal-title" hidden>
    <div class="odds-modal__backdrop"></div>
    <div class="odds-modal__dialog player-modal__dialog">
        <div class="pmx-head">
            <div class="pmx-id">
                <span class="pmx-shot"><img class="player-modal__headshot" src="" alt="" hidden></span>
                <div class="pmx-who">
                    <h2 class="pmx-name" id="player-modal-title"></h2>
                    <div class="pmx-meta"></div>
                </div>
                <div class="pmx-actions">
                    <button type="button" class="pmx-iconbtn pmx-watch" aria-label="Add to watchlist" aria-pressed="false" hidden>&#9734;</button>
                    <button type="button" class="pmx-iconbtn odds-modal__close" aria-label="Close">&#10005;</button>
                </div>
            </div>
            <div class="pmx-tip" hidden></div>
            <div class="pmx-tabs" role="tablist" hidden></div>
        </div>
        <div class="player-modal__body pmx-body">
            <div class="player-modal__loading">Loading player data&hellip;</div>
            <div class="player-modal__content" hidden></div>
            <div class="player-modal__error" hidden></div>
        </div>
    </div>
</div>

<!-- ── Combo Breakdown Modal ──────────────────────────────────────────── -->
<div id="combo-breakdown-modal" class="odds-modal" role="dialog" aria-modal="true" aria-labelledby="combo-breakdown-title" hidden>
    <div class="odds-modal__backdrop"></div>
    <div class="odds-modal__dialog combo-breakdown-modal__dialog">
        <div class="odds-modal__header">
            <h2 class="odds-modal__title" id="combo-breakdown-title"></h2>
            <button class="odds-modal__close" aria-label="Close">&times;</button>
        </div>
        <div class="odds-modal__body combo-breakdown-modal__body"></div>
    </div>
</div>


<!-- ── Roster Modal ────────────────────────────────────────────────────── -->
<div id="roster-modal" class="odds-modal roster-modal" role="dialog" aria-modal="true" aria-labelledby="roster-modal-title" hidden>
    <div class="odds-modal__backdrop"></div>
    <div class="odds-modal__dialog roster-modal__dialog">
        <div class="odds-modal__header roster-modal__header">
            <img class="roster-modal__logo" src="" alt="" hidden>
            <h2 class="odds-modal__title" id="roster-modal-title"></h2>
            <button class="odds-modal__close" aria-label="Close">&times;</button>
        </div>
        <div class="odds-modal__body roster-modal__body">
            <div class="roster-modal__content"></div>
        </div>
    </div>
</div>

<!-- ── Compare Bar ────────────────────────────────────────────────────── -->
<div class="compare-bar" id="compare-bar" hidden>
    <div class="compare-bar__slots">
        <div class="compare-bar__slot" id="compare-slot-a">
            <span class="compare-bar__name" id="compare-name-a">—</span>
            <button class="compare-bar__remove" data-slot="a" aria-label="Remove player A">&#x2715;</button>
        </div>
        <span class="compare-bar__vs">vs</span>
        <div class="compare-bar__slot" id="compare-slot-b">
            <span class="compare-bar__name" id="compare-name-b">—</span>
            <button class="compare-bar__remove" data-slot="b" aria-label="Remove player B">&#x2715;</button>
        </div>
    </div>
    <button class="compare-bar__go" id="compare-go" disabled>Compare &#x2192;</button>
    <button class="compare-bar__clear" id="compare-clear">Clear</button>
</div>

<!-- ── Compare Modal ──────────────────────────────────────────────────── -->
<div id="compare-modal" class="odds-modal compare-modal" role="dialog" aria-modal="true" aria-labelledby="compare-modal-title" hidden>
    <div class="odds-modal__backdrop cmpx__backdrop"></div>
    <div class="cmpx" id="compare-dialog">
        <div class="cmpx__head">
            <h2 class="cmpx__title" id="compare-modal-title">Compare</h2>
            <span class="cmpx__market" id="compare-market"></span>
            <span class="cmpx__spacer"></span>
            <div class="cmpx__seg" id="compare-side" role="group" aria-label="Side" hidden>
                <button type="button" data-side="over" aria-pressed="true">Over</button>
                <button type="button" data-side="under" aria-pressed="false">Under</button>
            </div>
            <button type="button" class="cmpx__close" id="compare-modal-close" aria-label="Close">&#x2715;</button>
        </div>
        <div class="compare-modal__loading cmpx__loading">Loading&hellip;</div>
        <div class="compare-modal__content cmpx__body" hidden></div>
    </div>
</div>

<!-- ── Odds History Modal ─────────────────────────────────────────────── -->
<div id="odds-history-modal" class="odds-modal ppx-modal" role="dialog" aria-modal="true" aria-labelledby="odds-modal-title" hidden>
    <div class="odds-modal__backdrop ppx__backdrop"></div>
    <div class="ppx">
        <div class="ppx-head" id="ppx-head"></div>
        <div class="ppx-body" id="ppx-body"></div>
        <div class="ppx-foot" id="ppx-foot"></div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // ── Helpers ────────────────────────────────────────────────────────────

    function formatDate(isoDate) {
        // Compare against the user's local date so "Today" / "Tomorrow" reflect
        // their clock, not the server's ET bucketing timezone.
        const localTz    = Intl.DateTimeFormat().resolvedOptions().timeZone;
        const todayIso   = new Date().toLocaleDateString('en-CA', { timeZone: localTz });
        const tomorrowDt = new Date();
        tomorrowDt.setDate(tomorrowDt.getDate() + 1);
        const tomorrowIso = tomorrowDt.toLocaleDateString('en-CA', { timeZone: localTz });

        if (isoDate === todayIso)    return 'Today';
        if (isoDate === tomorrowIso) return 'Tomorrow';

        const d = new Date(isoDate + 'T12:00:00');
        return d.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
    }

    function formatTime(isoDatetime) {
        return new Date(isoDatetime).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    }

    function fmtConsensus(n) {
        if (n >= 1000000) return (n / 1000000).toFixed(n % 1000000 === 0 ? 0 : 1).replace(/\.0$/, '') + 'M';
        if (n >= 1000)    return (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1).replace(/\.0$/, '') + 'k';
        return String(n);
    }

    /** Format American odds with explicit +/- sign. */
    function fmtOdds(val) {
        if (val === null || val === undefined) return '—';
        return val >= 0 ? '+' + val : String(val);
    }

    /**
     * Convert American odds to a comparable payout score.
     * Higher = better value for the bettor.
     */
    function oddsScore(val) {
        if (val === null || val === undefined) return -Infinity;
        return val >= 0 ? val : 10000 / Math.abs(val);
    }

    // Returns true if the given event_id belongs to a game ESPN reports as ended.
    function isEventEnded(sportKey, eventId) {
        const liveGames = liveGamesCache[sportKey] ?? [];
        // Find a game row in the events list whose event_id matches.
        const gameRow = document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`);
        if (gameRow) return gameRow.classList.contains('game-row--ended');
        // Fallback: check live cache by matching event_id stored on game rows.
        return liveGames.some(g => g.event_id === eventId && g.state === 'post');
    }

    function renderError(container, message) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="empty-state__icon">&#x26A0;</div>
                <p class="empty-state__title">Could not load</p>
                <p class="api-error-block">${escHtml(message)}</p>
            </div>`;
    }

    // ── Odds History ───────────────────────────────────────────────────────
    // Keyed by event_id. Each entry is the nested history object returned by
    // statsight_get_odds_history, or null while loading / unavailable.
    const oddsHistoryCache     = {};
    const oddsHistoryCacheTime = {}; // eventId -> Date.now() when last fetched

    // Keyed by event_id. Caches props, rosters, and defense so reopening a
    // game panel skips redundant network requests.
    const propsCache   = {};
    const rosterCache  = {};
    const defenseCache = {};

    // Keyed by "player||marketKey". Stores gamelog array from player stats fetch
    // so hit rate chips can be recomputed when the line stepper changes.
    const playerGamelogCache = {};

    // Keyed by "player||marketKey". Stores full player stats response for prop score.
    const playerStatsCache = {};

    // Keyed by sportKey. Each entry is the live games array from ESPN.
    const liveGamesCache = {};

    // ── Prop Consensus ─────────────────────────────────────────────────────
    // Keyed by "player|marketKey|line|direction" -> count (per event fetch).
    const consensusCache = {};

    function loadConsensusForEvent(eventId) {
        const params = new URLSearchParams({
            action:   'statsight_prop_consensus',
            nonce:    statsightAjax.nonce,
            event_id: eventId,
        });
        fetch(statsightAjax.url + '?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) return;
                consensusCache[eventId] = json.data; // map of "player|market|line|dir" -> count
                document.querySelectorAll(`tr[data-player][data-event-id="${CSS.escape(eventId)}"]`).forEach(function (row) {
                    stampConsensusRow(row, eventId);
                });
            })
            .catch(() => {});
    }

    function stampConsensusRow(row, eventId) {
        const map = consensusCache[eventId];
        if (!map) return;

        const player    = row.dataset.player;
        const marketKey = row.dataset.market;
        if (!player || !marketKey) return;

        // Use the current stepper line, same as alert stamping.
        const stepperVal = row.querySelector('.line-stepper__val');
        const line       = stepperVal ? stepperVal.textContent.trim() : null;
        if (!line) return;

        // Sum over+under for this line.
        const overKey  = `${player}|${marketKey}|${line}|over`;
        const underKey = `${player}|${marketKey}|${line}|under`;
        const total    = (map[overKey] || 0) + (map[underKey] || 0);

        let badge = row.querySelector('.consensus-badge');
        if (total >= 1) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'consensus-badge';
                const heartBtn = row.querySelector('.track-bet-btn');
                if (heartBtn) heartBtn.appendChild(badge);
            }
            badge.textContent = '+' + fmtConsensus(total);
            badge.title       = `${total.toLocaleString()} user${total === 1 ? '' : 's'} tracking this prop`;
            badge.hidden      = false;
        } else if (badge) {
            badge.hidden = true;
        }
    }

    function nudgeConsensus(eventId, player, marketKey, line, delta) {
        if (!consensusCache[eventId]) return;
        const map    = consensusCache[eventId];
        const overKey = `${player}|${marketKey}|${line}|over`;
        map[overKey]  = Math.max(0, (map[overKey] || 0) + delta);
    }

    // ── Prop Alerts ────────────────────────────────────────────────────────
    // Keyed by "eventId|player|marketKey|line|direction" -> alert id.
    const alertCache = {};

    function alertCacheKey(eventId, player, marketKey, line, direction) {
        return `${eventId}|${player}|${marketKey}|${line}|${direction}`;
    }

    function loadAlertsForEvent(eventId) {
        const params = new URLSearchParams({
            action:   'statsight_prop_alert_get',
            nonce:    statsightAjax.nonce,
            event_id: eventId,
        });
        fetch(statsightAjax.url + '?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) return;
                json.data.forEach(function (a) {
                    const key = alertCacheKey(eventId, a.player, a.market_key, a.line, a.direction);
                    alertCache[key] = { id: a.id, target_odds: parseInt(a.target_odds, 10) };
                });
                document.querySelectorAll(`.alert-btn[data-event-id="${CSS.escape(eventId)}"]`).forEach(stampAlertBtn);
            })
            .catch(() => {});
    }

    function stampAlertBtn(btn) {
        const eventId   = btn.dataset.eventId;
        const player    = btn.closest('tr')?.dataset.player || btn.dataset.player;
        const marketKey = btn.closest('tr')?.dataset.market || btn.dataset.market;

        let hasAlert = false;
        let isFilled = false;

        // Search the entire alertCache for any entry matching this event+player+market.
        // isFilled = the current stepper line matches the line the alert was saved on.
        const currentLine = getAlertLine(btn);
        const prefix = `${eventId}|${player}|${marketKey}|`;
        for (const [key, entry] of Object.entries(alertCache)) {
            if (!key.startsWith(prefix)) continue;
            hasAlert = true;
            // key format: eventId|player|market|line|direction
            const savedLine = key.split('|')[3];
            if (currentLine !== null && savedLine === currentLine) isFilled = true;
            break;
        }

        btn.classList.toggle('alert-btn--active', hasAlert);
        btn.classList.toggle('alert-btn--filled', isFilled);
    }

    // Returns the current line for an alert button — prefers the live stepper
    // value if one exists, falls back to the button's own data-line attribute.
    function getAlertLine(btn) {
        const row = btn.closest('tr');
        if (row) {
            const stepperVal = row.querySelector('.line-stepper__val');
            if (stepperVal) return stepperVal.textContent.trim();
        }
        return btn.dataset.line ?? null;
    }

    // Legacy helper used by the popover context builder.
    function getCurrentLine(row) {
        if (!row) return null;
        const stepperVal = row.querySelector('.line-stepper__val');
        if (stepperVal) return stepperVal.textContent.trim();
        const alertBtn = row.querySelector('.alert-btn');
        return alertBtn?.dataset.line ?? null;
    }

    // ── Alert Popover ──────────────────────────────────────────────────────
    const alertPopover   = document.getElementById('alert-popover');
    const alertPlayer    = alertPopover.querySelector('.alert-popover__player');
    const alertDirection = document.getElementById('alert-direction');
    const alertOddsInput = document.getElementById('alert-odds');
    const alertSaveBtn   = document.getElementById('alert-popover-save');
    const alertDeleteBtn = document.getElementById('alert-popover-delete');

    let _alertContext = null; // { btn, eventId, player, marketKey, line, matchup, sport, marketLabel }

    function openAlertPopover(btn, context) {
        _alertContext = context;
        alertPlayer.textContent = `${context.player} — ${context.marketLabel} ${context.line}`;

        // Check if an active alert exists; if so pre-fill and show delete.
        const existingDir = ['over', 'under'].find(dir =>
            alertCacheKey(context.eventId, context.player, context.marketKey, context.line, dir) in alertCache
        );
        if (existingDir) {
            const existingEntry = alertCache[alertCacheKey(context.eventId, context.player, context.marketKey, context.line, existingDir)];
            alertDirection.value  = existingDir;
            alertOddsInput.value  = existingEntry.target_odds;
            alertSaveBtn.textContent = 'Update Alert';
            alertDeleteBtn.hidden = false;
        } else {
            alertDirection.value = 'over';
            alertOddsInput.value = 100;
            alertSaveBtn.textContent = 'Set Alert';
            alertDeleteBtn.hidden = true;
        }

        // Center the popover in the viewport.
        alertPopover.hidden = false;
        alertPopover.style.top  = '';
        alertPopover.style.left = '';
    }

    function closeAlertPopover() {
        alertPopover.hidden = true;
        _alertContext = null;
    }

    alertPopover.querySelector('.alert-popover__close').addEventListener('click', closeAlertPopover);

    document.addEventListener('click', function (e) {
        if (!alertPopover.hidden && !alertPopover.contains(e.target) && !e.target.closest('.alert-btn')) {
            closeAlertPopover();
        }
    });

    alertSaveBtn.addEventListener('click', function () {
        if (!_alertContext) return;
        const ctx         = _alertContext;
        const direction   = alertDirection.value;
        const targetOdds  = parseInt(alertOddsInput.value, 10);
        if (isNaN(targetOdds)) return;

        // Remove any existing alert for this prop+direction before saving new one.
        const existingKey = alertCacheKey(ctx.eventId, ctx.player, ctx.marketKey, ctx.line, direction);
        if (existingKey in alertCache) {
            fetch(statsightAjax.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_prop_alert_delete', nonce: statsightAjax.nonce, id: alertCache[existingKey].id }).toString(),
            });
            delete alertCache[existingKey];
        }

        fetch(statsightAjax.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action:       'statsight_prop_alert_set',
                nonce:        statsightAjax.nonce,
                event_id:     ctx.eventId,
                sport:        ctx.sport,
                player:       ctx.player,
                market_key:   ctx.marketKey,
                market_label: ctx.marketLabel,
                line:         ctx.line,
                direction:    direction,
                target_odds:  targetOdds,
                matchup:      ctx.matchup,
            }).toString(),
        })
            .then(r => r.json())
            .then(function (json) {
                if (json.success) {
                    alertCache[existingKey] = { id: json.data.id, target_odds: targetOdds };
                    stampAlertBtn(ctx.btn);
                }
            });

        closeAlertPopover();
    });

    alertDeleteBtn.addEventListener('click', function () {
        if (!_alertContext) return;
        const ctx = _alertContext;
        const direction = alertDirection.value;
        const key = alertCacheKey(ctx.eventId, ctx.player, ctx.marketKey, ctx.line, direction);
        const entry = alertCache[key];
        if (entry) {
            fetch(statsightAjax.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_prop_alert_delete', nonce: statsightAjax.nonce, id: entry.id }).toString(),
            });
            delete alertCache[key];
        }
        stampAlertBtn(ctx.btn);
        closeAlertPopover();
    });


    // Format a line key for display — strips trailing ".0" so "1.0" shows as "1".
    const fmtLine = (k) => k === 'yn' ? 'Yes' : String(k).replace(/\.0$/, '');

    // Normalise team names for fuzzy matching between ESPN and The Odds API.
    // ESPN uses short forms like "LA Clippers"; Odds API uses "Los Angeles Clippers".
    const normTeamName = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/&/g, 'and')
        .replace(/[^a-z0-9 ]/g, '')
        .replace(/\blos angeles\b/g, 'la')
        .replace(/\bnew york\b/g,    'ny')
        .replace(/\bnew orleans\b/g, 'no')
        .replace(/\bgolden state\b/g,'gs')
        .replace(/\bsan antonio\b/g, 'sa')
        .replace(/\boklahoma city\b/g, 'okc')
        .replace(/\s+/g, ' ')
        .trim();
    const teamNameMatches = (a, b) => {
        const na = normTeamName(a), nb = normTeamName(b);
        return na === nb || na.includes(nb) || nb.includes(na);
    };

    // Keyed by eventId. Stores setInterval IDs for live odds polling.
    const liveOddsPollers = {};

    /**
     * Given the history array for one (market, player, line, book) combo,
     * return { direction: 'up'|'down'|null, delta: number }.
     * Compares the second-to-last snapshot's over_odds to the latest.
     */
    function calcTrend(snapshots) {
        if (!snapshots || snapshots.length < 2) return { direction: null, delta: 0 };
        const prev = snapshots[snapshots.length - 2].over;
        const curr = snapshots[snapshots.length - 1].over;
        if (prev === null || curr === null) return { direction: null, delta: 0 };
        const delta = curr - prev;
        if (delta > 0) return { direction: 'up',   delta };
        if (delta < 0) return { direction: 'down', delta };
        return { direction: null, delta: 0 };
    }

    /**
     * Build a tooltip string showing the last few odds snapshots.
     * e.g. "-115 → -110 → -105"
     */
    function buildHistoryTooltip(snapshots) {
        if (!snapshots || snapshots.length === 0) return '';
        const values = snapshots
            .slice(-5) // last 5 readings
            .map(s => s.over !== null ? fmtOdds(s.over) : '—');
        return values.join(' → ');
    }

    // ── Events List ────────────────────────────────────────────────────────

    /** "Tonight 7:10 PM", "Tomorrow 1:00 PM", "Sat 1:00 PM" (Eastern), for game chips and the game header. */
    function chipWhen(iso) {
        if (!iso) return 'TBD';
        const d    = new Date(iso);
        const et   = x => x.toLocaleDateString('en-CA', { timeZone: 'America/New_York' });
        const now  = new Date();
        const tmrw = new Date(now.getTime() + 864e5);
        const time = formatTime(iso);
        if (et(d) === et(now)) return (d.getHours() >= 17 ? 'Tonight ' : 'Today ') + time;
        if (et(d) === et(tmrw)) return 'Tomorrow ' + time;
        return d.toLocaleDateString('en-US', { weekday: 'short', timeZone: 'America/New_York' }) + ' ' + time;
    }

    /** Team nickname for the narrow chips ("Knicks"); soccer clubs keep their name without FC / CF. */
    const TWO_WORD_NICKNAMES = ['Trail Blazers', 'Red Sox', 'White Sox', 'Blue Jays', 'Maple Leafs', 'Golden Knights', 'Red Wings', 'Blue Jackets', 'Crimson Tide', 'Fighting Irish', 'Tar Heels', 'Blue Devils', 'Golden Bears', 'Sun Devils', 'Red Raiders', 'Nittany Lions', 'Golden Gophers', 'Yellow Jackets', 'Scarlet Knights', 'Horned Frogs', 'Mean Green', 'Green Wave', 'Golden Eagles', 'Red Storm', 'Demon Deacons', 'Fighting Illini', 'Rainbow Warriors', 'Black Knights', 'Wolf Pack'];
    function shortTeam(name, sportKey) {
        if (!name) return '';
        if (sportKey.startsWith('soccer_') || sportKey.startsWith('mma') || sportKey.startsWith('golf_')) return name.replace(/\s+(FC|CF|SC)$/i, '');
        const two = TWO_WORD_NICKNAMES.find(n => name.endsWith(' ' + n));
        return two || name.split(' ').slice(-1)[0];
    }

    // The game strip fades at whichever edge has more to scroll to: the right at the start, both in the middle, the
    // left at the end, none when every game fits. Re-checked on resize and when a hidden sport tab is shown.
    function stripFades(el) {
        if (!el) return;
        const update = () => {
            el.classList.toggle('fade-l', el.scrollLeft > 2);
            el.classList.toggle('fade-r', el.scrollLeft + el.clientWidth < el.scrollWidth - 2);
        };
        el.addEventListener('scroll', update, { passive: true });
        if (window.ResizeObserver) new ResizeObserver(update).observe(el);
        update();
    }

    function renderEvents(container, sportKey, data) {
        const totalGames = (data.days || []).reduce((n, d) => n + (d.events?.length ?? 0), 0);
        const tabBtn = document.querySelector(`.league-tab-btn[data-tab="${sportKey}"]`);

        if (!data.days || data.days.length === 0) {
            return;
        }

        // Reveal tab and stamp game count badge
        if (tabBtn) {
            tabBtn.hidden = false;
            if (!tabBtn.querySelector('.tab-game-count')) {
                const badge = document.createElement('span');
                badge.className   = 'tab-game-count';
                badge.textContent = totalGames;
                tabBtn.appendChild(badge);
            }
            // Activate this tab if none are active yet
            if (!document.querySelector('.league-tab-btn.is-active')) {
                activateTab(sportKey);
            }
        }

        // One chip per game: tip time (day name when not today), then away @ home. The chips keep the .game-row
        // class and data attributes, so live badges, logos, rest days, search and deep links still find them.
        const chips = data.days.flatMap(day => day.events || []).map(function (event) {
            const time = event.commence_time ? formatTime(event.commence_time) : 'TBD';
            return `
            <button class="game-row game-chip" type="button"
                data-event-id="${escHtml(event.id)}"
                data-sport="${escHtml(sportKey)}"
                data-home="${escHtml(event.home_team)}"
                data-away="${escHtml(event.away_team)}"
                data-time="${escHtml(time)}"
                data-commence="${escHtml(event.commence_time || '')}">
                <span class="game-chip__time col-time">${escHtml(chipWhen(event.commence_time))}</span>
                <span class="game-chip__teams">
                    <span class="game-chip__team col-player" data-team="away" data-name="${escHtml(event.away_team)}">${escHtml(shortTeam(event.away_team, sportKey))}</span>
                    <span class="game-chip__at">@</span>
                    <span class="game-chip__team col-player" data-team="home" data-name="${escHtml(event.home_team)}">${escHtml(shortTeam(event.home_team, sportKey))}</span>
                </span>
            </button>`;
        }).join('');

        container.innerHTML = `<div class="game-strip">${chips}</div>`;
        stripFades(container.querySelector('.game-strip'));

        // Attach click + keyboard handlers to each game row
        container.querySelectorAll('.game-row').forEach(function (row) {
            const open = () => {
                // Don't open props for games that have already ended.
                if (row.classList.contains('game-row--ended')) return;
                openGame(
                    row.dataset.sport,
                    row.dataset.eventId,
                    row.dataset.home,
                    row.dataset.away,
                    row.dataset.time
                );
            };
            row.addEventListener('click', open);
            row.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
            });
        });

        // Batch-fetch player names for all games so panel search works immediately
        prefetchRosterNames(container, sportKey, data);
    }

    /**
     * Fetch player names for all games in one request and stamp data-players
     * on each game row so the panel search can filter by player name.
     */
    function prefetchRosterNames(container, sportKey, data) {
        const games = (data.days || []).flatMap(d => d.events || []).map(e => ({
            event_id: e.id,
            home:     e.home_team,
            away:     e.away_team,
        }));

        if (games.length === 0) return;

        const params = new URLSearchParams({
            action: 'statsight_get_roster_names',
            nonce:  statsightAjax.nonce,
            sport:  sportKey,
            games:  JSON.stringify(games),
        });

        fetch(statsightAjax.url + '?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) return;
                const rosterMap = json.data; // { event_id: [playerName, ...] }
                container.querySelectorAll('.game-row').forEach(function (row) {
                    const players = rosterMap[row.dataset.eventId];
                    if (players && players.length > 0) {
                        row.dataset.players = players.join('||').toLowerCase();
                    }
                });
            })
            .catch(() => {});
    }

    /**
     * Stamp game rows with Live or Ended badges based on ESPN game statuses.
     * Called after renderEvents and after the live games fetch resolves.
     */
    function applyLiveBadges(container, games) {
        if (!games || games.length === 0) return;

        container.querySelectorAll('.game-row').forEach(function (row) {
            const home       = row.dataset.home || '';
            const away       = row.dataset.away || '';
            const commenceEt = row.dataset.commence
                ? new Date(row.dataset.commence).toLocaleDateString('en-CA', { timeZone: 'America/New_York' })
                : null;
            const match = games.find(g =>
                teamNameMatches(home, g.home) &&
                teamNameMatches(away, g.away) &&
                // Only match if ESPN's game date aligns with the row's commence date.
                // Prevents yesterday's final from greying out today's rematch.
                (!commenceEt || !g.date_et || g.date_et === commenceEt)
            );
            if (!match) return;

            const timeCell = row.querySelector('.col-time');
            if (!timeCell) return;

            const hasScore = match.home_score !== '' && match.away_score !== '';
            const scoreHtml = hasScore
                ? ` <span class="game-score">${escHtml(match.home_score)}–${escHtml(match.away_score)}</span>`
                : '';
            const periodHtml = match.period_label
                ? ` <span class="game-period">${escHtml(match.period_label)}</span>`
                : '';

            if (match.state === 'in') {
                timeCell.innerHTML = `<span class="live-badge">LIVE</span>${scoreHtml}${periodHtml}`;
                row.classList.add('game-row--live');
                row.classList.remove('game-row--ended');
            } else if (match.state === 'post') {
                timeCell.innerHTML = `<span class="ended-badge">FINAL</span>${scoreHtml}`;
                row.classList.add('game-row--ended');
                row.classList.remove('game-row--live');
            }
        });

        // Push ended games to the end of the strip / the bottom of each tbody.
        container.querySelectorAll('.game-strip, .props-table tbody').forEach(function (tbody) {
            const ended = [...tbody.querySelectorAll('.game-row--ended')];
            ended.forEach(row => tbody.appendChild(row));
        });
    }

    /**
     * Inject team logos into game row name cells.
     * logos is an object keyed by team displayName -> logo URL.
     *
     * ESPN uses short displayNames (e.g. "Celtics") while The Odds API uses full
     * names (e.g. "Boston Celtics"), so we do a loose match: check if either
     * string contains the other (case-insensitive).
     */
    function applyTeamLogos(container, logos) {
        if (!logos || Object.keys(logos).length === 0) return;

        const logoEntries = Object.entries(logos); // [[displayName, url], ...]

        /**
         * Find a logo URL for a given full team name by checking whether the
         * full name contains the ESPN displayName or vice versa.
         */
        const cityAbbrevMap = { 'los angeles': 'la', 'new york': 'ny', 'golden state': 'gs' };
        // Known mismatches between Odds API names and ESPN display names.
        const teamAliases = { 'los angeles fc': 'lafc', 'la fc': 'lafc', 'inter miami cf': 'inter miami', 'new york red bulls': 'red bull ny', 'cf montreal': 'cf montréal' };
        function normaliseName(name) {
            let n = name.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9 ]/g, '').replace(/\s+/g, ' ').trim();
            if (teamAliases[n]) return teamAliases[n];
            for (const [long, short] of Object.entries(cityAbbrevMap)) {
                n = n.replace(long, short);
            }
            return n;
        }

        function findLogoUrl(fullName) {
            // Exact match first
            if (logos[fullName]) return logos[fullName];
            const normFull = normaliseName(fullName);
            // Partial match: compare normalised names
            const entry = logoEntries.find(([key]) => {
                const normKey = normaliseName(key);
                return normFull === normKey || normFull.includes(normKey) || normKey.includes(normFull);
            });
            return entry ? entry[1] : null;
        }

        container.querySelectorAll('.game-row').forEach(function (row) {
            row.querySelectorAll('.col-player').forEach(function (cell) {
                if (cell.querySelector('.team-logo')) return; // already applied
                const name = cell.dataset.name || cell.textContent.trim();
                const url  = findLogoUrl(name);
                if (!url) return;
                const img = document.createElement('img');
                img.src       = url;
                img.alt       = '';
                img.className = 'team-logo';
                cell.insertBefore(img, cell.firstChild);
            });
        });
    }

    // Maps a market key to the primary ESPN boxscore stat label to display inline.
    // Short label shown after the live number on a player's row ("18 PTS").
    const LIVE_LABEL = {
        // Basketball (hockey points/assists use the same keys and labels)
        player_points: 'PTS', player_rebounds: 'REB', player_assists: 'AST', player_threes: '3PM',
        player_blocks: 'BLK', player_steals: 'STL', player_blocks_steals: 'BLK+STL', player_turnovers: 'TO',
        player_field_goals: 'FGM', player_frees_made: 'FTM', player_points_rebounds_assists: 'PRA',
        player_points_rebounds: 'P+R', player_points_assists: 'P+A', player_rebounds_assists: 'R+A',
        // Football
        player_pass_yds: 'PASS YDS', player_pass_tds: 'PASS TD', player_pass_attempts: 'ATT',
        player_pass_completions: 'CMP', player_pass_interceptions: 'INT', player_pass_longest_completion: 'LNG',
        player_rush_yds: 'RUSH YDS', player_rush_attempts: 'CAR', player_rush_tds: 'RUSH TD', player_rush_longest: 'LNG',
        player_reception_yds: 'REC YDS', player_receptions: 'REC', player_reception_tds: 'REC TD',
        player_reception_longest: 'LNG', player_tds_over: 'TD', player_sacks: 'SACKS', player_solo_tackles: 'SOLO',
        player_tackles_assists: 'TKL', player_defensive_interceptions: 'INT',
        // Baseball
        batter_hits: 'H', batter_total_bases: 'TB', batter_home_runs: 'HR', batter_singles: '1B',
        batter_doubles: '2B', batter_rbis: 'RBI', batter_runs_scored: 'R', batter_hits_runs_rbis: 'H+R+RBI',
        batter_walks: 'BB', batter_strikeouts: 'K', batter_stolen_bases: 'SB', pitcher_strikeouts: 'K',
        pitcher_hits_allowed: 'H', pitcher_walks: 'BB', pitcher_earned_runs: 'ER', pitcher_outs: 'OUTS',
        // Hockey
        player_goals: 'G', player_shots_on_goal: 'SOG', player_total_saves: 'SV', player_power_play_points: 'PPP',
    };

    /**
     * Stamp player rows with their current live number from the ESPN boxscore.
     * boxscore = { "Player Name": { "PTS": "22", ..., "_v": { "player_points": 22, ... } }, ... }
     * '_v' is each market's number worked out on the server, so stats that share a label (NFL rushing and
     * receiving "YDS") and combos (PRA) come out right.
     */
    function applyLiveStats(detail, boxscore, sport = '') {
        // Same normalisation as the server's statsight_normalize_name(): accents, punctuation and suffixes
        // don't count, so "Nikola Jokić" matches "Nikola Jokic" and "Jabari Smith Jr." matches "Jabari Smith".
        const normName = (n) => String(n).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/-/g, ' ').replace(/[^a-z0-9 ]/gi, '')
            .replace(/\b(jr|sr|ii|iii|iv)\s*$/i, '').trim().toLowerCase();
        const byNorm = {};
        Object.keys(boxscore).forEach(k => { byNorm[normName(k)] = boxscore[k]; });
        const findStats = (playerName) => boxscore[playerName] || byNorm[normName(playerName)] || null;

        detail.querySelectorAll('tr[data-player]').forEach(function (row) {
            const marketKey = (row.dataset.market || '').replace(/_alternate$/, '');
            const value     = findStats(row.dataset.player)?._v?.[marketKey];
            const label     = LIVE_LABEL[marketKey];
            if (typeof value !== 'number' || !label) return;

            const playerCell = row.querySelector('.col-player');
            if (!playerCell || playerCell.querySelector('.live-stat')) return;

            const chip = document.createElement('span');
            chip.className   = 'live-stat';
            chip.textContent = `${value} ${label}`;
            chip.title       = 'Current game stat';
            // Order: name → live stat → hit rate (on the sub-line in the By Game table)
            const sub     = playerCell.querySelector('.pp-sub');
            const hitChip = playerCell.querySelector('.hit-rate-chip');
            if (sub) sub.insertBefore(chip, sub.firstChild);
            else hitChip ? playerCell.insertBefore(chip, hitChip) : playerCell.appendChild(chip);
        });
    }

    /**
     * Fire per-game rest day requests and inject B2B / rest indicators
     * into the time cell of each game row.
     */
    function applyRestDays(container, sportKey) {
        if (sportKey.startsWith('soccer_') || sportKey.startsWith('golf_')) return;

        const injectTag = (cell, html) => {
            if (!cell || !html) return;
            cell.insertAdjacentHTML('beforeend', html);
            const tag = cell.lastElementChild;
            if (tag) {
                tag.classList.add('chip-fade-in');
                tag.addEventListener('animationend', () => tag.classList.remove('chip-fade-in'), { once: true });
            }
        };

        const makeTag = (restData) => {
            if (!restData || restData.days_rest === null) return '';
            const days = restData.days_rest;
            if (days <= 1) return `<span class="rest-tag rest-tag--b2b" title="Back-to-back">B2B</span>`;
            if (days <= 3) return `<span class="rest-tag rest-tag--short" title="${days} days rest">${days}d rest</span>`;
            return '';
        };

        const applyResult = (row, hRest, aRest) => {
            row.dataset.restHome = JSON.stringify(hRest);
            row.dataset.restAway = JSON.stringify(aRest);
            const gameDetail = document.querySelector(`.game-detail[data-event-id="${CSS.escape(row.dataset.eventId || '')}"]`);
            if (gameDetail) {
                gameDetail.dataset.restHome = JSON.stringify(hRest);
                gameDetail.dataset.restAway = JSON.stringify(aRest);
            }
            const homeTag = makeTag(hRest);
            const awayTag = makeTag(aRest);
            if (!homeTag && !awayTag) return;
            const cells = row.querySelectorAll('.col-player');
            injectTag(row.querySelector('[data-team="home"]') ?? cells[0], homeTag);
            injectTag(row.querySelector('[data-team="away"]') ?? cells[1], awayTag);
        };

        const games = [];
        const rowMap = {};
        container.querySelectorAll('.game-row').forEach(function (row) {
            const home     = row.dataset.home || '';
            const away     = row.dataset.away || '';
            const gameTime = row.dataset.commence || '';
            const eventId  = row.dataset.eventId || '';
            if (!home || !away || !gameTime || !eventId) return;
            games.push({ event_id: eventId, sport: sportKey, home, away, game_time: gameTime });
            rowMap[eventId] = row;
        });

        if (!games.length) return;

        const body = new URLSearchParams({
            action: 'statsight_get_rest_days_batch',
            nonce:  statsightAjax.nonce,
            games:  JSON.stringify(games),
        });

        fetch(statsightAjax.url, { method: 'POST', body })
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) return;
                Object.entries(json.data).forEach(function ([eventId, data]) {
                    const row = rowMap[eventId];
                    if (!row || !data || !data.home) return;
                    applyResult(row, data.home, data.away);
                });
            })
            .catch(() => {}); // non-critical — fail silently
    }

    function loadEvents(sportKey) {
        const panel     = document.getElementById('panel-' + sportKey);
        const container = panel ? panel.querySelector('.panel-events') : null;
        if (!container || container.dataset.loaded === 'true') return;

        const liveParams = new URLSearchParams({
            action: 'statsight_get_live_games',
            nonce:  statsightAjax.nonce,
            sport:  sportKey,
        });

        const liveReq = fetch(statsightAjax.url + '?' + liveParams.toString())
            .then(r => r.json())
            .catch(() => ({ success: false }));

        // Use prefetched data if available, otherwise fetch fresh
        const prefetched = container.dataset.prefetched ? JSON.parse(container.dataset.prefetched) : null;
        const eventsReq  = prefetched
            ? Promise.resolve({ success: true, data: prefetched })
            : fetch(statsightAjax.url + '?' + new URLSearchParams({
                action: 'statsight_get_events',
                nonce:  statsightAjax.nonce,
                sport:  sportKey,
              }).toString()).then(r => r.json());

        Promise.all([eventsReq, liveReq])
            .then(function ([eventsJson, liveJson]) {
                if (eventsJson.success) {
                    renderEvents(container, sportKey, eventsJson.data);
                    if (liveJson.success) {
                        const liveGames = liveJson.data.live ?? [];
                        liveGamesCache[sportKey] = liveGames;
                        applyLiveBadges(container, liveGames);
                        applyTeamLogos(container,  liveJson.data.logos ?? {});
                    }
                    applyRestDays(container, sportKey);
                    autoOpenGame(panel);
                    // Background arb count — updates badge on load and every 60s.
                    if (statsightAjax.plan === 'sharp') {
                        prefetchArbCount(panel, sportKey);
                        setInterval(function () {
                            if (!document.hidden) prefetchArbCount(panel, sportKey);
                        }, 60 * 1000);
                    }
                }
                container.dataset.loaded = 'true';
            })
            .catch(function () {
                container.dataset.loaded = 'true';
            });
    }

    /** Open a game when a sport's strip first shows: the first live one, else the first that hasn't ended. */
    function autoOpenGame(panel) {
        if (!panel || panel.querySelector('.game-detail')) return;
        const chips = [...panel.querySelectorAll('.game-chip')];
        const pick  = chips.find(c => c.classList.contains('game-row--live')) || chips.find(c => !c.classList.contains('game-row--ended'));
        pick?.click();
    }

    function prefetchArbCount(panel, sportKey) {
        const arbBtn = panel?.querySelector('.panel-view-btn[data-view="arb"]');
        if (!arbBtn) return;
        fetch(`${statsightAjax.url}?${new URLSearchParams({ action: 'statsight_get_all_props', nonce: statsightAjax.nonce, sport: sportKey })}`)
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) return;
                const allProps = json.data;
                let count = 0;
                Object.entries(allProps).forEach(function ([eventId, eventData]) {
                    if (isEventEnded(sportKey, eventId)) return;
                    const books          = eventData.books || {};
                    const allBkList      = Object.keys(books);
                    const activeBooks    = statsightAjax.activeBooks;
                    const filteredBkList = activeBooks ? allBkList.filter(bk => activeBooks.includes(bk)) : allBkList;
                    const bkList         = filteredBkList.length > 0 ? filteredBkList : allBkList;
                    Object.entries(eventData.markets || {}).forEach(function ([marketKey, byPlayer]) {
                        Object.entries(byPlayer).forEach(function ([player, byLine]) {
                            Object.entries(byLine).forEach(function ([lineVal, bkData]) {
                                let bestOverOdds = null, bestOverScore = -Infinity;
                                let bestUnderOdds = null, bestUnderScore = -Infinity;
                                bkList.forEach(function (bk) {
                                    const entry = bkData[bk];
                                    if (!entry) return;
                                    if (entry.over != null) {
                                        const s = oddsScore(entry.over);
                                        if (s > bestOverScore)  { bestOverScore  = s; bestOverOdds  = entry.over; }
                                    }
                                    if (entry.under != null) {
                                        const s = oddsScore(entry.under);
                                        if (s > bestUnderScore) { bestUnderScore = s; bestUnderOdds = entry.under; }
                                    }
                                });
                                if (bestOverOdds === null || bestUnderOdds === null) return;
                                const overImpl  = americanToImplied(bestOverOdds);
                                const underImpl = americanToImplied(bestUnderOdds);
                                if (overImpl + underImpl < 1 && overImpl >= 0.05 && underImpl >= 0.05) count++;
                            });
                        });
                    });
                });
                arbBtn.querySelector('.arb-count-badge')?.remove();
                const badge = document.createElement('span');
                badge.className   = 'arb-count-badge' + (count === 0 ? ' arb-count-badge--empty' : '');
                badge.textContent = count;
                arbBtn.appendChild(badge);
            })
            .catch(() => {});
    }

    // ── Game Detail / Props View ───────────────────────────────────────────

    /**
     * Open the props overlay for a specific game.
     */
    function openGame(sportKey, eventId, home, away, time) {
        const panel     = document.getElementById('panel-' + sportKey);
        const eventsEl  = panel.querySelector('.panel-events');

        // Look up live score for this game — match on date too to avoid
        // confusing yesterday's final with today's rematch.
        const commenceEt = row => row.dataset?.commence
            ? new Date(row.dataset.commence).toLocaleDateString('en-CA', { timeZone: 'America/New_York' })
            : null;
        const gameRow    = document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`);
        const gameDate   = gameRow ? new Date(gameRow.dataset.commence || '').toLocaleDateString('en-CA', { timeZone: 'America/New_York' }) : null;
        const liveMatch = (liveGamesCache[sportKey] ?? []).find(g =>
            teamNameMatches(home, g.home) &&
            teamNameMatches(away, g.away) &&
            (!gameDate || !g.date_et || g.date_et === gameDate)
        );
        let scoreHtml = '';
        let blowoutHtml = '';
        if (liveMatch && liveMatch.home_score !== '' && liveMatch.away_score !== '') {
            const badge = liveMatch.state === 'in'
                ? `<span class="live-badge">LIVE</span>`
                : `<span class="ended-badge">FINAL</span>`;
            const period = liveMatch.period_label
                ? `<span class="game-detail__score-period">${escHtml(liveMatch.period_label)}</span>`
                : '';
            scoreHtml = `
                <div class="game-detail__score">
                    ${badge}
                    <span class="game-detail__score-line">
                        ${escHtml(home)} <strong>${escHtml(liveMatch.home_score)}</strong>
                        <span class="game-detail__score-sep">–</span>
                        <strong>${escHtml(liveMatch.away_score)}</strong> ${escHtml(away)}
                    </span>
                    ${period}
                </div>`;

            if (liveMatch.state === 'in') {
                const margin = Math.abs(parseInt(liveMatch.home_score, 10) - parseInt(liveMatch.away_score, 10));
                if (margin >= 15) {
                    blowoutHtml = `<p class="blowout-notice">&#9888; This game has a ${margin}-point margin — key players may rest in the 4th quarter, which could impact stats.</p>`;
                } else if (liveMatch.period >= 4 && margin <= 5 && sportKey.includes('basketball')) {
                    blowoutHtml = `<p class="blowout-notice blowout-notice--crunch">&#128248; Q4 crunch time — intentional fouling may inflate points and FTA for key players, and suppress assists and blocks.</p>`;
                }
            }
        }

        // One game open at a time: close the current one (and its odds poller) and mark this chip.
        panel.querySelectorAll('.game-detail').forEach(function (old) {
            const oldId = old.dataset.eventId;
            if (liveOddsPollers[oldId]) { clearTimeout(liveOddsPollers[oldId]); delete liveOddsPollers[oldId]; }
            old.remove();
        });
        panel.querySelectorAll('.game-chip').forEach(c => c.classList.toggle('is-selected', c.dataset.eventId === eventId));

        const detail = document.createElement('div');
        detail.className = 'game-detail';
        detail.dataset.home      = home;
        detail.dataset.away      = away;
        detail.dataset.eventId   = eventId;
        detail.dataset.sportKey  = sportKey;
        // Copy rest days from game-row if already fetched (applyRestDays fires at load time).
        const gameRowEl = document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`);
        if (gameRowEl?.dataset.restHome) detail.dataset.restHome = gameRowEl.dataset.restHome;
        if (gameRowEl?.dataset.restAway) detail.dataset.restAway = gameRowEl.dataset.restAway;
        const when = gameRow?.dataset.commence ? chipWhen(gameRow.dataset.commence) : (time || '');
        detail.innerHTML = `
            <div class="game-head">
                <div class="game-head__text">
                    <h2 class="game-head__title">${escHtml(away)} <span class="game-head__at">@</span> ${escHtml(home)}</h2>
                    <p class="game-head__sub"><span>${escHtml(when)}</span><span class="game-head__count"></span></p>
                </div>
                <div class="game-head__ai"></div>
            </div>
            ${scoreHtml}
            ${blowoutHtml}
            <div class="game-detail__cat-tabs" hidden>
            </div>
            <div class="game-detail__controls" hidden>
                <div class="pm-chips" role="tablist" aria-label="Market"></div>
                <div class="pm-tools">
                    <div class="pm-side" role="tablist" aria-label="Side">
                        <button class="pm-side__btn is-on" data-side="over" role="tab" aria-selected="true">Over</button>
                        <button class="pm-side__btn" data-side="under" role="tab" aria-selected="false">Under</button>
                    </div>
                    <input class="game-detail__search" type="search" placeholder="Search player" aria-label="Search players">
                    <label class="pm-sort">Sort
                        <select class="game-detail__sort" id="props-sort-${escHtml(eventId)}" aria-label="Sort players">
                            <option value="ev">Best EV</option>
                            <option value="best_odds">Best odds</option>
                            <option value="edge">Biggest edge</option>
                            <option value="hit_rate">Hit rate</option>
                            <option value="default">Default order</option>
                        </select>
                    </label>
                </div>
            </div>
            <div class="game-detail__body">
                <div class="empty-state empty-state--loading"><p class="empty-state__title">Loading&hellip;</p></div>
            </div>
            <p class="pt-foot" hidden><span>Best price per row highlighted · EV vs. no-vig market consensus · Odds refresh every minute in-game, every 10 min before</span><span class="pt-foot__books"></span></p>`;

        eventsEl.after(detail);

        loadProps(sportKey, eventId, detail, home, away, gameDate);
    }

    /**
     * Fetch props, history, and rosters in parallel for an event, then render.
     */
    function loadProps(sportKey, eventId, detail, home, away, gameDate = null) {
        const propsParams = new URLSearchParams({
            action:   'statsight_get_props',
            nonce:    statsightAjax.nonce,
            sport:    sportKey,
            event_id: eventId,
        });


        const rosterParams = new URLSearchParams({
            action: 'statsight_get_rosters',
            nonce:  statsightAjax.nonce,
            sport:  sportKey,
            home:   home,
            away:   away,
        });

        const defenseParams = new URLSearchParams({
            action: 'statsight_get_defense_rankings',
            nonce:  statsightAjax.nonce,
            sport:  sportKey,
        });

        const isLive = !!(liveGamesCache[sportKey] ?? []).find(g =>
            teamNameMatches(home, g.home) &&
            teamNameMatches(away, g.away) &&
            (!gameDate || !g.date_et || g.date_et === gameDate) &&
            (g.state === 'in' || g.state === 'post')
        );

        const boxscoreParams = new URLSearchParams({
            action: 'statsight_get_live_boxscore',
            nonce:  statsightAjax.nonce,
            sport:  sportKey,
            home,
            away,
        });

        // Props: always re-fetch for live games so odds stay fresh; use cache otherwise.
        const propsReq = (isLive || !propsCache[eventId])
            ? fetch(statsightAjax.url + '?' + propsParams.toString()).then(r => r.json())
            : Promise.resolve(propsCache[eventId]);

        const rosterReq = rosterCache[eventId]
            ? Promise.resolve(rosterCache[eventId])
            : fetch(statsightAjax.url + '?' + rosterParams.toString())
                .then(r => r.json())
                .catch(() => ({ success: false }));

        // MMA has no team defense rankings — skip the request entirely.
        const defenseReq = sportKey === 'mma_mixed_martial_arts'
            ? Promise.resolve({ success: false })
            : defenseCache[sportKey]
                ? Promise.resolve(defenseCache[sportKey])
                : fetch(statsightAjax.url + '?' + defenseParams.toString())
                    .then(r => r.json())
                    .catch(() => ({ success: false }));

        const boxscoreReq = isLive
            ? fetch(statsightAjax.url + '?' + boxscoreParams.toString()).then(r => r.json()).catch(() => ({ success: false }))
            : Promise.resolve({ success: false });

        Promise.all([propsReq, rosterReq, defenseReq, boxscoreReq])
            .then(function ([propsJson, rosterJson, defenseJson, boxscoreJson]) {
                if (!propsJson.success) {
                    renderError(detail.querySelector('.game-detail__body'), propsJson.data?.message || 'Unknown error.');
                    return;
                }
                // Populate caches for subsequent panel opens.
                if (propsJson.success) propsCache[eventId] = propsJson;
                const rosters = rosterJson.success ? rosterJson.data : null;
                const defense = defenseJson.success ? defenseJson.data : null;
                if (rosters) rosterCache[eventId]     = rosterJson;
                if (defense) defenseCache[sportKey]   = defenseJson;
                const boxscore  = boxscoreJson.success  ? boxscoreJson.data : null;
                // Store defense rankings and team names on the detail element for player modal access
                detail.dataset.home    = home;
                detail.dataset.away    = away;
                detail.dataset.defense = defense ? JSON.stringify(defense) : '';
                detail.dataset.rosters = rosters ? JSON.stringify(rosters) : '';
                renderProps(detail, propsJson.data, eventId, rosters);
                if (boxscore) applyLiveStats(detail, boxscore, sportKey);
                wirePropsSort(detail);
                wireGameDetailSearch(detail);
                wireMarketControls(detail, propsJson.data);
                prefetchHitRates(detail, sportKey, eventId, home, away);
                if (statsightAjax.plan !== 'free') loadAlertsForEvent(eventId);
                loadConsensusForEvent(eventId);
                const liveGame = (liveGamesCache[sportKey] ?? []).find(g =>
                    teamNameMatches(home, g.home) && teamNameMatches(away, g.away) &&
                    (!gameDate || !g.date_et || g.date_et === gameDate)
                ) ?? null;
                injectPollCard(detail, sportKey, eventId, propsJson.data);
                injectAiCard(detail, sportKey, eventId, home, away, propsJson.data, liveGame);
                detail.querySelector('.game-detail__cat-tabs').hidden = false;
                detail.querySelector('.game-detail__controls').hidden = false;

            })
            .catch(function (err) {
                renderError(detail.querySelector('.game-detail__body'), err.message || 'Request failed.');
            });

        // Always start polling when a game detail opens — the interval checks
        // live state internally and stops itself once the game ends.
        startLiveOddsPolling(sportKey, eventId, detail, home, away, gameDate);
    }

    function startLiveOddsPolling(sportKey, eventId, detail, home, away, gameDate = null) {
        // Clear any existing poller for this event.
        if (liveOddsPollers[eventId]) {
            clearTimeout(liveOddsPollers[eventId]);
        }

        function schedulePoll() {
            const gameState = (liveGamesCache[sportKey] ?? []).find(g =>
                teamNameMatches(home, g.home) &&
                teamNameMatches(away, g.away) &&
                (!gameDate || !g.date_et || g.date_et === gameDate)
            )?.state;
            // 30s when live, 60s pre-game
            const interval = gameState === 'in' ? 30 * 1000 : 60 * 1000;
            liveOddsPollers[eventId] = setTimeout(poll, interval);
        }

        function poll() {
            // Stop polling if the detail has been removed from the DOM.
            if (!detail.isConnected) {
                delete liveOddsPollers[eventId];
                return;
            }

            // Stop polling once the game is no longer live.
            // Include date guard so a yesterday rematch doesn't trigger game-over.
            const gameState = (liveGamesCache[sportKey] ?? []).find(g =>
                teamNameMatches(home, g.home) &&
                teamNameMatches(away, g.away) &&
                (!gameDate || !g.date_et || g.date_et === gameDate)
            )?.state;
            if (gameState && gameState !== 'in') {
                delete liveOddsPollers[eventId];
                // Replace props with a game-over notice.
                const bodyEl = detail.querySelector('.game-detail__body');
                if (bodyEl) {
                    bodyEl.innerHTML = `
                        <div class="empty-state">
                            <div class="empty-state__icon">&#x1F3C1;</div>
                            <p class="empty-state__title">Game Over</p>
                            <p class="empty-state__desc">This game has ended. Props are no longer available to bet.</p>
                        </div>`;
                }
                return;
            }

            // Pause when the tab is backgrounded.
            if (document.visibilityState !== 'visible') return;

            const params = new URLSearchParams({
                action:    'statsight_get_props',
                nonce:     statsightAjax.nonce,
                sport:     sportKey,
                event_id:  eventId,
                live_poll: '1',
            });

            fetch(statsightAjax.url + '?' + params.toString())
                .then(r => r.json())
                .then(function (json) {
                    if (!json.success) return;

                    // Re-seed all odds cells with fresh data without re-rendering the full table.
                    const { props, default_lines } = json.data;
                    detail.querySelectorAll('tr[data-player][data-market]').forEach(function (row) {
                        const marketKey = row.dataset.market;
                        const player    = row.dataset.player;
                        const playerData = props[marketKey]?.[player];
                        if (!playerData) return;

                        // Yes/no rows (anytime TD, first basket…) have no stepper; update their cells directly.
                        if (row.dataset.yn) {
                            refreshYesNoRow(row, playerData.yn ?? {});
                            return;
                        }

                        const stepper   = row.querySelector('.line-stepper');
                        const freeTd    = stepper ? null : row.querySelector('td.col-line-stepper[data-lines]');
                        const dataSource = stepper ?? freeTd;
                        if (!dataSource) return;

                        // Update the data attributes with the fresh line map, keeping the same shape as at
                        // render: priced numeric lines only (a stray 'yn' key would become a stepper stop),
                        // unless this row is itself the yes/no line.
                        // Write raw JSON — dataset setter doesn't need &quot; encoding.
                        const curVal = dataSource.querySelector('.line-stepper__val')?.textContent.trim();
                        const fresh  = curVal === 'yn' ? playerData : Object.fromEntries(
                            Object.entries(playerData)
                                .filter(([k, bks]) => k !== 'yn' && Object.values(bks).some(o => o?.over != null))
                                .sort(([a], [b]) => parseFloat(a) - parseFloat(b))
                        );
                        dataSource.dataset.lines = JSON.stringify(fresh);

                        // Update the default line if it changed.
                        const newDefault = default_lines[marketKey]?.[player];
                        if (newDefault) {
                            const valEl = dataSource.querySelector('.line-stepper__val');
                            if (valEl && !row.dataset.userAdjusted) {
                                valEl.textContent = newDefault;
                            }
                        }

                        refreshPlayerRow(row);
                    });

                    // Notify renderProps closure so lazy tabs use fresh data.
                    detail.dispatchEvent(new CustomEvent('statsight:props-updated', { detail: { props } }));

                    // Update the "last updated" stale notice if present.
                    const staleNotice = detail.querySelector('.stale-notice');
                    if (staleNotice) staleNotice.remove();
                })
                .catch(() => {}); // Non-critical — fail silently.

            // Also refresh the live score display from ESPN.
            const liveParams = new URLSearchParams({
                action: 'statsight_get_live_games',
                nonce:  statsightAjax.nonce,
                sport:  sportKey,
            });
            fetch(statsightAjax.url + '?' + liveParams.toString())
                .then(r => r.json())
                .then(function (json) {
                    if (!json.success) return;
                    const liveGames = json.data.live ?? [];
                    liveGamesCache[sportKey] = liveGames;

                    const match = liveGames.find(g =>
                        (home.toLowerCase().includes(g.home?.toLowerCase()) || g.home?.toLowerCase().includes(home.toLowerCase())) &&
                        (away.toLowerCase().includes(g.away?.toLowerCase()) || g.away?.toLowerCase().includes(away.toLowerCase()))
                    );
                    if (!match || match.home_score === '') return;

                    const scoreEl = detail.querySelector('.game-detail__score');
                    if (!scoreEl) return;

                    const badge  = match.state === 'in'
                        ? `<span class="live-badge">LIVE</span>`
                        : `<span class="ended-badge">FINAL</span>`;
                    const period = match.period_label
                        ? `<span class="game-detail__score-period">${escHtml(match.period_label)}</span>`
                        : '';
                    scoreEl.innerHTML = `
                        ${badge}
                        <span class="game-detail__score-line">
                            ${escHtml(home)} <strong>${escHtml(match.home_score)}</strong>
                            <span class="game-detail__score-sep">–</span>
                            <strong>${escHtml(match.away_score)}</strong> ${escHtml(away)}
                        </span>
                        ${period}`;

                    // Update blowout/crunch notice.
                    const existingNotice = detail.querySelector('.blowout-notice');
                    if (existingNotice) existingNotice.remove();
                    if (match.state === 'in') {
                        const margin = Math.abs(parseInt(match.home_score, 10) - parseInt(match.away_score, 10));
                        const scoreDiv = detail.querySelector('.game-detail__score');
                        if (margin >= 15) {
                            scoreDiv.insertAdjacentHTML('afterend', `<p class="blowout-notice">&#9888; This game has a ${margin}-point margin — key players may rest in the 4th quarter, which could impact stats.</p>`);
                        } else if (match.period >= 4 && margin <= 5 && detail.dataset.sportKey?.includes('basketball')) {
                            scoreDiv.insertAdjacentHTML('afterend', `<p class="blowout-notice blowout-notice--crunch">&#128248; Q4 crunch time — intentional fouling may inflate points and FTA for key players, and suppress assists and blocks.</p>`);
                        }
                    }
                })
                .catch(() => {});

            // Refresh live stat chips (PTS, REB, etc.) from the ESPN boxscore.
            const boxscoreParams = new URLSearchParams({
                action: 'statsight_get_live_boxscore',
                nonce:  statsightAjax.nonce,
                sport:  sportKey,
                home,
                away,
            });
            fetch(statsightAjax.url + '?' + boxscoreParams.toString())
                .then(r => r.json())
                .then(function (json) {
                    if (!json.success || !json.data) return;
                    // Remove existing live-stat chips so they get re-stamped fresh.
                    detail.querySelectorAll('.live-stat').forEach(el => el.remove());
                    applyLiveStats(detail, json.data, sportKey);
                })
                .catch(() => {});

            schedulePoll();
        }

        schedulePoll();
    }

    /**
     * Render the category sub-tabs and props tables into the detail view.
     */
    function renderProps(detail, data, eventId, rosters) {
        const { categories, market_labels, books, default_lines } = data;
        let props = data.props; // mutable ref so live polls can update lazy tabs

        // Filter displayed book columns by user preference; edge/EV still uses all books.
        const activeBooks = statsightAjax.activeBooks; // null = all, array = filtered
        const allBookKeys = Object.keys(books);
        const bookKeys    = activeBooks
            ? allBookKeys.filter(bk => activeBooks.includes(bk))
            : allBookKeys;
        // Always fall back to all books if the filter would leave zero columns.
        const effectiveBookKeys = bookKeys.length > 0 ? bookKeys : allBookKeys;
        const catTabsEl  = detail.querySelector('.game-detail__cat-tabs');
        const bodyEl     = detail.querySelector('.game-detail__body');
        detail.bookNames = books;                                   // the Best column's book names
        // Keep props current so lazy tabs render with the latest data.
        detail.addEventListener('statsight:props-updated', function (e) {
            props = e.detail.props;
        });

        // Filter to only categories that have at least one market with data
        const activeCats = Object.entries(categories).filter(function ([catKey, cat]) {
            return cat.markets.some(m => props[m] && Object.keys(props[m]).length > 0);
        });
        // Market → category tab, so a deep link with only ?market= can open the right tab.
        detail._catOf = {};
        activeCats.forEach(([catKey, cat]) => cat.markets.forEach(m => { detail._catOf[m] = catKey; }));

        if (activeCats.length === 0) {
            bodyEl.innerHTML = `
                <div class="empty-state">
                    <div class="empty-state__icon">&#x1F4CA;</div>
                    <p class="empty-state__title">No props available yet</p>
                    <p class="empty-state__desc">Books haven't posted lines for this game yet. Check back closer to tip-off.</p>
                </div>`;
            return;
        }

        // Show stale data notice if the payload came from the DB fallback
        const existingNotice = detail.querySelector('.stale-notice');
        if (existingNotice) existingNotice.remove();

        if (data.stale && data.last_updated) {
            const updatedAt  = new Date(data.last_updated + 'Z'); // stored as UTC
            const minutesAgo = Math.round((Date.now() - updatedAt.getTime()) / 60000);
            const timeLabel  = minutesAgo < 2 ? 'just now'
                : minutesAgo < 60 ? `${minutesAgo} minutes ago`
                : `${Math.round(minutesAgo / 60)} hours ago`;

            const notice = document.createElement('p');
            notice.className = 'stale-notice';
            notice.innerHTML = `&#9888; Live odds unavailable &mdash; showing cached data from <strong>${escHtml(timeLabel)}</strong>.`;
            detail.insertBefore(notice, catTabsEl);
        }

        // Build category tab buttons — cat-tabs stays hidden until after
        // injectPollCard and injectAiCard run (called by the caller).
        catTabsEl.innerHTML = activeCats.map(function ([catKey, cat], i) {
            return `<button class="cat-tab-btn${i === 0 ? ' is-active' : ''}" data-cat="${escHtml(catKey)}">${escHtml(cat.label)}</button>`;
        }).join('');

        // Render only the first tab panel immediately; mark others as lazy.
        bodyEl.innerHTML = activeCats.map(function ([catKey, cat], i) {
            if (i === 0) {
                return `<div class="cat-panel is-active" data-cat="${escHtml(catKey)}">
                    ${renderCatPanel(cat, props, market_labels, effectiveBookKeys, books, default_lines, rosters, eventId)}
                </div>`;
            }
            return `<div class="cat-panel" data-cat="${escHtml(catKey)}" data-lazy="1"></div>`;
        }).join('');

        function initPanel(panel) {
            if (!panel.dataset.lazy) return;
            delete panel.dataset.lazy;
            const catKey = panel.dataset.cat;
            const [, cat] = activeCats.find(([k]) => k === catKey) || [];
            if (!cat) return;
            panel.innerHTML = renderCatPanel(cat, props, market_labels, effectiveBookKeys, books, default_lines, rosters, eventId);
            panel.querySelectorAll('tr[data-player]').forEach(function (row) {
                row.dataset.eventId = eventId;
                refreshPlayerRow(row);
            });
            stampWatchlistButtons(panel);
            if (rosters) applyRosterLogos(panel, rosters);
            const panelSportKey = detail.closest('[data-sport-key]')?.dataset.sportKey || '';
            prefetchHitRates(detail, panelSportKey, eventId, detail.dataset.home || '', detail.dataset.away || '');
        }

        // Inject team logos into first panel
        const firstPanel = bodyEl.querySelector('.cat-panel.is-active');
        if (rosters && firstPanel) applyRosterLogos(firstPanel, rosters);

        // Tag first panel rows with eventId and seed odds
        bodyEl.querySelectorAll('tr[data-player]').forEach(function (row) {
            row.dataset.eventId = eventId;
        });

        // Stamp watchlist button states for the first panel
        stampWatchlistButtons(bodyEl);

        // Seed all visible player rows on first render
        bodyEl.querySelectorAll('tr[data-player]').forEach(refreshPlayerRow);

        // Single delegated listener for all steppers in this detail view
        bodyEl.addEventListener('click', handleStepperClick);

        // Category tab switching — lazy-render on first click
        catTabsEl.querySelectorAll('.cat-tab-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                catTabsEl.querySelectorAll('.cat-tab-btn').forEach(b => b.classList.remove('is-active'));
                bodyEl.querySelectorAll('.cat-panel').forEach(p => p.classList.remove('is-active'));
                btn.classList.add('is-active');
                const panel = bodyEl.querySelector(`.cat-panel[data-cat="${btn.dataset.cat}"]`);
                initPanel(panel);
                panel.classList.add('is-active');
                panel.querySelectorAll('tr[data-player]').forEach(function (row) {
                    row.dataset.eventId = eventId;
                    refreshPlayerRow(row);
                });
                detail.dispatchEvent(new CustomEvent('catTabChange'));
            });
        });
    }

    /**
     * Build the HTML for a single category panel.
     *
     * Layout: one row per player.
     * The "Line" column is a stepper input seeded to the most common line.
     * Odds columns show each book's over price for the current line.
     * Stepping the input re-renders only that player's odds cells.
     */
    /**
     * Given a roster map and a full player name from The Odds API, return
     * 'home', 'away', or null if the player can't be matched.
     * Uses partial last-name matching to handle minor name differences.
     */
    function classifyPlayer(player, rosters) {
        if (!rosters) return null;
        const norm = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '') // strip diacritics
            .toLowerCase().replace(/[.']/g, '').replace(/\b(jr|sr|ii|iii|iv)\b/g, '').replace(/\s+/g, ' ').trim();
        const lower    = norm(player);
        const lastName = lower.split(' ').slice(-1)[0]; // last word as fallback

        for (const side of ['home', 'away']) {
            const players = rosters[side]?.players ?? [];

            // Pass 1 — full name match (exact, or one contains the other).
            if (players.some(p => {
                const pl = norm(p);
                return pl === lower || pl.includes(lower) || lower.includes(pl);
            })) return side;

            // Pass 2 — last name only, but only if it's unambiguous (exactly one roster
            // player on this side shares the last name).
            const lastNameMatches = players.filter(p => norm(p).split(' ').slice(-1)[0] === lastName);
            if (lastNameMatches.length === 1) return side;
        }
        return null;
    }

    /**
     * Inject team logos next to team section headers.
     * Called after renderCatPanel inserts HTML into the DOM.
     */
    function applyRosterLogos(container, rosters) {
        container.querySelectorAll('.team-section__header[data-side]').forEach(function (header) {
            if (header.querySelector('.team-logo')) return;
            const side = header.dataset.side;
            const logo = rosters[side]?.logo;
            if (!logo) return;
            const img = document.createElement('img');
            img.src       = logo;
            img.alt       = '';
            img.className = 'team-logo team-logo--section';
            header.insertBefore(img, header.firstChild);
        });
    }


    // Combo → component market keys. Used to detect when a breakdown is possible.
    const COMBO_BREAKDOWN_MAP = {
        player_double_double:            ['player_points', 'player_rebounds', 'player_assists'],
        player_triple_double:            ['player_points', 'player_rebounds', 'player_assists'],
        player_points_rebounds_assists:  ['player_points', 'player_rebounds', 'player_assists'],
        player_points_rebounds:          ['player_points', 'player_rebounds'],
        player_points_assists:           ['player_points', 'player_assists'],
        player_rebounds_assists:         ['player_rebounds', 'player_assists'],
        player_blocks_steals:            ['player_blocks',  'player_steals'],
    };

    /** Headshot URL for an Odds API player name from the roster payload (accents, punctuation, suffixes ignored). */
    function headshotFor(player, rosters) {
        if (!rosters) return null;
        const norm = x => String(x).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
            .replace(/[.']/g, '').replace(/\b(jr|sr|ii|iii|iv)\b/g, '').replace(/\s+/g, ' ').trim();
        const want = norm(player);
        for (const side of ['home', 'away']) {
            const shots = rosters[side]?.headshots || {};
            if (shots[player]) return shots[player];
            const hit = Object.keys(shots).find(n => norm(n) === want);
            if (hit) return shots[hit];
        }
        return null;
    }

    /** The Player cell: 30px headshot (initials until it loads), name, and the "L10 6/10 · avg 27.4" line. */
    let PROPS_ROSTERS = null;
    function playerCellHtml(player) {
        const shot     = headshotFor(player, PROPS_ROSTERS);
        const initials = player.split(/\s+/).map(w => w[0] || '').join('').slice(0, 2);
        return `<td class="col-player"><span class="pp">
            <span class="pp-shot">${shot ? `<img src="${escHtml(shot)}" alt="" loading="lazy" onerror="this.remove()">` : ''}<span>${escHtml(initials)}</span></span>
            <span class="pp-text"><span class="pp-name">${escHtml(player)}</span><span class="pp-sub"><span class="pp-l10" aria-hidden="true"></span></span></span>
        </span></td>`;
    }

    function renderCatPanel(cat, props, market_labels, effectiveBookKeys, books, default_lines, rosters, eventId) {
        PROPS_ROSTERS = rosters;
        const sections = cat.markets
            .filter(m => props[m] && Object.keys(props[m]).length > 0)
            .map(function (marketKey) {
                const label   = market_labels[marketKey] || marketKey;
                const players = props[marketKey]; // { player: { lineKey: { bookKey: {over,under} } } }

                const activeBks = effectiveBookKeys.filter(bk =>
                    Object.values(players).some(lineMap =>
                        Object.values(lineMap).some(bkData => bkData[bk] && bkData[bk].over !== null)
                    )
                );
                if (activeBks.length === 0) return '';

                // A market is yes/no only when NO player has a numeric line from any active book.
                // Some books (e.g. FanDuel) price anytime-goal markets at 0.5 rather than yn —
                // if any player has a numeric line we render the stepper for those players.
                const isYesNo = !Object.values(players).some(lineMap =>
                    Object.keys(lineMap).some(k =>
                        k !== 'yn' && activeBks.some(bk => lineMap[k]?.[bk]?.over != null)
                    )
                );

                const headerCells = activeBks.map(bk =>
                    `<th class="odds-col" title="${escHtml(books[bk])}">${escHtml(books[bk])}</th>`
                ).join('');
                const colCount = 4 + activeBks.length + 1;

                // Group players by team side when roster data is available.
                const playerEntries = Object.entries(players);
                const grouped = { home: [], away: [], unknown: [] };
                playerEntries.forEach(function ([player, lineMap]) {
                    const side = classifyPlayer(player, rosters) ?? 'unknown';
                    grouped[side].push([player, lineMap]);
                });

                const buildRows = (entries) => entries.map(function ([player, lineMap]) {
                    // lineKeys: lines priced by at least one active book (drives odds cells).
                    const lineKeys = Object.keys(lineMap).filter(k =>
                        k !== 'yn' && activeBks.some(bk => lineMap[k]?.[bk]?.over != null)
                    ).sort((a, b) => parseFloat(a) - parseFloat(b));
                    // allLineKeys: lines priced by any book (drives stepper range).
                    const allLineKeys = Object.keys(lineMap).filter(k =>
                        k !== 'yn' && Object.values(lineMap[k]).some(bkOdds => bkOdds?.over != null)
                    ).sort((a, b) => parseFloat(a) - parseFloat(b));

                    // Treat this player as yes/no if the market is yn-only OR if this
                    // specific player has no numeric lines from any book.
                    const playerIsYesNo = isYesNo || allLineKeys.length === 0;

                    if (playerIsYesNo) {
                        // Yes/No markets: no stepper, just show the single odds
                        const bkData = lineMap['yn'] ?? {};
                        let bestScore = -Infinity;
                        activeBks.forEach(bk => {
                            const v = bkData[bk]?.over ?? null;
                            if (v !== null) bestScore = Math.max(bestScore, oddsScore(v));
                        });

                        const componentKeys = COMBO_BREAKDOWN_MAP[marketKey] ?? [];
                        const isYesNoMarket = ['player_double_double', 'player_triple_double'].includes(marketKey);

                        // For a given book, return how many component markets that book has a
                        // qualifying line for (7.5–11.5 for yes/no, any line otherwise).
                        const bookComponentCount = (bk) => componentKeys.filter(mk => {
                            const plm = props[mk]?.[player] ?? props[mk + '_alternate']?.[player];
                            if (!plm) return false;
                            if (isYesNoMarket) {
                                return Object.keys(plm).some(lineKey => {
                                    const l = parseFloat(lineKey);
                                    return !isNaN(l) && l >= 7.5 && l <= 11.5 && plm[lineKey][bk]?.over != null;
                                });
                            }
                            return Object.values(plm).some(bkMap => bkMap[bk]?.over != null);
                        }).length;

                        // Minimum components needed: 2 for double double, all for others.
                        const minComponents = marketKey === 'player_double_double' ? 2 : componentKeys.length;

                        const cells = activeBks.map(function (bk) {
                            const v = bkData[bk]?.over ?? null;
                            const best = v !== null && oddsScore(v) === bestScore;
                            if (v === null) return `<td class="odds-cell odds-na" data-bk="${escHtml(bk)}">—</td>`;
                            const showBreakdown = componentKeys.length > 0 && bookComponentCount(bk) >= minComponents;
                            const breakdownBtn = showBreakdown
                                ? `<button class="combo-breakdown-btn" data-player="${escHtml(player)}" data-market="${escHtml(marketKey)}" data-bk="${escHtml(bk)}" data-odds="${v}" aria-label="Compare ${escHtml(market_labels[marketKey] || marketKey)} breakdown"><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M16 3h5v5"/><path d="M8 3H3v5"/><path d="M16 21h5v-5"/><path d="M8 21H3v-5"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg></button>`
                                : '';
                            return `<td class="odds-cell${best ? ' odds-best' : ''}" data-bk="${escHtml(bk)}"><span class="${best ? 'odds-badge--best' : ''}">${fmtOdds(v)}</span>${breakdownBtn}</td>`;
                        }).join('');
                        const wkey1 = `${escHtml(player)}|${escHtml(marketKey)}|${escHtml(eventId)}`;
                        const ynLine = default_lines[marketKey]?.[player] ?? 'yn';
                        // Yes/no rows have no line to step: the Line column says "Yes", Best and EV are filled by
                        // refreshYesNoRow from the odds kept on the row.
                        const padCells = '<td class="col-line-stepper"><span class="pp-yes">Yes</span></td><td class="col-best">—</td><td class="col-ev">—</td>';
                        const ynOdds   = JSON.stringify(bkData).replace(/"/g, '&quot;');
                        return `<tr data-player="${escHtml(player)}" data-market="${escHtml(marketKey)}" data-market-label="${escHtml(label)}" data-event-id="${escHtml(eventId)}" data-yn="1" data-yn-odds="${ynOdds}">${playerCellHtml(player)}${padCells}${cells}<td class="col-track"><button class="track-bet-btn" data-wkey="${wkey1}" aria-label="Add to watchlist"><svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></button><button class="alert-btn" data-player="${escHtml(player)}" data-market="${escHtml(marketKey)}" data-event-id="${escHtml(eventId)}" data-line="${escHtml(ynLine)}" aria-label="Set odds alert for ${escHtml(player)}"><svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg></button></td></tr>`;
                    }

                    if (allLineKeys.length === 0) return '';

                    // Build stepper line map from all books so lines only on non-active
                    // books (e.g. 0.5 goals on Fanatics when FanDuel is active) still
                    // appear as navigable stepper positions.
                    const pricedLineMap = Object.fromEntries(
                        Object.entries(lineMap).filter(([k]) =>
                            k !== 'yn' && Object.values(lineMap[k]).some(bkOdds => bkOdds?.over != null)
                        ).sort(([a], [b]) => parseFloat(a) - parseFloat(b))
                    );

                    // Seed to the standard market line tracked in default_lines.
                    // Check against lineMap (all books) not pricedLineMap (active books only)
                    // so a line like 0.5 that only non-active books price still wins as seed.
                    const defaultLine = default_lines[marketKey]?.[player];
                    const seedLine = (defaultLine && defaultLine in lineMap && lineMap[defaultLine] !== undefined)
                        ? defaultLine
                        : lineKeys[0] ?? lineKeys[Math.floor(lineKeys.length / 2)];

                    // Encode all line data into a data attribute.
                    // escHtml (innerHTML) does NOT escape double-quotes, so we replace them
                    // manually. &quot; round-trips correctly through dataset on all browsers.
                    const linesAttr = JSON.stringify(pricedLineMap).replace(/"/g, '&quot;');
                    const booksAttr = JSON.stringify(activeBks).replace(/"/g, '&quot;');

                    const isFree    = statsightAjax.plan === 'free';
                    const seedDisplay = fmtLine(seedLine);
                    const lineCell  = isFree
                        ? `<td class="col-line-stepper" data-lines="${linesAttr}" data-books="${booksAttr}"><span class="line-stepper__val">${escHtml(seedLine)}</span></td>`
                        : `<td class="col-line-stepper">
                            <div class="line-stepper" data-lines="${linesAttr}" data-books="${booksAttr}">
                                <button class="line-stepper__btn line-stepper__btn--down" aria-label="Lower line">−</button>
                                <span class="line-stepper__val">${escHtml(seedDisplay)}</span>
                                <button class="line-stepper__btn line-stepper__btn--up" aria-label="Raise line">+</button>
                            </div>
                           </td>`;

                    return `<tr data-player="${escHtml(player)}" data-market="${escHtml(marketKey)}" data-market-label="${escHtml(label)}" data-event-id="${escHtml(eventId)}">
                        ${playerCellHtml(player)}
                        ${lineCell}
                        <td class="col-best">—</td>
                        <td class="col-ev" title="Expected Value vs no-vig line">—</td>
                        ${activeBks.map(bk => `<td class="odds-cell" data-bk="${escHtml(bk)}">—</td>`).join('')}
                        <td class="col-track">
                            <button class="track-bet-btn" data-wkey="${escHtml(player)}|${escHtml(marketKey)}|${escHtml(eventId)}" aria-label="Add to watchlist"><svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></button>
                            <button class="alert-btn" data-player="${escHtml(player)}" data-market="${escHtml(marketKey)}" data-event-id="${escHtml(eventId)}" data-line="${escHtml(seedLine)}" aria-label="Set odds alert for ${escHtml(player)}"><svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg></button>
                            <button class="compare-btn" data-player="${escHtml(player)}" aria-label="Add ${escHtml(player)} to comparison">&#x21C4;</button>
                        </td>
                    </tr>`;
                }).join('');

                // One table per market (one scroll box, columns line up), with a header row per team.
                const buildTable = (rows) => `
                    <div class="pt-frame">
                        <div class="props-table-wrap pt-scroll">
                            <table class="props-table props-table--stepper">
                                <thead>
                                    <tr>
                                        <th class="col-player-h">Player</th>
                                        <th class="col-line-h">Line</th>
                                        <th class="col-best-header">Best over</th>
                                        <th class="col-ev-header" title="Expected Value vs no-vig line">EV</th>
                                        ${headerCells}
                                        <th class="col-track-header"></th>
                                    </tr>
                                </thead>
                                <tbody>${rows}</tbody>
                            </table>
                        </div>
                    </div>`;
                const teamRow = (side, name) => `<tr class="team-row"><td colspan="${colCount}">
                    <div class="team-section__header${side ? ' team-section__header--clickable' : ''}"${side ? ` data-side="${escHtml(side)}" role="button" tabindex="0" title="View ${escHtml(name)} roster"` : ''}>
                        <span class="team-section__name">${escHtml(name)}</span></div></td></tr>`;

                const hasGroups = rosters && (grouped.home.length > 0 || grouped.away.length > 0);
                const tablesHtml = hasGroups
                    ? buildTable(['away', 'home'].map(side => grouped[side].length ? teamRow(side, rosters[side].name) + buildRows(grouped[side]) : '').join('')
                        + (grouped.unknown.length ? teamRow(null, 'Other players') + buildRows(grouped.unknown) : ''))
                    : buildTable(buildRows(playerEntries));

                return `
                    <div class="market-section" data-market="${escHtml(marketKey)}" data-label="${escHtml(label)}">
                        <h3 class="market-section__title">${escHtml(label)}</h3>
                        ${tablesHtml}
                    </div>`;
            }).join('');

        if (!sections) {
            return `<div class="empty-state"><p class="empty-state__title">No lines posted yet.</p></div>`;
        }

        // Wrap in a container so we can attach a single delegated listener
        return `<div class="cat-panel-inner">${sections}</div>`;
    }

    /**
     * Update the odds cells for one player row to reflect the currently
     * selected line. Called on mount and on every stepper change.
     */
    /**
     * Convert American odds to implied probability (0–1).
     */
    function americanToImplied(odds) {
        if (odds >= 0) return 100 / (odds + 100);
        return Math.abs(odds) / (Math.abs(odds) + 100);
    }

    /**
     * No-vig EV% of the best shown price — mirrors statsight_calc_value() (functions.php) and calcValue()
     * on the Best Value page, so the three agree:
     * each book's fair prob is its price with its own margin removed (over / (over + under)); one-sided books
     * use the median margin of the two-sided ones, or 1.07. Consensus = median fair prob of every book except
     * the best one — all books, not just the ones the user shows. EV = consensus × decimal payout − 1.
     * Returns { ev, stale } or null when no other book prices this line.
     */
    const ONE_SIDED_MARGIN = 1.07;
    const STALE_RATIO      = 0.5;
    function calcEV(bkData, bkList) {
        const median = xs => { const v = [...xs].sort((a, b) => a - b), n = v.length; return n % 2 ? v[(n - 1) / 2] : (v[n / 2 - 1] + v[n / 2]) / 2; };

        let bestBk = null;
        bkList.forEach(bk => {
            const v = bkData[bk]?.over;
            if (v != null && (bestBk === null || v > bkData[bestBk].over)) bestBk = bk;
        });
        if (bestBk === null) return null;

        const margins = Object.values(bkData)
            .filter(o => o?.over != null && o?.under != null)
            .map(o => americanToImplied(o.over) + americanToImplied(o.under));
        const oneSided = margins.length ? median(margins) : ONE_SIDED_MARGIN;

        const fair = Object.entries(bkData)
            .filter(([bk, o]) => bk !== bestBk && o?.over != null)
            .map(([, o]) => americanToImplied(o.over) / (o.under != null ? americanToImplied(o.over) + americanToImplied(o.under) : oneSided));
        if (fair.length === 0) return null;

        const fairProb = median(fair);
        const best     = bkData[bestBk].over;
        const decimal  = best >= 0 ? 1 + best / 100 : 1 + 100 / Math.abs(best);
        return {
            ev:    parseFloat(((fairProb * decimal - 1) * 100).toFixed(1)),
            stale: americanToImplied(best) < STALE_RATIO * fairProb,
        };
    }

    /**
     * Refresh a yes/no row's odds cells (no stepper) from a fresh { bookKey: { over } } map. Cells are matched by
     * book key, and the combo-breakdown button is kept.
     */
    function refreshYesNoRow(row, bkData) {
        row.dataset.ynOdds = JSON.stringify(bkData);
        const side = PROPS_SIDE;                                    // yes/no props have no under: "Under" shows dashes
        let bestScore = -Infinity, bestBk = null;
        row.querySelectorAll('td.odds-cell[data-bk]').forEach(cell => {
            const v = bkData[cell.dataset.bk]?.[side] ?? null;
            if (v !== null && oddsScore(v) > bestScore) { bestScore = oddsScore(v); bestBk = cell.dataset.bk; }
        });
        row.querySelectorAll('td.odds-cell[data-bk]').forEach(cell => {
            const v    = bkData[cell.dataset.bk]?.[side] ?? null;
            const best = v !== null && oddsScore(v) === bestScore;
            const btn  = cell.querySelector('.combo-breakdown-btn');
            cell.className = 'odds-cell' + (best ? ' odds-best' : '') + (v === null ? ' odds-na' : '');
            cell.innerHTML = v !== null ? `<span class="${best ? 'odds-badge--best' : ''}">${fmtOdds(v)}</span>` : '—';
            if (btn && v !== null) {
                btn.dataset.odds = v;
                cell.appendChild(btn);
            }
        });
        fillBestCell(row, bestBk, bestBk ? bkData[bestBk][side] : null);
    }

    /** The Best column: best price for the side shown and its book. */
    function fillBestCell(row, bk, odds) {
        const cell = row.querySelector('.col-best');
        if (!cell) return;
        const names = row.closest('.game-detail')?.bookNames || {};
        cell.innerHTML = odds != null
            ? `<span class="pb-price">${fmtOdds(odds)}</span><span class="pb-book">${escHtml(names[bk] || BOOK_LABELS[bk] || bk)}</span>`
            : '<span class="pb-none">—</span>';
    }

    function refreshPlayerRow(row) {
        if (row.dataset.yn) { refreshYesNoRow(row, JSON.parse(row.dataset.ynOdds || '{}')); return; }
        const side       = PROPS_SIDE;
        const stepper    = row.querySelector('.line-stepper');
        const freeTd     = stepper ? null : row.querySelector('td.col-line-stepper[data-lines]');
        const dataSource = stepper ?? freeTd;
        if (!dataSource) return;

        const lineMap  = JSON.parse(dataSource.dataset.lines);  // { lineKey: { bookKey: {over,under} } }
        const bkList   = JSON.parse(dataSource.dataset.books);  // [bookKey, ...]
        const lineKeys = Object.keys(lineMap);
        const lineVal  = dataSource.querySelector('.line-stepper__val').textContent.trim();
        const lineKey  = lineKeys.find(k => fmtLine(k) === lineVal) ?? lineVal;

        // Disable +/- at the boundaries (stepper only)
        if (stepper) {
            const idx = lineKeys.indexOf(lineKey);
            stepper.querySelector('.line-stepper__btn--down').disabled = idx <= 0;
            stepper.querySelector('.line-stepper__btn--up').disabled   = idx >= lineKeys.length - 1;
        }

        const bkData = lineMap[lineKey] ?? {};

        // Find the best price for the side shown at this line
        let bestScore    = -Infinity;
        let bestOverOdds = null;
        let bestBk       = null;
        bkList.forEach(bk => {
            const v = bkData[bk]?.[side] ?? null;
            if (v !== null) {
                const s = oddsScore(v);
                if (s > bestScore) { bestScore = s; bestOverOdds = v; bestBk = bk; }
            }
        });
        fillBestCell(row, bestBk, bestOverOdds);

        // Compute and render EV% for the selected line (cleared when it can't be worked out, so a stepped
        // line never shows the previous line's figure)
        const evCell = row.querySelector('.col-ev');
        if (evCell) {
            // calcEV prices the over; for the under, swap the sides first
            const sided = side === 'over' ? bkData : Object.fromEntries(Object.entries(bkData).map(([bk, o]) => [bk, { over: o?.under ?? null, under: o?.over ?? null }]));
            const value = bestOverOdds !== null ? calcEV(sided, bkList) : null;
            if (value && !value.stale) {
                const ev  = value.ev;
                const pos = ev >= 0;
                evCell.textContent = (pos ? '+' : '') + ev + '%';
                evCell.className   = 'col-ev ' + (pos ? 'col-ev--pos' : 'col-ev--neg');
                evCell.title       = `Expected Value: ${pos ? '+' : ''}${ev}% vs no-vig consensus of all books`;
            } else {
                evCell.textContent = '—';
                evCell.className   = 'col-ev';
                evCell.title       = value?.stale ? 'Best price looks stale or off-market' : 'Expected Value vs no-vig line';
            }
        }

        // Look up history for this row if available
        const eventId   = row.dataset.eventId || null;
        const marketKey = row.dataset.market   || null;
        const player    = row.dataset.player   || null;
        const history   = (eventId && oddsHistoryCache[eventId]) ? oddsHistoryCache[eventId] : null;

        bkList.forEach(function (bk) {
            const cell = row.querySelector(`td[data-bk="${bk}"]`);
            if (!cell) return;
            const v    = bkData[bk]?.[side] ?? null;
            const best = v !== null && oddsScore(v) === bestScore;

            // Trend arrow from history (the history tracks over prices)
            let trendHtml = '';
            if (history && marketKey && player && side === 'over') {
                const snapshots         = history[marketKey]?.[player]?.[lineKey]?.[bk] ?? null;
                const { direction, delta } = calcTrend(snapshots);
                const tooltip           = buildHistoryTooltip(snapshots);
                if (direction === 'up') {
                    const label = `+${delta}`;
                    trendHtml = `<span class="odds-trend odds-trend--up" title="${escHtml(tooltip)}" aria-label="Moving up">&#9650;${escHtml(label)}</span>`;
                } else if (direction === 'down') {
                    const label = String(delta); // already negative
                    trendHtml = `<span class="odds-trend odds-trend--down" title="${escHtml(tooltip)}" aria-label="Moving down">&#9660;${escHtml(label)}</span>`;
                }
            }

            cell.className = 'odds-cell' + (best ? ' odds-best' : '') + (v === null ? ' odds-na' : '');
            cell.innerHTML = v !== null
                ? `<span class="${best ? 'odds-badge--best' : ''}">${fmtOdds(v)}</span>${trendHtml}`
                : '—';
        });

        // Recompute hit rate chip when the line changes
        if (player && marketKey) {
            const playerCell = row.querySelector('.col-player');
            const propLine   = parseFloat(lineVal) || null;
            const sport      = row.closest('[data-sport-key]')?.dataset.sportKey || '';

            if (playerCell && propLine !== null) {
                // Prefer pre-computed game values from prefetch (always available after load)
                const rawValues = playerCell.dataset.gameValues
                    ? JSON.parse(playerCell.dataset.gameValues) : null;

                if (rawValues) {
                    stampHitRateChipFromValues(playerCell, rawValues, propLine);
                } else {
                    // Fall back to full gamelog from modal cache
                    const gamelog = playerGamelogCache[`${player}||${marketKey}`] ?? null;
                    if (gamelog) updateHitRateChip(playerCell, gamelog, marketKey, propLine, sport);
                }
            }
        }
    }

    /**
     * Delegated stepper handler — attached once to the detail body element.
     */
    function handleStepperClick(e) {
        const btn = e.target.closest('.line-stepper__btn');
        if (!btn) return;
        if (statsightAjax.plan === 'free') return;

        const stepper  = btn.closest('.line-stepper');
        const valEl    = stepper.querySelector('.line-stepper__val');
        const lineMap  = JSON.parse(stepper.dataset.lines);
        const lineKeys = Object.keys(lineMap);
        const current  = valEl.textContent.trim();
        const idx      = lineKeys.findIndex(k => fmtLine(k) === current);

        let nextIdx = idx;
        if (btn.classList.contains('line-stepper__btn--up')   && idx < lineKeys.length - 1) nextIdx = idx + 1;
        if (btn.classList.contains('line-stepper__btn--down') && idx > 0)                   nextIdx = idx - 1;

        if (nextIdx === idx) return;
        valEl.textContent = fmtLine(lineKeys[nextIdx]);
        const stepperRow = btn.closest('tr');
        stepperRow.dataset.userAdjusted = '1';
        refreshPlayerRow(stepperRow);
        stampWatchlistButtons(stepperRow);
        const alertBtn = stepperRow.querySelector('.alert-btn');
        if (alertBtn) stampAlertBtn(alertBtn);
        stampConsensusRow(stepperRow, stepperRow.dataset.eventId);
    }

    // ── Market chips, Over / Under, header counts ───────────────────────────

    /** Which side the odds table shows ('over' | 'under'); the Over/Under switch sets it. */
    let PROPS_SIDE = 'over';

    /**
     * One market table at a time: chips for the active category's markets (the first, or the one picked before),
     * the Over/Under switch, the header's prop count and the footer's book count. Runs once per game.
     */
    function wireMarketControls(detail, data) {
        const chipsEl = detail.querySelector('.pm-chips');
        const books   = Object.keys(data.books || {});
        const count   = Object.entries(data.default_lines || {}).filter(([mk]) => !mk.endsWith('_alternate'))
            .reduce((n, [, players]) => n + Object.keys(players).length, 0);
        const countEl = detail.querySelector('.game-head__count');
        if (countEl && count) countEl.innerHTML = ` · <strong>${count} props</strong> across ${books.length} book${books.length === 1 ? '' : 's'}`;
        const foot = detail.querySelector('.pt-foot');
        if (foot) foot.hidden = false;

        function showMarket(mk) {
            const sections = [...detail.querySelectorAll('.cat-panel.is-active .market-section[data-market]')];
            if (!sections.length) { chipsEl.innerHTML = ''; return; }
            const pick = sections.some(sec => sec.dataset.market === mk) ? mk : sections[0].dataset.market;
            detail.dataset.market = pick;
            sections.forEach(sec => { sec.hidden = sec.dataset.market !== pick; });
            const shown = sections.find(sec => sec.dataset.market === pick)?.querySelectorAll('th.odds-col').length || 0;
            if (foot) foot.querySelector('.pt-foot__books').textContent = shown > 1 ? `Scroll the table for all ${shown} books →` : '';
            chipsEl.innerHTML = sections.map(sec => `<button class="pm-chip${sec.dataset.market === pick ? ' is-on' : ''}" data-market="${escHtml(sec.dataset.market)}" role="tab" aria-selected="${sec.dataset.market === pick}">${escHtml(sec.dataset.label || sec.dataset.market)}</button>`).join('');
            detail.querySelectorAll('.pt-scroll').forEach(fadesFor);
        }
        chipsEl.addEventListener('click', function (e) {
            const b = e.target.closest('.pm-chip');
            if (b) showMarket(b.dataset.market);
        });
        detail.addEventListener('catTabChange', () => showMarket(null));
        showMarket(detail.dataset.market || null);

        detail.querySelectorAll('.pm-side__btn').forEach(function (btn) {
            btn.classList.toggle('is-on', btn.dataset.side === PROPS_SIDE);
            btn.addEventListener('click', function () {
                PROPS_SIDE = btn.dataset.side;
                detail.querySelectorAll('.pm-side__btn').forEach(b => { b.classList.toggle('is-on', b === btn); b.setAttribute('aria-selected', b === btn); });
                detail.querySelectorAll('.col-best-header').forEach(th => { th.textContent = `Best ${PROPS_SIDE}`; });
                detail.querySelectorAll('tr[data-player]').forEach(row => {
                    if (row.dataset.yn) refreshYesNoRow(row, JSON.parse(row.dataset.ynOdds || '{}'));
                    else refreshPlayerRow(row);
                });
                const sort = detail.querySelector('.game-detail__sort');
                if (sort && sort.value !== 'default') sort.dispatchEvent(new Event('change'));
            });
        });
        detail.querySelectorAll('.col-best-header').forEach(th => { th.textContent = `Best ${PROPS_SIDE}`; });

        // "Best EV" is the default order
        const sort = detail.querySelector('.game-detail__sort');
        if (sort && sort.value !== 'default') sort.dispatchEvent(new Event('change'));
    }

    /** Scroll-aware edge fade on a table's scroll box: only where there's more to scroll to. */
    function fadesFor(box) {
        const frame = box.closest('.pt-frame');
        if (!frame) return;
        const update = () => {
            frame.classList.toggle('fade-r', box.scrollLeft + box.clientWidth < box.scrollWidth - 2);
        };
        if (!box.dataset.fades) {
            box.dataset.fades = '1';
            box.addEventListener('scroll', update, { passive: true });
            window.addEventListener('resize', update);
        }
        update();
    }

    // ── Props Sort ─────────────────────────────────────────────────────────

    function wirePropsSort(detail) {
        const select = detail.querySelector('.game-detail__sort');
        if (!select) return;

        function applySort(mode) {
            detail.querySelectorAll('.cat-panel.is-active tbody').forEach(function (tbody) {
                // Rows are sorted within each team (team header rows stay in place).
                const groups = [{ head: null, rows: [] }];
                [...tbody.children].forEach(tr => {
                    if (tr.classList.contains('team-row')) groups.push({ head: tr, rows: [] });
                    else if (tr.matches('tr[data-player]')) groups[groups.length - 1].rows.push(tr);
                });
                if (!groups.some(g => g.rows.length)) return;

                const compare = function (a, b) {
                    if (mode === 'default') {
                        return parseInt(a.dataset.sortIdx || 0) - parseInt(b.dataset.sortIdx || 0);
                    }

                    const bestOddsVal = (row) => {
                        let best = -Infinity;
                        row.querySelectorAll('.odds-cell:not(.odds-na)').forEach(cell => {
                            const span = cell.querySelector('span');
                            if (!span) return;
                            const n = parseInt(span.textContent.replace('+', ''), 10);
                            if (!isNaN(n)) best = Math.max(best, oddsScore(n));
                        });
                        return best === -Infinity ? -9999 : best;
                    };

                    const edgeVal = (row) => {
                        let best = -Infinity, worst = Infinity;
                        row.querySelectorAll('.odds-cell:not(.odds-na)').forEach(cell => {
                            const span = cell.querySelector('span');
                            if (!span) return;
                            const n = parseInt(span.textContent.replace('+', ''), 10);
                            if (!isNaN(n)) {
                                const s = oddsScore(n);
                                best  = Math.max(best, s);
                                worst = Math.min(worst, s);
                            }
                        });
                        return (best === -Infinity || worst === Infinity) ? 0 : best - worst;
                    };

                    const evVal = (row) => {
                        const cell = row.querySelector('.col-ev');
                        if (!cell) return -Infinity;
                        const v = parseFloat(cell.textContent);
                        return isNaN(v) ? -Infinity : v;
                    };

                    const hitRateVal = (row) => parseFloat(row.dataset.hitRate ?? -Infinity);

                    const va = mode === 'best_odds' ? bestOddsVal(a) : mode === 'ev' ? evVal(a) : mode === 'hit_rate' ? hitRateVal(a) : edgeVal(a);
                    const vb = mode === 'best_odds' ? bestOddsVal(b) : mode === 'ev' ? evVal(b) : mode === 'hit_rate' ? hitRateVal(b) : edgeVal(b);
                    return vb - va;
                };

                groups.forEach(g => {
                    g.rows.sort(compare);
                    if (g.head) tbody.appendChild(g.head);
                    g.rows.forEach(row => tbody.appendChild(row));
                });
            });
        }

        select.addEventListener('change', function () {
            applySort(select.value);
        });

        // Re-apply sort when switching category tabs so the new panel respects current sort.
        detail.addEventListener('catTabChange', function () {
            if (select.value !== 'default') applySort(select.value);
        });

        // Stamp original order so we can restore it
        detail.querySelectorAll('tr[data-player]').forEach(function (row, i) {
            row.dataset.sortIdx = i;
        });
    }

    // ── Game Detail Search ─────────────────────────────────────────────────

    function wireGameDetailSearch(detail) {
        const input = detail.querySelector('.game-detail__search');
        if (!input) return;

        input.addEventListener('input', function () {
            const q = input.value.trim().toLowerCase();

            // Each category panel may have market-section headers (.market-section__header)
            // and player rows (tr[data-player]). Filter within every visible panel.
            detail.querySelectorAll('.cat-panel').forEach(function (panel) {
                panel.querySelectorAll('.market-section').forEach(function (section) {
                    const rows        = section.querySelectorAll('tr[data-player]');
                    let   visibleRows = 0;

                    rows.forEach(function (row) {
                        const name    = (row.dataset.player || '').toLowerCase();
                        const matches = !q || name.includes(q);
                        row.hidden    = !matches;
                        if (matches) visibleRows++;
                    });

                    // Hide the section title when no rows match
                    const header = section.querySelector('.market-section__title');
                    if (header) header.hidden = (visibleRows === 0);
                });

                // Also handle rows not wrapped in a .market-section (flat layout)
                panel.querySelectorAll('tbody > tr[data-player]').forEach(function (row) {
                    const name    = (row.dataset.player || '').toLowerCase();
                    row.hidden    = !(!q || name.includes(q));
                });
            });
        });
    }

    // ── Arb View ───────────────────────────────────────────────────────────

    /**
     * Fetch all props for the sport from the server, then find arbitrage
     * opportunities: best over odds (any book) + best under odds (any other book)
     * on the same player+line with combined implied probability < 100%.
     *
     * arb% = (1 - combinedImplied) * 100
     * Stake split: overStake  = totalStake × (underImpl / combined)
     *              underStake = totalStake × (overImpl  / combined)
     */
    // ── Futures ───────────────────────────────────────────────────────────
    // Favorites first with each team's fair chance (no-vig, normalized), best price, EV and 7-day change pinned on the
    // left; longshots under 0.5% collapse; offshore books can be left out of the best price.
    const FT_OFFSHORE = new Set(['bovada', 'betonlineag', 'mybookieag', 'betus', 'lowvig', 'betanysports']);
    const FT_TITLES = {
        americanfootball_nfl: 'Super Bowl winner', basketball_nba: 'NBA champion', baseball_mlb: 'World Series winner',
        icehockey_nhl: 'Stanley Cup winner', americanfootball_ncaaf: 'National champion', basketball_ncaab: 'National champion', soccer_epl: 'Premier League winner',
    };
    const FT_PREFS_KEY = 'xs_ft_prefs';
    const FT = {
        prefs: (function () {
            const d = { us: false, sort: 'fav' };
            try { return Object.assign(d, JSON.parse(localStorage.getItem(FT_PREFS_KEY) || '{}')); } catch (e) { return d; }
        })(),
        data: {}, st: {},
    };
    const ftSavePrefs = () => { try { localStorage.setItem(FT_PREFS_KEY, JSON.stringify(FT.prefs)); } catch (e) { /* private mode */ } };
    const ftSt = s => FT.st[s] || (FT.st[s] = { q: '', showLong: false });
    const ftIp = o => o < 0 ? -o / (-o + 100) : 100 / (o + 100);
    const ftAm = o => (o > 0 ? '+' : '') + o;
    const ftShort = o => o >= 10000 ? '+' + (o / 1000).toFixed(o % 1000 ? 1 : 0).replace(/\.0$/, '') + 'K' : ftAm(o);
    const ftPct = f => f == null ? '—' : f >= .1 ? (f * 100).toFixed(0) + '%' : f >= .01 ? (f * 100).toFixed(1) + '%' : f >= .001 ? (f * 100).toFixed(2) + '%' : '<0.1%';
    const ftAttr = v => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    function renderFuturesView(panel, sportKey) {
        const container = panel.querySelector('.panel-futures-view');
        if (!container) return;
        ftBind(container, panel, sportKey);
        if (FT.data[sportKey]) { ftDraw(panel, sportKey); return; }
        container.innerHTML = '<div class="ftx"><div class="mvx-empty">Loading futures…</div></div>';
        const params = new URLSearchParams({ action: 'statsight_get_futures', nonce: statsightAjax.nonce, sport: sportKey });
        fetch(`${statsightAjax.url}?${params}`).then(r => r.json()).then(function (json) {
            if (!json.success) throw new Error(json.data?.message || 'Request failed');
            FT.data[sportKey] = json.data;
            ftDraw(panel, sportKey);
        }).catch(function (err) {
            container.innerHTML = `<div class="ftx"><div class="mvx-empty">Couldn’t load futures (${escHtml(err.message)}). Please try again.</div></div>`;
        });
    }

    function ftDraw(panel, sportKey) {
        const container = panel.querySelector('.panel-futures-view');
        const data = FT.data[sportKey] || {}, st = ftSt(sportKey);
        const title = FT_TITLES[sportKey] || data.title || 'Futures';
        if (data.unavailable || !(data.outcomes || []).length) {
            container.innerHTML = `<div class="ftx"><div class="mvx-title"><h2>Futures</h2></div><div class="mvx-empty">No futures for this sport right now.</div></div>`;
            return;
        }
        const a = document.activeElement, keep = a && a.classList.contains('ftx-search') && panel.contains(a) ? [a.selectionStart, a.selectionEnd] : null;
        let books = data.books || [];
        const active = statsightAjax.activeBooks;
        if (active) { const f = books.filter(bk => active.includes(bk)); if (f.length) books = f; }
        const q = st.q.trim().toLowerCase();
        let rows = data.outcomes.map(o => {
            const elig = books.filter(bk => o.odds[bk] != null && !(FT.prefs.us && FT_OFFSHORE.has(bk)));
            const bestO = elig.length ? Math.max(...elig.map(bk => o.odds[bk])) : null;
            const bestBks = bestO == null ? [] : elig.filter(bk => o.odds[bk] === bestO);
            const ev = bestO != null && o.fair != null ? (o.fair / ftIp(bestO) - 1) * 100 : null;
            return { o, bestO, bestBks, ev };
        }).filter(x => !q || x.o.name.toLowerCase().includes(q));
        const sort = FT.prefs.sort;
        rows.sort(sort === 'ev' ? (a, b) => (b.ev ?? -999) - (a.ev ?? -999)
            : sort === 'move' ? (a, b) => Math.abs(b.o.move7 ?? 0) - Math.abs(a.o.move7 ?? 0)
            : (a, b) => (b.o.fair ?? 0) - (a.o.fair ?? 0));
        const isLong = x => (x.o.fair ?? 0) < .005;
        const collapsible = !q && sort === 'fav';
        const longN = collapsible ? rows.filter(isLong).length : 0;
        const shown = collapsible && !st.showLong ? rows.filter(x => !isLong(x)) : rows;
        const maxFair = Math.max(...data.outcomes.map(o => o.fair || 0), .01);
        const hasMove = data.outcomes.some(o => o.move7 != null);
        const mins = data.fetched_at ? Math.max(0, Math.round((Date.now() / 1000 - data.fetched_at) / 60)) : null;
        const bookName = bk => fmtBook(bk);
        const head = `<tr><th class="ftx-s ftx-s1">Team</th><th class="ftx-s ftx-s2" title="No-vig market probability, normalized to 100%">Fair chance</th>
            <th class="ftx-s ftx-s3">Best</th><th class="ftx-s ftx-s4" title="Best price vs. fair chance">EV</th>
            <th class="ftx-s ftx-s5" title="${hasMove ? 'Fair-chance change, last 7 days' : 'Builds up from daily snapshots — shows once a week of history exists'}">7D</th>
            ${books.map(bk => `<th class="mvx-book" title="${ftAttr(bookName(bk))}${FT_OFFSHORE.has(bk) ? ' · offshore' : ''}">${escHtml(bookName(bk))}${FT_OFFSHORE.has(bk) ? '<span class="ftx-off">•</span>' : ''}</th>`).join('')}</tr>`;
        const body = shown.map((x, i) => {
            const o = x.o, mv = o.move7;
            const mvHtml = mv == null || Math.abs(mv) < .05 ? '<span class="ftx-flat">—</span>' : mv > 0 ? `<span class="is-pos">▲ ${mv.toFixed(1)} pt</span>` : `<span class="is-neg">▼ ${Math.abs(mv).toFixed(1)} pt</span>`;
            const cells = books.map(bk => {
                const v = o.odds[bk];
                if (v == null) return `<td class="mvx-cell is-na">—</td>`;
                const excl = FT.prefs.us && FT_OFFSHORE.has(bk);
                const best = !excl && x.bestBks.includes(bk), solo = best && x.bestBks.length === 1;
                const url = ARB_BOOK_URLS[bk];
                const inner = `<b>${ftShort(v)}</b>`;
                return `<td class="mvx-cell${solo ? ' is-best' : best ? ' is-tie' : ''}${excl ? ' is-excl' : ''}" title="${ftAttr(bookName(bk) + ' ' + ftAm(v) + ' (' + ftPct(ftIp(v)) + ' implied)')}">${url ? `<a href="${ftAttr(url)}" target="_blank" rel="noopener">${inner}</a>` : `<span>${inner}</span>`}</td>`;
            }).join('');
            const bestBook = x.bestBks.length > 2 ? x.bestBks.length + ' books' : x.bestBks.map(bookName).join(', ');
            return `<tr><td class="ftx-s ftx-s1"><div class="ftx-team"><span class="ftx-rank mvx-mono">${sort === 'fav' && !q ? i + 1 : ''}</span>
                    <span class="ftx-logo"${o.logo ? ` style="background-image:url('${ftAttr(o.logo)}')"` : ''}></span><b>${escHtml(o.name)}</b></div></td>
                <td class="ftx-s ftx-s2"><b class="mvx-mono">${ftPct(o.fair)}</b><i class="ftx-bar"><em style="width:${Math.max(2, (o.fair || 0) / maxFair * 100).toFixed(0)}%"></em></i></td>
                <td class="ftx-s ftx-s3">${x.bestO != null ? `<b class="mvx-mono mvx-best" title="${ftAttr(ftAm(x.bestO))}">${ftShort(x.bestO)}</b><small>${escHtml(bestBook)}</small>` : '<b class="mvx-mono mvx-dim">—</b>'}</td>
                <td class="ftx-s ftx-s4 mvx-mono ${x.ev == null ? 'is-na' : Math.round(x.ev) > 0 ? 'is-pos' : 'is-neg'}">${x.ev == null ? '–' : (Math.round(x.ev) > 0 ? '+' : Math.round(x.ev) < 0 ? '−' : '') + Math.abs(Math.round(x.ev)) + '%'}</td>
                <td class="ftx-s ftx-s5 mvx-mono">${mvHtml}</td>${cells}</tr>`;
        }).join('');
        const seg = (cur, act, opts) => `<div class="mvx-seg">${opts.map(([v, l]) => `<button type="button" class="${v === cur ? 'is-on' : ''}" data-ft="${act}" data-v="${v}">${l}</button>`).join('')}</div>`;
        container.innerHTML = `<div class="ftx mvx">
            <div class="mvx-title"><h2>${escHtml(title)}</h2><span>${data.outcomes.length} teams · ${books.length} books${mins != null ? ` · updated ${mins < 1 ? 'just now' : mins + ' min ago'}` : ''}</span></div>
            <div class="mvx-controls">
                <input type="search" class="mvx-search ftx-search" placeholder="Search team" value="${ftAttr(st.q)}" aria-label="Search team">
                <button type="button" class="mvx-exact${FT.prefs.us ? ' is-on' : ''}" data-ft="us" role="checkbox" aria-checked="${FT.prefs.us}" title="Ignore offshore books when picking the best price"><span class="mvx-box">${FT.prefs.us ? '✓' : ''}</span>Licensed US books only</button>
                <span class="mvx-spacer"></span><span class="mvx-sortlbl">Sort</span>${seg(sort, 'sort', [['fav', 'Favorites'], ['ev', 'Best EV'], ['move', 'Biggest movers']])}
            </div>
            <div class="mvx-tablewrap">${shown.length ? `<div class="mvx-scroll"><table class="mvx-table ftx-table"><thead>${head}</thead><tbody>${body}</tbody></table></div><span class="mvx-fade" aria-hidden="true"></span>` : '<div class="mvx-empty">No teams match your search.</div>'}
                ${longN ? `<button type="button" class="ftx-long" data-ft="long">${st.showLong ? 'Hide longshots' : `Show ${longN} longshot${longN === 1 ? '' : 's'} (under 0.5% fair chance) ↓`}</button>` : ''}</div>
            <p class="ftx-note">Fair chance = each book’s prices with its margin removed, averaged across books and normalized so every team adds to 100%. Large odds are shortened (+100K = +100000); hover for the full price. <span class="ftx-off">•</span> offshore book.</p>
        </div>`;
        if (keep) { const s = container.querySelector('.ftx-search'); s.focus(); s.setSelectionRange(keep[0], keep[1]); }
        const sc = container.querySelector('.mvx-scroll');
        if (sc) {
            const fade = container.querySelector('.mvx-fade');
            const upd = () => fade.classList.toggle('is-hidden', sc.scrollLeft + sc.clientWidth >= sc.scrollWidth - 2);
            sc.addEventListener('scroll', upd, { passive: true }); upd();
        }
    }

    function ftBind(container, panel, sportKey) {
        if (container.dataset.ftBound) return;
        container.dataset.ftBound = '1';
        let qT = null;
        container.addEventListener('input', function (e) {
            if (!e.target.classList.contains('ftx-search')) return;
            ftSt(sportKey).q = e.target.value;
            clearTimeout(qT); qT = setTimeout(() => ftDraw(panel, sportKey), 120);
        });
        container.addEventListener('click', function (e) {
            const b = e.target.closest('[data-ft]');
            if (!b) return;
            const act = b.dataset.ft;
            if (act === 'us') { FT.prefs.us = !FT.prefs.us; ftSavePrefs(); }
            else if (act === 'sort') { FT.prefs.sort = b.dataset.v; ftSavePrefs(); }
            else if (act === 'long') { ftSt(sportKey).showLong = !ftSt(sportKey).showLong; }
            ftDraw(panel, sportKey);
        });
    }

    // ── Arbitrage ──────────────────────────────────────────────────────────
    // Two-way arbs (Over at one book, Under at another) as executable plans: stakes for the user's total, profit in
    // dollars, how long the arb has stood, links to each book, and a placed → hedge flow that re-checks the other leg.

    /** Sportsbook sites (licensed US books). The odds feed has no bet-slip links, so prices open the book's site. */
    const ARB_BOOK_URLS = {
        fanduel: 'https://sportsbook.fanduel.com/', draftkings: 'https://sportsbook.draftkings.com/', betmgm: 'https://sports.betmgm.com/',
        williamhill_us: 'https://sportsbook.caesars.com/', caesars: 'https://sportsbook.caesars.com/', bet365: 'https://www.bet365.com/',
        fanatics: 'https://sportsbook.fanatics.com/', espnbet: 'https://thescore.bet/', betrivers: 'https://www.betrivers.com/',
        hardrockbet: 'https://app.hardrock.bet/', ballybet: 'https://www.ballybet.com/', betparx: 'https://www.betparx.com/',
        fliff: 'https://www.getfliff.com/', circasports: 'https://www.circasports.com/', superbook: 'https://www.superbook.com/',
    };
    const ARB_PREFS_KEY = 'xs_arb_prefs';
    const ARB = {
        prefs: (function () {
            const d = { stake: 100, round: true, min: 0, fresh: false, sort: 'profit', excl: {} };
            try { return Object.assign(d, JSON.parse(localStorage.getItem(ARB_PREFS_KEY) || '{}')); } catch (e) { return d; }
        })(),
        progress: null,        // arb key => in-progress record (server-saved per user)
        data: {},              // sport => all-props payload
        ages: {},              // arb key + prices => minutes found
        q: '',
        pop: null,             // 'books' | 'sort' | 'alert'
        alert: null,           // server alert state
        checked: {},           // arb key => time the hedge leg was last re-checked
        verify: null,          // arb key whose VERIFY note is open
        reloaded: {},          // arb key => when its prices were reloaded from the note
    };
    const arbSavePrefs = () => { try { localStorage.setItem(ARB_PREFS_KEY, JSON.stringify(ARB.prefs)); } catch (e) { /* private mode */ } };
    let arbProgressTimer = null;
    function arbSaveProgress() {
        clearTimeout(arbProgressTimer);
        arbProgressTimer = setTimeout(function () {
            fetch(statsightAjax.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_arb_progress', nonce: statsightAjax.nonce, progress: JSON.stringify(ARB.progress || {}) }) });
        }, 400);
    }

    const arbIp  = o => o < 0 ? -o / (-o + 100) : 100 / (o + 100);
    const arbDec = o => o > 0 ? 1 + o / 100 : 1 + 100 / -o;
    const arbUsd = v => '$' + Math.abs(v).toFixed(2);
    const arbMoney = (v, whole) => whole ? '$' + Math.round(v) : arbUsd(v);
    const arbSigned = v => (v > 0 ? '+' : v < 0 ? '−' : '') + arbUsd(v);
    const arbMobile = window.matchMedia('(max-width: 719px)');

    /** A book's price for one side of a prop line in an all-props payload (null when it no longer offers it). */
    function arbPriceAt(data, p, book, side) {
        const lines = data?.[p.event]?.markets?.[p.market]?.[p.player];
        if (!lines) return null;
        const k = Object.keys(lines).find(x => x === p.line || parseFloat(x) === parseFloat(p.line));
        const v = k ? lines[k]?.[book]?.[side] : null;
        return v == null ? null : v;
    }

    /** Every two-way arb in a sport's payload across the given books, deduplicated, keyed event|market|player|line. */
    function arbCompute(sportKey, allProps, books) {
        const out = [], seen = new Set();
        Object.entries(allProps || {}).forEach(function ([eventId, ev]) {
            if (isEventEnded(sportKey, eventId)) return;
            const bkList = Object.keys(ev.books || {}).filter(bk => books(bk));
            Object.entries(ev.markets || {}).forEach(function ([marketKey, byPlayer]) {
                Object.entries(byPlayer).forEach(function ([player, byLine]) {
                    Object.entries(byLine).forEach(function ([line, bkData]) {
                        let o = null, u = null;
                        bkList.forEach(function (bk) {
                            const e = bkData[bk];
                            if (!e) return;
                            if (e.over != null && (!o || oddsScore(e.over) > oddsScore(o.odds))) o = { odds: e.over, bk };
                            if (e.under != null && (!u || oddsScore(e.under) > oddsScore(u.odds))) u = { odds: e.under, bk };
                        });
                        if (!o || !u || o.bk === u.bk) return;
                        const a = arbIp(o.odds), b = arbIp(u.odds), sum = a + b;
                        // Lopsided pairs (+800 vs -310) are books pricing different things, not an arb.
                        if (sum >= 1 || a < 0.05 || b < 0.05) return;
                        const dup = [eventId, player, line, o.bk, o.odds, u.bk, u.odds].join('|');
                        if (seen.has(dup)) return;
                        seen.add(dup);
                        out.push({
                            key: [eventId, marketKey, player, line].join('|'), sport: sportKey, event: eventId, market: marketKey,
                            label: fmtMarket(marketKey), player, line, matchup: ev.matchup || '', when: fmtGameWhen(eventId, ev.game_time),
                            gameTime: ev.game_time || '', odds: [o.odds, u.odds], books: [o.bk, u.bk], sum, pct: (1 / sum - 1) * 100,
                        });
                    });
                });
            });
        });
        return out;
    }

    /** Stakes for a total T split so both legs return the same, rounded to whole dollars when asked and still profitable. */
    function arbStakes(odds, T, round) {
        const a = arbIp(odds[0]), b = arbIp(odds[1]), sum = a + b;
        let st = [T * a / sum, T * b / sum], exact = false;
        if (round) {
            const TT = Math.round(T);
            let best = null;
            for (const x of [Math.floor(st[0]), Math.ceil(st[0])]) {
                const y = TT - x;
                if (x < 1 || y < 1) continue;
                const p = Math.min(x * arbDec(odds[0]), y * arbDec(odds[1])) - x - y;
                if (!best || p > best[2]) best = [x, y, p];
            }
            if (best && best[2] > 0.005) st = [best[0], best[1]]; else exact = true;
        }
        return { st, exact: !round || exact, whole: round && !exact };
    }

    /** One row's plan: stakes, profit, state of an in-progress hedge, and the status line. */
    function arbRow(arb, liveData) {
        const P = ARB.prefs, T = Math.max(1, P.stake || 0);
        const prog = ARB.progress?.[arb.key];
        const row = { ...arb, prog };
        if (!prog) {
            const s = arbStakes(arb.odds, T, P.round);
            row.stakes = s.st; row.whole = s.whole; row.exact = s.exact && P.round;
            row.cur = arb.odds.slice(); row.odds0 = arb.odds.slice();
            const profit = Math.min(s.st[0] * arbDec(arb.odds[0]), s.st[1] * arbDec(arb.odds[1])) - s.st[0] - s.st[1];
            row.profit = Math.abs(profit) < 0.005 ? 0 : profit;
            return row;
        }
        const placed = prog.placed, other = 1 - placed;
        row.books = prog.books; row.odds0 = prog.odds.slice(); row.whole = prog.stakes.every(v => Math.round(v) === v);
        row.cur = prog.odds.slice();
        let st = prog.stakes.slice();
        if (prog.done) {
            row.profit = Math.min(st[0] * arbDec(row.cur[0]), st[1] * arbDec(row.cur[1])) - st[0] - st[1];
        } else {
            const now = arbPriceAt(liveData, prog, prog.books[other], other ? 'under' : 'over');
            row.gone = now == null;
            if (!row.gone) row.cur[other] = now;
            const ret = st[placed] * arbDec(prog.odds[placed]);
            let h = ret / arbDec(row.cur[other]);
            if (row.whole) {
                const f = Math.floor(h), c = Math.ceil(h);
                const pf = Math.min(ret, f * arbDec(row.cur[other])) - st[placed] - f, pc = Math.min(ret, c * arbDec(row.cur[other])) - st[placed] - c;
                h = pf >= pc ? f : c;
            }
            st[other] = h;
            row.profit = row.gone ? null : Math.min(ret, h * arbDec(row.cur[other])) - st[placed] - h;
        }
        if (row.profit != null && Math.abs(row.profit) < 0.005) row.profit = 0;
        row.stakes = st;
        row.closed = !prog.done && (row.gone || row.profit < 0);
        return row;
    }

    function arbStatus(r) {
        if (!r.prog) return null;
        const other = 1 - r.prog.placed, bk = fmtBook(r.books[other]);
        if (r.prog.done) return { cls: 'is-done', text: `Both legs placed — ${arbUsd(r.profit)} locked in.` };
        if (r.gone) return { cls: 'is-closed', text: `${bk} no longer offers the ${other ? 'Under' : 'Over'} at this line. Check the book, or hedge at another line.` };
        if (r.closed) return { cls: 'is-closed', text: `Arb closed — ${bk} moved. Hedging now at ${fmtOdds(r.cur[other])} limits your loss to ${arbUsd(r.profit)}; or wait for the price to come back.` };
        const moved = r.cur[other] !== r.odds0[other];
        const when = ARB.checked[r.key] ? 'just now' : 'when the odds last refreshed';
        return { cls: 'is-live', text: `Leg ${r.prog.placed + 1} placed. Re-checked ${bk} ${when}${moved ? ' — odds moved, hedge recalculated.' : ' — still good.'} Bet ${arbMoney(r.stakes[other], r.whole)} to lock ${arbUsd(r.profit)}.` };
    }

    function arbAgeHtml(min) {
        if (min == null) return '<span class="arbx-age">—</span>';
        const cls = min <= 3 ? 'is-new' : min >= 10 ? 'is-old' : '';
        const txt = min < 60 ? min + 'm' : Math.round(min / 60) + 'h';
        return `<span class="arbx-age ${cls}">${txt}</span>`;
    }
    function arbVerify(r) {
        if (r.prog) return '';
        const why = [];
        if (r.pct >= 4) why.push('Unusually large arb — often a stale line or different rules at one book.');
        if (r.age != null && r.age >= 10) why.push(`Found ${r.age} min ago — the price may have moved.`);
        return why.join(' ');
    }

    /** A short message at the bottom of the screen (e.g. an arb closed when its prices were reloaded). */
    function arbToast(container, text) {
        let el = document.querySelector('.arbx-toast');
        if (!el) { el = document.createElement('div'); el.className = 'arbx-toast'; el.setAttribute('role', 'status'); document.body.appendChild(el); }
        el.textContent = text;
        el.hidden = false;
        clearTimeout(el._t);
        el._t = setTimeout(() => { el.hidden = true; }, 4000);
    }

    /** The VERIFY note: why the arb is flagged, what to check at both books, and a way to reload the prices. */
    function arbVerifyNote(r, verify) {
        const t = ARB.reloaded[r.key];
        const when = t ? (Date.now() - t < 60000 ? 'Prices reloaded just now — still showing.' : `Prices reloaded ${Math.round((Date.now() - t) / 60000)} min ago.`) : '';
        return `<div class="arbx-status is-verify"><i></i><span>${escHtml(verify)} Before betting, open both books and confirm the player, line and price still match, and that both grade the prop the same way.${when ? ' <b>' + escHtml(when) + '</b>' : ''}</span>
            <span class="arbx-verify__acts"><button type="button" class="arbx-link" data-arb-reload="${escHtml(r.key)}">Reload prices</button><button type="button" class="arbx-link" data-arb-verify="${escHtml(r.key)}">Hide</button></span></div>`;
    }

    function arbLegHtml(r, i) {
        const p = r.prog, placedLeg = p && (p.placed === i || p.done), hedge = p && !p.done && p.placed !== i;
        const bk = r.books[i], url = ARB_BOOK_URLS[bk];
        const odds = r.cur[i], moved = hedge && r.odds0[i] !== odds && !r.gone;
        const tag = placedLeg ? 'PLACED' : hedge ? 'HEDGE' : 'BET';
        const state = placedLeg ? 'is-placed' : hedge ? (r.closed ? 'is-hedge is-closed' : 'is-hedge') : '';
        const ret = r.stakes[i] * arbDec(odds);
        const ck = `<button type="button" class="arbx-ck" data-arb-place="${escHtml(r.key)}" data-leg="${i}" aria-pressed="${!!placedLeg}"
            title="${placedLeg ? 'Placed — tap to undo' : hedge ? 'Tick once the hedge is placed' : 'Tick once this bet is placed'}">${placedLeg ? '✓' : ''}</button>`;
        const inner = `<span class="arbx-leg__l">
                <span class="arbx-leg__odds">${moved ? `<s>${escHtml(fmtOdds(r.odds0[i]))}</s>` : ''}<b>${escHtml(r.gone && hedge ? '—' : fmtOdds(odds))}</b></span>
                <span class="arbx-leg__bk">${arbMobile.matches ? (i ? 'Under' : 'Over') + ' · ' : ''}${escHtml(fmtBook(bk))}${url ? '<span class="arbx-leg__how"> · homepage</span>' : '<em> · not linked</em>'}</span>
            </span>
            <span class="arbx-leg__r"><span class="arbx-leg__tag">${tag}</span><span class="arbx-leg__stake">${escHtml(arbMoney(r.stakes[i], r.whole))}</span></span>`;
        const tip = (url ? `Opens ${fmtBook(bk)} — find the player there` : `${fmtBook(bk)} isn't linked from xstatiq — place this one in their app`) + ` · returns ${arbUsd(ret)}`;
        return `<div class="arbx-leg ${state}">${ck}${url
            ? `<a class="arbx-leg__link" href="${escHtml(url)}" target="_blank" rel="noopener" title="${escHtml(tip)}">${inner}</a>`
            : `<span class="arbx-leg__link is-unlinked" title="${escHtml(tip)}">${inner}</span>`}</div>`;
    }

    function arbProfitHtml(r) {
        const cls = r.profit == null ? 'is-zero' : r.profit > 0 ? 'is-pos' : r.profit < 0 ? 'is-neg' : 'is-zero';
        const exactTip = r.exact ? ' title="Can\'t round to $1 at this stake without losing the profit — exact amounts shown."' : '';
        return `<b class="arbx-profit ${cls}">${r.profit == null ? '—' : r.profit === 0 ? '$0.00' : escHtml(arbSigned(r.profit))}</b>
            <span class="arbx-pct"${exactTip}>+${r.pct.toFixed(2)}%${r.exact ? ' · exact' : ''}</span>`;
    }

    function arbRowHtml(r, grouped) {
        const status = arbStatus(r), verify = arbVerify(r);
        const propUrl = `?${new URLSearchParams({ sport: r.sport, event: r.event, market: r.market, player: r.player })}`;
        const line = String(r.line).replace(/\.0$/, '');
        if (arbMobile.matches) {
            return `<article class="arbx-card${r.prog ? ' is-progress' : ''}">
                <div class="arbx-card__top">
                    <div class="arbx-card__prop"><a class="arbx-name" href="${escHtml(propUrl)}">${escHtml(r.player)}</a><span class="arbx-mkt">${escHtml(r.label)} <b>${escHtml(line)}</b></span><span class="arbx-sub">${escHtml(String(r.matchup || '').split(' @ ').map(t => shortTeam(t, r.sport)).join(' @ '))}${r.when ? ' · ' + escHtml(r.when) : ''}</span></div>
                    <div class="arbx-card__profit">${arbProfitHtml(r)}<span class="arbx-card__age">${arbAgeHtml(r.age)}</span></div>
                </div>
                <div class="arbx-card__legs">${arbLegHtml(r, 0)}${arbLegHtml(r, 1)}</div>
                ${status ? `<div class="arbx-status ${status.cls}">${escHtml(status.text)}</div>` : '<div class="arbx-card__hint">Tap a price to open the book · tick ○ once placed</div>'}
                ${verify ? (ARB.verify === r.key ? arbVerifyNote(r, verify) : `<button type="button" class="arbx-card__verify" data-arb-verify="${escHtml(r.key)}" aria-expanded="false">Verify: ${escHtml(verify)} <u>What to check ›</u></button>`) : ''}
            </article>`;
        }
        return `<div class="arbx-tr${r.prog ? ' is-progress' : ''}">
            <div class="arbx-grid arbx-tr__main">
                <div class="arbx-prop"><div class="arbx-prop__l1"><a class="arbx-name" href="${escHtml(propUrl)}">${escHtml(r.player)}</a><span class="arbx-mkt">${escHtml(r.label)} <b>${escHtml(line)}</b></span></div>
                    <div class="arbx-sub">${grouped ? '' : escHtml(r.matchup) + ' · '}${escHtml(r.when || '')}</div></div>
                ${arbLegHtml(r, 0)}${arbLegHtml(r, 1)}
                <div class="arbx-profitcell">${arbProfitHtml(r)}</div>
                <div class="arbx-found">${arbAgeHtml(r.age)}${verify ? `<button type="button" class="arbx-verify${ARB.verify === r.key ? ' is-on' : ''}" data-arb-verify="${escHtml(r.key)}" aria-expanded="${ARB.verify === r.key}" title="${escHtml(verify)}">VERIFY</button>` : ''}</div>
            </div>
            ${status ? `<div class="arbx-status ${status.cls}"><i></i>${escHtml(status.text)}</div>` : ''}
            ${verify && ARB.verify === r.key ? arbVerifyNote(r, verify) : ''}
        </div>`;
    }

    function arbSeg(key, opts) {
        return opts.map(([v, l]) => `<button type="button" class="${ARB.prefs[key] === v ? 'is-on' : ''}" data-arb-set="${key}" data-val="${v}">${l}</button>`).join('');
    }

    /** Draws the dynamic parts of the view (controls state, tray, list). */
    function arbDraw(container, sportKey) {
        const P = ARB.prefs, all = container._arbs || [], liveOf = sp => ARB.data[sp];
        const data = liveOf(sportKey);
        // Book exposure: how many arbs each book is in (before exclusions).
        const counts = {};
        all.forEach(a => a.books.forEach(b => { counts[b] = (counts[b] || 0) + 1; }));
        const included = bk => !P.excl[bk];
        const visibleArbs = Object.keys(P.excl).some(k => P.excl[k])
            ? arbCompute(sportKey, data, bk => (!statsightAjax.activeBooks || statsightAjax.activeBooks.includes(bk)) && included(bk)) : all;

        // In-progress arbs always show (synthesized from the saved record when the arb itself is gone).
        const byKey = new Map(visibleArbs.map(a => [a.key, a]));
        Object.entries(ARB.progress || {}).forEach(([key, p]) => {
            if (p.sport !== sportKey || p.done || byKey.has(key)) return;
            byKey.set(key, { key, sport: p.sport, event: p.event, market: p.market, label: p.label, player: p.player, line: p.line,
                matchup: p.matchup, when: p.when, odds: p.odds, books: p.books, pct: (1 / (arbIp(p.odds[0]) + arbIp(p.odds[1])) - 1) * 100 });
        });
        const q = ARB.q.trim().toLowerCase();
        let rows = [...byKey.values()].map(a => {
            const r = arbRow(a, data);
            r.age = ARB.ages[a.key + '|' + a.books.join('|') + '|' + a.odds.join('|')] ?? null;
            return r;
        }).filter(r => r.prog || ((!q || (r.player + ' ' + r.matchup + ' ' + r.label).toLowerCase().includes(q)) && r.pct >= P.min && (!P.fresh || (r.age != null && r.age < 10))));
        rows.sort((a, b) => P.sort === 'new' ? (a.age ?? 1e9) - (b.age ?? 1e9) : b.pct - a.pct);

        // Controls state
        const nBooks = Object.keys(counts).length, nEx = Object.keys(counts).filter(b => P.excl[b]).length;
        container.querySelector('[data-arb-books-label]').textContent = nEx ? `${nBooks - nEx}/${nBooks}` : `All ${nBooks}`;
        container.querySelector('[data-arb-heavy]').hidden = !Object.entries(counts).some(([b, n]) => n >= 5 && !P.excl[b]);
        container.querySelector('[data-arb-pop-btn="books"]').classList.toggle('is-active', ARB.pop === 'books' || nEx > 0);
        container.querySelector('[data-arb-sort-label]').textContent = { profit: 'Profit', new: 'Newest', game: 'By game' }[P.sort];
        container.querySelector('[data-arb-count]').textContent = rows.length;
        container.querySelector('[data-arb-mins]').innerHTML = arbSeg('min', [[0, 'Any'], [1, '1%+'], [2, '2%+']]);
        const fresh = container.querySelector('[data-arb-fresh]');
        fresh.classList.toggle('is-on', P.fresh);
        fresh.setAttribute('aria-pressed', String(P.fresh));
        container.querySelector('[data-arb-round]').setAttribute('aria-checked', String(P.round));
        container.querySelectorAll('[data-arb-pop]').forEach(el => { el.hidden = el.dataset.arbPop !== ARB.pop; });
        container.querySelectorAll('[data-arb-pop-btn]').forEach(el => el.setAttribute('aria-expanded', String(el.dataset.arbPopBtn === ARB.pop)));
        if (ARB.pop === 'books') {
            container.querySelector('[data-arb-pop="books"] .arbx-pop__list').innerHTML = Object.entries(counts).sort((a, b) => b[1] - a[1]).map(([bk, n]) =>
                `<button type="button" class="arbx-bookopt${P.excl[bk] ? ' is-off' : ''}" data-arb-excl="${escHtml(bk)}" role="menuitemcheckbox" aria-checked="${!P.excl[bk]}">
                    <span class="arbx-check">${P.excl[bk] ? '' : '✓'}</span><span class="arbx-bookopt__name">${escHtml(fmtBook(bk))}</span><span class="arbx-bookopt__n${n >= 5 ? ' is-heavy' : ''}">${n}</span></button>`).join('')
                || '<p class="arbx-pop__help">No arbs right now.</p>';
        }
        if (ARB.pop === 'sort') {
            container.querySelector('[data-arb-pop="sort"]').innerHTML = [['profit', 'Profit', 'Biggest arb first'], ['new', 'Newest', 'Most recently found first'], ['game', 'By game', 'Grouped, see book overlap per game']]
                .map(([v, l, d]) => `<button type="button" class="arbx-menuopt${P.sort === v ? ' is-on' : ''}" data-arb-sort="${v}"><b>${l}</b><span>${d}</span></button>`).join('');
        }
        arbDrawAlert(container);

        // Tray: every sport's hedges still to place, whatever the filters.
        const tray = Object.entries(ARB.progress || {}).filter(([, p]) => !p.done).map(([key, p]) => {
            const r = arbRow({ key, sport: p.sport, event: p.event, market: p.market, label: p.label, player: p.player, line: p.line, matchup: p.matchup, when: p.when, odds: p.odds, books: p.books, pct: 0 }, liveOf(p.sport));
            const o = 1 - p.placed, bk = fmtBook(p.books[o]), url = ARB_BOOK_URLS[p.books[o]];
            const msg = r.gone ? `${bk} no longer offers this line — check the book.` : r.closed ? `Arb closed at ${bk} — hedge to cap the loss, or wait.`
                : `Hedge: ${o ? 'Under' : 'Over'} ${fmtOdds(r.cur[o])} at ${bk} · bet ${arbMoney(r.stakes[o], r.whole)}`;
            return `<div class="arbx-tray__item">
                <div class="arbx-tray__text"><span class="arbx-tray__name">${escHtml(p.player)} <span>${escHtml(p.label)} <b>${escHtml(String(p.line).replace(/\.0$/, ''))}</b></span></span>
                    <span class="arbx-tray__msg${r.closed ? ' is-closed' : ''}">${escHtml(msg)}</span></div>
                <b class="arbx-profit ${r.profit == null ? 'is-zero' : r.profit > 0 ? 'is-pos' : r.profit < 0 ? 'is-neg' : 'is-zero'}">${r.profit == null ? '—' : escHtml(arbSigned(r.profit))}</b>
                ${url ? `<a class="arbx-btn" href="${escHtml(url)}" target="_blank" rel="noopener">Open ${escHtml(bk)} ›</a>` : `<span class="arbx-tray__nolink">${escHtml(bk)} · not linked</span>`}
                <button type="button" class="arbx-link" data-arb-hedged="${escHtml(key)}">Mark hedged</button>
            </div>`;
        });
        const trayEl = container.querySelector('[data-arb-tray]');
        trayEl.hidden = !tray.length;
        trayEl.innerHTML = tray.length ? `<div class="arbx-tray__head"><i></i>IN PROGRESS · ${tray.length}<span>Saved until both legs are placed</span></div>${tray.join('')}` : '';

        // List
        const list = container.querySelector('[data-arb-list]');
        if (!rows.length) {
            list.innerHTML = all.length || Object.keys(data || {}).length
                ? '<div class="arbx-empty"><b>No arbs match these filters</b><span>Try Any profit, turn off Fresh only, or include more books.</span></div>'
                : '<div class="arbx-empty"><b>No arbitrage right now</b><span>An arb appears when the best Over at one book and the best Under at another add up to under 100%. They close fast — check back often.</span></div>';
            return;
        }
        let groups = [{ head: null, rows }];
        if (P.sort === 'game') {
            const m = new Map();
            rows.forEach(r => { if (!m.has(r.event)) m.set(r.event, []); m.get(r.event).push(r); });
            groups = [...m.values()].map(rs => ({ head: rs[0], rows: rs, sum: rs.reduce((s, r) => s + (r.profit || 0), 0) })).sort((a, b) => b.sum - a.sum);
        }
        const groupHead = g => g.head ? (arbMobile.matches
            ? `<div class="arbx-ghead"><b>${escHtml(g.head.matchup)}</b><span class="arbx-ghead__sum">+${escHtml(arbUsd(g.sum))}</span></div>`
            : `<div class="arbx-ghead"><b>${escHtml(g.head.matchup)}</b><span>${escHtml(g.head.when || '')} · ${g.rows.length} arb${g.rows.length === 1 ? '' : 's'}</span><span class="arbx-ghead__sum">+${escHtml(arbUsd(g.sum))}</span></div>`) : '';
        const body = groups.map(g => groupHead(g) + g.rows.map(r => arbRowHtml(r, !!g.head)).join('')).join('');
        list.innerHTML = arbMobile.matches ? `<div class="arbx-cards">${body}</div>`
            : `<div class="arbx-table"><div class="arbx-table__in"><div class="arbx-grid arbx-thead"><span>PROP</span><span>OVER</span><span>UNDER</span><span>PROFIT ▾</span><span>FOUND</span></div>${body}</div></div>
               <p class="arbx-hint">Tap a price to open the book · tick <i class="arbx-ckdemo"></i> once a bet is placed and we'll re-check the other side.</p>`;
    }

    function arbDrawAlert(container) {
        const btn = container.querySelector('[data-arb-pop-btn="alert"]'), a = ARB.alert;
        btn.classList.toggle('is-on', !!a?.on);
        btn.querySelector('span:last-child').textContent = a?.on ? `Alerts on · ${a.min}%+` : 'Alert me';
        if (ARB.pop !== 'alert') return;
        const pop = container.querySelector('[data-arb-pop="alert"]');
        if (!a) { pop.innerHTML = '<p class="arbx-pop__help">Loading…</p>'; return; }
        const seg = (key, opts) => opts.map(([v, l]) => `<button type="button" class="${a.draft[key] === v ? 'is-on' : ''}" data-arb-alert-set="${key}" data-val="${v}">${l}</button>`).join('');
        const needPush = a.draft.channel !== 'email' && !a.has_push;
        pop.innerHTML = `
            <div class="arbx-pop__title"><b>New arb alerts</b><span>We'll ping you when a matching arb appears at your books.</span></div>
            <div class="arbx-fgroup"><span class="arbx-flabel">MIN PROFIT</span><div class="arbx-seg">${seg('min', [[1, '1%+'], [2, '2%+'], [3, '3%+']])}</div></div>
            <div class="arbx-fgroup"><span class="arbx-flabel">SEND TO</span><div class="arbx-seg">${seg('channel', [['push', 'Push'], ['email', 'Email'], ['both', 'Both']])}</div></div>
            ${needPush ? `<p class="arbx-pop__warn">Push isn't set up on any of your devices yet. Turn it on under <a href="${escHtml(statsightAjax.accountUrl || '/my-account/')}">Account → Alerts</a>, or choose Email.</p>` : ''}
            <p class="arbx-pop__ctx">Sports: <b>All</b> · Books: <b>${a.books ? 'My books (' + a.books + ')' : 'All books'}</b></p>
            <div class="arbx-pop__foot">${a.on ? '<button type="button" class="arbx-link is-danger" data-arb-alert-off>Turn off</button>' : '<span></span>'}
                <button type="button" class="arbx-btn" data-arb-alert-save>${a.on ? 'Update' : 'Turn on alerts'}</button></div>`;
    }

    function arbAlertCall(params) {
        return fetch(statsightAjax.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'statsight_arb_alert', nonce: statsightAjax.nonce, ...params }) })
            .then(r => r.json()).then(j => { if (j.success) ARB.alert = { ...j.data, draft: { min: j.data.min, channel: j.data.channel } }; });
    }

    /** Fetches every sport the view needs (this one plus any with hedges in progress), then the arbs' ages. */
    function arbLoad(container, sportKey) {
        const sports = new Set([sportKey]);
        Object.values(ARB.progress || {}).forEach(p => { if (!p.done && p.sport) sports.add(p.sport); });
        return Promise.all([...sports].map(sp => fetch(`${statsightAjax.url}?${new URLSearchParams({ action: 'statsight_get_all_props', nonce: statsightAjax.nonce, sport: sp })}`)
            .then(r => r.json()).then(j => { if (j.success) ARB.data[sp] = j.data; }).catch(() => {})))
            .then(function () {
                const active = bk => !statsightAjax.activeBooks || statsightAjax.activeBooks.includes(bk);
                container._arbs = arbCompute(sportKey, ARB.data[sportKey], active);
                Object.entries(ARB.progress || {}).forEach(([k, p]) => { if (!p.done && sports.has(p.sport)) ARB.checked[k] = Date.now(); });
                // Arb count on the view switcher (green when there are any)
                const btn = container.closest('.league-panel')?.querySelector('.panel-view-btn[data-view="arb"]');
                if (btn) {
                    btn.querySelector('.arb-count-badge')?.remove();
                    const badge = document.createElement('span');
                    badge.className = 'arb-count-badge' + (container._arbs.length ? '' : ' arb-count-badge--empty');
                    badge.textContent = container._arbs.length;
                    btn.appendChild(badge);
                }
                arbDraw(container, sportKey);
                const need = container._arbs.filter(a => !((a.key + '|' + a.books.join('|') + '|' + a.odds.join('|')) in ARB.ages));
                if (!need.length) return;
                return fetch(statsightAjax.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ action: 'statsight_arb_ages', nonce: statsightAjax.nonce,
                        arbs: JSON.stringify(need.map(a => ({ e: a.event, m: a.market, p: a.player, l: a.line, ob: a.books[0], oo: a.odds[0], ub: a.books[1], uo: a.odds[1] }))) }) })
                    .then(r => r.json()).then(function (j) {
                        if (!j.success) return;
                        need.forEach((a, i) => { ARB.ages[a.key + '|' + a.books.join('|') + '|' + a.odds.join('|')] = j.data[i]; });
                        arbDraw(container, sportKey);
                    });
            });
    }

    function renderArbView(panel, sportKey) {
        const container = panel.querySelector('.panel-arb-view');
        if (!container) return;

        if (statsightAjax.plan !== 'sharp') {
            container.innerHTML = `
                <div class="arb-upsell">
                    <div class="arb-upsell__icon">&#x26A1;</div>
                    <h3 class="arb-upsell__title">Arbitrage is a Sharp feature</h3>
                    <p class="arb-upsell__desc">Automatically scan the props and books we track for arbs: two bets that pay the same whichever side wins, at the shown prices. No game needs to be open.</p>
                    <a class="arb-upsell__btn" href="${statsightAjax.homeUrl}">Upgrade to Sharp</a>
                </div>`;
            return;
        }

        if (!container.dataset.wired) {
            container.dataset.wired = '1';
            const P = ARB.prefs;
            container.innerHTML = `<div class="arbx">
                <div class="arbx-head">
                    <div class="arbx-head__text"><h2 class="arbx-title">Arbitrage</h2><p class="arbx-subtitle">Bet both sides at two books: at the shown prices, you get the same return whichever side wins. Arbs close fast — act on fresh ones.</p></div>
                    <div class="arbx-stakebar"><label class="arbx-stake"><span class="arbx-stake__label">Total stake</span><span class="arbx-stake__box"><span>$</span><input type="number" min="1" step="1" inputmode="decimal" value="${escHtml(String(P.stake))}" data-arb-stake aria-label="Total stake in dollars"></span></label><button type="button" class="arbx-switch" role="switch" aria-checked="${P.round}" data-arb-round><span class="arbx-switch__track"><span></span></span>Round to $1</button></div>
                    <div class="arbx-popwrap arbx-popwrap--alert"><button type="button" class="arbx-alertbtn" data-arb-pop-btn="alert" aria-expanded="false"><i></i><span>Alert me</span></button>
                            <div class="arbx-pop arbx-pop--alert" data-arb-pop="alert" hidden></div></div>
                </div>
                <div class="arbx-controls">
                    <label class="arbx-search"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" placeholder="Search team or player" data-arb-q aria-label="Search arbs"></label>
                    <span class="arbx-minwrap"><span class="arbx-minlabel">Min profit</span><span class="arbx-seg" data-arb-mins></span></span>
                    <button type="button" class="arbx-chipbtn" data-arb-fresh aria-pressed="false" title="Hide arbs found 10+ minutes ago"><span class="arbx-check"></span>Fresh only</button>
                    <div class="arbx-popwrap arbx-popwrap--books"><button type="button" class="arbx-dropbtn" data-arb-pop-btn="books" aria-expanded="false">Books <span class="arbx-mono" data-arb-books-label></span><i class="arbx-heavy" data-arb-heavy title="Some books are in 5+ arbs" hidden></i><span class="arbx-caret"></span></button>
                        <div class="arbx-pop arbx-pop--books" data-arb-pop="books" hidden><p class="arbx-pop__help">Uncheck books you're limited at. Amber = in 5+ arbs, where accounts get limited fastest.</p><div class="arbx-pop__list"></div></div></div>
                    <span class="arbx-spacer"></span>
                    <span class="arbx-count"><b data-arb-count>0</b> arbs</span>
                    <div class="arbx-popwrap arbx-popwrap--sort"><button type="button" class="arbx-dropbtn" data-arb-pop-btn="sort" aria-expanded="false">Sort <b data-arb-sort-label></b><span class="arbx-caret"></span></button>
                        <div class="arbx-pop arbx-pop--sort" data-arb-pop="sort" hidden></div></div>
                </div>
                <div class="arbx-tray" data-arb-tray hidden></div>
                <div data-arb-list><div class="empty-state empty-state--loading"><p class="empty-state__title">Scanning for arbitrage bets&hellip;</p></div></div>
                <p class="arbx-disclaimer">Profit assumes both bets are accepted at the listed odds. Books may limit or void arb bets, and lines can differ slightly between books (check rules for pushes and player status). 21+ · Bet responsibly.</p>
            </div>`;
            arbWire(container, sportKey);
        }

        const start = ARB.progress ? Promise.resolve() : fetch(`${statsightAjax.url}?${new URLSearchParams({ action: 'statsight_arb_progress', nonce: statsightAjax.nonce })}`)
            .then(r => r.json()).then(j => { ARB.progress = j.success && j.data && !Array.isArray(j.data) ? j.data : {}; }).catch(() => { ARB.progress = {}; });
        start.then(() => arbLoad(container, sportKey));

        // Refresh while the view is open: every 20 s with a hedge waiting, otherwise every minute.
        clearTimeout(container._arbTimer);
        const tick = function () {
            const waiting = Object.values(ARB.progress || {}).some(p => !p.done);
            container._arbTimer = setTimeout(function () {
                if (!container.hidden && !document.hidden && document.contains(container)) arbLoad(container, sportKey).finally(tick);
                else tick();
            }, waiting ? 20000 : 60000);
        };
        tick();
    }

    function arbWire(container, sportKey) {
        const redraw = () => arbDraw(container, sportKey);
        let stakeTimer = null;
        container.querySelector('[data-arb-stake]').addEventListener('input', function () {
            clearTimeout(stakeTimer);
            stakeTimer = setTimeout(() => { ARB.prefs.stake = Math.max(0, parseFloat(this.value) || 0); arbSavePrefs(); redraw(); }, 200);
        });
        let qTimer = null;
        container.querySelector('[data-arb-q]').addEventListener('input', function () {
            clearTimeout(qTimer);
            qTimer = setTimeout(() => { ARB.q = this.value; redraw(); }, 150);
        });
        container.addEventListener('click', function (e) {
            const t = e.target;
            const popBtn = t.closest('[data-arb-pop-btn]');
            if (popBtn) {
                const which = popBtn.dataset.arbPopBtn;
                ARB.pop = ARB.pop === which ? null : which;
                if (ARB.pop === 'alert') { ARB.alert = null; arbAlertCall({ op: 'get' }).then(redraw); }
                redraw();
                return;
            }
            if (t.closest('[data-arb-round]')) { ARB.prefs.round = !ARB.prefs.round; arbSavePrefs(); redraw(); return; }
            if (t.closest('[data-arb-fresh]')) { ARB.prefs.fresh = !ARB.prefs.fresh; arbSavePrefs(); redraw(); return; }
            const set = t.closest('[data-arb-set]');
            if (set) { ARB.prefs[set.dataset.arbSet] = parseFloat(set.dataset.val); arbSavePrefs(); redraw(); return; }
            const ex = t.closest('[data-arb-excl]');
            if (ex) { const b = ex.dataset.arbExcl; ARB.prefs.excl[b] = !ARB.prefs.excl[b]; if (!ARB.prefs.excl[b]) delete ARB.prefs.excl[b]; arbSavePrefs(); redraw(); return; }
            const so = t.closest('[data-arb-sort]');
            if (so) { ARB.prefs.sort = so.dataset.arbSort; ARB.pop = null; arbSavePrefs(); redraw(); return; }
            const aset = t.closest('[data-arb-alert-set]');
            if (aset && ARB.alert) { const v = aset.dataset.val; ARB.alert.draft[aset.dataset.arbAlertSet] = /^\d+$/.test(v) ? parseInt(v, 10) : v; redraw(); return; }
            if (t.closest('[data-arb-alert-save]') && ARB.alert) { arbAlertCall({ op: 'set', min: ARB.alert.draft.min, channel: ARB.alert.draft.channel }).then(() => { ARB.pop = null; redraw(); }); return; }
            if (t.closest('[data-arb-alert-off]')) { arbAlertCall({ op: 'off' }).then(() => { ARB.pop = null; redraw(); }); return; }
            const vb = t.closest('[data-arb-verify]');
            if (vb) { ARB.verify = ARB.verify === vb.dataset.arbVerify ? null : vb.dataset.arbVerify; redraw(); return; }
            const rl = t.closest('[data-arb-reload]');
            if (rl) {
                const key = rl.dataset.arbReload;
                rl.disabled = true; rl.textContent = 'Reloading…';
                arbLoad(container, sportKey).then(function () {
                    ARB.reloaded[key] = Date.now();
                    // If the arb is gone after the reload, say so instead of leaving the row to vanish silently.
                    if (!arbFind(container, key)) { ARB.verify = null; arbToast(container, 'That arb has closed — the prices moved.'); }
                    redraw();
                });
                return;
            }
            const place = t.closest('[data-arb-place]');
            if (place) { e.preventDefault(); arbTogglePlace(container, sportKey, place.dataset.arbPlace, parseInt(place.dataset.leg, 10)); return; }
            const hedged = t.closest('[data-arb-hedged]');
            if (hedged) { arbMarkHedged(container, sportKey, hedged.dataset.arbHedged); return; }
            if (ARB.pop && !t.closest('.arbx-popwrap')) { ARB.pop = null; redraw(); }
        });
        document.addEventListener('mousedown', function (e) {
            if (ARB.pop && document.contains(container) && !container.hidden && !e.target.closest('.arbx-popwrap')) { ARB.pop = null; redraw(); }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && ARB.pop && document.contains(container)) { ARB.pop = null; redraw(); }
        });
        arbMobile.addEventListener('change', redraw);
    }

    /** Find the arb (or its saved record) behind a row key. */
    function arbFind(container, key) {
        return (container._arbs || []).find(a => a.key === key) || null;
    }

    function arbTogglePlace(container, sportKey, key, leg) {
        ARB.progress = ARB.progress || {};
        const p = ARB.progress[key];
        if (p && (p.placed === leg || p.done)) {               // tapping a placed leg undoes the whole thing
            delete ARB.progress[key];
        } else if (p && p.placed !== leg) {                  // the hedge leg: both placed
            arbMarkHedged(container, sportKey, key);
            return;
        } else {
            const a = arbFind(container, key);
            if (!a) return;
            const r = arbRow(a, ARB.data[sportKey]);
            ARB.progress[key] = { placed: leg, done: false, odds: a.odds.slice(), books: a.books.slice(), stakes: r.stakes.slice(),
                sport: a.sport, event: a.event, market: a.market, label: a.label, player: a.player, line: a.line, matchup: a.matchup, when: a.when, t: Math.floor(Date.now() / 1000) };
            ARB.checked[key] = Date.now();
        }
        arbSaveProgress();
        arbDraw(container, sportKey);
        // Re-check the other book straight away.
        if (ARB.progress[key]) arbLoad(container, sportKey);
    }

    function arbMarkHedged(container, sportKey, key) {
        const p = ARB.progress?.[key];
        if (!p) return;
        const r = arbRow({ key, sport: p.sport, event: p.event, market: p.market, label: p.label, player: p.player, line: p.line, matchup: p.matchup, when: p.when, odds: p.odds, books: p.books, pct: 0 }, ARB.data[p.sport]);
        // Lock in the hedge at the price it was placed at.
        p.odds = r.cur.slice();
        p.stakes = r.stakes.map(v => Math.round(v * 100) / 100);
        p.done = true;
        arbSaveProgress();
        arbDraw(container, sportKey);
    }

    // ── Sharp Moves ────────────────────────────────────────────────────────

    // Market key → human label (reuse SPORT_MARKETS labels where possible)
    // MARKET_LABELS and fmtBook/fmtMarket are defined globally above.

    /**
     * Fetch line movement data for all of today's events and render the Sharp Moves view.
     * No game detail needs to be open — data comes directly from the DB via the server.
     */
    // ── Sharp Moves ───────────────────────────────────────────────────────
    // Props whose main line moved across several books (inc/sharp-moves.php), with the books that haven't moved yet
    // surfaced as the bet. Filters persist on this device; the list refreshes every minute while open.
    const SM_PREFS_KEY = 'xs_sm_prefs';
    const SM = {
        prefs: (function () {
            const d = { win: 360, min: 5, steam: false, sort: 'new' };
            try { return Object.assign(d, JSON.parse(localStorage.getItem(SM_PREFS_KEY) || '{}')); } catch (e) { return d; }
        })(),
        data: {}, st: {}, timers: {},
    };
    const SM_STALE = 15 * 60;   // seconds since we last confirmed a lagging price (pregame odds refresh every ~10 min)
    const smSavePrefs = () => { try { localStorage.setItem(SM_PREFS_KEY, JSON.stringify(SM.prefs)); } catch (e) { /* private mode */ } };
    const smSt = s => SM.st[s] || (SM.st[s] = { q: '', market: '', open: {} });
    const smAm = o => o == null ? '—' : (o > 0 ? '+' : '') + o;
    const smLine = v => (Math.round(v * 2) / 2).toFixed(1);
    const smAgo = sec => sec < 60 ? Math.max(0, Math.round(sec)) + 's' : sec < 3600 ? Math.round(sec / 60) + 'm' : Math.round(sec / 3600) + 'h';
    const smAttr = v => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const SM_SIG = [['Moderate', '#8b9099'], ['Strong', '#f5b83d'], ['Steam', '#22c55e']];

    function renderSharpMoves(panel, sportKey) {
        const container = panel.querySelector('.panel-sharp-view');
        if (!container) return;
        smBind(container, panel, sportKey);
        if (statsightAjax.plan !== 'sharp') {
            container.innerHTML = `<div class="mvx"><div class="mvx-empty">Sharp Moves is part of the Sharp plan. <a href="${smAttr(statsightAjax.homeUrl || '/pricing/')}">See plans ›</a></div></div>`;
            return;
        }
        if (SM.data[sportKey]) smDraw(panel, sportKey); else container.innerHTML = '<div class="mvx"><div class="mvx-empty">Finding line moves…</div></div>';
        smLoad(panel, sportKey);
        clearInterval(SM.timers[sportKey]);
        SM.timers[sportKey] = setInterval(function () {
            if (panel.dataset.view !== 'sharp' || !panel.classList.contains('is-active') || document.hidden) return;
            smLoad(panel, sportKey);
        }, 60000);
    }
    function smLoad(panel, sportKey) {
        const params = new URLSearchParams({ action: 'statsight_get_sharp_moves', nonce: statsightAjax.nonce, sport: sportKey });
        return fetch(`${statsightAjax.url}?${params}`).then(r => r.json()).then(function (json) {
            if (!json.success) throw new Error(json.data?.message || 'Request failed');
            SM.data[sportKey] = json.data;
            SM.data[sportKey].loadedAt = Date.now() / 1000;
            smDraw(panel, sportKey);
        }).catch(function (err) {
            if (!SM.data[sportKey]) panel.querySelector('.panel-sharp-view').innerHTML = `<div class="mvx"><div class="mvx-empty">Couldn’t load line moves (${escHtml(err.message)}).</div></div>`;
        });
    }

    function smRows(sportKey) {
        const D = SM.data[sportKey], st = smSt(sportKey), P = SM.prefs;
        const now = D.now + (Date.now() / 1000 - D.loadedAt);
        const q = st.q.trim().toLowerCase();
        const base = (D.moves || []).filter(m => now - m.last <= P.win * 60 && m.pct >= P.min && (!P.steam || m.steam)
            && (!q || (m.player + ' ' + m.matchup + ' ' + m.label).toLowerCase().includes(q)));
        const list = base.filter(m => !st.market || m.market === st.market);
        list.sort(P.sort === 'big' ? (a, b) => b.pct - a.pct : P.sort === 'sig' ? (a, b) => b.level - a.level || b.last - a.last : (a, b) => b.last - a.last);
        return { base, list, now };
    }

    function smGame(m, sportKey) {
        const [away, home] = String(m.matchup).split(' @ ');
        const g = home ? `${shortTeam(away, sportKey)} @ ${shortTeam(home, sportKey)}` : m.matchup;
        const w = fmtGameWhen(m.event, m.start);
        return w ? `${g} · ${w}` : g;
    }
    function smChart(m) {
        const pts = m.chart.map((v, i) => [i, v]).filter(p => p[1] != null);
        if (pts.length < 2) return '<span class="smx-nochart">Not enough history to chart</span>';
        const vals = pts.map(p => p[1]), lo = Math.min(...vals), hi = Math.max(...vals), sp = Math.max(hi - lo, 0.5);
        const d = pts.map((p, k) => (k ? 'L' : 'M') + (p[0] * 300 / 23).toFixed(1) + ' ' + (58 - (p[1] - lo) / sp * 52).toFixed(1)).join(' ');
        return `<svg class="smx-chart" viewBox="0 0 300 64" preserveAspectRatio="none" aria-hidden="true"><path d="${d}" fill="none" stroke="${m.up ? '#4ade80' : '#f87171'}" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/></svg>`;
    }
    function smLag(m, now, mobile) {
        const l = m.pending[0];
        if (!l) return `<span class="smx-none">All books moved</span>`;
        const stale = l.seen != null && l.seen > SM_STALE;
        const seen = l.seen == null ? '' : (stale ? `checked ${smAgo(l.seen)} ago · may be gone` : `checked ${smAgo(l.seen)} ago`);
        const url = ARB_BOOK_URLS[l.bk];
        const side = m.up ? 'o' : 'u';
        const tip = stale ? 'Last confirmed over 15 minutes ago — check the book before betting' : 'This book hasn’t moved yet';
        const inner = mobile
            ? `<span class="smx-lag__l"><small>Still at old line · ${escHtml(fmtBook(l.bk))}</small><b class="mvx-mono">${side}${smLine(+l.line)} <em>${smAm(l.price)}</em></b></span><small class="smx-lag__seen">${escHtml(seen)}</small>`
            : `<span class="smx-lag__l"><b class="mvx-mono">${side}${smLine(+l.line)} <em>${smAm(l.price)}</em></b><small>${escHtml(fmtBook(l.bk))}</small><small class="smx-lag__seen">${escHtml(seen)}</small></span><span class="smx-lag__chev">›</span>`;
        const cls = `smx-lag${stale ? ' is-stale' : ''}${mobile ? ' smx-lag--m' : ''}`;
        return url ? `<a class="${cls}" href="${smAttr(url)}" target="_blank" rel="noopener" title="${smAttr(tip)}" data-sm="stop">${inner}</a>` : `<span class="${cls}" title="${smAttr(tip)}">${inner}</span>`;
    }
    function smSignal(m) {
        const [name, c] = SM_SIG[m.level - 1];
        return `<span class="smx-sig"><span class="smx-bars"><i style="background:${c}"></i><i style="background:${m.level >= 2 ? c : '#2a2f38'}"></i><i style="background:${m.level >= 3 ? c : '#2a2f38'}"></i></span><b style="color:${c}">${name}</b></span>
            <small>${m.moved}/${m.total} books · ${m.span < 60 ? m.span + ' min' : Math.round(m.span / 60) + 'h'}</small>`;
    }
    function smPropHref(m, sportKey) {
        return location.pathname + '?' + new URLSearchParams({ sport: sportKey, event: m.event, market: m.market, player: m.player }).toString();
    }

    function smDraw(panel, sportKey) {
        const container = panel.querySelector('.panel-sharp-view');
        const D = SM.data[sportKey], st = smSt(sportKey), P = SM.prefs;
        if (!D) return;
        const a = document.activeElement, keep = a && a.classList.contains('smx-search') && panel.contains(a) ? [a.selectionStart, a.selectionEnd] : null;
        const { base, list, now } = smRows(sportKey);
        const mobile = window.matchMedia('(max-width: 859px)').matches;
        const markets = [...new Set((D.moves || []).map(m => m.market))];
        const counts = m => base.filter(x => !m || x.market === m).length;
        const labelOf = mk => (D.moves.find(m => m.market === mk) || {}).label || mk;
        const seg = (cur, act, opts) => `<div class="mvx-seg">${opts.map(([v, l]) => `<button type="button" class="${String(v) === String(cur) ? 'is-on' : ''}" data-sm="${act}" data-v="${v}">${l}</button>`).join('')}</div>`;
        const checked = Math.max(0, Math.round(now - D.checked));

        const rows = list.map(m => {
            const open = !!st.open[m.key], dirC = m.up ? 'is-pos' : 'is-neg';
            const ago = now - m.last, agoC = ago <= 900 ? 'is-pos' : ago <= 3600 ? 'is-mid' : 'is-old';
            const news = m.news ? `<span class="smx-news" title="${smAttr((m.news.who === 'teammate' ? m.news.name + ' (' + m.news.status + '): ' : '') + m.news.text)}">NEWS</span>` : '';
            const move = `<span class="smx-move mvx-mono"><span class="smx-dim">${smLine(m.open)}</span><span class="smx-arrow">→</span><b>${smLine(m.cur)}</b></span>
                <small class="smx-dir ${dirC}">${m.up ? '▲' : '▼'} ${m.up ? '+' : '−'}${m.pct.toFixed(1)}% ${m.up ? 'OVER' : 'UNDER'}</small>`;
            const price = `<span class="mvx-mono smx-price"><span class="smx-dim">${smAm(m.j0)}</span> → <b>${smAm(m.j1)}</b></span>
                <small class="${m.confirm ? 'is-pos' : 'smx-dim'}" title="${m.confirm ? `The ${m.up ? 'Over' : 'Under'} also got more expensive — stronger signal` : 'The line moved but the price didn’t follow — weaker signal'}">${m.confirm ? '✓ price confirms' : 'price didn’t follow'}</small>`;
            const who = `<a class="smx-name" href="${smAttr(smPropHref(m, sportKey))}" data-sm="stop">${escHtml(m.player)}</a><span class="smx-mkt">${escHtml(m.label)}</span>${news}`;
            const panelHtml = !open ? '' : `<div class="smx-detail">
                <div class="smx-detail__chart"><span class="smx-label">CONSENSUS LINE · LAST 24H</span>${smChart(m)}
                    <span class="smx-axis mvx-mono"><span>24h ago</span><span>now · ${smLine(m.cur)}</span></span>
                    ${m.news ? `<span class="smx-newsline">News${m.news.who === 'teammate' ? ` (teammate ${escHtml(m.news.name)}, ${escHtml(m.news.status)})` : ` (${escHtml(m.news.status)})`}: ${escHtml(m.news.text)}</span>` : ''}</div>
                <div class="smx-detail__books">
                    <div><span class="smx-label">MOVED · ${m.moved} BOOKS · <span class="mvx-mono">${smLine(m.open)} → ${smLine(m.cur)}</span></span>
                        <div class="smx-moved">${m.movedList.map((x, i) => `<span><em class="mvx-mono">${smAgo(now - x.at)}</em>${escHtml(fmtBook(x.bk))}${i === 0 ? '<i>FIRST</i>' : ''}</span>`).join('')}</div></div>
                    ${m.pending.length ? `<div><span class="smx-label">NOT MOVED YET</span><div class="smx-pend">${m.pending.map(p => { const u = ARB_BOOK_URLS[p.bk]; const t = `${escHtml(fmtBook(p.bk))} <span class="mvx-mono">${m.up ? 'o' : 'u'}${smLine(+p.line)} ${smAm(p.price)}</span>${u ? ' ›' : ''}`;
                        return u ? `<a href="${smAttr(u)}" target="_blank" rel="noopener" data-sm="stop">${t}</a>` : `<span>${t}</span>`; }).join('')}</div></div>` : ''}
                </div></div>`;
            if (mobile) {
                return `<div class="smx-card">
                    <div class="smx-card__top"><div class="smx-card__who"><span class="smx-whoLine">${who}</span><small>${escHtml(smGame(m, sportKey))}</small></div><span class="mvx-mono smx-ago ${agoC}">${smAgo(ago)} ago</span></div>
                    <div class="smx-card__mid"><div>${move}</div><div class="smx-card__sig">${smSignal(m)}</div></div>
                    ${smLag(m, now, true)}
                    <button type="button" class="smx-more" data-sm="toggle" data-k="${smAttr(m.key)}" aria-expanded="${open}">${open ? 'Hide details' : 'Books & history'}</button>
                    ${panelHtml}</div>`;
            }
            return `<div class="smx-row${open ? ' is-open' : ''}">
                <div class="smx-grid smx-row__main" data-sm="toggle" data-k="${smAttr(m.key)}" role="button" tabindex="0" aria-expanded="${open}">
                    <div class="smx-prop"><span class="smx-whoLine">${who}</span><small>${escHtml(smGame(m, sportKey))}</small></div>
                    <div class="smx-col">${move}</div>
                    <div class="smx-col">${price}</div>
                    <div class="smx-col">${smSignal(m)}</div>
                    <span class="mvx-mono smx-ago ${agoC}">${smAgo(ago)}</span>
                    <div>${smLag(m, now, false)}</div>
                    <span class="smx-chevbox"><i class="${open ? 'is-open' : ''}"></i></span>
                </div>${panelHtml}</div>`;
        }).join('');

        const empty = `<div class="mvx-empty">${(D.moves || []).length ? 'No moves match. Try a longer window or a smaller minimum move.' : 'No significant line moves right now. Moves show up here as books adjust lines before games.'}</div>`;
        container.innerHTML = `<div class="mvx smx">
            <div class="smx-head"><div><h2>Sharp moves</h2><p>Lines that moved fast across several books — usually a sign of sharp money or news. Books that haven’t caught up yet are where the value is.</p></div>
                <span class="smx-live"><i></i>Live · checked ${smAgo(checked)} ago</span></div>
            ${markets.length > 1 ? `<div class="mvx-chips"><button type="button" class="mvx-chip${!st.market ? ' is-on' : ''}" data-sm="market" data-v="">All markets <span>${counts('')}</span></button>${markets.map(mk => `<button type="button" class="mvx-chip${st.market === mk ? ' is-on' : ''}" data-sm="market" data-v="${smAttr(mk)}">${escHtml(labelOf(mk))} <span>${counts(mk)}</span></button>`).join('')}</div>` : ''}
            <div class="mvx-controls">
                <input type="search" class="mvx-search smx-search" placeholder="Search player or team" value="${smAttr(st.q)}" aria-label="Search player or team">
                <span class="smx-ctl"><span class="mvx-sortlbl">Window</span>${seg(P.win, 'win', [[60, '1h'], [360, '6h'], [1440, '24h']])}</span>
                <span class="smx-ctl" title="Move size as % of the line, so 5 rec yds and 15 pass yds compare fairly"><span class="mvx-sortlbl">Min move</span>${seg(P.min, 'min', [[3, '3%+'], [5, '5%+'], [10, '10%+']])}</span>
                <button type="button" class="mvx-exact${P.steam ? ' is-on' : ''}" data-sm="steam" role="checkbox" aria-checked="${P.steam}" title="5+ books moved within 15 minutes, with the price confirming"><span class="mvx-box">${P.steam ? '✓' : ''}</span>Steam only <span class="smx-dim">· 5+ books in 15 min</span></button>
                <span class="mvx-spacer"></span>${seg(P.sort, 'sort', [['new', 'Newest'], ['big', 'Biggest move'], ['sig', 'Strongest signal']])}
            </div>
            ${list.length ? (mobile ? `<div class="smx-cards">${rows}</div>` : `<div class="smx-table"><div class="smx-table__in">
                <div class="smx-grid smx-thead"><span>PROP</span><span>LINE MOVE</span><span>PRICE</span><span title="How many books moved, and how fast">SIGNAL</span><span>WHEN</span><span title="Best price at a book that hasn’t moved yet">STILL AT OLD LINE</span><span></span></div>
                ${rows}</div></div>`) : empty}
            <p class="ftx-note">Moves are measured from each market’s first stable line (posted at 2+ books), not the placeholder opener; a book’s line is the one it prices closest to even. Signal: <b>Steam</b> = 5+ books within 15 min with the price confirming · <b>Strong</b> = 4+ books or ≥8% move · <b>Moderate</b> = the rest — one level lower when the price didn’t follow. News comes from the injury feed (player or a key teammate) around the time of the move.</p>
        </div>`;
        if (keep) { const s = container.querySelector('.smx-search'); s.focus(); s.setSelectionRange(keep[0], keep[1]); }
    }

    function smBind(container, panel, sportKey) {
        if (container.dataset.smBound) return;
        container.dataset.smBound = '1';
        let qT = null;
        container.addEventListener('input', function (e) {
            if (!e.target.classList.contains('smx-search')) return;
            smSt(sportKey).q = e.target.value;
            clearTimeout(qT); qT = setTimeout(() => smDraw(panel, sportKey), 120);
        });
        container.addEventListener('keydown', function (e) {
            if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-sm="toggle"]')) { e.preventDefault(); e.target.click(); }
        });
        container.addEventListener('click', function (e) {
            const b = e.target.closest('[data-sm]');
            if (!b) return;
            const act = b.dataset.sm, P = SM.prefs, st = smSt(sportKey);
            if (act === 'stop') return;   // links: open, don't toggle the row
            if (act === 'toggle') { st.open[b.dataset.k] = !st.open[b.dataset.k]; }
            else if (act === 'market') st.market = b.dataset.v;
            else if (act === 'win') { P.win = +b.dataset.v; smSavePrefs(); }
            else if (act === 'min') { P.min = +b.dataset.v; smSavePrefs(); }
            else if (act === 'steam') { P.steam = !P.steam; smSavePrefs(); }
            else if (act === 'sort') { P.sort = b.dataset.v; smSavePrefs(); }
            smDraw(panel, sportKey);
        });
        window.matchMedia('(max-width: 859px)').addEventListener('change', () => { if (SM.data[sportKey]) smDraw(panel, sportKey); });
    }

    // ── Market View ────────────────────────────────────────────────────────

    // Sport → ordered list of { key, label } for the market selector.
    // Markets that have no meaningful numeric line — always render without a Line column.
    const YES_NO_MARKETS = new Set([
        'h2h',
        'player_double_double',
        'player_triple_double',
        'player_first_basket',
        'player_anytime_td',
        'player_1st_td',
        'player_last_td',
        'player_goal_scorer_anytime',
        'player_goal_scorer_first',
        'player_goal_scorer_last',
        'player_first_goal_scorer',
        'player_last_goal_scorer',
        'player_to_receive_card',
        'player_to_receive_red_card',
    ]);

    const SPORT_MARKETS = {
        basketball: [
            { key: 'player_points',                  label: 'Points' },
            { key: 'player_rebounds',                label: 'Rebounds' },
            { key: 'player_assists',                 label: 'Assists' },
            { key: 'player_threes',                  label: '3-Pointers Made' },
            { key: 'player_blocks',                  label: 'Blocks' },
            { key: 'player_steals',                  label: 'Steals' },
            { key: 'player_blocks_steals',           label: 'Blks + Stls' },
            { key: 'player_turnovers',               label: 'Turnovers' },
            { key: 'player_points_rebounds_assists', label: 'Pts + Reb + Ast' },
            { key: 'player_points_rebounds',         label: 'Pts + Reb' },
            { key: 'player_points_assists',          label: 'Pts + Ast' },
            { key: 'player_rebounds_assists',        label: 'Reb + Ast' },
        ],
        americanfootball: [
            { key: 'player_pass_yds',         label: 'Pass Yards' },
            { key: 'player_pass_tds',         label: 'Pass TDs' },
            { key: 'player_pass_completions', label: 'Completions' },
            { key: 'player_rush_yds',         label: 'Rush Yards' },
            { key: 'player_reception_yds',    label: 'Receiving Yards' },
            { key: 'player_receptions',       label: 'Receptions' },
            { key: 'player_anytime_td',       label: 'Anytime TD' },
        ],
        baseball: [
            { key: 'batter_hits',          label: 'Hits' },
            { key: 'batter_total_bases',   label: 'Total Bases' },
            { key: 'batter_home_runs',     label: 'Home Runs' },
            { key: 'batter_rbis',          label: 'RBIs' },
            { key: 'pitcher_strikeouts',   label: 'Strikeouts' },
        ],
        icehockey: [
            { key: 'player_shots_on_goal', label: 'Shots on Goal' },
            { key: 'player_goals',         label: 'Goals' },
            { key: 'player_assists',       label: 'Assists' },
            { key: 'player_points',        label: 'Points' },
            { key: 'player_total_saves',   label: 'Saves' },
        ],
        soccer: [
            { key: 'player_goal_scorer_anytime', label: 'Anytime Goal Scorer' },
            { key: 'player_first_goal_scorer',   label: 'First Goal Scorer' },
            { key: 'player_last_goal_scorer',    label: 'Last Goal Scorer' },
            { key: 'player_shots_on_target',     label: 'Shots on Target' },
            { key: 'player_shots',               label: 'Shots' },
            { key: 'player_assists',             label: 'Assists' },
            { key: 'player_to_receive_card',     label: 'To Receive Card' },
            { key: 'player_to_receive_red_card', label: 'To Receive Red Card' },
        ],
        mma: [
            { key: 'h2h',    label: 'Moneyline' },
            { key: 'totals', label: 'Round Totals' },
        ],
        golf: [
            { key: 'player_win_tournament',   label: 'Tournament Winner' },
            { key: 'player_top_5_finish',     label: 'Top 5 Finish' },
            { key: 'player_top_10_finish',    label: 'Top 10 Finish' },
            { key: 'player_top_20_finish',    label: 'Top 20 Finish' },
            { key: 'player_top_40_finish',    label: 'Top 40 Finish' },
            { key: 'player_make_cut',         label: 'Make the Cut' },
            { key: 'player_head_to_head',     label: 'Head to Head' },
            { key: 'h2h_3_balls',             label: '3-Ball' },
        ],
    };

    function getMarketsForSport(sportKey) {
        for (const prefix of Object.keys(SPORT_MARKETS)) {
            if (sportKey.startsWith(prefix)) return SPORT_MARKETS[prefix];
        }
        return [];
    }

    // Cache market view results: sportKey → marketKey → rows[]
    const marketViewCache = {};

    function populateMarketSelect(panel, sportKey) {
        const select = panel.querySelector('.panel-market-select');
        if (!select || select.dataset.populated) return;
        const markets = getMarketsForSport(sportKey);
        markets.forEach(function ({ key, label }) {
            const opt = document.createElement('option');
            opt.value       = key;
            opt.textContent = MARKET_LABELS[key] || label; // same names as the main props table
            select.appendChild(opt);
        });
        select.dataset.populated = '1';

        // Default to Points if available, otherwise the first market
        const pointsOpt = [...select.options].find(o => o.value === 'player_points');
        if (pointsOpt) {
            select.value = 'player_points';
        } else if (markets.length) {
            select.value = markets[0].key;
        }
    }

    function sortMarketRows(rows, mode) {
        return [...rows].sort(function (a, b) {
            if (mode === 'line_desc') return parseFloat(b.line) - parseFloat(a.line);
            if (mode === 'line_asc')  return parseFloat(a.line) - parseFloat(b.line);
            if (mode === 'ev' || mode === 'best_odds') {
                // We'll sort after render by reading the DOM
                return 0;
            }
            return 0;
        });
    }

    // ── By Market ─────────────────────────────────────────────────────────
    // One market across every player on the slate, compared across books. Books that post a different line show
    // their own line (amber) instead of "—"; best price and EV count only books at the selected line. Rows keep the
    // hooks the player modal reads (tr[data-player], .col-player, td.col-line-stepper[data-lines] + .line-stepper__val).
    const MV_PREFS_KEY = 'xs_mv_prefs';
    const MV = {
        prefs: (function () {
            const d = { side: 'over', exact: false, sort: 'line' };
            try { return Object.assign(d, JSON.parse(localStorage.getItem(MV_PREFS_KEY) || '{}')); } catch (e) { return d; }
        })(),
        st: {},   // sportKey => { market, q, adj: { rowKey: line } }
    };
    const mvSavePrefs = () => { try { localStorage.setItem(MV_PREFS_KEY, JSON.stringify(MV.prefs)); } catch (e) { /* private mode */ } };
    const mvDec = o => o > 0 ? 1 + o / 100 : 1 + 100 / -o;
    const mvIp = o => o < 0 ? -o / (-o + 100) : 100 / (o + 100);
    const mvAm = o => (o > 0 ? '+' : '') + o;
    const mvRowKey = r => r.event_id + '|' + r.player;
    /** Attribute-safe escaping (escHtml leaves double quotes alone). */
    const mvAttr = v => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    function mvState(sportKey) {
        if (!MV.st[sportKey]) {
            const markets = getMarketsForSport(sportKey);
            MV.st[sportKey] = { market: (markets.find(m => m.key === 'player_points') || markets[0] || {}).key || '', q: '', adj: {} };
        }
        return MV.st[sportKey];
    }

    function renderMarketView(panel, sportKey) {
        const container = panel.querySelector('.panel-market-view');
        if (!container) return;
        const st = mvState(sportKey);
        mvBind(container, panel, sportKey);
        if (statsightAjax.plan === 'free') {
            container.innerHTML = `<div class="mvx"><div class="mvx-empty">By Market compares every player in a market across every book. It's part of Pro. <a href="${escHtml(statsightAjax.homeUrl || '/pricing/')}">See plans ›</a></div></div>`;
            return;
        }
        if (!st.market) { container.innerHTML = '<div class="mvx"><div class="mvx-empty">No player markets for this sport.</div></div>'; return; }
        const cacheKey = `${sportKey}||${st.market}`;
        if (marketViewCache[cacheKey]) { mvDraw(panel, sportKey); return; }
        mvDraw(panel, sportKey, true);
        const params = new URLSearchParams({ action: 'statsight_get_market_props', nonce: statsightAjax.nonce, sport: sportKey, market_key: st.market });
        fetch(statsightAjax.url + '?' + params.toString()).then(r => r.json()).then(function (json) {
            marketViewCache[cacheKey] = json.success ? (json.data || []) : [];
            if (mvState(sportKey).market === st.market) mvDraw(panel, sportKey);
        }).catch(function () {
            container.querySelector('.mvx-tablewrap').innerHTML = '<div class="mvx-empty">Couldn’t load this market. Please try again.</div>';
        });
    }

    /** Rows for the current market with the selected line, each book's cell, best price and EV. */
    function mvCompute(sportKey) {
        const st = mvState(sportKey), side = MV.prefs.side, other = side === 'over' ? 'under' : 'over';
        const yn = YES_NO_MARKETS.has(st.market);
        const effSide = yn ? 'over' : side;
        let rows = (marketViewCache[`${sportKey}||${st.market}`] || []).filter(r => !isEventEnded(sportKey, r.event_id));
        // Books with at least one price in this market, limited to My Books.
        const names = {};
        const priced = new Set();
        rows.forEach(r => {
            Object.assign(names, r.books || {});
            Object.values(r.lines || {}).forEach(bks => Object.entries(bks || {}).forEach(([bk, o]) => { if (o && (o.over != null || o.under != null)) priced.add(bk); }));
        });
        let books = [...priced];
        const active = statsightAjax.activeBooks;
        if (active) { const f = books.filter(bk => active.includes(bk)); if (f.length) books = f; }
        books.sort((a, b) => (names[a] || a).localeCompare(names[b] || b));
        const q = st.q.trim().toLowerCase();
        const out = rows.filter(r => !q || (r.player + ' ' + r.matchup).toLowerCase().includes(q)).map(r => {
            const keys = Object.keys(r.lines || {}).filter(k => k !== 'yn').sort((a, b) => parseFloat(a) - parseFloat(b));
            const cons = String(r.line);
            let sel = st.adj[mvRowKey(r)] ?? cons;
            if (!r.lines[sel]) sel = cons;
            const atLine = r.lines[sel] || {};
            const cells = books.map(bk => {
                const v = atLine[bk]?.[effSide];
                if (v != null) return { bk, odds: +v, line: sel, alt: false };
                if (MV.prefs.exact || yn) return { bk, odds: null };
                // The book's nearest line where it prices this side.
                let best = null;
                keys.forEach(k => {
                    const o = r.lines[k]?.[bk]?.[effSide];
                    if (o == null) return;
                    const d = Math.abs(parseFloat(k) - parseFloat(sel));
                    if (!best || d < best.d) best = { d, k, o: +o };
                });
                return best ? { bk, odds: best.o, line: best.k, alt: true } : { bk, odds: null };
            });
            const at = cells.filter(c => c.odds != null && !c.alt);
            const best = at.reduce((b, c) => (!b || mvDec(c.odds) > mvDec(b.odds) ? c : b), null);
            // EV against the no-vig price from books quoting both sides at this line.
            const fair = [];
            Object.values(atLine).forEach(o => {
                if (o && o[effSide] != null && o[other] != null) { const a = mvIp(+o[effSide]), b = mvIp(+o[other]); fair.push(a / (a + b)); }
            });
            const ev = best && fair.length >= 2 ? (fair.reduce((s, x) => s + x, 0) / fair.length * mvDec(best.odds) - 1) * 100 : null;
            return { r, keys, cons, sel, cells, best, ev, yn };
        });
        const sort = MV.prefs.sort;
        out.sort(sort === 'player' ? (a, b) => a.r.player.localeCompare(b.r.player)
            : sort === 'ev' ? (a, b) => (b.ev ?? -999) - (a.ev ?? -999)
            : yn ? (a, b) => (a.best ? mvIp(a.best.odds) : 0) < (b.best ? mvIp(b.best.odds) : 0) ? 1 : -1
            : (a, b) => parseFloat(b.sel) - parseFloat(a.sel));
        return { rows: out, books, names, yn };
    }

    function mvMatchup(r, sportKey) {
        const [away, home] = String(r.matchup).split(' @ ');
        const m = home ? `${shortTeam(away, sportKey)} @ ${shortTeam(home, sportKey)}` : r.matchup;
        const w = fmtGameWhen(r.event_id, r.game_time);
        return w ? `${m} · ${w}` : m;
    }

    function mvDraw(panel, sportKey, loading) {
        const container = panel.querySelector('.panel-market-view');
        const st = mvState(sportKey);
        const markets = getMarketsForSport(sportKey);
        const label = MARKET_LABELS[st.market] || (markets.find(m => m.key === st.market) || {}).label || st.market;
        const sportLabel = (document.getElementById('tab-' + sportKey)?.textContent || '').replace(/\d+/g, '').trim();
        const a = document.activeElement, keep = a && a.classList.contains('mvx-search') && panel.contains(a) ? [a.selectionStart, a.selectionEnd] : null;
        const D = loading ? null : mvCompute(sportKey);
        const seg = (cur, act, opts) => `<div class="mvx-seg">${opts.map(([v, l]) => `<button type="button" class="${v === cur ? 'is-on' : ''}" data-mv="${act}" data-v="${v}">${l}</button>`).join('')}</div>`;
        const yn = YES_NO_MARKETS.has(st.market);
        let table;
        if (loading) table = '<div class="mvx-empty">Loading…</div>';
        else if (!D.rows.length) table = `<div class="mvx-empty">${st.q ? 'No players match your search.' : 'No props in this market right now.'}</div>`;
        else {
            const side = yn ? 'yes' : MV.prefs.side;
            const head = `<tr><th class="mvx-s mvx-s1">Player</th><th class="mvx-s mvx-s2" title="Consensus line — step to compare alt lines">${yn ? '' : 'Line'}</th>
                <th class="mvx-s mvx-s3">Best ${side}</th><th class="mvx-s mvx-s4" title="Best price vs. no-vig fair price">EV</th>
                ${D.books.map(bk => `<th class="mvx-book" title="${escHtml(D.names[bk] || bk)}">${escHtml(D.names[bk] || bk)}</th>`).join('')}</tr>`;
            const body = D.rows.map(x => {
                const r = x.r, lineTxt = yn ? 'yn' : fmtLine(x.sel);
                const off = !yn && x.sel !== x.cons;
                const linesAttr = mvAttr(JSON.stringify(r.lines));
                const booksAttr = mvAttr(JSON.stringify(D.books));
                const wkey = watchlistKey(r.player, r.market_key, r.event_id, lineTxt);
                const saved = watchlistMap[wkey] != null;
                const lineCell = yn
                    ? `<td class="mvx-s mvx-s2 col-line-stepper" data-lines="${linesAttr}" data-books="${booksAttr}"><span class="line-stepper__val" hidden>yn</span></td>`
                    : `<td class="mvx-s mvx-s2 col-line-stepper" data-lines="${linesAttr}" data-books="${booksAttr}"><span class="mvx-step">
                        <button type="button" data-mv="step" data-d="-1" aria-label="Lower line"${x.keys.indexOf(x.sel) <= 0 ? ' disabled' : ''}>−</button>
                        <span class="line-stepper__val mvx-mono${off ? ' is-off' : ''}" title="${off ? 'Consensus is ' + escHtml(fmtLine(x.cons)) : 'Consensus line'}">${escHtml(lineTxt)}</span>
                        <button type="button" data-mv="step" data-d="1" aria-label="Raise line"${x.keys.indexOf(x.sel) >= x.keys.length - 1 ? ' disabled' : ''}>+</button></span></td>`;
                const cells = x.cells.map(c => {
                    const nm = D.names[c.bk] || c.bk;
                    if (c.odds == null) return `<td class="mvx-cell is-na" title="${escHtml(nm)} · not offered">—</td>`;
                    const isBest = x.best && c.bk === x.best.bk && !c.alt;
                    const sideWord = yn ? 'Yes' : (MV.prefs.side === 'over' ? 'Over' : 'Under');
                    const tip = `${nm} · ${sideWord}${yn ? '' : ' ' + fmtLine(c.line)} ${mvAm(c.odds)}${c.alt ? ' (different line)' : ''}`;
                    const url = ARB_BOOK_URLS[c.bk];
                    const inner = `${c.alt ? `<i>${MV.prefs.side === 'over' ? 'o' : 'u'}${escHtml(fmtLine(c.line))}</i>` : ''}<b>${mvAm(c.odds)}</b>`;
                    return `<td class="mvx-cell${isBest ? ' is-best' : ''}${c.alt ? ' is-alt' : ''}" title="${mvAttr(tip)}">${url ? `<a href="${mvAttr(url)}" target="_blank" rel="noopener">${inner}</a>` : `<span>${inner}</span>`}</td>`;
                }).join('');
                return `<tr data-player="${mvAttr(r.player)}" data-market="${mvAttr(r.market_key)}" data-market-label="${mvAttr(r.market_label)}" data-event-id="${mvAttr(r.event_id)}" data-rk="${mvAttr(mvRowKey(r))}">
                    <td class="mvx-s mvx-s1"><div class="mvx-player"><span class="mvx-player__text"><button type="button" class="col-player mvx-name">${escHtml(r.player)}</button><small>${escHtml(mvMatchup(r, sportKey))}</small></span>
                        ${statsightAjax.plan === 'sharp' ? `<button type="button" class="mvx-heart${saved ? ' is-on' : ''}" data-mv="watch" aria-pressed="${saved}" title="${saved ? 'On your watchlist' : 'Add to watchlist at the best price'}" ${x.best ? '' : 'disabled'}>${saved ? '♥' : '♡'}</button>` : ''}</div></td>
                    ${lineCell}
                    <td class="mvx-s mvx-s3">${x.best ? `<b class="mvx-mono mvx-best">${mvAm(x.best.odds)}</b><small>${escHtml(D.names[x.best.bk] || x.best.bk)}</small>` : '<b class="mvx-mono mvx-dim">—</b><small>no book at this line</small>'}</td>
                    <td class="mvx-s mvx-s4 mvx-mono ${x.ev == null ? 'is-na' : x.ev > 0 ? 'is-pos' : 'is-neg'}">${x.ev == null ? '–' : (x.ev >= 0 ? '+' : '') + x.ev.toFixed(1) + '%'}</td>
                    ${cells}</tr>`;
            }).join('');
            table = `<div class="mvx-scroll"><table class="mvx-table"><thead>${head}</thead><tbody>${body}</tbody></table></div><span class="mvx-fade" aria-hidden="true"></span>`;
        }
        container.innerHTML = `<div class="mvx">
            <div class="mvx-title"><h2>${escHtml(label)}</h2>${D ? `<span>${escHtml(sportLabel ? sportLabel + ' · ' : '')}${D.rows.length} player${D.rows.length === 1 ? '' : 's'} · ${D.books.length} book${D.books.length === 1 ? '' : 's'}</span>` : ''}</div>
            <div class="mvx-chips">${markets.map(m => `<button type="button" class="mvx-chip${m.key === st.market ? ' is-on' : ''}" data-mv="market" data-v="${escHtml(m.key)}">${escHtml(MARKET_LABELS[m.key] || m.label)}</button>`).join('')}</div>
            <div class="mvx-controls">
                <input type="search" class="mvx-search" placeholder="Search player or team" value="${mvAttr(st.q)}" aria-label="Search player or team">
                ${yn ? '' : seg(MV.prefs.side, 'side', [['over', 'Over'], ['under', 'Under']])}
                ${yn ? '' : `<button type="button" class="mvx-exact${MV.prefs.exact ? ' is-on' : ''}" data-mv="exact" role="checkbox" aria-checked="${MV.prefs.exact}" title="Off: show each book's own line when it differs from the consensus"><span class="mvx-box">${MV.prefs.exact ? '✓' : ''}</span>Exact line only</button>`}
                <span class="mvx-spacer"></span>
                <span class="mvx-sortlbl">Sort</span>${seg(MV.prefs.sort, 'sort', [['line', yn ? 'Likeliest' : 'Line'], ['ev', 'Best EV'], ['player', 'Player']])}
            </div>
            <div class="mvx-tablewrap">${table}</div>
            <div class="mvx-legend"><span><i class="mvx-sw"></i>Best price at this line</span>${yn ? '' : '<span><i class="mvx-mono mvx-amber">284.5</i>Book’s own line (differs)</span>'}<span>— not offered</span>
                <span class="mvx-spacer"></span><span>Books with no lines in this market are hidden${statsightAjax.activeBooks ? ' · showing My Books' : ''} · scroll for more →</span></div>
        </div>`;
        if (keep) { const s = container.querySelector('.mvx-search'); s.focus(); s.setSelectionRange(keep[0], keep[1]); }
        const sc = container.querySelector('.mvx-scroll');
        if (sc) {
            const fade = container.querySelector('.mvx-fade');
            const upd = () => fade.classList.toggle('is-hidden', sc.scrollLeft + sc.clientWidth >= sc.scrollWidth - 2);
            sc.addEventListener('scroll', upd, { passive: true }); upd();
        }
    }

    function mvBind(container, panel, sportKey) {
        if (container.dataset.mvBound) return;
        container.dataset.mvBound = '1';
        let qT = null;
        container.addEventListener('input', function (e) {
            if (!e.target.classList.contains('mvx-search')) return;
            mvState(sportKey).q = e.target.value;
            clearTimeout(qT); qT = setTimeout(() => mvDraw(panel, sportKey), 120);
        });
        container.addEventListener('click', function (e) {
            const b = e.target.closest('[data-mv]');
            if (!b) return;
            const st = mvState(sportKey), act = b.dataset.mv;
            if (act === 'market') { st.market = b.dataset.v; renderMarketView(panel, sportKey); return; }
            if (act === 'side') { MV.prefs.side = b.dataset.v; mvSavePrefs(); mvDraw(panel, sportKey); return; }
            if (act === 'sort') { MV.prefs.sort = b.dataset.v; mvSavePrefs(); mvDraw(panel, sportKey); return; }
            if (act === 'exact') { MV.prefs.exact = !MV.prefs.exact; mvSavePrefs(); mvDraw(panel, sportKey); return; }
            const tr = b.closest('tr[data-rk]');
            if (!tr) return;
            const x = mvCompute(sportKey).rows.find(y => mvRowKey(y.r) === tr.dataset.rk);
            if (!x) return;
            if (act === 'step') {
                const i = x.keys.indexOf(x.sel) + +b.dataset.d;
                if (i < 0 || i >= x.keys.length) return;
                st.adj[tr.dataset.rk] = x.keys[i] === x.cons ? undefined : x.keys[i];
                if (st.adj[tr.dataset.rk] === undefined) delete st.adj[tr.dataset.rk];
                mvDraw(panel, sportKey);
                return;
            }
            if (act === 'watch') {
                e.stopPropagation();
                mvToggleWatch(panel, sportKey, x);
            }
        });
    }

    function mvToggleWatch(panel, sportKey, x) {
        const r = x.r, lineTxt = x.yn ? 'yn' : fmtLine(x.sel);
        const key = watchlistKey(r.player, r.market_key, r.event_id, lineTxt);
        const saved = watchlistMap[key];
        if (saved != null) {
            delete watchlistMap[key];
            mvDraw(panel, sportKey);
            if (saved.id > 0) fetch(statsightAjax.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_watchlist_remove', nonce: statsightAjax.nonce, id: saved.id }).toString() });
            return;
        }
        if (!x.best) return;
        watchlistMap[key] = { id: -1, line: lineTxt };
        mvDraw(panel, sportKey);
        const side = x.yn ? 'over' : MV.prefs.side;
        const allBooks = x.cells.filter(c => c.odds != null && !c.alt).map(c => ({ book: c.bk, odds: c.odds }));
        fetch(statsightAjax.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'statsight_watchlist_add', nonce: statsightAjax.nonce, event_id: r.event_id, sport: sportKey, player: r.player,
                market_key: r.market_key, market_label: r.market_label, line: x.yn ? '0.5' : x.sel, direction: side, odds: x.best.odds, book: x.best.bk,
                matchup: String(r.matchup).replace(' @ ', ' vs '), all_books: JSON.stringify(allBooks) }).toString() })
            .then(res => res.json()).then(j => {
                if (j.success) watchlistMap[key] = { id: j.data.id, line: lineTxt };
                else { delete watchlistMap[key]; alert(j.data?.message || 'Couldn’t add to your watchlist.'); }
                mvDraw(panel, sportKey);
            }).catch(() => { delete watchlistMap[key]; mvDraw(panel, sportKey); });
    }

    // Wire view toggle and market/sort selects for each panel
    document.querySelectorAll('.league-panel').forEach(function (panel) {
        const sportKey   = panel.dataset.sportKey || '';
        const eventsDiv  = panel.querySelector('.panel-events');
        const marketDiv  = panel.querySelector('.panel-market-view');
        const futuresDiv = panel.querySelector('.panel-futures-view');
        const sharpDiv   = panel.querySelector('.panel-sharp-view');
        const arbDiv     = panel.querySelector('.panel-arb-view');
        const controls   = panel.querySelector('.panel-market-controls');
        const select     = panel.querySelector('.panel-market-select');
        const sortSelect = panel.querySelector('.panel-market-sort');

        panel.querySelectorAll('.panel-view-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const view = btn.dataset.view;
                panel.dataset.view = view;
                panel.querySelectorAll('.panel-view-btn').forEach(b => {
                    b.classList.toggle('is-active', b === btn);
                    b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
                });

                if (view === 'market') {
                    eventsDiv.hidden  = true;
                    marketDiv.hidden  = false;
                    futuresDiv.hidden = true;
                    sharpDiv.hidden   = true;
                    arbDiv.hidden     = true;
                    controls.hidden   = true;
                    renderMarketView(panel, sportKey);
                } else if (view === 'futures') {
                    eventsDiv.hidden  = true;
                    marketDiv.hidden  = true;
                    futuresDiv.hidden = false;
                    sharpDiv.hidden   = true;
                    arbDiv.hidden     = true;
                    controls.hidden   = true;
                    renderFuturesView(panel, sportKey);
                } else if (view === 'sharp') {
                    eventsDiv.hidden  = true;
                    marketDiv.hidden  = true;
                    futuresDiv.hidden = true;
                    sharpDiv.hidden   = false;
                    arbDiv.hidden     = true;
                    controls.hidden   = true;
                    renderSharpMoves(panel, sportKey);
                } else if (view === 'arb') {
                    eventsDiv.hidden  = true;
                    marketDiv.hidden  = true;
                    futuresDiv.hidden = true;
                    sharpDiv.hidden   = true;
                    arbDiv.hidden     = false;
                    controls.hidden   = true;
                    renderArbView(panel, sportKey);
                } else {
                    eventsDiv.hidden  = false;
                    marketDiv.hidden  = true;
                    futuresDiv.hidden = true;
                    sharpDiv.hidden   = true;
                    arbDiv.hidden     = true;
                    controls.hidden   = true;
                }
            });
        });

    });

    // ── Matchup link — click switches to By Game and opens that game ───────
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.matchup-link');
        if (!btn) return;

        const panel   = btn.closest('.league-panel');
        const row     = btn.closest('tr');
        const eventId = row?.dataset.eventId;
        if (!panel || !eventId) return;

        // Switch panel to By Game view
        const gamesBtn = panel.querySelector('.panel-view-btn[data-view="games"]');
        if (gamesBtn) gamesBtn.click();

        // Find and click the game row with this event_id
        const gameRow = panel.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`);
        if (gameRow) {
            gameRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
            gameRow.click();
        }
    });

    // ── Panel Search ───────────────────────────────────────────────────────

    document.querySelectorAll('.panel-search').forEach(function (input) {
        input.addEventListener('input', function () {
            const q     = input.value.trim().toLowerCase();
            const panel = input.closest('.league-panel');
            const isMarketView = !panel.querySelector('.panel-market-view')?.hidden;
            const isSharpView  = !panel.querySelector('.panel-sharp-view')?.hidden;
            const isArbView    = !panel.querySelector('.panel-arb-view')?.hidden;

            if (isSharpView) {
                panel.querySelectorAll('.panel-sharp-view tr[data-player]').forEach(function (row) {
                    const player = (row.dataset.player || '').toLowerCase();
                    row.hidden   = q !== '' && !player.includes(q);
                });
                return;
            }

            if (isArbView) {
                panel.querySelectorAll('.panel-arb-view tr[data-player]').forEach(function (row) {
                    const player = (row.dataset.player || '').toLowerCase();
                    row.hidden   = q !== '' && !player.includes(q);
                });
                return;
            }

            if (isMarketView) {
                // Filter player rows in the market view table
                const playerRows = panel.querySelectorAll('.panel-market-view tr[data-player]');
                let anyVisible = false;
                playerRows.forEach(function (row) {
                    const player  = (row.dataset.player || '').toLowerCase();
                    const matchup = (row.querySelector('.col-matchup')?.textContent || '').toLowerCase();
                    const show    = q === '' || player.includes(q) || matchup.includes(q);
                    row.hidden = !show;
                    if (show) anyVisible = true;
                });

                const noResults = panel.querySelector('.panel-search-empty');
                if (!anyVisible && q !== '') {
                    if (!noResults) {
                        const msg = document.createElement('p');
                        msg.className   = 'panel-search-empty';
                        msg.textContent = `No players matching "${input.value}"`;
                        panel.querySelector('.panel-market-view').appendChild(msg);
                    } else {
                        noResults.textContent = `No players matching "${input.value}"`;
                        noResults.hidden = false;
                    }
                } else if (noResults) {
                    noResults.hidden = true;
                }
                return;
            }

            // By Game view — filter game rows
            const rows    = panel.querySelectorAll('.game-row');
            const headers = panel.querySelectorAll('.events-date-header');
            const wraps   = panel.querySelectorAll('.props-table-wrap');

            rows.forEach(function (row) {
                const home    = (row.dataset.home    || '').toLowerCase();
                const away    = (row.dataset.away    || '').toLowerCase();
                const players = (row.dataset.players || '').toLowerCase();
                const hasPlayer = players ? players.split('||').some(p => p.includes(q)) : false;
                row.hidden = q !== '' && !home.includes(q) && !away.includes(q) && !hasPlayer;
            });

            // Hide date sections that have no visible rows
            panel.querySelectorAll('.props-table tbody').forEach(function (tbody, i) {
                const hasVisible = [...tbody.querySelectorAll('.game-row')].some(r => !r.hidden);
                if (wraps[i])   wraps[i].hidden   = !hasVisible;
                if (headers[i]) headers[i].hidden = !hasVisible;
            });

            // Show a no-results message if everything is hidden
            const noResults = panel.querySelector('.panel-search-empty');
            const anyVisible = [...rows].some(r => !r.hidden);
            if (!anyVisible && q !== '') {
                if (!noResults) {
                    const msg = document.createElement('p');
                    msg.className   = 'panel-search-empty';
                    msg.textContent = `No games matching "${input.value}"`;
                    panel.querySelector('.panel-events').appendChild(msg);
                } else {
                    noResults.textContent = `No games matching "${input.value}"`;
                    noResults.hidden = false;
                }
            } else if (noResults) {
                noResults.hidden = true;
            }
        });
    });

    // ── League Tab Switching ───────────────────────────────────────────────

    const tabs   = document.querySelectorAll('.league-tab-btn');
    const panels = document.querySelectorAll('.league-panel');

    function activateTab(target) {
        tabs.forEach(t => { t.classList.remove('is-active'); t.setAttribute('aria-selected', 'false'); });
        panels.forEach(p => p.classList.remove('is-active'));

        const btn = document.querySelector(`.league-tab-btn[data-tab="${target}"]`);
        if (btn) {
            btn.classList.add('is-active');
            btn.setAttribute('aria-selected', 'true');
        }

        const panel = document.getElementById('panel-' + target);
        if (panel) panel.classList.add('is-active');

        loadEvents(target);
        renderModes();
        try { localStorage.setItem('statsight_active_sport', target); } catch (e) {}
    }

    // Top-bar view switcher: a copy of the active panel's view buttons (labels, arb count badge, active state);
    // clicking one clicks the panel's own button.
    const modesEl = document.querySelector('.props-modes');
    function renderModes() {
        const panel = document.querySelector('.league-panel.is-active');
        if (!modesEl || !panel) return;
        modesEl.innerHTML = [...panel.querySelectorAll('.panel-view-btn')].map(b =>
            `<button class="props-mode${b.classList.contains('is-active') ? ' is-on' : ''}" data-view="${escHtml(b.dataset.view)}" role="tab" aria-selected="${b.classList.contains('is-active')}">${b.innerHTML}</button>`).join('');
    }
    modesEl?.addEventListener('click', function (e) {
        const b = e.target.closest('.props-mode');
        const panel = document.querySelector('.league-panel.is-active');
        if (!b || !panel) return;
        panel.querySelector(`.panel-view-btn[data-view="${CSS.escape(b.dataset.view)}"]`)?.click();
    });
    if (modesEl && 'MutationObserver' in window) {
        const mo = new MutationObserver(() => renderModes());
        document.querySelectorAll('.panel-view-toggle').forEach(t => mo.observe(t, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class'] }));
    }

    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activateTab(btn.dataset.tab);
        });
    });

    const readyEvents = {}; // sportKey → data, populated as responses arrive

    // All tabs start hidden. Fetch all sports in parallel, reveal each tab as
    // games are confirmed, then activate based on priority: saved sport first,
    // otherwise the first tab in DOM order that has games.
    const allFetches = Array.from(tabs).map(function (btn) {
        const sportKey  = btn.dataset.tab;
        const panel     = document.getElementById('panel-' + sportKey);
        const container = panel ? panel.querySelector('.panel-events') : null;
        const params    = new URLSearchParams({
            action: 'statsight_get_events',
            nonce:  statsightAjax.nonce,
            sport:  sportKey,
        });

        return fetch(statsightAjax.url + '?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) return;
                const total = (json.data.days || []).reduce((n, d) => n + (d.events?.length ?? 0), 0);
                if (total === 0) return;

                btn.hidden = false;
                if (!btn.querySelector('.tab-game-count')) {
                    const badge = document.createElement('span');
                    badge.className   = 'tab-game-count';
                    badge.textContent = total;
                    btn.appendChild(badge);
                }

                readyEvents[sportKey] = json.data;
                if (container) {
                    container.dataset.prefetched = JSON.stringify(json.data);
                }
            })
            .catch(() => {});
    });

    // Once all responses are in, restore saved tab or fall back to first with games.
    Promise.allSettled(allFetches).then(function () {
        let saved = null;
        try { saved = localStorage.getItem('statsight_active_sport'); } catch (e) {}
        const savedBtn = saved ? document.querySelector(`.league-tab-btn[data-tab="${saved}"]:not([hidden])`) : null;
        const first = document.querySelector('.league-tab-btn:not([hidden])');
        const target = savedBtn || first;
        if (target) activateTab(target.dataset.tab);
    });

    // ── Live scores background poller ────────────────────────────────────
    // Refresh live badges on all loaded event panels every 30 seconds,
    // but only while the page is visible.
    setInterval(function () {
        if (document.hidden) return;

        document.querySelectorAll('.league-panel').forEach(function (panel) {
            const sportKey  = panel.dataset.sportKey;
            const container = panel.querySelector('.panel-events');
            if (!container || container.dataset.loaded !== 'true') return;

            // Only bother if the panel has at least one live or upcoming game row
            const hasRelevantGames = container.querySelector('.game-row--live, .game-row:not(.game-row--ended)');
            if (!hasRelevantGames) return;

            fetch(statsightAjax.url + '?' + new URLSearchParams({
                action: 'statsight_get_live_games',
                nonce:  statsightAjax.nonce,
                sport:  sportKey,
            }).toString())
                .then(r => r.json())
                .then(function (json) {
                    if (!json.success) return;
                    const liveGames = json.data.live ?? [];
                    liveGamesCache[sportKey] = liveGames;
                    applyLiveBadges(container, liveGames);
                    applyTeamLogos(container, json.data.logos ?? {});
                })
                .catch(() => {});
        });
    }, 30000);

    // ── Player Stats Modal ────────────────────────────────────────────────

    const playerModal         = document.getElementById('player-stats-modal');
    const playerModalTitle    = playerModal.querySelector('#player-modal-title');
    const playerModalHeadshot = playerModal.querySelector('.player-modal__headshot');
    const playerModalLoading  = playerModal.querySelector('.player-modal__loading');
    const playerModalContent  = playerModal.querySelector('.player-modal__content');
    const playerModalError    = playerModal.querySelector('.player-modal__error');

    // Track the active Chart.js instance so we can destroy it before re-rendering
    let playerChartInstance = null;

    let playerModalSourceRow = null; // the prop row that triggered the modal

    // ── Player modal (header, prop tabs, prices, live panel, key numbers, last 10, game log) ──────────────
    const pmMeta  = playerModal.querySelector('.pmx-meta');
    const pmTabs  = playerModal.querySelector('.pmx-tabs');
    const pmTip   = playerModal.querySelector('.pmx-tip');
    const pmWatch = playerModal.querySelector('.pmx-watch');
    const PM_HIDE_KEY = 'xs_pm_hide_limited';
    // Limited games (backup snaps, garbage time) are left out of the numbers by default; the choice is remembered.
    let pmHideLimited = (function () { try { return localStorage.getItem(PM_HIDE_KEY) !== '0'; } catch (e) { return true; } })();
    let pm = null; // { name, sport, eventId, row, rows, side, team, opponent, detail, data, seq, poll }

    function pmShowLoading() {
        playerModalLoading.hidden    = false;
        playerModalContent.hidden    = true;
        playerModalError.hidden      = true;
        playerModalContent.innerHTML = '';
    }

    function openPlayerModal(playerName, sourceRow) {
        playerModalTitle.textContent = playerName;
        playerModalHeadshot.hidden   = true;
        playerModalHeadshot.src      = '';
        pmMeta.innerHTML  = '';
        pmTabs.innerHTML  = '';
        pmTabs.hidden     = true;
        pmTip.hidden      = true;
        pmWatch.hidden    = true;
        playerModalSourceRow = sourceRow || null;
        // Destroy any existing chart before clearing the DOM
        if (playerChartInstance) {
            playerChartInstance.destroy();
            playerChartInstance = null;
        }
        pmShowLoading();

        playerModal.hidden = false;
        document.body.classList.add('odds-modal-open');
        playerModal.querySelector('.odds-modal__close').focus();
    }

    function closePlayerModal() {
        playerModal.hidden = true;
        document.body.classList.remove('odds-modal-open');
        if (pm?.poll) clearInterval(pm.poll);
        pm = null;
    }

    playerModal.querySelector('.odds-modal__close').addEventListener('click', closePlayerModal);
    playerModal.querySelector('.odds-modal__backdrop').addEventListener('click', closePlayerModal);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !playerModal.hidden) closePlayerModal();
    });

    // ── Combo Breakdown Modal ─────────────────────────────────────────────
    const comboBreakdownModal     = document.getElementById('combo-breakdown-modal');
    const comboBreakdownTitle     = comboBreakdownModal.querySelector('#combo-breakdown-title');
    const comboBreakdownBody      = comboBreakdownModal.querySelector('.combo-breakdown-modal__body');

    const COMBO_LABEL_MAP = {
        player_double_double:            'Double Double',
        player_triple_double:            'Triple Double',
        player_points_rebounds_assists:  'Pts + Reb + Ast',
        player_points_rebounds:          'Pts + Reb',
        player_points_assists:           'Pts + Ast',
        player_rebounds_assists:         'Reb + Ast',
        player_blocks_steals:            'Blks + Stls',
    };
    const COMPONENT_LABEL_MAP = {
        player_points:   'Points',
        player_rebounds: 'Rebounds',
        player_assists:  'Assists',
        player_blocks:   'Blocks',
        player_steals:   'Steals',
    };

    function openComboBreakdown(btn) {
        const player     = btn.dataset.player;
        const marketKey  = btn.dataset.market;
        const bk         = btn.dataset.bk;
        const comboOdds  = parseInt(btn.dataset.odds, 10);
        const comboLabel = COMBO_LABEL_MAP[marketKey] ?? marketKey;
        const detail     = btn.closest('.game-detail');
        const isYesNo    = ['player_double_double', 'player_triple_double'].includes(marketKey);

        const fmtOdds = (o) => o == null ? '—' : (o >= 0 ? '+' + o : String(o));

        // Resolve a component market for the specific book this button belongs to.
        function resolveComponent(mk) {
            for (const tryMk of [mk, mk + '_alternate']) {
                const compRow = detail?.querySelector(`tr[data-player="${CSS.escape(player)}"][data-market="${CSS.escape(tryMk)}"]`);
                if (!compRow) continue;
                const ds = compRow.querySelector('.line-stepper') ?? compRow.querySelector('td.col-line-stepper[data-lines]');
                if (!ds) continue;
                const lineMap = (() => { try { return JSON.parse(ds.dataset.lines); } catch { return {}; } })();
                let chosenLine;
                if (isYesNo) {
                    const valid = Object.keys(lineMap).map(parseFloat).filter(l => !isNaN(l) && l >= 7.5 && l <= 11.5);
                    if (!valid.length) continue;
                    const bookValid = valid.filter(l => lineMap[String(l)]?.[bk]?.over != null);
                    if (!bookValid.length) continue;
                    chosenLine = bookValid.reduce((a, b) => Math.abs(a - 9.5) <= Math.abs(b - 9.5) ? a : b);
                } else {
                    chosenLine = parseFloat(ds.querySelector('.line-stepper__val')?.textContent.trim());
                }
                const over = lineMap[String(chosenLine)]?.[bk]?.over ?? null;
                if (over == null) continue;

                // Read hit rate from the game_values already stamped on the player cell.
                const playerCell = compRow.querySelector('.col-player');
                const gameValues = (() => { try { return JSON.parse(playerCell?.dataset.gameValues || 'null'); } catch { return null; } })();
                let hitRate = null;
                if (gameValues && gameValues.length > 0 && chosenLine != null) {
                    const hits = gameValues.filter(v => v > chosenLine).length;
                    hitRate = { hits, total: gameValues.length, pct: Math.round((hits / gameValues.length) * 100) };
                }

                return { label: COMPONENT_LABEL_MAP[mk] ?? mk, line: chosenLine, odds: over, hitRate };
            }
            return null;
        }

        const allKeys = COMBO_BREAKDOWN_MAP[marketKey] ?? [];

        // For double double show all 3 pairs; for other combos show each component individually
        let rows;
        if (marketKey === 'player_double_double') {
            rows = [
                [allKeys[0], allKeys[1]],
                [allKeys[0], allKeys[2]],
                [allKeys[1], allKeys[2]],
            ].map(([mkA, mkB]) => {
                const a = resolveComponent(mkA), b = resolveComponent(mkB);
                if (!a || !b) return null;
                return [a, b];
            }).filter(Boolean);
        } else {
            const legs = allKeys.map(resolveComponent).filter(Boolean);
            rows = legs.length ? [legs] : [];
        }

        if (!rows.length) {
            comboBreakdownBody.innerHTML = `<p style="color:var(--color-text-dim);text-align:center;padding:1rem 0">Not enough props available to compare.</p>`;
            comboBreakdownModal.hidden = false;
            document.body.classList.add('odds-modal-open');
            comboBreakdownModal.querySelector('.odds-modal__close').focus();
            return;
        }

        // Flatten all unique components across rows (dedup by label)
        const seen = new Set();
        const components = [];
        for (const legs of rows) {
            for (const l of legs) {
                if (!seen.has(l.label)) {
                    seen.add(l.label);
                    components.push(l);
                }
            }
        }

        const tableRows = components.map(l => {
            const hrCls = l.hitRate ? (l.hitRate.pct >= 60 ? 'hit-rate-chip--high' : l.hitRate.pct <= 40 ? 'hit-rate-chip--low' : 'hit-rate-chip--mid') : '';
            const hrHtml = l.hitRate ? `<span class="hit-rate-chip ${hrCls}" title="${l.hitRate.hits}/${l.hitRate.total} games">${l.hitRate.pct}% HIT</span>` : '';
            return `<tr>
                <td class="cbd-col-legs">${escHtml(l.line)}+ ${escHtml(l.label)} ${hrHtml}</td>
                <td class="cbd-col-odds">${escHtml(fmtOdds(l.odds))}</td>
            </tr>`;
        }).join('');

        comboBreakdownTitle.textContent = `${player} — ${comboLabel}`;
        comboBreakdownBody.innerHTML = `
            <table class="cbd-table">
                <thead><tr>
                    <th class="cbd-col-legs">${escHtml(comboLabel)}</th>
                    <th class="cbd-col-odds">${escHtml(fmtOdds(comboOdds))}</th>
                </tr></thead>
                <tbody>${tableRows}</tbody>
            </table>`;

        comboBreakdownModal.hidden = false;
        document.body.classList.add('odds-modal-open');
        comboBreakdownModal.querySelector('.odds-modal__close').focus();
    }

    function closeComboBreakdown() {
        comboBreakdownModal.hidden = true;
        document.body.classList.remove('odds-modal-open');
    }

    comboBreakdownModal.querySelector('.odds-modal__close').addEventListener('click', closeComboBreakdown);
    comboBreakdownModal.querySelector('.odds-modal__backdrop').addEventListener('click', closeComboBreakdown);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !comboBreakdownModal.hidden) closeComboBreakdown();
    });

    // Delegated click for combo breakdown buttons (they're rendered dynamically)
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.combo-breakdown-btn');
        if (!btn) return;
        e.stopPropagation(); // don't trigger row click / player modal
        openComboBreakdown(btn);
    });

    /**
     * The market's number in one game-log row. The server works it out (statsight_market_stat_value), so
     * combos, total bases, pitcher outs and football's repeated YDS / TD columns all come out right.
     * Null when the log doesn't carry the stat for that game.
     */
    function gameValue(g) {
        return g && typeof g.value === 'number' ? g.value : null;
    }

    /** Short header for the market's own number in the game-log table ("PRA", "REC YDS"). */
    function marketShortLabel(marketKey) {
        return LIVE_LABEL[(marketKey || '').replace(/_alternate$/, '')] || 'Stat';
    }

    const POSITION_BLURBS = {
        // NBA (generic positions ESPN sometimes returns)
        G:    { label: 'Guard',             blurb: 'Perimeter player responsible for ball-handling and scoring. Guards typically lead in assists and three-pointers and are featured in points, assists, and threes props.' },
        F:    { label: 'Forward',           blurb: 'Versatile scorer who operates both inside and outside. Forwards contribute across multiple stat categories — points, rebounds, and combo props are all in play.' },
        C:    { label: 'Center',            blurb: 'The anchor of the paint. Dominates rebounds and blocks, and scores efficiently inside. Rebound and block props are high-value for bigs.' },
        'G-F': { label: 'Guard-Forward',   blurb: 'Hybrid perimeter player with scoring and playmaking ability. Versatile enough to contribute in points, assists, and rebounding props.' },
        'F-C': { label: 'Forward-Center',  blurb: 'Big man who can step out and score. Rebounds, blocks, and interior points props are the most relevant.' },
        // NHL (keyed separately to avoid collision with NBA G/C)
        GOALIE: { label: 'Goalie',         blurb: 'Last line of defense. Saves props are directly tied to opposing team shot volume.' },
        // NBA (specific positions)
        PG:  { label: 'Point Guard',       blurb: 'The floor general. Controls pace and ball distribution — typically leads the team in assists and drives. Watch for points + assists combos.' },
        SG:  { label: 'Shooting Guard',    blurb: 'Primarily a scorer and perimeter shooter. Usually one of the top scorers on the team with high three-point volume.' },
        SF:  { label: 'Small Forward',     blurb: 'Versatile two-way player. Can score from range or drive the lane and contributes across multiple stat categories.' },
        PF:  { label: 'Power Forward',     blurb: 'Physical presence in the paint. Contributes heavily in rebounds, blocks, and interior scoring. Strong in points + rebounds props.' },
        // NFL
        QB:  { label: 'Quarterback',       blurb: 'Runs the offense. Passing yards, touchdowns, and completion stats are the key props. Usage is high but varies by game script.' },
        RB:  { label: 'Running Back',      blurb: 'Primary ball-carrier. Rushing yards and carries props are common. Receiving involvement can spike in pass-heavy game scripts.' },
        WR:  { label: 'Wide Receiver',     blurb: 'Pass-catcher and downfield threat. Receptions, receiving yards, and touchdown props are typical. Target share drives production.' },
        TE:  { label: 'Tight End',         blurb: 'Hybrid blocker and receiver. Can be a high-value target in the red zone. Receiving props vary widely based on role.' },
        K:   { label: 'Kicker',            blurb: 'Special teams scorer. Field goal and kicking points props depend on offensive drive efficiency and scoring opportunities.' },
        // MLB
        SP:  { label: 'Starting Pitcher',  blurb: 'Controls innings and strikeouts. Strikeout props are closely tied to opposing lineup quality and pitch count limits.' },
        RP:  { label: 'Relief Pitcher',    blurb: 'High-leverage situational pitcher. Strikeout props available but usage is harder to predict than starters.' },
        C_MLB: { label: 'Catcher',         blurb: 'Defensive specialist behind the plate. Batting props tend to be lower-line given typical offensive output.' },
        '1B': { label: 'First Baseman',    blurb: 'Power hitter. Home run and RBI props are common. Total bases props are popular for sluggers.' },
        '2B': { label: 'Second Baseman',   blurb: 'Contact hitter in the middle of the infield. Hits and runs props are typical.' },
        '3B': { label: 'Third Baseman',    blurb: 'Mix of power and contact. RBI and total bases props are often available.' },
        SS:  { label: 'Shortstop',         blurb: 'Athletic middle infielder. Hits and runs props are common — modern shortstops are often key offensive contributors.' },
        LF:  { label: 'Left Field',        blurb: 'Outfield power bat. Home run and total bases props reflect their offensive role.' },
        CF:  { label: 'Center Field',      blurb: 'Speedy leadoff-type outfielder. Runs scored and hits props are typical.' },
        RF:  { label: 'Right Field',       blurb: 'Often a power hitter. RBI and total bases props are common.' },
        DH:  { label: 'Designated Hitter', blurb: 'Pure offensive role. High plate appearances make hits, home run, and RBI props the most relevant.' },
        // NHL
        LW:  { label: 'Left Wing',         blurb: 'Offensive forward on the left side. Goals, assists, and shots props are all in play.' },
        RW:  { label: 'Right Wing',        blurb: 'Offensive forward on the right side. Often a top scorer — goals and points props are key.' },
        D:   { label: 'Defenseman',        blurb: 'Plays at the blue line. Shots on goal props are common. Point production varies greatly by role.' },
    };

    function getPositionBlurb(sport, position) {
        if (!position) return null;
        // MLB catcher — C clashes with the generic NBA Center
        if (sport && sport.includes('baseball') && position === 'C') return POSITION_BLURBS['C_MLB'] ?? null;
        // NHL goalie — ESPN returns 'G' for goalie but that clashes with NBA Guard
        if (sport && sport.includes('hockey') && position === 'G') return POSITION_BLURBS['GOALIE'];
        return POSITION_BLURBS[position] ?? null;
    }

    function renderMmaFighterStats(data) {
        const { bio = {}, fights = [], player } = data;

        // Show headshot if available
        if (bio.headshot) {
            playerModalHeadshot.src    = bio.headshot;
            playerModalHeadshot.alt    = player || '';
            playerModalHeadshot.hidden = false;
        }

        // Bio stats strip — record comes directly from PHP's statsSummary parse
        const record = bio.record || '—';

        const bioItems = [
            { label: 'Record',       value: record },
            { label: 'Weight Class', value: bio.weight_class || '—' },
            { label: 'Height',       value: bio.height || '—' },
            { label: 'Weight',       value: bio.weight || '—' },
            { label: 'Reach',        value: bio.reach  || '—' },
            { label: 'Stance',       value: bio.stance  || '—' },
            { label: 'Style',        value: bio.style   || '—' },
        ].filter(item => item.value && item.value !== '—');

        const bioHtml = bioItems.map(item => `
            <div class="player-modal__avg-item">
                <span class="player-modal__avg-item-label">${escHtml(item.label)}</span>
                <span class="player-modal__avg-item-val">${escHtml(item.value)}</span>
            </div>`).join('');

        // Win method breakdown — KOs and subs come from ESPN statsSummary (career totals).
        // Decisions = total wins minus KO wins and submission wins.
        const koWins  = bio.kos  ?? 0;
        const subWins = bio.subs ?? 0;
        const totalWins = bio.wins ?? 0;
        const decWins = Math.max(0, totalWins - koWins - subWins);

        const methodHtml = totalWins > 0 ? `
            <div class="mma-method-strip">
                ${koWins  > 0 ? `<div class="mma-method-item mma-method--ko"><span class="mma-method-val">${koWins}</span><span class="mma-method-label">KO/TKO</span></div>`  : ''}
                ${subWins > 0 ? `<div class="mma-method-item mma-method--sub"><span class="mma-method-val">${subWins}</span><span class="mma-method-label">Sub</span></div>` : ''}
                ${decWins > 0 ? `<div class="mma-method-item mma-method--dec"><span class="mma-method-val">${decWins}</span><span class="mma-method-label">Dec</span></div>` : ''}
            </div>` : '';

        // Fight history table
        let fightRowsHtml = '';
        if (fights.length > 0) {
            fightRowsHtml = fights.map(f => {
                // A fight with no winner comes through as a loss; the method says if it was a draw or no contest.
                const method = String(f.method || '').toLowerCase();
                const result = /draw/.test(method) ? 'D'
                             : /no contest|\bnc\b|overturned/.test(method) ? 'NC'
                             : f.result;
                const resultCls = result === 'W' || result === 'Win' ? 'mma-result--win'
                                : result === 'L' || result === 'Loss' ? 'mma-result--loss'
                                : 'mma-result--nc';
                const roundInfo = f.round ? `R${f.round}${f.time ? ' ' + f.time : ''}` : (f.time || '—');
                // Full timestamps are shown as the Eastern date (a Saturday-night card is still Saturday);
                // a bare YYYY-MM-DD is shown as given.
                const when = f.date && f.date.includes('T')
                    ? new Date(f.date).toLocaleDateString('en-CA', { timeZone: 'America/New_York' })
                    : f.date;
                return `
                    <tr>
                        <td>${escHtml(when || '—')}</td>
                        <td class="mma-opponent">${escHtml(f.opponent || '—')}</td>
                        <td><span class="mma-result-badge ${resultCls}">${escHtml(result || '—')}</span></td>
                        <td>${escHtml(f.method || '—')}</td>
                        <td>${escHtml(roundInfo)}</td>
                    </tr>`;
            }).join('');
        }

        const fightTableHtml = fights.length > 0 ? `
            <div class="props-table-wrap">
                <table class="props-table player-modal__table mma-fight-history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Opponent</th>
                            <th>Result</th>
                            <th>Method</th>
                            <th>Round</th>
                        </tr>
                    </thead>
                    <tbody>${fightRowsHtml}</tbody>
                </table>
            </div>` : `<p class="player-modal__empty-msg">No fight history available.</p>`;

        playerModalContent.innerHTML = `
            <div class="player-modal__section">
                <div class="player-modal__avgs-strip player-modal__avgs-strip--bio">
                    <div class="player-modal__avgs-group">
                        <span class="player-modal__avgs-group-label">Fighter Stats</span>
                        <div class="player-modal__avgs-group-items">${bioHtml}</div>
                    </div>
                </div>
                ${methodHtml}
            </div>
            <div class="player-modal__section">
                <h3 class="player-modal__section-title">Fight History</h3>
                ${fightTableHtml}
            </div>`;

        playerModalLoading.hidden = true;
        playerModalContent.hidden = false;
    }

    /** 'home' / 'away' for a row in a game's props table, from the team row above it. */
    function rowTeamSide(row) {
        for (let tr = row.previousElementSibling; tr; tr = tr.previousElementSibling) {
            if (tr.classList.contains('team-row')) return tr.querySelector('.team-section__header')?.dataset.side || null;
        }
        return row.closest('.team-section')?.querySelector('.team-section__header')?.dataset.side || null;
    }

    /** The line a row shows: the stepper's value, 0.5 for yes/no props (one or more), or the alert button's. */
    function rowLine(row) {
        const v = parseFloat(row.querySelector('.line-stepper__val')?.textContent.trim());
        if (!isNaN(v)) return v;
        if (row.dataset.yn) return 0.5;
        const a = parseFloat(row.querySelector('.alert-btn')?.dataset.line);
        return isNaN(a) ? null : a;
    }

    /** The same player's rows in this game, one per market (alternate ladders skipped when the main line is there). */
    function playerRows(row) {
        const detail = row.closest('.game-detail');
        if (!detail) return [row];
        const name = row.dataset.player;
        const byMarket = {};
        detail.querySelectorAll('tr[data-player]').forEach(function (tr) {
            if (tr.dataset.player === name && !byMarket[tr.dataset.market]) byMarket[tr.dataset.market] = tr;
        });
        const rows = Object.values(byMarket).filter(tr => {
            const mk = tr.dataset.market;
            return tr === row || !mk.endsWith('_alternate') || !byMarket[mk.replace(/_alternate$/, '')];
        });
        return rows.length ? rows : [row];
    }

    /** Best over and under prices for a row's current line, each with its book and EV vs the no-vig consensus. */
    function rowPrices(row) {
        const names    = row.closest('.game-detail')?.bookNames || {};
        const bookName = bk => names[bk] || BOOK_LABELS[bk] || bk;
        let bkData, bkList;
        if (row.dataset.yn) {
            bkData = JSON.parse(row.dataset.ynOdds || '{}');
            bkList = Object.keys(bkData);
        } else {
            const src = row.querySelector('.line-stepper') || row.querySelector('td.col-line-stepper[data-lines]');
            if (!src) return null;
            const lineMap = JSON.parse(src.dataset.lines || '{}');
            bkList = JSON.parse(src.dataset.books || '[]');
            const val = src.querySelector('.line-stepper__val')?.textContent.trim();
            bkData = lineMap[Object.keys(lineMap).find(k => fmtLine(k) === val) ?? val] || {};
        }
        const best = function (side) {
            let b = null;
            bkList.forEach(bk => {
                const v = bkData[bk]?.[side];
                if (v != null && (!b || oddsScore(v) > oddsScore(b.odds))) b = { odds: v, bk, book: bookName(bk) };
            });
            if (!b) return null;
            const sided = side === 'over' ? bkData
                : Object.fromEntries(Object.entries(bkData).map(([bk, o]) => [bk, { over: o?.under ?? null, under: o?.over ?? null }]));
            const ev = calcEV(sided, bkList);
            b.ev = ev && !ev.stale ? ev.ev : null;
            return b;
        };
        return { yn: !!row.dataset.yn, over: best('over'), under: row.dataset.yn ? null : best('under') };
    }

    const pmNum = v => (v == null || isNaN(v)) ? '—' : (Math.round(v) === v ? String(v) : v.toFixed(1));

    /** A round top for the chart's fixed scale (0 → max). */
    function pmNiceMax(x) {
        if (!(x > 0)) return 1;
        const step = Math.pow(10, Math.floor(Math.log10(x)));
        for (const m of [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10]) if (m * step >= x) return m * step;
        return 10 * step;
    }

    /**
     * The log's columns for a prop, without the prop's own number (it gets its own column), with completions
     * and attempts merged into one CMP/ATT column.
     */
    const PM_OWN_COL = {
        player_pass_yds: 'passingYards', player_pass_tds: 'passingTouchdowns', player_pass_interceptions: 'interceptions',
        player_rush_yds: 'rushingYards', player_rush_attempts: 'rushingAttempts', player_rush_tds: 'rushingTouchdowns',
        player_reception_yds: 'receivingYards', player_receptions: 'receptions', player_reception_tds: 'receivingTouchdowns',
        player_pass_longest_completion: 'longPassing', player_rush_longest: 'longRushing', player_reception_longest: 'longReception',
    };
    function pmStatCols(columns, marketKey) {
        const own    = marketShortLabel(marketKey);
        const ownKey = PM_OWN_COL[marketKey.replace(/_alternate$/, '')];
        const cols = [];
        const keys = Object.keys(columns || {});
        keys.forEach(key => {
            const header = columns[key];
            if (key === 'passingAttempts' && keys.includes('completions')) return;
            if (key === 'completions' && keys.includes('passingAttempts')) {
                cols.push({ header: 'CMP/ATT', wide: true, get: s => `${s.completions ?? '—'}/${s.passingAttempts ?? '—'}` });
                return;
            }
            if (header === own || key === ownKey) return;
            cols.push({ header, wide: /^(FG|3PT|FT)$/.test(header), get: s => s[key] ?? '—' });
        });
        return cols;
    }

    function pmSyncWatch() {
        const btn = pm?.row?.querySelector('.track-bet-btn');
        pmWatch.hidden = !btn;
        if (!btn) return;
        const on = btn.classList.contains('track-bet-btn--watching');
        pmWatch.classList.toggle('is-on', on);
        pmWatch.setAttribute('aria-pressed', on ? 'true' : 'false');
        pmWatch.setAttribute('aria-label', on ? 'On your watchlist' : 'Add to watchlist');
        pmWatch.innerHTML = on ? '&#9733;' : '&#9734;';
    }

    function pmRenderTabs() {
        const rows = pm.rows || [];
        pmTabs.hidden = rows.length < 2;
        pmTabs.innerHTML = rows.map((tr, i) => {
            const on = tr === pm.row;
            return `<button type="button" role="tab" class="pmx-tab${on ? ' is-active' : ''}" aria-selected="${on}" data-i="${i}">${escHtml(tr.dataset.marketLabel || marketShortLabel(tr.dataset.market))}</button>`;
        }).join('');
        pmTabs.querySelector('.is-active')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }

    /** Loads a prop into the modal: from the cache when it's fresh, otherwise from the server. */
    function pmLoad(row) {
        if (!pm) return;
        if (pm.poll) { clearInterval(pm.poll); pm.poll = null; }
        pm.row = row;
        playerModalSourceRow = row;
        pmRenderTabs();
        pmSyncWatch();
        const cached = playerStatsCache[`${pm.name}||${row.dataset.market}`];
        if (cached && cached.stat_defense !== undefined && cached.live_game?.state !== 'in') {
            pmRender(cached);
            return;
        }
        pmShowLoading();
        pmFetch(row, false);
    }

    function pmFetch(row, quiet) {
        const seq       = ++pm.seq;
        const marketKey = row.dataset.market || '';
        const params = new URLSearchParams({
            action:      'statsight_get_player_stats',
            nonce:       statsightAjax.nonce,
            sport:       pm.sport,
            player_name: pm.name,
            market_key:  marketKey,
            event_id:    pm.eventId,
            opponent:    pm.opponent || '',
        });
        fetch(statsightAjax.url + '?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                if (!pm || seq !== pm.seq || playerModal.hidden) return; // closed, or another prop was picked
                if (json.success) {
                    playerStatsCache[`${pm.name}||${marketKey}`] = json.data;
                    if (json.data.mma) { renderMmaFighterStats(json.data); return; }
                    pmRender(json.data);
                    if (!quiet) injectHitRateChip(row, json.data, marketKey, rowLine(row));
                    // Live games refresh every 30 s while the modal is open on this prop.
                    if (json.data.live_game?.state === 'in' && !pm.poll) {
                        pm.poll = setInterval(() => { if (pm && !document.hidden) pmFetch(pm.row, true); }, 30000);
                    }
                } else if (!quiet) {
                    playerModalLoading.hidden = true;
                    playerModalError.innerHTML = json.data?.plan_required
                        ? `<strong>Pro feature</strong> — Player intel &amp; hit rates are available on the Pro plan and above.<br><a href="${escHtml(statsightAjax.homeUrl)}" class="modal-upgrade-btn">View plans &rarr;</a>`
                        : escHtml(json.data?.message || 'Could not load player data.');
                    playerModalError.hidden = false;
                }
            })
            .catch(function (err) {
                if (!quiet && pm && seq === pm.seq) {
                    playerModalLoading.hidden = true;
                    playerModalError.textContent = err.message || 'Request failed.';
                    playerModalError.hidden = false;
                }
            });
    }

    function pmRender(data) {
        pm.data = data;
        const row       = pm.row;
        const marketKey = row.dataset.market || '';
        const base      = marketKey.replace(/_alternate$/, '');
        const line      = rowLine(row);
        const isYn      = !!row.dataset.yn;
        const short     = marketShortLabel(marketKey);
        const games     = data.gamelog || [];
        const live      = data.live_game?.state === 'in' ? data.live_game : null;
        const sport     = data.sport || pm.sport;

        if (data.headshot) {
            playerModalHeadshot.src    = data.headshot;
            playerModalHeadshot.alt    = data.player || '';
            playerModalHeadshot.hidden = false;
        }

        // ── Header meta: position (its description is a tooltip), team · vs OPP, live clock ──
        const posInfo = getPositionBlurb(sport, data.position);
        const oppAbbr = data.stat_defense?.abbr || (pm.opponent ? shortTeam(pm.opponent, sport) : '');
        const meta = [];
        if (data.position) {
            meta.push(`<button type="button" class="pmx-pos"${posInfo ? ` title="${escHtml(posInfo.label + ' — ' + posInfo.blurb)}"` : ''}>${escHtml(data.position)}</button>`);
        }
        if (pm.team || oppAbbr) {
            meta.push(`<span>${escHtml(pm.team || '')}${pm.team && oppAbbr ? ' · ' : ''}${oppAbbr ? (pm.side === 'away' ? '@ ' : 'vs ') + escHtml(oppAbbr) : ''}</span>`);
        }
        if (live) {
            meta.push(`<span class="pmx-live"><span class="pmx-live__dot"></span>LIVE${data.live?.clock ? ' ' + escHtml(data.live.clock) : ''}</span>`);
        } else if (data.live_game?.state === 'post') {
            meta.push('<span class="pmx-final">FINAL</span>');
        }
        pmMeta.innerHTML = meta.join('');
        pmTip.textContent = posInfo ? `${posInfo.label}: ${posInfo.blurb}` : '';
        pmTip.hidden = true;

        // ── Line + best prices ──
        const prices = rowPrices(row);
        let better = null;
        if (prices?.over && prices?.under && (prices.over.ev != null || prices.under.ev != null)) {
            better = (prices.under.ev ?? -Infinity) > (prices.over.ev ?? -Infinity) ? 'under' : 'over';
        }
        pm.better = better;
        const priceBox = (side, word, p) => p ? `
            <div class="pmx-price${better === side ? ' is-better' : ''}"${p.ev != null ? ` title="EV ${p.ev > 0 ? '+' : ''}${p.ev}% vs the no-vig consensus"` : ''}>
                <span class="pmx-price__label">Best ${word} · ${escHtml(p.book)}</span>
                <span class="pmx-price__odds">${fmtOdds(p.odds)}</span>
            </div>` : '';
        const unit = (short === 'Stat' ? '' : short.toLowerCase());
        const lineHtml = `
            <div class="pmx-line">
                <div class="pmx-line__val">
                    <span class="pmx-label">LINE</span>
                    <span class="pmx-line__num">${isYn ? 'Yes' : escHtml(pmNum(line))} <span class="pmx-line__unit">${escHtml(isYn ? (row.dataset.marketLabel || '') : unit)}</span></span>
                </div>
                ${prices ? priceBox('over', isYn ? 'yes' : 'over', prices.over) + priceBox('under', 'under', prices.under) : ''}
                ${row.querySelector('.alert-btn') ? '<button type="button" class="pmx-alert">Set alert</button>' : ''}
            </div>`;

        // ── Live panel ──
        let liveHtml = '';
        if (live) {
            const now   = live.value ?? 0;
            const read  = data.live || {};
            const proj  = read.proj ?? (read.done >= 0.15 ? Math.round(now / read.done * 10) / 10 : null);
            const tone  = proj == null || line == null ? '' : proj > line ? ' is-over' : ' is-under';
            const scale = Math.max((line || 0) * 1.5, (proj || 0) * 1.05, now * 1.05, 1);
            const pct   = v => Math.min(100, Math.max(0, v / scale * 100)).toFixed(1) + '%';
            const stats = pmStatCols(data.columns, marketKey).map(c => `<span>${escHtml(c.header)} <b>${escHtml(String(c.get(live.stats || {})))}</b></span>`);
            const left  = read.out ? 'Out for the rest of the game'
                        : read.min_left != null ? `~${Math.max(0, Math.round(read.min_left))} min left` : '';
            const flags = (read.flags || []).filter(f => !/^(Running hot|Slow start)$/i.test(f));
            liveHtml = `
            <div class="pmx-livepanel${tone}">
                <div class="pmx-livepanel__top">
                    <div class="pmx-livepanel__now"><span class="pmx-livepanel__val">${escHtml(pmNum(now))}</span><span class="pmx-livepanel__of">${line != null ? `/ ${escHtml(pmNum(line))} so far` : 'so far'}</span></div>
                    ${proj != null ? `<div class="pmx-livepanel__proj">Proj <span>${escHtml(proj.toFixed(1))}</span>${line != null ? ` · ${proj - line >= 0 ? '+' : ''}${(proj - line).toFixed(1)}` : ''}</div>` : ''}
                </div>
                <div class="pmx-bar">
                    ${proj != null ? `<span class="pmx-bar__proj" style="width:${pct(proj)}"></span>` : ''}
                    <span class="pmx-bar__now" style="width:${pct(now)}"></span>
                    ${line != null ? `<span class="pmx-bar__tick" style="left:${pct(line)}"></span>` : ''}
                </div>
                <div class="pmx-livepanel__stats">
                    ${stats.join('')}
                    ${flags.length ? `<span class="pmx-livepanel__flag">${escHtml(flags.join(' · '))}</span>` : ''}
                    ${left ? `<span class="pmx-livepanel__left">${escHtml(left)}</span>` : ''}
                </div>
            </div>`;
        }

        // ── Key numbers (limited games left out when hidden) ──
        const hasLimited = games.some(g => g.limited);
        const hide       = pmHideLimited && hasLimited;
        const used       = games.filter(g => g.value != null && !(hide && g.limited));
        const vals       = used.map(g => g.value);
        const fullCount  = games.filter(g => !g.limited).length;
        const n          = vals.length;
        const sample     = hide ? `${n} full game${n === 1 ? '' : 's'}` : `L${games.length}`;
        const sorted     = vals.slice().sort((a, b) => a - b);
        const median     = n ? (n % 2 ? sorted[(n - 1) / 2] : (sorted[n / 2 - 1] + sorted[n / 2]) / 2) : null;
        const avg        = n ? vals.reduce((s, v) => s + v, 0) / n : null;
        let hitText = '—', hitTone = '';
        if (line != null && n) {
            const hits = vals.filter(v => v > line).length;
            const rate = hits / n;
            hitText = `${hits}/${n} ${isYn ? 'yes' : 'over'}`;
            hitTone = rate >= 0.6 ? ' is-pos' : rate <= 0.4 ? ' is-neg' : '';
        }
        const seasonAvg = hide ? data.market_season_full : data.market_season_avg;
        let defTile = '';
        if (data.stat_defense) {
            const d = data.stat_defense;
            defTile = `<div class="pmx-tile" title="Rank among ${d.team_count} teams by ${escHtml(d.unit)} allowed this season (#1 allows the fewest)">
                <span class="pmx-tile__label">${escHtml(d.abbr)} ${escHtml(d.label)}</span>
                <span class="pmx-tile__val">#${d.rank} <small>${escHtml(pmNum(d.per_game))} ${escHtml(d.unit)}</small></span></div>`;
        } else if (pm.opponent && pm.detail?.dataset.defense) {
            // No stat-specific rank for this prop: points allowed, from the standings.
            let defense = null;
            try { defense = JSON.parse(pm.detail.dataset.defense); } catch (e) { defense = null; }
            const norm = t => t.toLowerCase().replace('los angeles', 'la').replace('new york', 'ny').replace('golden state', 'gs');
            const key  = defense && Object.keys(defense).find(k => { const a = norm(k), b = norm(pm.opponent); return a === b || a.includes(b) || b.includes(a); });
            if (key) {
                const d = defense[key];
                defTile = `<div class="pmx-tile" title="Rank among ${d.team_count} teams by points allowed (#1 allows the fewest)">
                    <span class="pmx-tile__label">${escHtml(oppAbbr || shortTeam(key, sport))} defense</span>
                    <span class="pmx-tile__val">#${d.pts_rank} <small>${escHtml(pmNum(d.pts_allowed))} pts/g</small></span></div>`;
            }
        }
        const tilesHtml = games.length ? `
            <div class="pmx-tiles">
                <div class="pmx-tile"><span class="pmx-tile__label">Hit rate · ${escHtml(sample)}</span><span class="pmx-tile__val${hitTone}">${escHtml(hitText)}</span></div>
                <div class="pmx-tile"><span class="pmx-tile__label">Avg · ${escHtml(sample)}</span><span class="pmx-tile__val">${escHtml(pmNum(avg == null ? null : Math.round(avg * 10) / 10))}${seasonAvg != null && avg != null && Math.abs(seasonAvg - avg) >= 0.05 ? ` <small>season ${escHtml(pmNum(seasonAvg))}</small>` : ''}</span></div>
                <div class="pmx-tile"><span class="pmx-tile__label">Median</span><span class="pmx-tile__val">${escHtml(pmNum(median))}</span></div>
                ${defTile}
            </div>` : '';

        // ── Small-sample warning ──
        const warnHtml = data.limited_rule && hasLimited && fullCount < 5 ? `
            <div class="pmx-warn"><span class="pmx-warn__mark">!</span><span>Only <b>${fullCount} full game${fullCount === 1 ? '' : 's'}</b> in the last ${games.length}; the rest were limited (${escHtml(data.limited_rule)}). Treat the hit rate and averages as a small sample.</span></div>` : '';

        // ── Last 10 chart (fixed scale, oldest → newest) ──
        let chartHtml = '';
        const nums = games.map(g => g.value).filter(v => v != null);
        if (nums.length) {
            const max  = pmNiceMax(Math.max(...nums, line || 0) * 1.12);
            const PLOT = 152; // plot height under the 18px label space
            const bars = games.map(g => {
                const v   = g.value;
                const cls = g.limited ? 'is-ltd' : v == null ? 'is-na' : line == null ? '' : v > line ? 'is-over' : 'is-under';
                const h   = v == null ? 0 : Math.max(v / max * 100, g.limited ? 2 : 3);
                const dim = hide && g.limited ? ' is-dim' : '';
                const tip = `${g.at_vs === '@' ? '@' : 'vs'} ${g.opponent} · ${g.date} · ${v == null ? 'no stat' : pmNum(v)}${g.limited ? ' (limited)' : ''}`;
                return `<div class="pmx-chart__col ${cls}${dim}" title="${escHtml(tip)}">
                    <span class="pmx-chart__val">${escHtml(g.limited || (v == null ? '—' : pmNum(v)))}</span>
                    <span class="pmx-chart__bar" style="height:${h.toFixed(1)}%"></span></div>`;
            }).join('');
            const xs = games.map(g => `<div class="pmx-chart__x${hide && g.limited ? ' is-dim' : ''}"><span>${escHtml(g.opponent)}</span><small>${escHtml(g.date)}</small></div>`).join('');
            const lineY = line != null && line <= max ? (line / max * PLOT).toFixed(1) : null;
            chartHtml = `
            <div class="pmx-chart">
                <div class="pmx-chart__head">
                    <span class="pmx-section-title">LAST ${games.length} GAMES</span>
                    ${hasLimited ? `<button type="button" class="pmx-toggle" role="switch" aria-checked="${pmHideLimited}"${data.limited_rule ? ` title="Limited: ${escHtml(data.limited_rule)}"` : ''}><span class="pmx-toggle__track"><span class="pmx-toggle__knob"></span></span>Hide limited games</button>` : ''}
                </div>
                <div class="pmx-chart__plot">
                    ${bars}
                    ${lineY != null ? `<span class="pmx-chart__line" style="bottom:${lineY}px"></span><span class="pmx-chart__tag" style="bottom:${lineY}px">${escHtml(pmNum(line))}</span>` : ''}
                </div>
                <div class="pmx-chart__xs">${xs}</div>
            </div>`;
        }

        // ── Game log, newest first ──
        let logHtml = '';
        if (games.length) {
            const cols = pmStatCols(data.columns, marketKey);
            // Desktop columns share the width; phones size them to their content and scroll sideways if needed.
            const tmpl  = ['minmax(52px,1.1fr)', 'minmax(92px,1.3fr)', 'minmax(56px,1fr)']
                .concat(cols.map(c => c.wide ? 'minmax(60px,1fr)' : 'minmax(38px,.6fr)')).join(' ');
            const tmplM = ['minmax(40px,auto)', 'minmax(84px,1fr)', 'minmax(34px,auto)']
                .concat(cols.map(c => c.wide ? 'minmax(40px,auto)' : 'minmax(20px,auto)')).join(' ');
            const minW  = 210 + cols.reduce((s, c) => s + (c.wide ? 64 : 44), 0);
            const style = `--pmx-cols:${tmpl};--pmx-cols-m:${tmplM}`;
            const head = `<div class="pmx-log__row pmx-log__row--head" style="${style}"><span>DATE</span><span>OPP</span><span class="num">${escHtml(short === 'Stat' ? 'STAT' : short)}</span>${cols.map(c => `<span class="num">${escHtml(c.header)}</span>`).join('')}</div>`;
            const rows = games.slice().reverse().map(g => {
                const v    = g.value;
                const tone = g.limited ? 'is-ltd' : v == null || line == null ? '' : v > line ? 'is-over' : 'is-under';
                const res  = (g.result || '').charAt(0);
                return `<div class="pmx-log__row${hide && g.limited ? ' is-dim' : ''}" style="${style}">
                    <span class="pmx-log__date">${escHtml(g.date)}</span>
                    <span class="pmx-log__opp">${g.at_vs === '@' ? '@' : 'vs'} ${escHtml(g.opponent)}${res ? ` <span class="pmx-res pmx-res--${res === 'W' ? 'w' : 'l'}">${escHtml(res)}</span>` : ''}${g.limited ? ` <span class="pmx-ltd">${escHtml(g.limited)}</span>` : ''}</span>
                    <span class="num pmx-log__val ${tone}">${escHtml(pmNum(v))}</span>
                    ${cols.map(c => `<span class="num">${escHtml(String(c.get(g.stats || {})))}</span>`).join('')}
                </div>`;
            }).join('');
            logHtml = `<div class="pmx-log"><div class="pmx-log__grid" style="--pmx-minw:${minW}px">${head}${rows}</div></div>`;
        } else {
            logHtml = '<p class="player-modal__empty-msg">No recent game data available.</p>';
        }

        playerModalContent.innerHTML = lineHtml + liveHtml + tilesHtml + warnHtml + chartHtml + logHtml;
        playerModalLoading.hidden    = true;
        playerModalError.hidden      = true;
        playerModalContent.hidden    = false;
    }

    // Modal controls: prop tabs, position tooltip, watchlist, alert, hide-limited toggle.
    pmTabs.addEventListener('click', function (e) {
        const tab = e.target.closest('.pmx-tab');
        if (!tab || !pm) return;
        const row = pm.rows[+tab.dataset.i];
        if (row && row !== pm.row) pmLoad(row);
    });
    pmMeta.addEventListener('click', function (e) {
        if (e.target.closest('.pmx-pos') && pmTip.textContent) pmTip.hidden = !pmTip.hidden;
    });
    pmWatch.addEventListener('click', function (e) {
        e.stopPropagation();
        const btn = pm?.row?.querySelector('.track-bet-btn');
        if (!btn) return;
        btn.click();
        setTimeout(pmSyncWatch, 60);
        setTimeout(pmSyncWatch, 900);
    });
    playerModalContent.addEventListener('click', function (e) {
        if (!pm) return;
        if (e.target.closest('.pmx-toggle')) {
            pmHideLimited = !pmHideLimited;
            try { localStorage.setItem(PM_HIDE_KEY, pmHideLimited ? '1' : '0'); } catch (err) { /* private mode */ }
            if (pm.data) pmRender(pm.data);
            return;
        }
        if (e.target.closest('.pmx-alert')) {
            // The row's own bell opens the alert popover; then point it at the better-value side and its price.
            e.stopPropagation();
            const btn = pm.row.querySelector('.alert-btn');
            if (!btn) return;
            btn.click();
            if (!alertPopover.hidden && alertDeleteBtn.hidden && pm.better) {
                const p = rowPrices(pm.row)?.[pm.better];
                alertDirection.value = pm.better;
                if (p) alertOddsInput.value = p.odds;
            }
        }
    });

    // Delegated click on player name cells (props, arb, and sharp tables)
    document.addEventListener('click', function (e) {
        const cell = e.target.closest('.col-player, .arb-col-player, .sharp-col-player');
        if (!cell) return;

        const row = cell.closest('tr[data-player]');
        if (!row) return;

        const playerName = row.dataset.player  || '';
        const eventId    = row.dataset.eventId || '';
        const sport      = row.closest('[data-sport-key]')?.dataset.sportKey
                        || row.closest('.league-panel')?.dataset.sportKey || '';

        // Sports with no ESPN gamelog / player history support — names are not clickable.
        if (sport.startsWith('soccer_')) return;
        if (!playerName) return;

        // The player's team and opponent, from the team row above him in the game's table
        const detail = row.closest('.game-detail');
        const side   = detail ? rowTeamSide(row) : null;
        const home   = detail?.dataset.home || '';
        const away   = detail?.dataset.away || '';

        openPlayerModal(playerName, row);
        if (pm?.poll) clearInterval(pm.poll);
        pm = {
            name: playerName, sport, eventId, detail, side, row,
            rows:     playerRows(row),
            team:     side === 'home' ? home : side === 'away' ? away : '',
            opponent: side === 'home' ? away : side === 'away' ? home : '',
            seq: 0, poll: null, data: null, better: null,
        };
        pmLoad(row);
    });

    /**
     * Compute and inject a Prop Score block at the top of the modal content.
     * Signals: hit rate (40%), EV% (30%), book edge (30%).
     * Missing signals are noted transparently — the score only uses what's available.
     */
    const TOTAL_SIGNALS = 7;

    function buildPropScoreBlock(signals, totalSignalCount) {
        if (signals.length === 0) return null;

        const totalWeight = signals.reduce((s, sig) => s + sig.weight, 0);
        const score       = signals.reduce((s, sig) => s + (sig.value * (sig.weight / totalWeight)), 0);
        const scoreRounded = Math.round(score * 10) / 10;

        const scoreColor = score >= 5 ? 'var(--color-primary)'
                         : 'var(--color-text-muted)';

        const signalRows = signals.map(sig => {
            const pip  = Math.round(sig.value);
            const pips = Array.from({ length: 10 }, (_, i) =>
                `<span class="prop-score__pip ${i < pip ? 'prop-score__pip--on' : ''}"></span>`
            ).join('');
            return `
                <div class="prop-score__signal">
                    <span class="prop-score__signal-label">${escHtml(sig.label)}</span>
                    <span class="prop-score__signal-display">${escHtml(sig.display)}</span>
                    <div class="prop-score__pips">${pips}</div>
                </div>`;
        }).join('');

        const missingCount = totalSignalCount - signals.length;
        const missingNote  = missingCount > 0
            ? `<p class="prop-score__missing">Score based on ${signals.length} of ${totalSignalCount} signals — ${missingCount} unavailable</p>`
            : '';

        const detailsId = 'prop-score-details-' + Math.random().toString(36).slice(2, 7);

        const block = document.createElement('div');
        block.className = 'prop-score';
        block.innerHTML = `
            <div class="prop-score__header">
                <button class="prop-score__toggle" aria-expanded="false" aria-controls="${detailsId}">
                    <span class="prop-score__label">
                        Prop Score
                        <span class="prop-score__info-btn" role="button" aria-label="About Prop Score">i</span>
                    </span>
                    <span class="prop-score__score-group">
                        <span class="prop-score__value" style="color:${scoreColor}">${scoreRounded}</span>
                        <span class="prop-score__denom">/10</span>
                    </span>
                    <span class="prop-score__chevron" aria-hidden="true">&#x25BE;</span>
                </button>
                <div class="prop-score__info-popover" hidden>
                    <div class="prop-score__info-header">
                        <p class="prop-score__info-title">Signal weights &amp; what they measure</p>
                        <button class="prop-score__info-close" aria-label="Close">&times;</button>
                    </div>
                    <ul class="prop-score__info-list">
                        <li><strong>Hit Rate (30%)</strong> — How often the player has cleared this line historically.</li>
                        <li><strong>Recent Avg (25%)</strong> — Last 10 games average vs. the current line.</li>
                        <li><strong>EV% (20%)</strong> — Market-implied edge based on the book's no-vig price.</li>
                        <li><strong>Season Avg (10%)</strong> — Full-season baseline vs. the line.</li>
                        <li><strong>Defensive Rank (8%)</strong> — Opponent's defensive ranking by points allowed.</li>
                        <li><strong>Rest Days (4%)</strong> — Days since the player's team last played.</li>
                        <li><strong>Game Spread (3%)</strong> — Expected game competitiveness and pace.</li>
                    </ul>
                    <p class="prop-score__info-disclaimer">Prop Score is a data-driven research tool and does not guarantee any outcome. Past performance is not indicative of future results. Always gamble responsibly.</p>
                </div>
            </div>
            <div class="prop-score__details" id="${detailsId}" hidden>
                <div class="prop-score__signals">${signalRows}</div>
                ${missingNote}
            </div>`;

        block.querySelector('.prop-score__toggle').addEventListener('click', function () {
            const details  = block.querySelector('.prop-score__details');
            const expanded = this.getAttribute('aria-expanded') === 'true';
            this.setAttribute('aria-expanded', String(!expanded));
            details.hidden = expanded;
            block.querySelector('.prop-score__chevron').style.transform = expanded ? '' : 'rotate(180deg)';
        });

        const infoBtn     = block.querySelector('.prop-score__info-btn');
        const infoPopover = block.querySelector('.prop-score__info-popover');
        const infoClose   = block.querySelector('.prop-score__info-close');

        // Open info popover — stop propagation so the toggle doesn't also fire.
        // Also expand the signal breakdown so there's content beneath the popover.
        infoBtn?.addEventListener('click', function (e) {
            e.stopPropagation();
            infoPopover.hidden = false;
            const toggle  = block.querySelector('.prop-score__toggle');
            const details = block.querySelector('.prop-score__details');
            toggle.setAttribute('aria-expanded', 'true');
            details.hidden = false;
            block.querySelector('.prop-score__chevron').style.transform = 'rotate(180deg)';
        });

        // Close button.
        infoClose?.addEventListener('click', function (e) {
            e.stopPropagation();
            infoPopover.hidden = true;
        });

        // Close when clicking outside the popover.
        document.addEventListener('click', function (e) {
            if (!block.contains(e.target)) infoPopover.hidden = true;
        });

        return block;
    }

    function computeSyncSignals(row, data, marketKey, propLine) {
        const signals  = [];
        const { gamelog, averages, season_averages, sport } = data;
        const detail   = row?.closest('.game-detail');
        const vals     = (gamelog || []).map(gameValue).filter(v => v !== null);

        // ── 1. Hit Rate (0.30) ───────────────────────────────────────────────
        if (propLine !== null && vals.length > 0) {
            const hits = vals.filter(v => v > propLine).length;
            const pct  = Math.round((hits / vals.length) * 100);
            signals.push({ label: 'Hit Rate', weight: 0.30, value: pct / 10, display: `${pct}% (${hits}/${vals.length} games)` });
        }

        // ── 2. Recent Avg (0.25) ─────────────────────────────────────────────
        if (propLine !== null && typeof data.market_avg === 'number') {
            const recentAvg = data.market_avg;
            if (recentAvg > 0) {
                signals.push({
                    label:   'Recent Avg',
                    weight:  0.25,
                    value:   Math.min(10, Math.max(0, 5 + ((recentAvg - propLine) / propLine) * 25)),
                    display: `${recentAvg.toFixed(1)} vs ${propLine} line`,
                });
            }
        }

        // ── 3. EV% (0.20) ───────────────────────────────────────────────────
        if (row) {
            const evCell = row.querySelector('.col-ev');
            const evRaw  = evCell ? parseFloat(evCell.textContent) : NaN;
            if (!isNaN(evRaw)) {
                signals.push({
                    label:   'EV%',
                    weight:  0.20,
                    value:   Math.min(10, Math.max(0, 5 + evRaw / 2)),
                    display: `${evRaw > 0 ? '+' : ''}${evRaw.toFixed(1)}%`,
                });
            }
        }

        // ── 4. Season Avg (0.10) ─────────────────────────────────────────────
        if (propLine !== null && typeof data.market_season_avg === 'number') {
            const seasonAvg = data.market_season_avg;
            if (seasonAvg > 0) {
                signals.push({
                    label:   'Season Avg',
                    weight:  0.10,
                    value:   Math.min(10, Math.max(0, 5 + ((seasonAvg - propLine) / propLine) * 25)),
                    display: `${seasonAvg.toFixed(1)} vs ${propLine} line`,
                });
            }
        }

        // ── 5. Def. Rank (0.08) ──────────────────────────────────────────────
        if (row && detail) {
            const defenseRaw = detail.dataset.defense || '';
            const defense    = defenseRaw ? (() => { try { return JSON.parse(defenseRaw); } catch { return null; } })() : null;
            if (defense) {
                const teamSection  = row.closest('.team-section');
                const playerSide   = teamSection?.querySelector('.team-section__header')?.dataset.side || null;
                const opponentName = playerSide === 'home' ? (detail.dataset.away || '') : playerSide === 'away' ? (detail.dataset.home || '') : null;
                if (opponentName) {
                    const norm     = n => n.toLowerCase().replace('los angeles','la').replace('new york','ny').replace('golden state','gs');
                    const matchKey = Object.keys(defense).find(k => { const nk = norm(k); const no = norm(opponentName); return nk === no || nk.includes(no) || no.includes(nk); });
                    if (matchKey) {
                        const rank  = defense[matchKey]?.pts_rank;
                        const total = defense[matchKey]?.team_count ?? 30;
                        if (rank != null) {
                            // Rank 1 = best defense (hardest for over) → score 0. Last = worst defense → score 10.
                            signals.push({ label: 'Defensive Rank', weight: 0.08, value: Math.min(10, Math.max(0, ((rank - 1) / (total - 1)) * 10)), display: `Opp ranks #${rank} of ${total} in pts allowed` });
                        }
                    }
                }
            }
        }

        // ── 6. Rest Days (0.04) ──────────────────────────────────────────────
        if (row && detail && !sport?.startsWith('soccer_')) {
            const teamSection  = row.closest('.team-section');
            const playerSide   = teamSection?.querySelector('.team-section__header')?.dataset.side || null;
            const restRaw      = playerSide === 'home' ? detail.dataset.restHome : playerSide === 'away' ? detail.dataset.restAway : null;
            if (restRaw) {
                const restData = (() => { try { return JSON.parse(restRaw); } catch { return null; } })();
                if (restData && restData.days_rest !== null) {
                    const days    = restData.days_rest;
                    const value   = days <= 1 ? 2 : days === 2 ? 5 : days === 3 ? 7 : 8;
                    const display = days <= 1 ? 'Back-to-back' : `${days} days rest`;
                    signals.push({ label: 'Rest Days', weight: 0.04, display, value });
                }
            }
        }

        return signals;
    }

    function injectPropScore(row, data, marketKey, propLine) {
        if (!playerModalContent || playerModalContent.hidden) return;
        if (data.mma) return;

        const syncSignals = computeSyncSignals(row, data, marketKey, propLine);
        if (syncSignals.length === 0) return;

        // Render immediately with sync signals (spread slot shown as pending)
        let block = buildPropScoreBlock(syncSignals, TOTAL_SIGNALS);
        if (!block) return;
        playerModalContent.insertBefore(block, playerModalContent.firstChild);

        // ── 8. Game spread async (0.03) ──────────────────────────────────────
        if (!row) return;
        const eventId = row.dataset.eventId;
        const sport   = row.closest('[data-sport-key]')?.dataset.sportKey || '';
        if (!eventId || !sport) return;

        const params = new URLSearchParams({
            action:   'statsight_get_game_spread',
            nonce:    statsightAjax.nonce,
            sport:    sport,
            event_id: eventId,
        });

        fetch(statsightAjax.url + '?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                if (!json.success || json.data?.spread == null) return;
                if (playerModalContent.hidden) return;

                const spread = Math.abs(parseFloat(json.data.spread));
                if (isNaN(spread)) return;

                // Tight game → high volume → good for overs. Large spread → garbage time risk.
                const value = Math.min(10, Math.max(2, 7 - (spread / 10) * 4));
                const label = json.data.spread_favorite
                    ? `${json.data.spread_favorite} -${spread.toFixed(1)}`
                    : `${spread.toFixed(1)} pt spread`;

                const spreadSignal = { label: 'Game Spread', weight: 0.03, value, display: label };
                const allSignals   = [...syncSignals, spreadSignal];

                const newBlock = buildPropScoreBlock(allSignals, TOTAL_SIGNALS);
                if (newBlock && block.parentNode) {
                    block.parentNode.replaceChild(newBlock, block);
                    block = newBlock;
                }
            })
            .catch(() => {}); // spread is optional — fail silently
    }

    /**
     * After player stats load, compute the hit rate and stamp a chip into
     * the player cell of the source row so it's visible without reopening the modal.
     */
    function injectHitRateChip(row, data, marketKey, propLine) {
        const playerCell = row.querySelector('.col-player');
        if (!playerCell) return;

        const { gamelog, sport } = data;

        // Cache the gamelog so the stepper can trigger recomputes later
        const cacheKey = `${row.dataset.player}||${marketKey}`;
        if (gamelog && gamelog.length > 0) {
            playerGamelogCache[cacheKey] = gamelog;
        }

        updateHitRateChip(playerCell, gamelog, marketKey, propLine, sport);
    }

    function updateHitRateChip(playerCell, gamelog, marketKey, propLine, sport) {
        // Remove existing chip before recomputing
        playerCell.querySelector('.hit-rate-chip')?.remove();

        if (!gamelog || gamelog.length === 0 || propLine === null) return;

        const vals = gamelog.map(gameValue).filter(v => v !== null);
        if (!vals.length) return;
        if (playerCell.querySelector('.pp-l10')) { stampHitRateChipFromValues(playerCell, vals, propLine); return; }

        const hits  = vals.filter(v => v > propLine).length;
        const total = vals.length;
        const pct   = Math.round((hits / total) * 100);
        const cls   = pct >= 60 ? 'hit-rate-chip--high' : pct <= 40 ? 'hit-rate-chip--low' : 'hit-rate-chip--mid';

        const chip = document.createElement('span');
        chip.className   = `hit-rate-chip ${cls}`;
        chip.title       = `Hit rate: ${hits}/${total} games over ${propLine} (${pct}%)`;
        chip.textContent = `${pct}% HIT`;
        playerCell.appendChild(chip);

        const row = playerCell.closest('tr[data-player]');
        if (row) row.dataset.hitRate = pct;
    }

    /**
     * After props render, fire one batch hit-rate fetch per market.
     * Only players with a warm server-side cache will get chips — others
     * will receive them after the modal is opened, as before.
     */
    /**
     * AI analysis panel (Pro): game-script takeaway, risk selector, three pick cards with live prices, an avoid list
     * and a parlay builder. The server returns structured picks per risk level (inc/ai-analysis.php); prices here are
     * always read live from the props table, never from the AI's text.
     */
    const AI_RISKS = {
        low:    { label: 'Low',    color: '#22c55e', desc: 'Likely hits, shorter odds — high hit rates and players already close.' },
        medium: { label: 'Medium', color: '#f5b83d', desc: 'Balanced — solid hit rates at plus-money prices.' },
        high:   { label: 'High',   color: '#f87171', desc: 'Long shots with big payouts — lower hit rates, small stakes.' },
    };
    const aiStore = {
        get(k, d) { try { return localStorage.getItem(k) ?? d; } catch (e) { return d; } },
        set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } },
    };

    function injectAiCard(detail, sportKey, eventId, home, away, propsData, liveGame = null) {
        // Hide AI Analysis when less than 10 minutes remain in the final period.
        if (liveGame && liveGame.state === 'in') {
            const isFinalPeriod = sportKey.includes('basketball')
                ? liveGame.period >= 4
                : liveGame.period >= (sportKey.includes('hockey') ? 3 : 4);
            if (isFinalPeriod && liveGame.clock) {
                const minsLeft = parseInt(liveGame.clock.split(':')[0], 10) || 0;
                if (minsLeft < 10) return;
            }
        }

        const books    = propsData?.books || {};
        const bookName = bk => detail.bookNames?.[bk] || books[bk] || BOOK_LABELS[bk] || bk;
        const rosters  = (() => { try { return JSON.parse(detail.dataset.rosters || 'null'); } catch (e) { return null; } })();
        const state = {
            risk:     AI_RISKS[aiStore.get('xs_ai_risk', 'medium')] ? aiStore.get('xs_ai_risk', 'medium') : 'medium',
            book:     aiStore.get('xs_ai_book', ''),
            results:  {},        // risk => analysis
            loading:  null,      // risk being fetched
            error:    null,
            open:     {},        // pick index => reasoning expanded
            slip:     {},        // pick index => in parlay
            avoidOpen: false,
            compareOpen: false,
            settings: false,
        };

        const card = document.createElement('section');
        card.className = 'aix';
        card.hidden = true;
        card.setAttribute('aria-label', 'AI analysis');
        card.innerHTML = `
            <div class="aix-head">
                <span class="aix-head__icon" aria-hidden="true">✦</span>
                <h3 class="aix-head__title">AI analysis</h3>
                <span class="aix-badge">PRO</span>
                <span class="aix-head__gap"></span>
                <span class="aix-head__updated"></span>
                <button type="button" class="aix-gear" aria-label="AI analysis settings" aria-expanded="false" title="Settings">⚙</button>
                <div class="aix-pop" hidden>
                    <label class="aix-pop__label" for="aix-book-${escHtml(eventId)}">PARLAY BOOK</label>
                    <select class="aix-pop__select" id="aix-book-${escHtml(eventId)}"></select>
                    <button type="button" class="aix-pop__regen">↻ Regenerate analysis</button>
                </div>
            </div>
            <div class="aix-body"></div>`;
        const body    = card.querySelector('.aix-body');
        const gear    = card.querySelector('.aix-gear');
        const pop     = card.querySelector('.aix-pop');
        const updated = card.querySelector('.aix-head__updated');
        const bookSel = card.querySelector('.aix-pop__select');

        // The toggle lives in the game header; the panel sits above the category tabs.
        const toggle = document.createElement('button');
        toggle.className = 'ai-analysis-card__toggle';
        toggle.setAttribute('aria-expanded', 'false');
        toggle.innerHTML = '<span class="ai-analysis-card__icon">✦</span><span class="ai-analysis-card__label">AI analysis for this game</span><span class="ai-analysis-card__badge">PRO</span><span class="ai-analysis-card__chevron">›</span>';
        // Directly under the game header (and its AI button), above the poll and the category tabs.
        const aiAnchor = detail.querySelector('.poll-card') || detail.querySelector('.game-detail__cat-tabs');
        if (aiAnchor) aiAnchor.parentNode.insertBefore(card, aiAnchor);
        else detail.querySelector('.game-detail__body')?.appendChild(card);
        const aiSlot = detail.querySelector('.game-head__ai');
        if (aiSlot) aiSlot.appendChild(toggle);
        else card.before(toggle);

        // ── Live prices from the props table ──────────────────────────────────
        /** { bk: { over, under } } for a pick's line: the table rows first (they update live), then the loaded payload. */
        function pickBooks(p) {
            const base = p.market_key.replace(/_alternate$/, '');
            const keys = [p.market_key, base, base + '_alternate'];
            const lineKey = String(p.line);
            for (const tr of detail.querySelectorAll(`tr[data-player="${CSS.escape(p.player)}"]`)) {
                if (!keys.includes(tr.dataset.market)) continue;
                if (tr.dataset.yn) { try { return JSON.parse(tr.dataset.ynOdds || '{}'); } catch (e) { continue; } }
                const src = tr.querySelector('.line-stepper') || tr.querySelector('td.col-line-stepper[data-lines]');
                if (!src) continue;
                let map = {};
                try { map = JSON.parse(src.dataset.lines || '{}'); } catch (e) { /* keep looking */ }
                const k = Object.keys(map).find(x => x === lineKey || parseFloat(x) === parseFloat(lineKey));
                if (k) return map[k];
            }
            for (const mk of keys) {
                const lines = propsData?.props?.[mk]?.[p.player];
                if (lines?.[lineKey]) return lines[lineKey];
            }
            return null;
        }
        const sideKey = p => p.side === 'under' ? 'under' : 'over';
        /** The price shown for a pick: the chosen book's, or the best available. */
        function pickPrice(p) {
            const bk = pickBooks(p);
            if (!bk) return null;
            const side = sideKey(p);
            if (state.book) return bk[state.book]?.[side] != null ? { odds: bk[state.book][side], bk: state.book } : null;
            let best = null;
            Object.entries(bk).forEach(([k, o]) => {
                const v = o?.[side];
                if (v != null && (!best || oddsScore(v) > oddsScore(best.odds))) best = { odds: v, bk: k };
            });
            return best;
        }
        const toDec = o => o > 0 ? 1 + o / 100 : 1 + 100 / Math.abs(o);
        const fromDec = d => d >= 2 ? Math.round((d - 1) * 100) : -Math.round(100 / (d - 1));

        // ── Labels ────────────────────────────────────────────────────────────
        const sideText = p => p.side === 'yes' ? (p.market_key === 'h2h' ? 'Win' : 'Yes')
            : (p.side === 'under' ? 'U ' : 'O ') + String(p.line).replace(/\.0$/, '') + (p.market_key === 'totals' ? ' rds' : '');
        const lastName = n => { const parts = String(n).replace(/\s+(Jr\.?|Sr\.?|II|III|IV)$/i, '').split(' '); return parts[parts.length - 1]; };
        const initials = n => String(n).split(' ').map(w => w[0] || '').join('').slice(0, 2).toUpperCase();

        function scoreBadge() {
            const g = (liveGamesCache[sportKey] ?? []).find(x => teamNameMatches(home, x.home) && teamNameMatches(away, x.away));
            const data = state.results[state.risk];
            const ab = { home: data?.abbr?.home || shortTeam(home, sportKey), away: data?.abbr?.away || shortTeam(away, sportKey) };
            if (g && (g.state === 'in' || g.state === 'post') && g.home_score !== '') {
                const per = g.state === 'post' ? 'Final'
                    : (sportKey.includes('hockey') ? 'P' : sportKey.includes('baseball') ? 'Inn ' : 'Q') + (g.period || '') + (g.clock && !sportKey.includes('baseball') ? ' · ' + g.clock : '');
                return `<div class="aix-score">${g.state === 'in' ? '<span class="aix-score__dot"></span>' : ''}<span class="aix-score__per${g.state === 'in' ? ' is-live' : ''}">${escHtml(per)}</span>
                    <span class="aix-score__teams">${escHtml(ab.away)} <b>${escHtml(String(g.away_score))}–${escHtml(String(g.home_score))}</b> ${escHtml(ab.home)}</span></div>`;
            }
            const chip  = document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`);
            const when  = chip?.querySelector('.col-time')?.textContent.trim() || '';
            return `<div class="aix-score"><span class="aix-score__per">${escHtml(when || 'Pregame')}</span><span class="aix-score__teams">${escHtml(ab.away)} @ ${escHtml(ab.home)}</span></div>`;
        }

        function riskBar() {
            return `<div class="aix-risk">
                <div class="aix-seg" role="radiogroup" aria-label="Risk level">
                    ${Object.entries(AI_RISKS).map(([k, r], i) => {
                        const on = k === state.risk;
                        const bar = n => `<span class="aix-sig__b" style="height:${6 + n * 3}px;background:${n <= i ? (on ? r.color : '#5b606a') : '#3a3f49'}"></span>`;
                        return `<button type="button" class="aix-seg__btn${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-risk="${k}" style="--aix-ring:${r.color}66">
                            <span class="aix-sig" aria-hidden="true">${bar(0)}${bar(1)}${bar(2)}</span>${r.label}</button>`;
                    }).join('')}
                </div>
                <p class="aix-risk__desc">${escHtml(AI_RISKS[state.risk].desc)}</p>
            </div>`;
        }

        function render() {
            const data = state.results[state.risk];
            pop.hidden = !state.settings;
            gear.classList.toggle('is-on', state.settings);
            gear.setAttribute('aria-expanded', String(state.settings));
            updated.textContent = data ? 'Updated ' + agoText(data.generated) : '';

            let main = '';
            if (state.loading === state.risk) {
                main = `<div class="aix-picks">${[0, 1, 2].map(() => '<div class="aix-pick aix-pick--skel"><span class="aix-skel aix-skel--shot"></span><span class="aix-skel-lines"><span class="aix-skel"></span><span class="aix-skel aix-skel--short"></span></span></div>').join('')}</div>
                    <p class="aix-note">Analyzing this game's props…</p>`;
            } else if (state.error) {
                main = `<div class="aix-error">${state.error}</div>`;
            } else if (data) {
                main = picksHtml(data) + avoidHtml(data) + parlayHtml(data);
            }
            const script = data && state.loading !== state.risk ? takeawayHtml(data.script) : '';
            body.innerHTML = `
                <div class="aix-script">${scoreBadge()}${script}</div>
                ${riskBar()}
                ${main}
                <p class="aix-disclaimer">Informational only, not betting advice. 21+ · Bet responsibly.</p>`;
        }

        function takeawayHtml(s) {
            if (!s?.takeaway) return '';
            const t = escHtml(s.takeaway), e = escHtml(s.emphasis || '');
            const html = e && t.includes(e) ? t.replace(e, `<b>${e}</b>`) : t;
            return `<p class="aix-takeaway">${html}</p>`;
        }

        function picksHtml(data) {
            const amber = state.risk === 'high';
            return `<div class="aix-picks">${data.picks.map((p, i) => {
                const price  = pickPrice(p);
                const shot   = headshotFor(p.player, rosters);
                const inSlip = !!state.slip[i] && !!price;
                const moved  = price && p.price_at != null && price.odds !== p.price_at && !state.book;
                const open   = !!state.open[i];
                const market = p.market_key === 'h2h' ? 'Moneyline' : p.market;
                return `<article class="aix-pick">
                    <div class="aix-pick__main">
                        <span class="aix-pick__shot">${shot ? `<img src="${escHtml(shot)}" alt="" loading="lazy">` : escHtml(initials(p.player))}</span>
                        <div class="aix-pick__text">
                            <div class="aix-pick__title"><span class="aix-pick__name">${escHtml(p.player)}</span><span class="aix-pick__prop">${escHtml(market)} <b>${escHtml(sideText(p))}</b></span></div>
                            <p class="aix-pick__sum"><span class="aix-pick__key${amber ? ' is-amber' : ''}">${escHtml(p.key_stat)}</span> · ${escHtml(p.summary)}</p>
                        </div>
                        <div class="aix-pick__price">
                            ${price ? `<span class="aix-pick__odds">${escHtml(fmtOdds(price.odds))}</span><span class="aix-pick__book">${escHtml(bookName(price.bk))}</span>`
                                    : `<span class="aix-pick__odds is-na">—</span><span class="aix-pick__book">${state.book ? 'Not at ' + escHtml(bookName(state.book)) : 'Line no longer offered'}</span>`}
                        </div>
                        <button type="button" class="aix-slip${inSlip ? ' is-on' : ''}" data-slip="${i}" ${price ? '' : 'disabled'} aria-pressed="${inSlip}">${inSlip ? '✓ Added' : '+ Parlay'}</button>
                    </div>
                    <button type="button" class="aix-why" data-why="${i}" aria-expanded="${open}">${open ? '− Hide reasoning' : '+ Full reasoning'}${moved ? `<span class="aix-why__moved"> · price moved from ${escHtml(fmtOdds(p.price_at))}</span>` : ''}</button>
                    ${open ? `<p class="aix-pick__full">${escHtml(p.reasoning)}</p>` : ''}
                </article>`;
            }).join('')}</div>`;
        }

        function avoidHtml(data) {
            if (!data.avoid?.length) return '';
            return `<div class="aix-avoid${state.avoidOpen ? ' is-open' : ''}">
                <button type="button" class="aix-avoid__row" aria-expanded="${state.avoidOpen}">
                    <span class="aix-avoid__label">Avoid</span>
                    <span class="aix-avoid__preview">${escHtml(data.avoid.map(a => a.title).join(' · '))}</span>
                    <span class="aix-avoid__more">${state.avoidOpen ? 'Hide' : 'All ' + data.avoid.length + ' ›'}</span>
                </button>
                ${state.avoidOpen ? data.avoid.map(a => `<div class="aix-avoid__item"><span class="aix-avoid__what">${escHtml(a.title)}</span><span class="aix-avoid__why">${escHtml(a.reason)}</span></div>`).join('') : ''}
            </div>`;
        }

        function parlayLegs(data) {
            return data.picks.map((p, i) => ({ p, i, price: pickPrice(p) })).filter(l => state.slip[l.i] && l.price);
        }

        function parlayHtml(data) {
            const legs = parlayLegs(data);
            if (legs.length < 2) return '';
            const odds  = fromDec(legs.reduce((d, l) => d * toDec(l.price.odds), 1));
            const names = legs.map(l => `${lastName(l.p.player)} ${sideText(l.p)} ${(l.p.market_key === 'h2h' ? 'moneyline' : l.p.market).toLowerCase()}`).join(' · ');
            let compare = '';
            if (state.compareOpen) {
                // Each book's price for every leg, multiplied; books missing a leg can't take the parlay.
                const all = {};
                legs.forEach(l => Object.keys(pickBooks(l.p) || {}).forEach(bk => { all[bk] = true; }));
                const rows = Object.keys(all).map(bk => {
                    const prices = legs.map(l => pickBooks(l.p)?.[bk]?.[sideKey(l.p)]);
                    return prices.every(v => v != null) ? { bk, odds: fromDec(prices.reduce((d, v) => d * toDec(v), 1)) } : null;
                }).filter(Boolean).sort((a, b) => oddsScore(b.odds) - oddsScore(a.odds));
                compare = `<div class="aix-compare">
                    ${rows.length ? rows.slice(0, 8).map((r, i) => `<div class="aix-compare__row${i === 0 ? ' is-best' : ''}"><span>${escHtml(bookName(r.bk))}</span><b>${escHtml(fmtOdds(r.odds))}</b></div>`).join('')
                                  : '<p class="aix-compare__none">No single book prices every leg. Same-game parlays have to be placed at one book.</p>'}
                    <p class="aix-compare__note">Estimated from each book's single-leg prices. Books price same-game parlays themselves, usually lower for correlated legs.</p>
                </div>`;
            }
            return `<div class="aix-parlay">
                <div class="aix-parlay__legs"><span class="aix-parlay__label">PARLAY · ${legs.length} LEGS</span><span class="aix-parlay__names">${escHtml(names)}</span></div>
                <div class="aix-parlay__odds"><b>${escHtml(fmtOdds(odds))}</b><span>est. · final odds set by book</span></div>
                <button type="button" class="aix-parlay__cta" aria-expanded="${state.compareOpen}">${state.compareOpen ? 'Hide books' : 'Compare at books ›'}</button>
                ${compare}
            </div>`;
        }

        function agoText(ts) {
            const s = Math.max(0, Math.round(Date.now() / 1000 - ts));
            return s < 60 ? s + 's ago' : s < 3600 ? Math.round(s / 60) + 'm ago' : Math.round(s / 3600) + 'h ago';
        }

        // ── Data ──────────────────────────────────────────────────────────────
        function load(force) {
            const risk = state.risk;
            if (!force && state.results[risk]) { render(); return; }
            state.loading = risk;
            state.error   = null;
            render();
            const params = new URLSearchParams({ action: 'statsight_ai_analysis_v2', nonce: statsightAjax.nonce, sport: sportKey, event_id: eventId, home, away, risk });
            if (force) params.set('force', '1');
            fetch(statsightAjax.url + '?' + params.toString())
                .then(r => r.json())
                .then(function (json) {
                    if (state.loading === risk) state.loading = null;
                    if (json.success) {
                        state.results[risk] = json.data;
                        if (risk === state.risk) { state.slip = Object.fromEntries(json.data.picks.map((_, i) => [i, true])); state.open = {}; }
                    } else if (risk === state.risk) {
                        state.error = escHtml(json.data?.message || 'Analysis unavailable.') + ' <button type="button" class="aix-retry">Try again</button>';
                    }
                    if (risk === state.risk) render();
                })
                .catch(function () {
                    if (state.loading === risk) state.loading = null;
                    if (risk === state.risk) { state.error = 'Analysis unavailable. <button type="button" class="aix-retry">Try again</button>'; render(); }
                });
        }

        function setBooks() {
            const keys = Object.keys(books).filter(bk => !statsightAjax.activeBooks || statsightAjax.activeBooks.includes(bk));
            bookSel.innerHTML = '<option value="">Best available</option>' + (keys.length ? keys : Object.keys(books))
                .map(bk => `<option value="${escHtml(bk)}"${bk === state.book ? ' selected' : ''}>${escHtml(bookName(bk))}</option>`).join('');
            if (state.book && !bookSel.value) state.book = '';
        }

        // ── Events ────────────────────────────────────────────────────────────
        toggle.addEventListener('click', function () {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', String(!expanded));
            card.hidden = expanded;
            if (expanded) return;
            if (!statsightAjax.userId) {
                body.innerHTML = `<p class="aix-error"><a href="${escHtml(statsightAjax.loginUrl)}">Log in</a> to see AI analysis.</p>`;
            } else if (statsightAjax.plan === 'free') {
                body.innerHTML = `<p class="aix-error">AI analysis is on the Pro plan and above. <a href="${escHtml(statsightAjax.homeUrl)}">View plans &rarr;</a></p>`;
            } else {
                setBooks();
                load(false);
            }
        });

        gear.addEventListener('click', function (e) { e.stopPropagation(); state.settings = !state.settings; render(); });
        pop.addEventListener('click', e => e.stopPropagation());
        document.addEventListener('click', function () { if (state.settings) { state.settings = false; render(); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && state.settings) { state.settings = false; render(); gear.focus(); } });
        bookSel.addEventListener('change', function () { state.book = bookSel.value; aiStore.set('xs_ai_book', state.book); render(); });
        card.querySelector('.aix-pop__regen').addEventListener('click', function () { state.settings = false; load(true); });

        body.addEventListener('click', function (e) {
            const risk = e.target.closest('[data-risk]');
            if (risk) {
                if (risk.dataset.risk === state.risk) return;
                state.risk = risk.dataset.risk;
                aiStore.set('xs_ai_risk', state.risk);
                state.open = {}; state.avoidOpen = false; state.compareOpen = false; state.error = null;
                const data = state.results[state.risk];
                state.slip = data ? Object.fromEntries(data.picks.map((_, i) => [i, true])) : {};
                load(false);
                return;
            }
            const why = e.target.closest('[data-why]');
            if (why) { state.open[why.dataset.why] = !state.open[why.dataset.why]; render(); return; }
            const slip = e.target.closest('[data-slip]');
            if (slip) { state.slip[slip.dataset.slip] = !state.slip[slip.dataset.slip]; render(); return; }
            if (e.target.closest('.aix-avoid__row')) { state.avoidOpen = !state.avoidOpen; render(); return; }
            if (e.target.closest('.aix-parlay__cta')) { state.compareOpen = !state.compareOpen; render(); return; }
            if (e.target.closest('.aix-retry')) { load(true); }
        });

        // "Updated Xs ago" and live prices stay current while the panel is open.
        const tick = setInterval(function () {
            if (!document.contains(card)) { clearInterval(tick); return; }   // game closed
            if (!card.hidden && !state.loading && !state.settings) render();
        }, 30000);
    }

    // ── Game Poll ──────────────────────────────────────────────────────────────

    function injectPollCard(detail, sportKey, eventId, propsData) {
        // Build candidate list: numeric over/under markets only — skip yes/no and alternates.
        const candidates = [];
        const { props, market_labels, default_lines } = propsData;

        Object.entries(props).forEach(function ([marketKey, playerMap]) {
            if (YES_NO_MARKETS.has(marketKey) || marketKey.endsWith('_alternate')) return;
            // Skip any market whose only line is 'yn' or '0.5' scorer-style
            const hasNumericLine = Object.values(playerMap).some(lineMap =>
                Object.keys(lineMap).some(k => k !== 'yn' && parseFloat(k) >= 1)
            );
            if (!hasNumericLine) return;
            Object.entries(playerMap).forEach(function ([player, lineMap]) {
                const line = default_lines[marketKey]?.[player];
                if (!line) return;
                const bkData = lineMap[line] ?? {};
                let bestOver = null, bestOverBook = null;
                let bestUnder = null, bestUnderBook = null;
                Object.entries(bkData).forEach(function ([bk, sides]) {
                    if (sides?.over != null && (bestOver === null || sides.over > bestOver)) {
                        bestOver = sides.over; bestOverBook = bk;
                    }
                    if (sides?.under != null && (bestUnder === null || sides.under > bestUnder)) {
                        bestUnder = sides.under; bestUnderBook = bk;
                    }
                });
                if (bestOver !== null || bestUnder !== null) {
                    candidates.push({
                        sport:             sportKey,
                        player,
                        market_key:        marketKey,
                        market_label:      market_labels[marketKey] || marketKey.replace(/_/g, ' '),
                        line,
                        best_over_odds:    bestOver,
                        best_over_book:    bestOverBook ? (BOOK_LABELS[bestOverBook] || bestOverBook) : '',
                        best_under_odds:   bestUnder,
                        best_under_book:   bestUnderBook ? (BOOK_LABELS[bestUnderBook] || bestUnderBook) : '',
                    });
                }
            });
        });

        if (candidates.length === 0) return;

        const catTabs = detail.querySelector('.game-detail__cat-tabs');
        if (!catTabs) return;

        const card = document.createElement('div');
        card.className = 'poll-card';
        card.innerHTML = '<p class="poll-card__loading">Loading poll&hellip;</p>';

        // Insert above the category tabs immediately so the loading state is visible.
        catTabs.parentNode.insertBefore(card, catTabs);

        // Grab commence time from the game row so the server can lock voting at tip-off.
        const gameRow     = document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`);
        const commenceIso = gameRow?.dataset.commence || '';

        // Fetch or create poll.
        fetch(statsightAjax.url, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    new URLSearchParams({
                action:        'statsight_poll_get',
                nonce:         statsightAjax.nonce,
                event_id:      eventId,
                candidates:    JSON.stringify(candidates),
                commence_time: commenceIso,
            }).toString(),
        })
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) { card.remove(); return; }
                renderPollCard(card, json.data);
            })
            .catch(function () { card.remove(); });
    }

    function renderPollCard(card, data) {
        const { poll_id, player, market_label, line, result, locked, best_over_odds, best_over_book, best_under_odds, best_under_book, tally, user_vote } = data;
        const total    = (tally.over || 0) + (tally.under || 0);
        const overPct  = total > 0 ? Math.round((tally.over  / total) * 100) : 50;
        const underPct = total > 0 ? Math.round((tally.under / total) * 100) : 50;
        const settled  = result !== null;
        const isLocked = locked || settled;

        const resultBadge = settled
            ? `<span class="poll-card__result poll-card__result--${escHtml(result)}">${result === 'over' ? 'Over Hit' : 'Under Hit'}</span>`
            : isLocked ? `<span class="poll-card__result poll-card__result--locked">Voting Closed</span>` : '';

        const showResults = user_vote || isLocked;

        // One line: POLL · question · Under / Over buttons (with the best price), or the results once voted / closed.
        const oddsTag = o => o !== null && o !== undefined ? ` <span class="poll-card__price">${fmtOdds(o)}</span>` : '';
        card.innerHTML = `
            <span class="poll-card__label">Poll</span>
            <p class="poll-card__question">Will <strong>${escHtml(player)}</strong> go over <strong>${escHtml(line)} ${escHtml(market_label)}</strong>?</p>
            ${showResults ? `
            <div class="poll-card__results">
                <span class="poll-card__pct poll-card__pct--under">U ${underPct}%</span>
                <div class="poll-card__bar">
                    <div class="poll-card__bar-fill poll-card__bar-fill--under" style="width:${underPct}%"></div>
                    <div class="poll-card__bar-fill poll-card__bar-fill--over" style="width:${overPct}%"></div>
                </div>
                <span class="poll-card__pct poll-card__pct--over">${overPct}% O</span>
                <span class="poll-card__count">${total.toLocaleString()} vote${total === 1 ? '' : 's'}</span>
                ${resultBadge}
            </div>` : `
            <div class="poll-card__actions">
                <button class="poll-card__btn poll-card__btn--under" data-vote="under" title="${escHtml(best_under_book || '')}">Under${oddsTag(best_under_odds)}</button>
                <button class="poll-card__btn poll-card__btn--over" data-vote="over" title="${escHtml(best_over_book || '')}">Over${oddsTag(best_over_odds)}</button>
                ${statsightAjax.userId ? '' : '<span class="poll-card__hint">Log in to vote</span>'}
            </div>`}`;

        if (!isLocked) {
            card.querySelectorAll('.poll-card__btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!statsightAjax.userId) {
                        window.location.href = statsightAjax.loginUrl;
                        return;
                    }
                    const vote = btn.dataset.vote;
                    card.querySelectorAll('.poll-card__btn').forEach(b => b.disabled = true);

                    fetch(statsightAjax.url, {
                        method:  'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body:    new URLSearchParams({
                            action:  'statsight_poll_vote',
                            nonce:   statsightAjax.nonce,
                            poll_id: poll_id,
                            vote:    vote,
                        }).toString(),
                    })
                        .then(r => r.json())
                        .then(function (json) {
                            if (json.success) {
                                renderPollCard(card, Object.assign({}, data, {
                                    tally:     json.data.tally,
                                    user_vote: json.data.user_vote,
                                    locked:    data.locked,
                                }));
                            } else {
                                card.querySelectorAll('.poll-card__btn').forEach(b => b.disabled = false);
                            }
                        })
                        .catch(function () {
                            card.querySelectorAll('.poll-card__btn').forEach(b => b.disabled = false);
                        });
                });
            });
        }
    }

    function formatAiText(text) {
        // Convert markdown-style bold and newlines to HTML.
        return text
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/^#{1,6}\s+/gm, '')           // strip markdown headings
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\n\n+/g, '</p><p>')
            .replace(/\n/g, '<br>')
            .replace(/^/, '<p>').replace(/$/, '</p>');
    }

    function prefetchHitRates(detail, sportKey, eventId, home, away) {
        // Build player → opponent lookup using roster data
        const rosters   = (() => { try { return JSON.parse(detail.dataset.rosters || 'null'); } catch { return null; } })();
        const sideMap   = {}; // playerNameLower → 'home' | 'away'
        if (rosters) {
            (rosters.home?.players || []).forEach(n => { sideMap[n.toLowerCase()] = 'home'; });
            (rosters.away?.players || []).forEach(n => { sideMap[n.toLowerCase()] = 'away'; });
        }

        // Collect all player rows grouped by market key
        const byMarket = {};
        detail.querySelectorAll('tr[data-player][data-market]').forEach(function (row) {
            const market = (row.dataset.market || '').replace(/_alternate$/, '');
            const player = row.dataset.player || '';
            const line   = parseFloat(row.querySelector('.line-stepper__val')?.textContent.trim()) || null;
            if (!market || !player || line === null) return;
            if (!byMarket[market]) byMarket[market] = [];

            // Determine the opponent team name for this player
            const side     = sideMap[player.toLowerCase()]
                ?? (Object.keys(sideMap).find(k => k.includes(player.toLowerCase()) || player.toLowerCase().includes(k))
                    ? sideMap[Object.keys(sideMap).find(k => k.includes(player.toLowerCase()) || player.toLowerCase().includes(k))]
                    : null);
            const opponent = side === 'home' ? away : side === 'away' ? home : '';

            byMarket[market].push({ player, line, row, opponent });
        });

        // One request per market with all players batched
        Object.entries(byMarket).forEach(function ([marketKey, entries]) {
            // Group by opponent so we batch requests per market+opponent combo
            // (most games have 2 sides, so max 2 requests per market)
            const byOpponent = {};
            entries.forEach(function (entry) {
                const opp = entry.opponent || '';
                if (!byOpponent[opp]) byOpponent[opp] = [];
                byOpponent[opp].push(entry);
            });

            Object.entries(byOpponent).forEach(function ([opponent, oppEntries]) {
                const params = new URLSearchParams({
                    action:     'statsight_get_hit_rates',
                    nonce:      statsightAjax.nonce,
                    sport:      sportKey,
                    event_id:   eventId,
                    market_key: marketKey,
                    opponent:   opponent,
                    players:    JSON.stringify(oppEntries.map(e => ({ player: e.player, line: e.line }))),
                });

                fetch(statsightAjax.url + '?' + params.toString())
                    .then(r => r.json())
                    .then(function (json) {
                        if (!json.success) return;
                        oppEntries.forEach(function (entry) {
                            const rate = json.data[entry.player];
                            if (!rate) return;

                            const playerCell = entry.row.querySelector('.col-player');
                            if (!playerCell) return;

                            if (rate.game_values) {
                                playerCell.dataset.gameValues = JSON.stringify(rate.game_values);
                            }
                            if (rate.opponent_values) {
                                playerCell.dataset.opponentValues  = JSON.stringify(rate.opponent_values);
                                playerCell.dataset.opponentTeam    = opponent;
                            }

                            const currentLine = parseFloat(entry.row.querySelector('.line-stepper__val')?.textContent.trim()) || entry.line;
                            stampHitRateChipFromValues(playerCell, rate.game_values, currentLine);
                        });

                        // Re-trigger sort if hit_rate is the active sort mode.
                        const sortSelect = detail.querySelector('.game-detail__sort');
                        if (sortSelect?.value === 'hit_rate') {
                            sortSelect.dispatchEvent(new Event('change', { bubbles: false }));
                        }
                    })
                    .catch(() => {});
            });
        });
    }

    /**
     * Stamp hit rate chip from pre-fetched game values.
     * game_values — flat array of numeric stat totals (all games)
     * propLine    — current line value
     */
    function stampHitRateChipFromValues(playerCell, gameValues, propLine) {
        if (!gameValues || gameValues.length === 0 || propLine === null) return;

        // By Game table: "L10 6/10 · avg 27.4" for the side shown (game values run oldest to newest)
        const l10 = playerCell.querySelector('.pp-l10');
        if (l10) {
            const vals = gameValues.slice(-10);
            const n    = vals.length;
            const hits = vals.filter(v => PROPS_SIDE === 'under' ? v < propLine : v > propLine).length;
            const avg  = vals.reduce((a, b) => a + b, 0) / n;
            const cls  = hits >= n * 0.6 ? 'is-good' : hits <= n * 0.4 ? 'is-bad' : '';
            l10.innerHTML = `L${n} <b class="${cls}">${hits}/${n}</b> · avg ${Number.isInteger(avg) ? avg : avg.toFixed(1)}`;
            l10.title     = `${hits} of his last ${n} games ${PROPS_SIDE} ${propLine}`;
            l10.removeAttribute('aria-hidden');
            const row = playerCell.closest('tr[data-player]');
            if (row) row.dataset.hitRate = Math.round(hits / n * 100);
            return;
        }

        const total = gameValues.length;
        const hits  = gameValues.filter(v => v > propLine).length;
        const pct   = Math.round((hits / total) * 100);

        // Skip re-render if the chip already shows the same value
        const existing = playerCell.querySelector('.hit-rate-chip');
        if (existing && existing.textContent === `${pct}% HIT`) return;

        existing?.remove();

        const cls  = pct >= 60 ? 'hit-rate-chip--high' : pct <= 40 ? 'hit-rate-chip--low' : 'hit-rate-chip--mid';
        const chip = document.createElement('span');
        chip.className   = `hit-rate-chip ${cls} chip-fade-in`;
        chip.title       = `Hit rate: ${hits}/${total} games over ${propLine} (${pct}%)`;
        chip.textContent = `${pct}% HIT`;
        chip.addEventListener('animationend', () => chip.classList.remove('chip-fade-in'), { once: true });
        playerCell.appendChild(chip);

        const row = playerCell.closest('tr[data-player]');
        if (row) row.dataset.hitRate = pct;
    }

    // ── Roster Modal ───────────────────────────────────────────────────────

    const rosterModal        = document.getElementById('roster-modal');
    const rosterModalTitle   = rosterModal.querySelector('#roster-modal-title');
    const rosterModalLogo    = rosterModal.querySelector('.roster-modal__logo');
    const rosterModalContent = rosterModal.querySelector('.roster-modal__content');

    function openRosterModal(team) {
        const { name: teamName, logo, players, injuries } = team;
        rosterModalTitle.textContent = teamName;

        if (logo) {
            rosterModalLogo.src    = logo;
            rosterModalLogo.alt    = teamName;
            rosterModalLogo.hidden = false;
        } else {
            rosterModalLogo.hidden = true;
            rosterModalLogo.src    = '';
        }

        const injuryKeys  = Object.keys(injuries  || {});
        const headshots   = team.headshots || {};

        // Helper: build a small headshot <img> or empty string
        const headshotImg = (name) => {
            const url = headshots[name];
            return url
                ? `<img class="roster-player__photo" src="${escHtml(url)}" alt="${escHtml(name)}" loading="lazy">`
                : `<span class="roster-player__photo roster-player__photo--placeholder"></span>`;
        };

        // Helper: injury badge html or empty string
        const injuryBadge = (status) => {
            if (!status) return '';
            const lower = status.toLowerCase();
            const cls   = lower === 'out' ? 'injury-tag--out'
                        : lower.includes('day') ? 'injury-tag--dtd'
                        : 'injury-tag--questionable';
            const abbr  = lower === 'out' ? 'OUT'
                        : lower.includes('day') ? 'DTD'
                        : 'Q';
            return `<span class="injury-tag ${cls}" title="${escHtml(status)}">${abbr}</span>`;
        };

        // Injury report section
        let injuryHtml = '';
        if (injuryKeys.length > 0) {
            const rows = injuryKeys.map(function (name) {
                const status = injuries[name];
                return `
                    <tr class="roster-player-row">
                        <td class="roster-player__photo-cell">${headshotImg(name)}</td>
                        <td class="roster-table__name">${escHtml(name)}</td>
                        <td class="roster-table__status">${escHtml(status)}</td>
                    </tr>`;
            }).join('');

            injuryHtml = `
                <div class="roster-section">
                    <h3 class="roster-section__title">Injury Report</h3>
                    <div class="props-table-wrap">
                        <table class="props-table roster-table">
                            <thead><tr><th></th><th>Player</th><th>Status</th></tr></thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                </div>`;
        }

        // Full roster section — mark injured players, sort by avg minutes desc
        const injuryLower = {};
        injuryKeys.forEach(k => { injuryLower[k.toLowerCase()] = injuries[k]; });

        function buildRosterRows(minutesMap) {
            const sorted = (players || []).slice().sort(function (a, b) {
                return (minutesMap[b] ?? -1) - (minutesMap[a] ?? -1);
            });
            return sorted.map(function (name) {
                const status = injuryLower[name.toLowerCase()] || null;
                const mins   = minutesMap[name] != null ? `<span class="roster-player__mins">${minutesMap[name]} min</span>` : '';
                return `
                    <tr class="roster-player-row">
                        <td class="roster-player__photo-cell">${headshotImg(name)}</td>
                        <td class="roster-table__name">${escHtml(name)}${mins}${injuryBadge(status)}</td>
                    </tr>`;
            }).join('');
        }

        const minutesMap = team.minutes || {};
        const rosterRows = `
            <h3 class="roster-section__title">Roster <span class="roster-section__count">(${(players || []).length})</span></h3>
            <div class="props-table-wrap">
                <table class="props-table roster-table">
                    <tbody>${buildRosterRows(minutesMap)}</tbody>
                </table>
            </div>`;

        rosterModalContent.innerHTML = (injuryHtml || '') + `<div class="roster-section">${rosterRows}</div>`;
        rosterModal.hidden = false;
        document.body.classList.add('odds-modal-open');
        rosterModal.querySelector('.odds-modal__close').focus();
    }

    function closeRosterModal() {
        rosterModal.hidden = true;
        document.body.classList.remove('odds-modal-open');
    }

    rosterModal.querySelector('.odds-modal__close').addEventListener('click', closeRosterModal);
    rosterModal.querySelector('.odds-modal__backdrop').addEventListener('click', closeRosterModal);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !rosterModal.hidden) closeRosterModal();
    });

    // Delegated click/keyboard on team section headers
    document.addEventListener('click', function (e) {
        const header = e.target.closest('.team-section__header--clickable');
        if (!header) return;

        const detail  = header.closest('.game-detail');
        if (!detail) return;

        const rostersRaw = detail.dataset.rosters || '';
        if (!rostersRaw) return;

        const rosters = JSON.parse(rostersRaw);
        const side    = header.dataset.side; // 'home' or 'away'
        const team    = rosters[side];
        if (!team) return;

        openRosterModal(team);
    });

    document.addEventListener('keydown', function (e) {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('team-section__header--clickable')) {
            e.preventDefault();
            e.target.click();
        }
    });

    // ── Watchlist ──────────────────────────────────────────────────────────

    // Map of "player|marketKey|eventId" → watchlist row id, populated on load.
    const watchlistMap = {};

    function watchlistKey(player, marketKey, eventId, line) {
        return `${player}|${marketKey}|${eventId}|${line}`;
    }

    // Returns the key for any saved line of this prop (for mismatch detection).
    function watchlistKeysForProp(player, marketKey, eventId) {
        const prefix = `${player}|${marketKey}|${eventId}|`;
        return Object.keys(watchlistMap).filter(k => k.startsWith(prefix));
    }

    // state: 'off' | 'mismatch' | 'on'
    function setWatchBtnState(btn, state, animate) {
        btn.classList.toggle('track-bet-btn--watching',  state === 'on');
        btn.classList.toggle('track-bet-btn--mismatch',  state === 'mismatch');
        btn.title = state === 'off' ? 'Add to watchlist' : 'Remove from watchlist';
        if (state === 'on') {
            btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>`;
        } else if (state === 'mismatch') {
            btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>`;
        } else {
            btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>`;
        }
        if (state === 'on' && animate) {
            btn.classList.remove('track-bet-btn--pop');
            void btn.offsetWidth;
            btn.classList.add('track-bet-btn--pop');
            btn.addEventListener('animationend', () => btn.classList.remove('track-bet-btn--pop'), { once: true });
        }
    }

    // Stamp all watchlist buttons in a container (or the whole doc) based on current watchlistMap.
    function stampWatchlistButtons(root) {
        (root || document).querySelectorAll('.track-bet-btn[data-wkey]').forEach(function (btn) {
            const [player, marketKey, eventId] = btn.dataset.wkey.split('|');
            const row         = btn.closest('tr');
            const currentLine = row?.querySelector('.line-stepper__val')?.textContent.trim() ?? '';
            const exactKey    = watchlistKey(player, marketKey, eventId, currentLine);
            const savedKeys   = watchlistKeysForProp(player, marketKey, eventId);

            let state;
            if (watchlistMap[exactKey] != null) {
                state = 'on';
            } else if (savedKeys.length > 0) {
                state = 'mismatch';
            } else {
                state = 'off';
            }

            const alreadyOn       = btn.classList.contains('track-bet-btn--watching');
            const alreadyMismatch = btn.classList.contains('track-bet-btn--mismatch');
            if (
                (state === 'on'       && !alreadyOn) ||
                (state === 'mismatch' && !alreadyMismatch) ||
                (state === 'off'      && (alreadyOn || alreadyMismatch))
            ) {
                setWatchBtnState(btn, state, false);
            }
        });
    }

    // Load existing watchlist for this user and stamp button states.
    if (statsightAjax.plan === 'sharp') {
        fetch(statsightAjax.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'statsight_watchlist_get', nonce: statsightAjax.nonce }).toString(),
        })
        .then(r => r.json())
        .then(function (json) {
            if (!json.success) return;
            json.data.props.forEach(function (prop) {
                watchlistMap[watchlistKey(prop.player, prop.market_key, prop.event_id, prop.line)] = { id: prop.id, line: prop.line };
            });
            stampWatchlistButtons();
        });
    }

    // Delegated click handler for AI pick card watchlist buttons.
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.track-bet-btn[data-ai-pick="1"]');
        if (!btn) return;

        e.stopImmediatePropagation();

        if (statsightAjax.plan !== 'sharp') {
            window.location.href = statsightAjax.homeUrl;
            return;
        }

        const player      = btn.dataset.player      || '';
        const marketKey   = btn.dataset.market      || '';
        const lineVal     = btn.dataset.line        || '';
        const eventId     = btn.dataset.eventId     || '';
        const sport       = btn.dataset.sport       || '';
        const matchup     = btn.dataset.matchup     || '';
        const bestOdds    = parseInt((btn.dataset.bestOdds || '0').replace('+', ''), 10) || 0;
        const bestBook    = btn.dataset.bestBook    || '';
        const direction   = btn.dataset.direction   || 'over';
        const FRIENDLY_MARKET_LABELS = { h2h: 'Moneyline', totals: 'Round Total' };
        const marketLabel = btn.closest('tr')?.dataset.marketLabel
            || FRIENDLY_MARKET_LABELS[marketKey]
            || marketKey.replace(/_alternate$/, '').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());

        const key           = watchlistKey(player, marketKey, eventId, lineVal);
        const existingEntry = watchlistMap[key];

        const SVG_FILLED  = `<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>`;
        const SVG_OUTLINE = `<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>`;

        function updateBtn(watching) {
            btn.title = watching ? 'Remove from watchlist' : 'Add to watchlist';
            btn.setAttribute('aria-label', watching ? 'Remove from watchlist' : 'Add to watchlist');
            btn.classList.toggle('track-bet-btn--watching', watching);
            btn.innerHTML = watching ? SVG_FILLED : SVG_OUTLINE;
            if (watching) {
                btn.classList.remove('track-bet-btn--pop');
                void btn.offsetWidth;
                btn.classList.add('track-bet-btn--pop');
                btn.addEventListener('animationend', () => btn.classList.remove('track-bet-btn--pop'), { once: true });
            }
        }

        if (existingEntry != null) {
            delete watchlistMap[key];
            updateBtn(false);
            fetch(statsightAjax.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_watchlist_remove', nonce: statsightAjax.nonce, id: existingEntry.id }).toString(),
            });
        } else {
            watchlistMap[key] = { id: -1, line: lineVal };
            updateBtn(true);

            fetch(statsightAjax.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action:       'statsight_watchlist_add',
                    nonce:        statsightAjax.nonce,
                    event_id:     eventId,
                    sport:        sport,
                    player:       player,
                    market_key:   marketKey,
                    market_label: marketLabel,
                    line:         lineVal,
                    direction:    direction,
                    odds:         bestOdds,
                    book:         bestBook,
                    matchup:      matchup,
                    all_books:    btn.dataset.allBooks || '[]',
                }).toString(),
            })
            .then(r => r.json())
            .then(function (json) {
                if (json.success) {
                    watchlistMap[key] = { id: json.data.id, line: lineVal };
                    // Also stamp the matching prop table row if visible
                    stampWatchlistButtons();
                } else {
                    delete watchlistMap[key];
                    updateBtn(false);
                }
            })
            .catch(function () {
                delete watchlistMap[key];
                updateBtn(false);
            });
        }
    });

    // Delegated click handler for watchlist buttons (prop table rows).
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.track-bet-btn');
        if (!btn) return;
        if (btn.dataset.aiPick) return; // handled above

        if (statsightAjax.plan !== 'sharp') {
            window.location.href = statsightAjax.homeUrl;
            return;
        }

        const row       = btn.closest('tr[data-player]');
        if (!row) return;

        const player      = row.dataset.player    || '';
        const marketKey   = row.dataset.market     || '';
        const marketLabel = row.dataset.marketLabel || marketKey.replace(/_/g, ' ');
        const eventId     = row.dataset.eventId    || '';
        const lineVal     = row.querySelector('.line-stepper__val')?.textContent.trim() || '';
        const detail      = row.closest('.game-detail');
        const sport       = detail?.dataset.sportKey || row.closest('[data-sport-key]')?.dataset.sportKey || '';
        const matchup     = detail ? `${detail.dataset.home || ''} vs ${detail.dataset.away || ''}`.trim() : '';

        const key           = watchlistKey(player, marketKey, eventId, lineVal);
        const existingEntry = watchlistMap[key];

        // Collect all books with valid odds, sorted best to worst.
        const allBooks = [];
        let bestScore = -Infinity, bestOdds = 0, bestBook = '';
        row.querySelectorAll('.odds-cell:not(.odds-na)').forEach(function (cell) {
            const badge = cell.querySelector('span');
            if (!badge) return;
            const num = parseInt(badge.textContent.trim().replace('+', ''), 10);
            if (!isNaN(num)) {
                const score = num >= 0 ? num : 10000 / Math.abs(num);
                allBooks.push({ book: cell.dataset.bk || '', odds: num, score });
                if (score > bestScore) {
                    bestScore = score;
                    bestOdds  = num;
                    bestBook  = cell.dataset.bk || '';
                }
            }
        });
        allBooks.sort((a, b) => b.score - a.score);
        const allBooksPayload = allBooks.map(({ book, odds }) => ({ book, odds }));

        if (existingEntry != null) {
            // This exact line is already saved — remove it.
            delete watchlistMap[key];
            // Re-stamp to show mismatch if another line for this prop is still saved.
            stampWatchlistButtons(row);
            nudgeConsensus(eventId, player, marketKey, lineVal, -1);
            stampConsensusRow(row, eventId);
            fetch(statsightAjax.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'statsight_watchlist_remove', nonce: statsightAjax.nonce, id: existingEntry.id }).toString(),
            });
        } else {
            // Not saved at this line — add it as a new entry.
            watchlistMap[key] = { id: -1, line: lineVal }; // placeholder
            setWatchBtnState(btn, 'on', true);
            nudgeConsensus(eventId, player, marketKey, lineVal, +1);
            stampConsensusRow(row, eventId);

            fetch(statsightAjax.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action:       'statsight_watchlist_add',
                    nonce:        statsightAjax.nonce,
                    event_id:     eventId,
                    sport:        sport,
                    player:       player,
                    market_key:   marketKey,
                    market_label: marketLabel,
                    line:         lineVal,
                    direction:    'over',
                    odds:         bestOdds,
                    book:         bestBook,
                    matchup:      matchup,
                    all_books:    JSON.stringify(allBooksPayload),
                }).toString(),
            })
            .then(r => r.json())
            .then(function (json) {
                if (json.success) {
                    watchlistMap[key] = { id: json.data.id, line: lineVal };
                } else {
                    delete watchlistMap[key];
                    nudgeConsensus(eventId, player, marketKey, lineVal, -1);
                    stampWatchlistButtons(row);
                    stampConsensusRow(row, eventId);
                }
            })
            .catch(function () {
                delete watchlistMap[key];
                nudgeConsensus(eventId, player, marketKey, lineVal, -1);
                setWatchBtnState(btn, 'off', false);
                stampConsensusRow(row, eventId);
            });
        }
    });

    // ── Prop modal (click a book's price) ───────────────────────────────────

    const oddsModal  = document.getElementById('odds-history-modal');
    const ppHead     = document.getElementById('ppx-head');
    const ppBody     = document.getElementById('ppx-body');
    const ppFoot     = document.getElementById('ppx-foot');
    // The open prop: row, book, side, prices, and whatever has loaded (stats, spread, history).
    let pp = null;

    const ppAttr  = s => escHtml(String(s ?? '')).replace(/"/g, '&quot;');
    const ppDec   = o => o >= 0 ? 1 + o / 100 : 1 + 100 / Math.abs(o);
    const ppSg    = (x, d = 1) => (x >= 0 ? '+' : '−') + Math.abs(x).toFixed(d);
    const ppNum   = v => (v == null || isNaN(v)) ? '—' : (Math.round(v) === v ? String(v) : v.toFixed(1));
    const ppClamp = v => Math.min(10, Math.max(0, v));
    const ppTime  = d => d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

    function ppGetStake() {
        try { const v = parseFloat(localStorage.getItem('xs_pp_stake')); return v > 0 ? v : 100; } catch (e) { return 100; }
    }
    function ppSetStake(v) {
        try { localStorage.setItem('xs_pp_stake', String(v)); } catch (e) { /* private mode */ }
    }

    /** Every book's over/under at the row's current line, plus the book list and display names. */
    function ppLinePrices(row) {
        const names    = row.closest('.game-detail')?.bookNames || {};
        const bookName = bk => names[bk] || BOOK_LABELS[bk] || bk;
        let bkData = {}, bkList = [];
        if (row.dataset.yn) {
            try { bkData = JSON.parse(row.dataset.ynOdds || '{}'); } catch (e) { bkData = {}; }
            bkList = Object.keys(bkData);
        } else {
            const src = row.querySelector('.line-stepper') || row.querySelector('td.col-line-stepper[data-lines]');
            if (src) {
                let lineMap = {};
                try { lineMap = JSON.parse(src.dataset.lines || '{}'); bkList = JSON.parse(src.dataset.books || '[]'); } catch (e) { /* keep empty */ }
                const val = src.querySelector('.line-stepper__val')?.textContent.trim();
                bkData = lineMap[Object.keys(lineMap).find(k => fmtLine(k) === val) ?? val] || {};
            }
        }
        Object.keys(bkData).forEach(bk => { if (!bkList.includes(bk)) bkList.push(bk); });
        return { bkData, bkList, bookName };
    }

    /** No-vig EV% of one book's price on one side (same consensus as calcEV, with this book left out). */
    function ppEV(bkData, bk, side) {
        const flip = side === 'under';
        const get  = o => o ? (flip ? { over: o.under, under: o.over } : o) : null;
        const mine = get(bkData[bk])?.over;
        if (mine == null) return null;
        const median = xs => { const v = [...xs].sort((a, b) => a - b), n = v.length; return n % 2 ? v[(n - 1) / 2] : (v[n / 2 - 1] + v[n / 2]) / 2; };
        const entries = Object.entries(bkData).map(([k, o]) => [k, get(o)]);
        const margins = entries.filter(([, o]) => o?.over != null && o?.under != null).map(([, o]) => americanToImplied(o.over) + americanToImplied(o.under));
        const oneSided = margins.length ? median(margins) : ONE_SIDED_MARGIN;
        const fair = entries.filter(([k, o]) => k !== bk && o?.over != null)
            .map(([, o]) => americanToImplied(o.over) / (o.under != null ? americanToImplied(o.over) + americanToImplied(o.under) : oneSided));
        if (!fair.length) return null;
        return parseFloat(((median(fair) * ppDec(mine) - 1) * 100).toFixed(1));
    }

    /**
     * The Prop Score's seven signals for one side, with the same weights and scales as before. Each is 0–10
     * where higher favours the chosen side; for the under the directional ones are mirrored (10 − over).
     * A signal with no data stays in the list with value null.
     */
    function ppSignals(side) {
        const over   = side === 'over';
        const mirror = v => over ? v : 10 - v;
        const line   = pp.line;
        const S      = pp.stats;
        const locked = pp.statsLocked;
        const none   = locked ? 'Pro' : 'no data yet';
        const sig    = (k, weight, value, display, tip, pro, con) => ({ k, weight, value, display: value == null ? none : display, tip, pro, con });
        const out    = [];

        // EV at this price (0.20)
        const ev = ppEV(pp.bkData, pp.bk, side);
        out.push({ k: 'EV at this price', weight: 0.20, value: ev == null ? null : ppClamp(5 + ev / 2), display: ev == null ? 'no other books' : ppSg(ev) + '%',
            tip: 'This price against the no-vig fair price across books', pro: ev != null && `the price is ${ppSg(ev)}% EV`, con: ev != null && `the price is ${ppSg(ev)}% EV` });

        // Hit rate (0.30)
        const vals = S && line !== null ? (S.gamelog || []).map(gameValue).filter(v => v !== null) : [];
        const hits = vals.filter(v => over ? v > line : v < line).length;
        const n    = vals.length;
        const word = pp.yn ? 'hit' : (over ? 'went over' : 'went under');
        out.push(sig('Hit rate · L' + (n || 10), 0.30, n ? hits / n * 10 : null, `${hits}/${n} (${Math.round(hits / (n || 1) * 100)}%)`,
            'Recent games that cleared this line on this side', `${hits} of the last ${n} ${word}`, `only ${hits} of the last ${n} ${word}`));

        // Recent avg (0.25) and season avg (0.10) against the line
        const avgSig = (k, weight, avg, label, tip) => {
            const ok = S && line && typeof avg === 'number' && avg > 0;
            const v  = ok ? mirror(ppClamp(5 + ((avg - line) / line) * 25)) : null;
            const rel = ok ? (avg > line ? 'above' : avg < line ? 'below' : 'right on') : '';
            return sig(k, weight, v, ok ? `${ppNum(avg)} vs ${ppNum(line)}` : '', tip,
                `the ${label} (${ppNum(avg)}) sits ${rel} the line`, `the ${label} (${ppNum(avg)}) sits ${rel} the line`);
        };
        out.push(avgSig('Recent avg', 0.25, S?.market_avg, 'recent average', 'Last-10 average against the line'));
        out.push(avgSig('Season avg', 0.10, S?.market_season_avg, 'season average', 'Season average against the line'));

        // Opponent defense (0.08): the stat-specific rank when there is one, otherwise points allowed.
        let def = null;
        if (S?.stat_defense) {
            const d = S.stat_defense;
            def = { rank: d.rank, total: d.team_count || 32, k: 'Opp ' + d.label, txt: `${d.abbr} #${d.rank} of ${d.team_count}`, tip: `Opponent's rank by ${d.unit} allowed (#1 allows the fewest)` };
        } else if (pp.detail?.dataset.defense && pp.opp) {
            let defense = null;
            try { defense = JSON.parse(pp.detail.dataset.defense); } catch (e) { defense = null; }
            const norm = t => t.toLowerCase().replace('los angeles', 'la').replace('new york', 'ny').replace('golden state', 'gs');
            const key  = defense && Object.keys(defense).find(k => { const a = norm(k), b = norm(pp.opp); return a === b || a.includes(b) || b.includes(a); });
            if (key && defense[key]?.pts_rank != null) {
                const d = defense[key];
                def = { rank: d.pts_rank, total: d.team_count ?? 30, k: 'Opp defense', txt: `#${d.pts_rank} of ${d.team_count ?? 30} pts`, tip: 'Opponent rank by points allowed (#1 allows the fewest)' };
            }
        }
        const defV = def ? mirror(ppClamp(((def.rank - 1) / (def.total - 1)) * 10)) : null;
        out.push({ k: def?.k || 'Opp defense', weight: 0.08, value: defV, display: def ? def.txt : 'no data yet', tip: def?.tip || "Opponent's defensive rank",
            pro: def && `the matchup suits the ${side} (opp #${def.rank})`, con: def && `the matchup works against it (opp #${def.rank})` });

        // Rest days (0.04)
        let rest = null;
        if (pp.detail && pp.teamSide && !pp.sport.startsWith('soccer_')) {
            const raw = pp.teamSide === 'home' ? pp.detail.dataset.restHome : pp.detail.dataset.restAway;
            try { rest = raw ? JSON.parse(raw) : null; } catch (e) { rest = null; }
        }
        const days = rest && rest.days_rest !== null && rest.days_rest !== undefined ? rest.days_rest : null;
        const restV = days === null ? null : mirror(days <= 1 ? 2 : days === 2 ? 5 : days === 3 ? 7 : 8);
        out.push({ k: 'Rest days', weight: 0.04, value: restV, display: days === null ? 'no data yet' : days <= 1 ? 'Back-to-back' : `${days} days rest`,
            tip: 'Back-to-backs suppress output; extra rest helps a little', pro: days !== null && (days <= 1 ? 'a back-to-back' : `${days} days of rest`), con: days !== null && (days <= 1 ? "it's a back-to-back" : `${days} days of rest`) });

        // Game spread (0.03)
        const sp = pp.spread ? Math.abs(parseFloat(pp.spread.spread)) : NaN;
        const spV = isNaN(sp) ? null : mirror(Math.min(10, Math.max(2, 7 - (sp / 10) * 4)));
        out.push({ k: 'Game spread', weight: 0.03, value: spV,
            display: isNaN(sp) ? (pp.spreadDone ? 'no data yet' : '…') : pp.spread.spread_favorite ? `${shortTeam(pp.spread.spread_favorite, pp.sport)} −${sp.toFixed(1)}` : `${sp.toFixed(1)} pts`,
            tip: 'Expected game script: close games keep starters in, blowouts cut minutes', pro: !isNaN(sp) && (sp <= 6 ? 'a close game is expected' : 'a lopsided game is expected'), con: !isNaN(sp) && (sp > 6 ? 'there is blowout risk' : 'a close game is expected') });

        return out;
    }

    function ppSummary(signals, side) {
        const av = signals.filter(s => s.value != null);
        if (!av.length) return pp.statsLocked ? 'Player signals (hit rate, averages, matchup) are on the Pro plan.' : 'Not enough data to score this prop yet.';
        const pull = s => (s.value - 5) * s.weight;
        const pros = av.filter(s => s.value > 5.5 && s.pro).sort((a, b) => pull(b) - pull(a));
        const cons = av.filter(s => s.value < 4.5 && s.con).sort((a, b) => pull(a) - pull(b));
        const cap  = t => t.charAt(0).toUpperCase() + t.slice(1);
        if (pros.length && cons.length) return `${cap(pros[0].pro)}, but ${cons[0].con}.`;
        if (pros.length) return `${cap(pros[0].pro)}${pros[1] ? ' and ' + pros[1].pro : ''}.`;
        if (cons.length) return `${cap(cons[0].con)}${cons[1] ? ', and ' + cons[1].con : ''}.`;
        return `Nothing stands out either way for the ${pp.yn ? 'yes' : side}.`;
    }

    /** Step chart of this book's price on one side, x at real time, y on payout (so +/− odds sit on one scale). */
    function ppChart(side) {
        if (pp.hist === undefined) return `<div class="ppx-chart__empty">Loading price history…</div>`;
        if (pp.histLocked) return `<div class="ppx-chart__empty">Price history is available on Pro and Sharp plans.</div>`;
        const pts = (pp.hist || []).map(s => ({ t: new Date(s.recorded_at.replace(' ', 'T') + 'Z').getTime(), o: s[side] }))
            .filter(p => p.o != null && !isNaN(p.t));
        if (!pts.length) return `<div class="ppx-chart__empty">No price history for this line yet.</div>`;
        const W = 520, H = 70, base = 60;
        const t0 = pts[0].t, t1 = Math.max(Date.now(), pts[pts.length - 1].t + 1);
        const ds = pts.map(p => ppDec(p.o));
        const lo = Math.min(...ds), hi = Math.max(...ds);
        const pad = Math.max(0.02, (hi - lo) * 0.15);
        const x = t => (t - t0) / (t1 - t0) * W;
        const y = d => hi === lo ? 32 : base - 4 - (d - (lo - pad)) / ((hi + pad) - (lo - pad)) * (base - 10);
        let d = `M0 ${y(ds[0]).toFixed(1)}`;
        for (let i = 1; i < pts.length; i++) d += ` L${x(pts[i].t).toFixed(1)} ${y(ds[i - 1]).toFixed(1)} L${x(pts[i].t).toFixed(1)} ${y(ds[i]).toFixed(1)}`;
        d += ` L${W} ${y(ds[ds.length - 1]).toFixed(1)}`;
        // Ticks at the real times of the changes, thinned so labels don't collide, plus "now" at the right edge.
        const ticks = [];
        pts.forEach(p => { const pc = x(p.t) / W * 100; if (pc < 82 && (!ticks.length || pc - ticks[ticks.length - 1].pc >= 18)) ticks.push({ pc, label: ppTime(new Date(p.t)) }); });
        ticks.push({ pc: 100, label: 'Now' });
        const tickHtml = ticks.map((t, i) => `<span style="left:${t.pc.toFixed(2)}%;transform:${i === 0 && t.pc < 1 ? 'none' : t.pc >= 100 ? 'translateX(-100%)' : 'translateX(-50%)'}">${escHtml(t.label)}</span>`).join('');
        return `<svg class="ppx-chart__svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 ${base} L${W} ${base}" stroke="#1f232b" stroke-width="1" vector-effect="non-scaling-stroke"></path>
                <path d="${d}" fill="none" stroke="#4c8dff" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"></path>
            </svg>
            <div class="ppx-chart__ticks">${tickHtml}</div>`;
    }

    function ppMove(side) {
        const pts = (pp.hist || []).map(s => s[side]).filter(v => v != null);
        if (pts.length < 1) return '';
        const first = pts[0], last = pp.price(side) ?? pts[pts.length - 1];
        const cls = first === last ? '' : ppDec(last) > ppDec(first) ? ' is-up' : ' is-down';
        return `<span class="ppx-move${cls}">${escHtml(fmtOdds(first))} → ${escHtml(fmtOdds(last))} since open</span>`;
    }

    function ppHistLabel() {
        const first = (pp.hist || [])[0];
        if (!first) return 'TODAY';
        const d = new Date(first.recorded_at.replace(' ', 'T') + 'Z');
        return d.toDateString() === new Date().toDateString() ? 'TODAY' : 'SINCE ' + d.toLocaleDateString([], { month: 'short', day: 'numeric' }).toUpperCase();
    }

    function ppWatchKey() {
        const ln = pp.row.querySelector('.line-stepper__val')?.textContent.trim() || '';
        return watchlistKey(pp.player, pp.marketKey, pp.eventId, ln);
    }

    function ppDrawHead() {
        const S = pp.stats;
        const meta = [pp.team ? shortTeam(pp.team, pp.sport) : '', S?.position || '',
            pp.opp ? (pp.teamSide === 'away' ? '@ ' : 'vs ') + (S?.stat_defense?.abbr || shortTeam(pp.opp, pp.sport)) : '', fmtGameWhen(pp.eventId)].filter(Boolean);
        const initials = pp.player.split(/\s+/).filter(w => /^[A-Za-z]/.test(w) && !/^(jr|sr|ii|iii|iv)\.?$/i.test(w)).map(w => w[0]).slice(0, 2).join('').toUpperCase();
        ppHead.innerHTML = `
            <div class="ppx-shot"><span>${escHtml(initials)}</span>${S?.headshot ? `<img src="${ppAttr(S.headshot)}" alt="" onerror="this.remove()">` : ''}</div>
            <div class="ppx-who">
                <span class="ppx-who__top"><button type="button" class="ppx-name" data-pp="player" id="odds-modal-title">${escHtml(pp.player)}</button><span class="ppx-mkt">${escHtml(pp.label)}${pp.yn ? '' : ` <b>${escHtml(ppNum(pp.line))}</b>`}</span></span>
                <span class="ppx-meta">${escHtml(meta.join(' · '))}</span>
            </div>
            <span class="ppx-book">${escHtml(pp.bookName(pp.bk))}</span>
            <button type="button" class="ppx-close odds-modal__close" aria-label="Close">&#x2715;</button>`;
    }

    function ppDraw() {
        if (!pp) return;
        const side  = pp.side;
        const sName = pp.yn ? 'Yes' : side === 'over' ? 'Over' : 'Under';
        const lineTxt = pp.yn ? '' : ' ' + ppNum(pp.line);

        const sides = (pp.yn ? ['over'] : ['over', 'under']).map(s => {
            const pr = pp.price(s);
            const on = s === side;
            return `<button type="button" class="ppx-side${on ? ' is-on' : ''}" data-pp="side" data-side="${s}" aria-pressed="${on}"${pr == null ? ' disabled' : ''}>
                <span>${pp.yn ? 'Yes' : s === 'over' ? 'Over' : 'Under'}${escHtml(lineTxt)}</span><b>${pr == null ? '—' : escHtml(fmtOdds(pr))}</b></button>`;
        }).join('');

        // Prop Score
        let scoreHtml;
        if (!pp.statsDone || !pp.spreadDone) {
            scoreHtml = `<div class="ppx-score is-loading"><span class="ppx-score__k">PROP SCORE</span><span class="ppx-skel"></span></div>`;
        } else {
            const signals = ppSignals(side);
            const av = signals.filter(s => s.value != null);
            const wsum = av.reduce((a, s) => a + s.weight, 0);
            const score = wsum ? av.reduce((a, s) => a + s.value * s.weight, 0) / wsum : null;
            const tone = score == null ? 'none' : score >= 7 ? 'strong' : score >= 5.5 ? 'lean' : 'pass';
            const tag  = { strong: 'STRONG', lean: 'LEAN', pass: 'PASS', none: '—' }[tone];
            const rows = signals.map(s => {
                const v = s.value;
                const fill = v == null ? 0 : v * 10;
                const c = v == null ? 'none' : v >= 6 ? 'hi' : v >= 5 ? 'mid' : 'lo';
                return `<div class="ppx-sig${v == null ? ' is-na' : ''}" title="${ppAttr(s.tip)}">
                    <span class="ppx-sig__k">${escHtml(s.k)}</span>
                    <span class="ppx-sig__bar"><i class="is-${c}" style="width:${fill.toFixed(0)}%"></i></span>
                    <span class="ppx-sig__v">${escHtml(s.display)}</span></div>`;
            }).join('');
            scoreHtml = `<div class="ppx-score is-${tone}">
                <div class="ppx-score__top">
                    <div class="ppx-score__num"><b>${score == null ? '—' : score.toFixed(1)}</b><small>/10</small></div>
                    <div class="ppx-score__text">
                        <span class="ppx-score__row"><span class="ppx-score__k">PROP SCORE</span>${score == null ? '' : `<span class="ppx-score__tag">${tag}</span>`}</span>
                        <span class="ppx-score__sum">${escHtml(ppSummary(signals, side))}</span>
                    </div>
                </div>
                <div class="ppx-sigs">${rows}</div>
            </div>`;
        }

        // Other books on this line and side
        const cur = pp.price(side);
        const others = pp.bkList.filter(bk => bk !== pp.bk && pp.bkData[bk]?.[side] != null)
            .map(bk => ({ bk, o: pp.bkData[bk][side] }))
            .sort((a, b) => ppDec(b.o) - ppDec(a.o));
        const best = others[0] && cur != null && ppDec(others[0].o) > ppDec(cur) ? others[0] : null;
        const chips = others.map(x => {
            const url = ARB_BOOK_URLS[x.bk];
            const inner = `<span>${escHtml(pp.bookName(x.bk))}</span><b>${escHtml(fmtOdds(x.o))}</b>`;
            const cls = 'ppx-chip' + (best && x.bk === best.bk ? ' is-best' : '');
            return url ? `<a class="${cls}" href="${ppAttr(url)}" target="_blank" rel="noopener sponsored">${inner}</a>` : `<span class="${cls}">${inner}</span>`;
        }).join('');

        ppBody.innerHTML = `
            <div class="ppx-sides${pp.yn ? ' is-one' : ''}">${sides}</div>
            ${scoreHtml}
            <div class="ppx-chart">
                <div class="ppx-label"><span>${escHtml(pp.bookName(pp.bk).toUpperCase())} PRICE · ${escHtml(ppHistLabel())}</span>${ppMove(side)}</div>
                ${ppChart(side)}
            </div>
            <div class="ppx-others">
                <span class="ppx-label"><span>OTHER BOOKS · ${escHtml(sName.toUpperCase() + lineTxt)}</span></span>
                ${others.length ? `<div class="ppx-chips">${chips}</div>` : '<span class="ppx-none">No other book prices this line.</span>'}
                ${best ? `<span class="ppx-better">Better price at ${escHtml(pp.bookName(best.bk))} (${escHtml(fmtOdds(best.o))})${ARB_BOOK_URLS[best.bk] ? ' — tap to open' : ''}</span>` : ''}
            </div>`;

        const url = ARB_BOOK_URLS[pp.bk];
        const betTxt = cur == null ? '' : `Bet ${sName}${lineTxt} ${fmtOdds(cur)} at ${pp.bookName(pp.bk)}`;
        const watching = watchlistMap[ppWatchKey()] != null;
        ppFoot.innerHTML = `
            <div class="ppx-stake">
                <div class="ppx-stepper">
                    <button type="button" data-pp="stake" data-d="-10" aria-label="Decrease stake">&#x2212;</button>
                    <span>$</span><input type="number" min="0" step="1" inputmode="decimal" value="${ppAttr(pp.stake)}" data-pp="stake-input" aria-label="Stake">
                    <button type="button" data-pp="stake" data-d="10" aria-label="Increase stake">+</button>
                </div>
                <span class="ppx-payout" id="ppx-payout"></span>
            </div>
            <div class="ppx-actions">
                ${cur == null ? '' : url ? `<a class="ppx-bet" href="${ppAttr(url)}" target="_blank" rel="noopener sponsored">${escHtml(betTxt)} &rsaquo;</a>` : `<span class="ppx-bet is-static">${escHtml(betTxt)}</span>`}
                <button type="button" class="ppx-watch${watching ? ' is-on' : ''}" data-pp="watch">${watching ? '&#x2713; Watching' : '+ Watchlist'}</button>
            </div>`;
        ppPayout();
    }

    function ppPayout() {
        const el = document.getElementById('ppx-payout');
        if (!el || !pp) return;
        const cur = pp.price(pp.side);
        if (cur == null) { el.textContent = ''; return; }
        const win = pp.stake * (ppDec(cur) - 1);
        el.innerHTML = `to win <b class="is-win">$${win.toFixed(2)}</b> · payout <b>$${(pp.stake + win).toFixed(2)}</b>`;
    }

    function closeOddsModal() {
        oddsModal.hidden = true;
        document.body.classList.remove('odds-modal-open');
        pp = null;
    }

    oddsModal.querySelector('.odds-modal__backdrop').addEventListener('click', closeOddsModal);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !oddsModal.hidden) closeOddsModal();
    });

    oddsModal.addEventListener('click', function (e) {
        if (!pp) return;
        const t = e.target.closest('[data-pp], .ppx-close');
        if (!t) return;
        if (t.classList.contains('ppx-close')) { closeOddsModal(); return; }
        const act = t.dataset.pp;
        if (act === 'side') {
            if (t.dataset.side !== pp.side) { pp.side = t.dataset.side; ppDraw(); }
        } else if (act === 'stake') {
            pp.stake = Math.max(0, (pp.stake || 0) + parseFloat(t.dataset.d));
            ppSetStake(pp.stake);
            const inp = ppFoot.querySelector('[data-pp="stake-input"]');
            if (inp) inp.value = pp.stake;
            ppPayout();
        } else if (act === 'player') {
            const row = pp.row;
            closeOddsModal();
            row.querySelector('.col-player')?.click();
        } else if (act === 'watch') {
            // The row's own watch button saves it, so the table, consensus and watchlist page stay in step.
            if (statsightAjax.plan !== 'sharp') { window.location.href = statsightAjax.homeUrl; return; }
            const btn = pp.row.querySelector('.track-bet-btn');
            if (!btn) return;
            btn.click();
            ppDraw();
        }
    });

    oddsModal.addEventListener('input', function (e) {
        if (!pp || e.target.dataset.pp !== 'stake-input') return;
        pp.stake = Math.max(0, parseFloat(e.target.value) || 0);
        ppSetStake(pp.stake);
        ppPayout();
    });

    // Delegated click on odds cells
    document.addEventListener('click', function (e) {
        // Don't trigger the modal when the breakdown button inside the cell was clicked
        if (e.target.closest('.combo-breakdown-btn')) return;

        const cell = e.target.closest('.odds-cell:not(.odds-na)');
        if (!cell) return;

        const row       = cell.closest('tr');
        const eventId   = row?.dataset.eventId || null;
        const marketKey = row?.dataset.market   || null;
        const player    = row?.dataset.player   || null;
        const bk        = cell.dataset.bk       || null;
        const sport     = row?.closest('[data-sport-key]')?.dataset.sportKey || '';
        if (!eventId || !marketKey || !player || !bk) return;

        const stepper = row.querySelector('.line-stepper__val');
        // Yes/No markets have no stepper — their history is keyed under 'yn'
        const lineVal = stepper ? stepper.textContent.trim() : 'yn';
        const detail  = row.closest('.game-detail');
        const teamSide = detail ? rowTeamSide(row) : null;
        const home = detail?.dataset.home || '', away = detail?.dataset.away || '';
        const base = marketKey.replace(/_alternate$/, '');
        const { bkData, bkList, bookName } = ppLinePrices(row);
        // Yes/no: scorer-type markets, or any line no book prices the under for (anytime TD's 0.5).
        const yn = lineVal === 'yn' || !!row.dataset.yn || YES_NO_MARKETS.has(base)
            || !Object.values(bkData).some(o => o?.under != null);

        pp = {
            row, cell, eventId, marketKey, player, bk, sport, detail, teamSide, yn, bkData, bkList, bookName,
            line:  yn ? 0.5 : (parseFloat(lineVal) || rowLine(row)),
            label: row.dataset.marketLabel || MARKET_LABELS[base] || base.replace(/^player_/, '').replace(/_/g, ' '),
            team:  teamSide === 'home' ? home : teamSide === 'away' ? away : '',
            opp:   teamSide === 'home' ? away : teamSide === 'away' ? home : '',
            side:  cell.dataset.side === 'under' && !yn ? 'under' : 'over',
            stake: ppGetStake(),
            stats: null, statsDone: false, statsLocked: false,
            spread: null, spreadDone: false,
            hist: undefined, histLocked: false,
            price: s => bkData[bk]?.[s] ?? null,
        };
        const mine = pp;

        ppDrawHead();
        ppDraw();
        oddsModal.hidden = false;
        document.body.classList.add('odds-modal-open');
        oddsModal.querySelector('.ppx-close').focus();

        const refresh = () => { if (pp === mine) { ppDrawHead(); ppDraw(); } };

        // Player stats (cached per player + market).
        const statsCacheKey = `${player}||${marketKey}`;
        const cachedStats = playerStatsCache[statsCacheKey];
        (cachedStats && cachedStats.stat_defense !== undefined ? Promise.resolve({ success: true, data: cachedStats })
            : fetch(statsightAjax.url + '?' + new URLSearchParams({
                action: 'statsight_get_player_stats', nonce: statsightAjax.nonce, sport, player_name: player,
                market_key: marketKey, event_id: eventId, opponent: pp.opp || '',
            })).then(r => r.json()))
            .then(function (j) {
                if (j?.success && j.data) {
                    playerStatsCache[statsCacheKey] = j.data;
                    if (playerGamelogCache[statsCacheKey] === undefined && j.data.gamelog) playerGamelogCache[statsCacheKey] = j.data.gamelog;
                    mine.stats = j.data.mma ? null : j.data;
                } else if (j?.data?.plan_required) {
                    mine.statsLocked = true;
                }
            })
            .catch(() => null)
            .finally(() => { mine.statsDone = true; refresh(); });

        // Game spread.
        fetch(statsightAjax.url + '?' + new URLSearchParams({ action: 'statsight_get_game_spread', nonce: statsightAjax.nonce, sport, event_id: eventId }))
            .then(r => r.json())
            .then(j => { mine.spread = (j.success && j.data?.spread != null) ? j.data : null; })
            .catch(() => null)
            .finally(() => { mine.spreadDone = true; refresh(); });

        // This book's price history for the line (cached 2 minutes).
        const histCacheKey = `${eventId}|${marketKey}|${player}|${lineVal}|${bk}`;
        if (oddsHistoryCache[histCacheKey] !== undefined && Date.now() - (oddsHistoryCacheTime[histCacheKey] ?? 0) < 2 * 60 * 1000) {
            mine.hist = oddsHistoryCache[histCacheKey];
            refresh();
        } else {
            fetch(statsightAjax.url + '?' + new URLSearchParams({
                action: 'statsight_get_odds_history', nonce: statsightAjax.nonce, event_id: eventId, market_key: marketKey,
                player, line: lineVal, book_key: bk, limit: 60,
            }))
                .then(r => r.json())
                .then(function (j) {
                    if (j.success) {
                        oddsHistoryCache[histCacheKey] = j.data;
                        oddsHistoryCacheTime[histCacheKey] = Date.now();
                        mine.hist = j.data || [];
                    } else {
                        mine.hist = null;
                        mine.histLocked = !!j.data?.plan_required;
                    }
                })
                .catch(() => { mine.hist = null; })
                .finally(refresh);
        }
    });

    // ── Player Comparison ──────────────────────────────────────────────────

    const compareBar     = document.getElementById('compare-bar');
    const compareNameA   = document.getElementById('compare-name-a');
    const compareNameB   = document.getElementById('compare-name-b');
    const compareGoBtn   = document.getElementById('compare-go');
    const compareClearBtn = document.getElementById('compare-clear');
    const compareModal   = document.getElementById('compare-modal');
    const compareModalClose = document.getElementById('compare-modal-close');
    const compareContent = compareModal.querySelector('.compare-modal__content');
    const compareLoading = compareModal.querySelector('.compare-modal__loading');

    // State: each slot holds { player, marketKey, sport, propLine, eventId } or null
    const compareSlots = { a: null, b: null };

    function updateCompareBar() {
        const hasA = compareSlots.a !== null;
        const hasB = compareSlots.b !== null;

        compareNameA.textContent = hasA ? compareSlots.a.player : '—';
        compareNameB.textContent = hasB ? compareSlots.b.player : '—';
        compareGoBtn.disabled    = !(hasA && hasB);
        // Only where players can be added: a pick exists and the active sport is on By Game
        // (Market, Futures, Sharp Moves and Arbitrage have no compare buttons).
        const activeView = document.querySelector('.league-panel.is-active')?.dataset.view || 'games';
        compareBar.hidden        = !(hasA || hasB) || activeView !== 'games';

        // Highlight active compare buttons
        document.querySelectorAll('.compare-btn').forEach(function (btn) {
            const p = btn.dataset.player;
            const inA = compareSlots.a?.player === p;
            const inB = compareSlots.b?.player === p;
            btn.classList.toggle('compare-btn--active', inA || inB);
        });
    }

    // Re-check when the view or sport changes, so the bar hides on Arbitrage etc. and comes back on By Game.
    // Only the sport panels themselves (no subtree): their data-view and is-active class.
    const compareViewWatch = new MutationObserver(updateCompareBar);
    document.querySelectorAll('.league-panel').forEach(p => compareViewWatch.observe(p, { attributes: true, attributeFilter: ['data-view', 'class'] }));

    // Delegated click on compare buttons
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.compare-btn');
        if (!btn) return;

        const row        = btn.closest('tr[data-player]');
        if (!row) return;

        const player    = row.dataset.player   || '';
        const marketKey = row.dataset.market   || '';
        const eventId   = row.dataset.eventId  || '';
        const sport     = row.closest('[data-sport-key]')?.dataset.sportKey || '';

        // Store a reference to the row so we can read the current line at modal-open time.
        const slot = { player, marketKey, sport, eventId, row };

        // If already in a slot, remove it
        if (compareSlots.a?.player === player) {
            compareSlots.a = null;
        } else if (compareSlots.b?.player === player) {
            compareSlots.b = null;
        } else if (!compareSlots.a) {
            compareSlots.a = slot;
        } else if (!compareSlots.b) {
            compareSlots.b = slot;
        } else {
            // Both full — replace slot A and shift B to A
            compareSlots.a = compareSlots.b;
            compareSlots.b = slot;
        }

        updateCompareBar();
    });

    // Remove buttons on the bar
    document.querySelectorAll('.compare-bar__remove').forEach(function (btn) {
        btn.addEventListener('click', function () {
            compareSlots[btn.dataset.slot] = null;
            updateCompareBar();
        });
    });

    compareClearBtn.addEventListener('click', function () {
        compareSlots.a = null;
        compareSlots.b = null;
        updateCompareBar();
    });

    compareGoBtn.addEventListener('click', openCompareModal);

    const compareMarket = document.getElementById('compare-market');
    const compareSideSeg = document.getElementById('compare-side');
    // The open comparison: { m: [two player models], side: 'over'|'under', yn }
    let cmpx = null;

    const cmpAttr = s => escHtml(String(s ?? '')).replace(/"/g, '&quot;');
    const cmpSg   = x => (x >= 0 ? '+' : '−') + Math.abs(x).toFixed(1);
    const cmpNum  = v => (v == null || isNaN(v)) ? '—' : (Math.round(v) === v ? String(v) : v.toFixed(1));
    const cmpBase = mk => (mk || '').replace(/_alternate$/, '');

    function closeCompareModal() {
        compareModal.hidden = true;
        document.body.classList.remove('odds-modal-open');
        cmpx = null;
    }

    /** What we know about one side of the comparison before the stats arrive: line, prices, team, game. */
    function cmpSlotInfo(slot) {
        const row    = slot.row;
        const detail = row?.closest('.game-detail');
        const side   = detail ? rowTeamSide(row) : null;
        const home   = detail?.dataset.home || '', away = detail?.dataset.away || '';
        const team   = side === 'home' ? home : side === 'away' ? away : '';
        const opp    = side === 'home' ? away : side === 'away' ? home : '';
        let game = '';
        if (team && opp) game = `${shortTeam(team, slot.sport)} ${side === 'away' ? '@' : 'vs'} ${shortTeam(opp, slot.sport)}`;
        else if (home && away) game = `${shortTeam(away, slot.sport)} @ ${shortTeam(home, slot.sport)}`;
        const when = fmtGameWhen(slot.eventId);
        return {
            slot, row, team, opp,
            game:   [game, when].filter(Boolean).join(' · '),
            line:   row ? rowLine(row) : null,
            yn:     !!row?.dataset.yn,
            label:  row?.dataset.marketLabel || MARKET_LABELS?.[cmpBase(slot.marketKey)] || cmpBase(slot.marketKey).replace(/^player_/, '').replace(/_/g, ' '),
            prices: row ? rowPrices(row) : null,
        };
    }

    function openCompareModal() {
        if (!compareSlots.a || !compareSlots.b) return;
        const slotA = compareSlots.a, slotB = compareSlots.b;
        const infoA = cmpSlotInfo(slotA), infoB = cmpSlotInfo(slotB);

        compareMarket.textContent = infoA.label;
        compareSideSeg.hidden = true;
        compareModal.hidden   = false;
        document.body.classList.add('odds-modal-open');

        // Only like-for-like: a passing-yards line means nothing next to a receptions line.
        if (cmpBase(slotA.marketKey) !== cmpBase(slotB.marketKey)) {
            compareMarket.textContent = '';
            compareLoading.hidden = true;
            compareContent.innerHTML = `<div class="cmpx__empty"><strong>Pick two players in the same market</strong>
                <span>${escHtml(slotA.player)} is on ${escHtml(infoA.label)} and ${escHtml(slotB.player)} is on ${escHtml(infoB.label)}. Compare buttons sit on every row, so pick the same market for both players.</span></div>`;
            compareContent.hidden = false;
            cmpx = null;
            return;
        }

        compareLoading.hidden = false;
        compareContent.hidden = true;

        const fetchPlayer = (slot, info) => fetch(statsightAjax.url + '?' + new URLSearchParams({
            action:      'statsight_get_player_stats',
            nonce:       statsightAjax.nonce,
            sport:       slot.sport,
            player_name: slot.player,
            market_key:  slot.marketKey,
            event_id:    slot.eventId,
            opponent:    info.opp || '',
        })).then(r => r.json());

        Promise.all([fetchPlayer(slotA, infoA), fetchPlayer(slotB, infoB)])
            .then(function ([jsonA, jsonB]) {
                if (compareModal.hidden) return;
                compareLoading.hidden = true;
                if (!jsonA.success || !jsonB.success) {
                    const isPlanError = !jsonA.success && jsonA.data?.plan_required || !jsonB.success && jsonB.data?.plan_required;
                    compareContent.innerHTML = isPlanError
                        ? `<div class="cmpx__empty"><strong>Pro feature</strong><span>Player comparisons are available on the Pro plan and above.</span><a href="${cmpAttr(statsightAjax.homeUrl)}" class="cmpx__btn cmpx__btn--primary">View plans &rsaquo;</a></div>`
                        : `<div class="cmpx__empty"><strong>Could not load player data.</strong></div>`;
                    compareContent.hidden = false;
                    return;
                }
                cmpx = { m: [cmpModel(infoA, jsonA.data), cmpModel(infoB, jsonB.data)], side: 'over', yn: infoA.yn && infoB.yn, watched: false };
                compareSideSeg.hidden = cmpx.yn;
                cmpDraw();
                compareContent.hidden = false;
            })
            .catch(function () {
                compareLoading.hidden = true;
                compareContent.innerHTML = `<div class="cmpx__empty"><strong>Request failed.</strong></div>`;
                compareContent.hidden = false;
            });
    }

    function cmpModel(info, data) {
        const recent = (data.gamelog || []).map(g => ({ v: gameValue(g), opp: g.opponent || '' })).filter(g => g.v !== null);
        const season = Array.isArray(data.season_values) && data.season_values.length ? data.season_values : null;
        const initials = info.slot.player.split(/\s+/).filter(w => /^[A-Za-z]/.test(w) && !/^(jr|sr|ii|iii|iv)\.?$/i.test(w)).map(w => w[0]).slice(0, 2).join('').toUpperCase();
        return {
            info, data, recent, season, initials,
            name: info.slot.player, line: info.line,
            l10:  typeof data.market_avg === 'number' ? data.market_avg : null,
            sAvg: typeof data.market_season_avg === 'number' ? data.market_season_avg : null,
            def:  data.stat_defense || null,
        };
    }

    /** One player's numbers for the chosen side. Everything is "higher is better for this side". */
    function cmpSide(p, over) {
        const ln  = p.line;
        const has = ln !== null;
        const hit = v => over ? v > ln : v < ln;
        const pr  = p.info.prices ? (over ? p.info.prices.over : p.info.prices.under) : null;
        const l10 = p.recent.slice(-10);
        const h10 = has && l10.length ? l10.filter(g => hit(g.v)).length : null;
        const hS  = has && p.season ? p.season.filter(hit).length : null;
        const dir = over ? 1 : -1;
        return {
            p, pr, l10n: l10.length, h10, hS, sN: p.season ? p.season.length : 0,
            r10: h10 !== null ? h10 / l10.length : null,
            rS:  hS !== null && p.season.length ? hS / p.season.length : null,
            d10: has && p.l10 !== null ? (p.l10 - ln) * dir : null,
            dS:  has && p.sAvg !== null ? (p.sAvg - ln) * dir : null,
            // #1 allows the fewest: a high rank is a soft matchup for the over, a low one for the under.
            defScore: p.def ? (over ? p.def.rank : (p.def.team_count || 32) + 1 - p.def.rank) : null,
            ev:  pr && typeof pr.ev === 'number' ? pr.ev : null,
            l5:  p.recent.slice(-5),
            hit,
        };
    }

    function cmpDraw() {
        if (!cmpx) return;
        const over  = cmpx.side === 'over';
        const sName = cmpx.yn ? 'Yes' : over ? 'Over' : 'Under';
        const sLow  = sName.toLowerCase();
        const m     = cmpx.m.map(p => cmpSide(p, over));
        compareSideSeg.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.side === cmpx.side)));

        // Rows: each returns the winning column (0/1) or -1 for a tie or missing data.
        const better = (a, b) => (a == null || b == null || a === b) ? -1 : a > b ? 0 : 1;
        const defLabel = m[0].p.def?.label || m[1].p.def?.label || '';
        const rows = [
            { k: 'Hit rate · last 10', n: x => x.r10, t: x => x.h10 !== null ? `${x.h10}/${x.l10n}` : '—', sub: x => x.r10 !== null ? Math.round(x.r10 * 100) + '%' : '',
              tip: `Recent games that went ${sLow} this player's line` },
            { k: 'Hit rate · season', n: x => x.rS, t: x => x.hS !== null ? `${x.hS}/${x.sN}` : '—', sub: () => '',
              tip: `Games this season that went ${sLow} this player's line` },
            { k: 'L10 avg vs line', n: x => x.d10, t: x => x.d10 !== null ? cmpSg(x.d10) : '—', sub: x => x.p.l10 !== null ? cmpNum(x.p.l10) : '',
              tip: `Last-10 average minus the line (${over ? 'above' : 'below'} the line is good for the ${sLow})` },
            { k: 'Season avg vs line', n: x => x.dS, t: x => x.dS !== null ? cmpSg(x.dS) : '—', sub: x => x.p.sAvg !== null ? cmpNum(x.p.sAvg) : '',
              tip: `Season average against the line (${over ? 'above' : 'below'} is good for the ${sLow})` },
            ...(m[0].p.def || m[1].p.def ? [{ k: 'Opponent ' + defLabel, n: x => x.defScore, t: x => x.p.def ? '#' + x.p.def.rank : '—', sub: x => x.p.def?.abbr || '',
              tip: `League rank of the opponent's ${defLabel} by ${m[0].p.def?.unit || 'yards'} allowed (#1 allows the fewest). ${over ? 'A weaker defense helps the over.' : 'A tougher defense helps the under.'}` }] : []),
            { k: 'EV at best price', n: x => x.ev, t: x => x.ev !== null ? cmpSg(x.ev) + '%' : '—', sub: () => '',
              tip: 'Best price against the no-vig fair price across books' },
        ].map(r => ({ ...r, w: better(r.n(m[0]), r.n(m[1])) }));

        // The pick: more row wins; a tie goes to the better recent hit rate.
        const wins  = [0, 1].map(i => rows.filter(r => r.w === i).length);
        const rated = rows.filter(r => r.w !== -1).length;
        let win = wins[0] === wins[1] ? better(m[0].r10, m[1].r10) : wins[0] > wins[1] ? 0 : 1;
        const anyData = m.some(x => x.h10 !== null);
        if (!anyData) win = -1;

        const sideOf = i => i ? ' is-right' : '';
        const heads = m.map((x, i) => {
            const pr = x.pr;
            const img = x.p.data.headshot
                ? `<img src="${cmpAttr(x.p.data.headshot)}" alt="" loading="lazy" onerror="this.remove()">` : '';
            return `<div class="cmpx-p${sideOf(i)}${i === win ? ' is-win' : ''}">
                <div class="cmpx-p__shot"><span>${escHtml(x.p.initials)}</span>${img}</div>
                <div class="cmpx-p__info">
                    <span class="cmpx-p__name"><button type="button" class="cmpx-p__link" data-cmp-player="${i}">${escHtml(x.p.name)}</button>${i === win ? `<span class="cmpx-badge">Better ${escHtml(sLow)}</span>` : ''}</span>
                    <span class="cmpx-p__game">${escHtml(x.p.info.game)}</span>
                    <span class="cmpx-p__line"><span>${sName} <b>${cmpx.yn ? '' : escHtml(cmpNum(x.p.line))}</b></span>${pr ? `<span class="cmpx-p__best">best <b>${escHtml(fmtOdds(pr.odds))}</b> ${escHtml(pr.book)}</span>` : '<span class="cmpx-p__best">no price</span>'}</span>
                </div>
            </div>`;
        }).join('');

        const pill = (r, x, i) => {
            const sub = r.sub(x);
            const subHtml = sub ? `<small>${escHtml(sub)}</small>` : '';
            return `<span class="cmpx-v${r.w === i ? ' is-win' : ''}">${i ? subHtml : ''}${escHtml(r.t(x))}${i ? '' : subHtml}</span>`;
        };
        const table = rows.map(r => `<div class="cmpx-r" title="${cmpAttr(r.tip)}">
                <div class="cmpx-r__l">${pill(r, m[0], 0)}</div>
                <span class="cmpx-r__k">${escHtml(r.k)}</span>
                <div class="cmpx-r__r">${pill(r, m[1], 1)}</div>
            </div>`).join('');

        const charts = m.map((x, i) => {
            const ln = x.p.line;
            const games = x.l5;
            if (!games.length) return `<div class="cmpx-l5${sideOf(i)}"><div class="cmpx-l5__head"><span>Last 5 games</span></div><p class="cmpx-l5__none">No recent games.</p></div>`;
            const max = Math.max(...games.map(g => g.v), ln || 0, 1) * 1.1;
            const hits = ln !== null ? games.filter(g => x.hit(g.v)).length : null;
            const bars = games.map(g => {
                const hit = ln !== null && x.hit(g.v);
                return `<div class="cmpx-bar"><span class="cmpx-bar__v${hit ? ' is-hit' : ''}">${escHtml(cmpNum(g.v))}</span><i class="${hit ? 'is-hit' : ''}" style="height:${(g.v / max * 90).toFixed(1)}px"></i></div>`;
            }).join('');
            const opps = games.map(g => `<span>${escHtml(g.opp)}</span>`).join('');
            return `<div class="cmpx-l5${sideOf(i)}">
                <div class="cmpx-l5__head"><span>Last 5 games<em> · ${escHtml(x.p.name)}</em></span>${hits !== null ? `<span>${hits} of ${games.length} ${escHtml(sLow)}${cmpx.yn ? '' : ' ' + escHtml(cmpNum(ln))}</span>` : ''}</div>
                <div class="cmpx-l5__plot">${bars}${ln !== null && !cmpx.yn ? `<div class="cmpx-l5__line" style="bottom:${(ln / max * 90).toFixed(1)}px"></div>` : ''}</div>
                <div class="cmpx-l5__opp">${opps}</div>
            </div>`;
        }).join('');

        // Verdict: the two clearest differences, recent hit rate and average margin.
        let vTitle, vWhy;
        if (win === -1) {
            vTitle = 'Too close to call';
            vWhy   = anyData ? `They split the comparisons${rated ? ` ${wins[0]}–${wins[1]}` : ''}, and the recent hit rates are level.` : 'Not enough game data to compare these two.';
        } else {
            const W = m[win], L = m[1 - win];
            vTitle = `Better ${sLow}: ${W.p.name} ${sLow}${cmpx.yn ? '' : ' ' + cmpNum(W.p.line)}`;
            const why = [];
            if (W.h10 !== null && L.h10 !== null) why.push(`${W.h10}/${W.l10n} recent hit rate vs ${L.h10}/${L.l10n}`);
            if (W.d10 !== null && L.d10 !== null) why.push(`${cmpSg(W.d10)} avg margin vs ${cmpSg(L.d10)}`);
            vWhy = `Wins ${wins[win]} of ${rated} comparisons${why.length ? ' — ' + why.join(', and ') : ''}.`;
        }
        if (m[0].ev !== null && m[1].ev !== null && m[0].ev < 0 && m[1].ev < 0) {
            vWhy += ' Both are priced at negative EV; consider waiting for a better price.';
        } else if (win !== -1 && m[win].ev !== null && m[win].ev < 0) {
            vWhy += ` The best price is still ${cmpSg(m[win].ev)}% EV.`;
        }

        const pick = win === -1 ? null : m[win];
        const url  = pick?.pr ? (ARB_BOOK_URLS[pick.pr.bk] || '') : '';
        const bet  = pick?.pr
            ? (url ? `<a class="cmpx__btn cmpx__btn--primary" href="${cmpAttr(url)}" target="_blank" rel="noopener sponsored">${escHtml(sName)}${cmpx.yn ? '' : ' ' + escHtml(cmpNum(pick.p.line))} ${escHtml(fmtOdds(pick.pr.odds))} at ${escHtml(pick.pr.book)} &rsaquo;</a>`
                   : `<span class="cmpx__btn cmpx__btn--primary is-static">${escHtml(sName)} ${escHtml(fmtOdds(pick.pr.odds))} at ${escHtml(pick.pr.book)}</span>`)
            : '';
        const watched = cmpWatched();
        const watchBtn = `<button type="button" class="cmpx__btn cmpx__btn--ghost${watched ? ' is-on' : ''}" data-cmp="watch">${watched ? '&#x2713; Both on watchlist' : 'Add both to watchlist'}</button>`;

        compareContent.innerHTML = `
            <div class="cmpx-heads">${heads}</div>
            <div class="cmpx-table">${table}</div>
            <div class="cmpx-charts">${charts}</div>
            <div class="cmpx-verdict">
                <div class="cmpx-verdict__text"><strong>${escHtml(vTitle)}</strong><span>${escHtml(vWhy)}</span></div>
                <div class="cmpx-verdict__actions">${watchBtn}${bet}</div>
            </div>`;
    }

    /** Both rows are on the watchlist at their current lines. */
    function cmpWatched() {
        if (!cmpx) return false;
        return cmpx.m.every(p => {
            const r = p.info.row;
            const ln = r?.querySelector('.line-stepper__val')?.textContent.trim() || '';
            return r && watchlistMap[watchlistKey(p.name, r.dataset.market || '', r.dataset.eventId || '', ln)] != null;
        });
    }

    compareSideSeg.addEventListener('click', function (e) {
        const b = e.target.closest('button[data-side]');
        if (!b || !cmpx || cmpx.side === b.dataset.side) return;
        cmpx.side = b.dataset.side;
        cmpDraw();
    });

    compareContent.addEventListener('click', function (e) {
        const link = e.target.closest('[data-cmp-player]');
        if (link && cmpx) {
            const row = cmpx.m[+link.dataset.cmpPlayer]?.info.row;
            closeCompareModal();
            row?.querySelector('.col-player')?.click();
            return;
        }
        const w = e.target.closest('[data-cmp="watch"]');
        if (w && cmpx) {
            if (statsightAjax.plan !== 'sharp') { window.location.href = statsightAjax.homeUrl; return; }
            if (cmpWatched()) return;
            // The rows' own watch buttons do the saving, so the table, consensus and watchlist page stay in step.
            cmpx.m.forEach(p => {
                const r = p.info.row;
                const ln = r?.querySelector('.line-stepper__val')?.textContent.trim() || '';
                if (r && watchlistMap[watchlistKey(p.name, r.dataset.market || '', r.dataset.eventId || '', ln)] == null) {
                    r.querySelector('.track-bet-btn')?.click();
                }
            });
            cmpDraw();
        }
    });

    compareModalClose.addEventListener('click', closeCompareModal);
    compareModal.querySelector('.odds-modal__backdrop').addEventListener('click', closeCompareModal);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !compareModal.hidden) closeCompareModal();
    });

    // Delegated click handler for alert bell buttons.
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.alert-btn');
        if (!btn) return;

        if (statsightAjax.plan === 'free') {
            window.location.href = statsightAjax.homeUrl + '#pricing';
            return;
        }

        const row         = btn.closest('tr[data-player]');
        if (!row) return;

        const player      = row.dataset.player      || '';
        const marketKey   = row.dataset.market       || '';
        const marketLabel = row.dataset.marketLabel  || marketKey.replace(/_/g, ' ');
        const eventId     = row.dataset.eventId      || btn.dataset.eventId || '';
        const sport       = row.closest('[data-sport-key]')?.dataset.sportKey || '';
        const line        = getAlertLine(btn) || '';
        const matchup     = row.closest('[data-home]')
            ? (row.closest('[data-away]')?.dataset.away || '') + ' @ ' + (row.closest('[data-home]')?.dataset.home || '')
            : document.querySelector(`.game-row[data-event-id="${CSS.escape(eventId)}"]`)?.dataset.matchup || '';

        openAlertPopover(btn, { btn, eventId, sport, player, marketKey, marketLabel, line, matchup });
    });


    // ── Deep link: /props/?view=market|futures|sharp|arb opens that view (feature pages' "Open" buttons) ──
    (function () {
        const v = new URLSearchParams(location.search).get('view');
        if (!['market', 'futures', 'sharp', 'arb'].includes(v)) return;
        const until = Date.now() + 10000;
        const tick = () => {
            const btn = [...document.querySelectorAll(`.props-mode[data-view="${v}"]`)].find(b => b.offsetParent);
            if (btn) { btn.click(); return; }
            if (Date.now() < until) setTimeout(tick, 200);
        };
        tick();
    }());

    // ── Deep link: /props/?sport=…&event=…&cat=…&market=…&player=… (Live Tracker's odds buttons) ──────────
    // Opens the sport, the game and the category, then scrolls to and highlights the player's row. Each step waits
    // for the page to render it; after 15 s it gives up and leaves the page as it is.
    (function () {
        const q = new URLSearchParams(location.search);
        const sport = q.get('sport'), eventId = q.get('event');
        if (!sport || !eventId) return;
        try { localStorage.setItem('statsight_active_sport', sport); } catch (e) {}
        const norm = s => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/-/g, ' ').replace(/[^a-z0-9 ]/g, '').replace(/\b(jr|sr|ii|iii|iv)\s*$/, '').trim();
        const want = norm(q.get('player')), market = q.get('market'), base = (market || '').replace(/_alternate$/, '');
        let cat = q.get('cat');
        const until = Date.now() + 15000;
        let step = 0;
        const tick = () => {
            if (Date.now() > until) return;
            if (step === 0) {
                const row = document.querySelector(`#panel-${CSS.escape(sport)} .game-row[data-event-id="${CSS.escape(eventId)}"]`);
                if (row) { row.click(); step = 1; }
            } else if (step === 1) {
                // No ?cat= (links from Arbitrage, Sharp Moves…): work the tab out from the market once the game has rendered.
                const detail = document.querySelector(`.game-detail[data-event-id="${CSS.escape(eventId)}"]`);
                if (!cat && market) {
                    if (!detail?._catOf) { setTimeout(tick, 300); return; }
                    cat = detail._catOf[market] || detail._catOf[base] || '';
                }
                // the tabs appear before their click handlers are attached, so click until the tab is actually active
                const btn = cat && detail?.querySelector(`.cat-tab-btn[data-cat="${CSS.escape(cat)}"]`);
                if (!cat) step = 2;
                else if (btn) { if (btn.classList.contains('is-active')) step = 2; else btn.click(); }

            } else {
                if (market) {                                       // one market table shows at a time
                    const scope = `.game-detail[data-event-id="${CSS.escape(eventId)}"] `;
                    const chip = document.querySelector(`${scope}.pm-chip[data-market="${CSS.escape(market)}"]`) || document.querySelector(`${scope}.pm-chip[data-market="${CSS.escape(base)}"]`);
                    if (chip && !chip.classList.contains('is-on')) chip.click();
                }
                const rows = document.querySelectorAll(`tr[data-event-id="${CSS.escape(eventId)}"][data-player]${market ? `:is([data-market="${CSS.escape(market)}"], [data-market="${CSS.escape(base)}"])` : ''}`);
                const hit = [...rows].find(r => r.offsetParent && norm(r.dataset.player) === want);
                if (hit) {
                    hit.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    hit.classList.add('is-deep-linked');
                    setTimeout(() => hit.classList.remove('is-deep-linked'), 2500);
                    return;
                }
            }
            setTimeout(tick, 300);
        };
        tick();
    })();

}());
</script>

<?php get_footer(); ?>
