<?php
/**
 * Watchlist page (page-watchlist.php): saved props with current prices, live game progress, collections, price
 * alerts and a graded History. Sharp plan.
 *
 * Rows live in wp_statsight_watchlist; collections in wp_statsight_parlays (prop_ids = watchlist ids, legs_json a
 * snapshot the community profile shows); alerts in wp_statsight_prop_alerts (fired by statsight_notif_check_prop_alerts).
 */

defined( 'ABSPATH' ) || exit;

/** Markets graded yes/no (scored or not), shown as "Yes" rather than "Over 0.5". */
const STATSIGHT_WL_SCORER_MARKETS = [
    'player_anytime_td', 'player_1st_td', 'player_last_td', 'player_goal_scorer_anytime', 'player_goal_scorer_first',
    'player_goal_scorer_last', 'player_first_goal_scorer', 'player_last_goal_scorer', 'player_first_basket',
    'player_first_team_basket', 'batter_first_home_run', 'player_double_double', 'player_triple_double', 'pitcher_record_a_win',
];

/** Nonce and plan check shared by every endpoint here; returns the user id. */
function statsight_wl_user(): int {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'sharp' );
    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        wp_send_json_error( [ 'message' => 'Not logged in.' ], 401 );
    }
    return $user_id;
}

/** Ids posted as a JSON array or comma list. */
function statsight_wl_posted_ids( string $field = 'ids' ): array {
    $raw = wp_unslash( $_POST[ $field ] ?? '' );
    $ids = json_decode( $raw, true );
    if ( ! is_array( $ids ) ) {
        $ids = explode( ',', (string) $raw );
    }
    return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

function statsight_wl_decimal( int $american ): float {
    return $american > 0 ? 1 + $american / 100 : 1 + 100 / max( 1, -$american );
}

function statsight_wl_is_yes_no( string $market_key ): bool {
    return in_array( preg_replace( '/_alternate$/', '', $market_key ), STATSIGHT_WL_SCORER_MARKETS, true );
}

/**
 * Current prices for one saved prop, from the event's cached props payload (refreshed by the odds crons) or, when
 * that has expired, the newest snapshot per book in the odds history.
 *
 * @return array{best: ?int, book: string, ev: ?float, books: int, main_line: ?string, has_under: bool}
 */
function statsight_wl_prices( array $p, array &$payload_cache ): array {
    global $wpdb;
    $event = (string) $p['event_id'];
    $mk    = (string) $p['market_key'];
    $side  = $p['direction'] === 'under' ? 'under' : 'over';
    $other = $side === 'over' ? 'under' : 'over';

    if ( ! array_key_exists( $event, $payload_cache ) ) {
        $payload_cache[ $event ] = get_transient( 'statsight_props2_' . $event ) ?: null;
    }
    $payload = $payload_cache[ $event ];

    // book => [ side => odds ]
    $quotes = [];
    $base   = preg_replace( '/_alternate$/', '', $mk );
    if ( $payload ) {
        foreach ( [ $mk, $base, $base . '_alternate' ] as $key ) {
            foreach ( $payload['props'][ $key ][ $p['player'] ] ?? [] as $line => $books ) {
                if ( (float) $line !== (float) $p['line'] ) continue;
                foreach ( (array) $books as $bk => $o ) {
                    foreach ( [ 'over', 'under' ] as $s ) {
                        if ( isset( $o[ $s ] ) && $o[ $s ] !== null && ! isset( $quotes[ $bk ][ $s ] ) ) {
                            $quotes[ $bk ][ $s ] = (int) $o[ $s ];
                        }
                    }
                }
            }
        }
    } else {
        $hist = $wpdb->prefix . 'statsight_odds_history';
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT h.book_key, h.over_odds, h.under_odds FROM {$hist} h
             INNER JOIN ( SELECT book_key, MAX(recorded_at) AS max_at FROM {$hist}
                          WHERE event_id = %s AND market_key = %s AND player = %s AND line = %s GROUP BY book_key ) l
                     ON h.book_key = l.book_key AND h.recorded_at = l.max_at
             WHERE h.event_id = %s AND h.market_key = %s AND h.player = %s AND h.line = %s",
            $event, $mk, $p['player'], $p['line'], $event, $mk, $p['player'], $p['line']
        ), ARRAY_A ) ?: [];
        foreach ( $rows as $r ) {
            if ( $r['over_odds'] !== null )  $quotes[ $r['book_key'] ]['over']  = (int) $r['over_odds'];
            if ( $r['under_odds'] !== null ) $quotes[ $r['book_key'] ]['under'] = (int) $r['under_odds'];
        }
    }

    $best = null;
    $book = '';
    $fair = [];
    $has_under = false;
    foreach ( $quotes as $bk => $q ) {
        if ( isset( $q['under'] ) ) $has_under = true;
        if ( ! isset( $q[ $side ] ) || abs( $q[ $side ] ) < 100 ) continue;
        if ( $best === null || statsight_wl_decimal( $q[ $side ] ) > statsight_wl_decimal( $best ) ) {
            $best = $q[ $side ];
            $book = (string) $bk;
        }
        if ( isset( $q[ $other ] ) && abs( $q[ $other ] ) >= 100 ) {
            $a = statsight_implied_prob( $q[ $side ] );
            $b = statsight_implied_prob( $q[ $other ] );
            if ( $a + $b > 0 ) $fair[] = $a / ( $a + $b );
        }
    }
    // EV against the no-vig price, when at least two books quote both sides.
    $ev = null;
    if ( $best !== null && count( $fair ) >= 2 ) {
        $prob = array_sum( $fair ) / count( $fair );
        $ev   = round( ( $prob * statsight_wl_decimal( $best ) - 1 ) * 100, 1 );
    }
    $main = $payload['default_lines'][ $base ][ $p['player'] ] ?? null;

    return [ 'best' => $best, 'book' => $book, 'ev' => $ev, 'books' => count( $quotes ),
             'main_line' => $main !== null ? (string) $main : null, 'has_under' => $has_under ];
}

/** A user's collections as [ id, name, ids ] (watchlist ids; "id:book" selection keys count as their id). */
function statsight_wl_collections( int $user_id ): array {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, name, prop_ids FROM {$wpdb->prefix}statsight_parlays WHERE user_id = %d ORDER BY created_at ASC, id ASC",
        $user_id
    ), ARRAY_A ) ?: [];
    return array_map( fn( $r ) => [
        'id'   => (int) $r['id'],
        'name' => (string) $r['name'],
        'ids'  => array_values( array_unique( array_filter( array_map( fn( $k ) => (int) strtok( (string) $k, ':' ), json_decode( $r['prop_ids'] ?: '[]', true ) ?: [] ) ) ) ),
    ], $rows );
}

/** Ids the user hid from their History tab (they still count toward the pick record). */
function statsight_wl_hidden( int $user_id ): array {
    return array_values( array_filter( array_map( 'intval', (array) get_user_meta( $user_id, 'statsight_wl_hidden', true ) ) ) );
}

/** Active alerts keyed "event|player|market|line|direction". */
function statsight_wl_alert_map( int $user_id ): array {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, event_id, player, market_key, line, direction, target_odds, line_move FROM {$wpdb->prefix}statsight_prop_alerts
         WHERE user_id = %d AND triggered = 0",
        $user_id
    ), ARRAY_A ) ?: [];
    $map = [];
    foreach ( $rows as $r ) {
        $map[ statsight_wl_alert_key( $r ) ] = [ 'id' => (int) $r['id'], 'target' => (int) $r['target_odds'], 'line' => (bool) $r['line_move'] ];
    }
    return $map;
}

function statsight_wl_alert_key( array $r ): string {
    return strtolower( $r['event_id'] . '|' . $r['player'] . '|' . $r['market_key'] . '|' . (float) $r['line'] . '|' . $r['direction'] );
}

/** The fields the page needs from a watchlist row. */
function statsight_wl_row_out( array $r ): array {
    return [
        'id'      => (int) $r['id'],
        'event'   => (string) $r['event_id'],
        'sport'   => (string) $r['sport'],
        'player'  => (string) $r['player'],
        'market'  => (string) $r['market_key'],
        'label'   => (string) $r['market_label'],
        'line'    => (string) $r['line'],
        'side'    => $r['direction'] === 'under' ? 'under' : 'over',
        'odds'    => (int) $r['odds'],
        'book'    => (string) $r['book'],
        'matchup' => (string) $r['matchup'],
        'added'   => (string) $r['added_at'],
        'start'   => (string) ( $r['game_start_time'] ?? '' ),
        'result'  => $r['result'] !== null ? (string) $r['result'] : null,
        'actual'  => $r['actual_stat'] !== null ? (float) $r['actual_stat'] : null,
        'clv'     => $r['clv'] !== null ? (float) $r['clv'] : null,
        'yesno'   => statsight_wl_is_yes_no( (string) $r['market_key'] ),
    ];
}

/**
 * Everything the page shows apart from live game state: open props with current prices, graded History,
 * collections and alerts. Polled every 30 s.
 */
function statsight_ajax_wl_data(): void {
    $user_id = statsight_wl_user();
    global $wpdb;
    $table = $wpdb->prefix . 'statsight_watchlist';

    $open = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id = %d AND deleted_at IS NULL AND result IS NULL ORDER BY game_start_time ASC, added_at ASC",
        $user_id
    ), ARRAY_A ) ?: [];

    // Graded props, including ones removed after their game started (they were real picks and still count).
    $hidden = statsight_wl_hidden( $user_id );
    $graded = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id = %d AND result IS NOT NULL AND result != 'void'
         ORDER BY COALESCE(game_start_time, added_at) DESC, id DESC LIMIT 500",
        $user_id
    ), ARRAY_A ) ?: [];

    $alerts = statsight_wl_alert_map( $user_id );
    $cache  = [];
    $props  = [];
    foreach ( $open as $r ) {
        $out          = statsight_wl_row_out( $r );
        $now          = statsight_wl_prices( $r, $cache );
        $out['now']   = $now['best'];
        $out['nbook'] = $now['book'];
        $out['ev']    = $now['ev'];
        $out['main']  = $now['main_line'];
        $out['alert'] = $alerts[ statsight_wl_alert_key( $r ) ] ?? null;
        $props[]      = $out;
    }

    $history = [];
    foreach ( $graded as $r ) {
        if ( in_array( (int) $r['id'], $hidden, true ) ) continue;
        $out           = statsight_wl_row_out( $r );
        $out['live']   = $r['game_start_time'] && $r['added_at'] >= $r['game_start_time'];   // saved after the start
        $out['removed'] = $r['deleted_at'] !== null;
        $history[]     = $out;
    }

    wp_send_json_success( [
        'props'       => $props,
        'history'     => $history,
        'collections' => statsight_wl_collections( $user_id ),
        'now'         => time(),
    ] );
}
add_action( 'wp_ajax_statsight_wl_data', 'statsight_ajax_wl_data' );

/** Share of a game played from an ESPN status (period + clock seconds left; soccer's clock counts up). */
function statsight_wl_game_frac( string $sport, array $status ): ?float {
    $period = (int) ( $status['period'] ?? 0 );
    $clock  = (float) ( $status['clock'] ?? 0 );
    if ( $period < 1 ) return null;
    $cfg = [
        'basketball_nba'         => [ 4, 720 ],
        'basketball_wnba'        => [ 4, 600 ],
        'basketball_ncaab'       => [ 2, 1200 ],
        'americanfootball_nfl'   => [ 4, 900 ],
        'americanfootball_ncaaf' => [ 4, 900 ],
        'icehockey_nhl'          => [ 3, 1200 ],
    ][ $sport ] ?? null;
    if ( $cfg ) {
        [ $periods, $len ] = $cfg;
        if ( $period > $periods ) return 1.0;
        return max( 0.0, min( 1.0, ( ( $period - 1 ) * $len + ( $len - $clock ) ) / ( $periods * $len ) ) );
    }
    if ( $sport === 'baseball_mlb' ) {
        return max( 0.0, min( 1.0, ( $period - 0.5 ) / 9 ) );
    }
    if ( str_starts_with( $sport, 'soccer_' ) ) {
        return max( 0.0, min( 1.0, $clock / 5400 ) );
    }
    return null;
}

/**
 * Game state for each game on the user's open props: teams (names, abbreviations, logos from ESPN, so home and
 * away can't come out swapped), score, clock, share played, and each player's current number per market.
 */
function statsight_ajax_wl_games(): void {
    $user_id = statsight_wl_user();
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT event_id, sport, MAX(matchup) AS matchup, MAX(game_start_time) AS gst FROM {$wpdb->prefix}statsight_watchlist
         WHERE user_id = %d AND deleted_at IS NULL AND result IS NULL GROUP BY event_id, sport",
        $user_id
    ), ARRAY_A ) ?: [];

    $games = [];
    foreach ( $rows as $r ) {
        $sport   = (string) $r['sport'];
        $gst     = (string) $r['gst'];
        $started = $gst && strtotime( $gst . ' UTC' ) <= time();
        // Without an ESPN match: live once started, over after six hours.
        $g = [ 'state' => $started ? ( time() - strtotime( $gst . ' UTC' ) > 6 * HOUR_IN_SECONDS ? 'post' : 'in' ) : 'pre',
               'detail' => '', 'score' => '', 'frac' => null, 'away' => null, 'home' => null, 'box' => null ];

        $path = statsight_espn_sport_path( $sport );
        if ( $path && $gst ) {
            [ $team_a, $team_b ] = statsight_matchup_teams( (string) $r['matchup'] );
            $espn_id = statsight_resolve_espn_event_id( $sport, $team_a, $team_b, $gst ) ?? '';
            $ev      = $espn_id ? statsight_espn_scoreboard_event( $sport, $espn_id, $gst ) : null;
            if ( $ev ) {
                $status     = $ev['status'] ?? ( $ev['competitions'][0]['status'] ?? [] );
                $state      = (string) ( $status['type']['state'] ?? 'pre' );
                $g['state'] = in_array( $state, [ 'pre', 'in', 'post' ], true ) ? $state : 'pre';
                $g['detail'] = (string) ( $status['type']['shortDetail'] ?? '' );
                $g['frac']  = $g['state'] === 'in' ? statsight_wl_game_frac( $sport, $status ) : ( $g['state'] === 'post' ? 1.0 : null );
                foreach ( $ev['competitions'][0]['competitors'] ?? [] as $c ) {
                    $side       = ( $c['homeAway'] ?? '' ) === 'home' ? 'home' : 'away';
                    $g[ $side ] = [
                        'name'  => (string) ( $c['team']['shortDisplayName'] ?? ( $c['team']['name'] ?? '' ) ),
                        'full'  => (string) ( $c['team']['displayName'] ?? '' ),
                        'abbr'  => (string) ( $c['team']['abbreviation'] ?? '' ),
                        'logo'  => esc_url_raw( statsight_local_logo( (string) ( $c['team']['logo'] ?? '' ) ) ),
                        'score' => (string) ( $c['score'] ?? '' ),
                    ];
                }
                if ( $g['state'] !== 'pre' && $g['away'] && $g['home'] ) {
                    $g['score'] = $g['away']['abbr'] . ' ' . $g['away']['score'] . ' – ' . $g['home']['score'] . ' ' . $g['home']['abbr'];
                }
                if ( $g['state'] !== 'pre' ) {
                    $key = 'statsight_wl_bs2_' . $espn_id;
                    $box = get_transient( $key );
                    if ( false === $box ) {
                        $resp = wp_remote_get( 'https://site.api.espn.com/apis/site/v2/sports/' . $path['sport'] . '/' . $path['league'] . '/summary?event=' . $espn_id, [ 'timeout' => 10 ] );
                        $data = ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ? ( json_decode( wp_remote_retrieve_body( $resp ), true ) ?: [] ) : [];
                        $box  = [];
                        foreach ( statsight_boxscore_players( $data ) as $name => $p ) {
                            $box[ $name ] = statsight_boxscore_market_values( $p );
                        }
                        set_transient( $key, $box, $g['state'] === 'post' ? 10 * MINUTE_IN_SECONDS : 30 );
                    }
                    $g['box'] = $box;
                }
            }
        }
        $games[ $r['event_id'] ] = $g;
    }
    wp_send_json_success( [ 'games' => $games ] );
}
add_action( 'wp_ajax_statsight_wl_games', 'statsight_ajax_wl_games' );

/**
 * Remove props from the watchlist. Props whose game has started (or that are graded) are soft-deleted so they keep
 * counting toward the pick record; the rest are deleted. Their alerts go with them.
 */
function statsight_ajax_wl_remove(): void {
    $user_id = statsight_wl_user();
    global $wpdb;
    $table = $wpdb->prefix . 'statsight_watchlist';
    foreach ( statsight_wl_posted_ids() as $id ) {
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d", $id, $user_id ), ARRAY_A );
        if ( ! $row ) continue;
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}statsight_prop_alerts WHERE user_id = %d AND event_id = %s AND player = %s AND market_key = %s AND line = %s AND direction = %s AND triggered = 0",
            $user_id, $row['event_id'], $row['player'], $row['market_key'], $row['line'], $row['direction']
        ) );
        $started = $row['game_start_time'] && strtotime( $row['game_start_time'] . ' UTC' ) <= time();
        if ( $row['result'] !== null || $started ) {
            $wpdb->update( $table, [ 'deleted_at' => current_time( 'mysql', true ) ], [ 'id' => $id, 'user_id' => $user_id ] );
        } else {
            $wpdb->delete( $table, [ 'id' => $id, 'user_id' => $user_id ] );
        }
    }
    wp_send_json_success();
}
add_action( 'wp_ajax_statsight_wl_remove', 'statsight_ajax_wl_remove' );

/** Hide graded props from the History tab (they still count toward the pick record). */
function statsight_ajax_wl_hide(): void {
    $user_id = statsight_wl_user();
    $hidden  = array_values( array_unique( array_merge( statsight_wl_hidden( $user_id ), statsight_wl_posted_ids() ) ) );
    update_user_meta( $user_id, 'statsight_wl_hidden', array_slice( $hidden, -2000 ) );
    wp_send_json_success();
}
add_action( 'wp_ajax_statsight_wl_hide', 'statsight_ajax_wl_hide' );

/**
 * A collection's legs snapshot for the given selection keys, from the watchlist rows (kept when a row was later
 * deleted, so the community profile still shows the leg).
 */
function statsight_wl_collection_legs( int $user_id, array $keys, array $old_legs ): array {
    global $wpdb;
    $ids  = array_values( array_unique( array_filter( array_map( fn( $k ) => (int) strtok( (string) $k, ':' ), $keys ) ) ) );
    $rows = [];
    if ( $ids ) {
        $in   = implode( ',', $ids );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}statsight_watchlist WHERE user_id = %d AND id IN ($in)", $user_id ), ARRAY_A ) ?: [];
    }
    $by_id = array_column( $rows, null, 'id' );
    $legs  = [];
    foreach ( $keys as $k ) {
        $id   = (int) strtok( (string) $k, ':' );
        $book = str_contains( (string) $k, ':' ) ? substr( (string) $k, strpos( (string) $k, ':' ) + 1 ) : '';
        $r    = $by_id[ $id ] ?? null;
        if ( ! $r ) {
            foreach ( $old_legs as $l ) {
                if ( (int) ( $l['wl_id'] ?? 0 ) === $id ) { $legs[] = $l; break; }
            }
            continue;
        }
        $odds = (int) $r['odds'];
        if ( $book && $book !== $r['book'] ) {
            foreach ( json_decode( $r['all_books'] ?: '[]', true ) ?: [] as $b ) {
                if ( ( $b['book'] ?? '' ) === $book ) { $odds = (int) $b['odds']; break; }
            }
        }
        $legs[] = [
            'player' => $r['player'], 'market_label' => $r['market_label'], 'line' => $r['line'], 'direction' => $r['direction'],
            'odds' => $odds, 'book' => $book ?: $r['book'], 'matchup' => $r['matchup'], 'wl_id' => (int) $r['id'],
            'event_id' => $r['event_id'], 'sport' => $r['sport'], 'market_key' => $r['market_key'], 'game_start_time' => (string) $r['game_start_time'],
        ];
    }
    return $legs;
}

/**
 * Collections: op = create (name, ids) | rename (id, name) | delete (id) | add (id, ids) | remove (id, ids).
 * Returns the user's collections.
 */
function statsight_ajax_wl_collection(): void {
    $user_id = statsight_wl_user();
    global $wpdb;
    $table = $wpdb->prefix . 'statsight_parlays';
    $op    = sanitize_key( $_POST['op'] ?? '' );
    $id    = (int) ( $_POST['id'] ?? 0 );
    $name  = trim( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) );
    $ids   = statsight_wl_posted_ids();

    // Only the user's own watchlist rows can go in.
    if ( $ids ) {
        $in  = implode( ',', $ids );
        $ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}statsight_watchlist WHERE user_id = %d AND id IN ($in)", $user_id ) ) ?: [] );
    }
    if ( in_array( $op, [ 'create', 'rename' ], true ) ) {
        if ( $name === '' || mb_strlen( $name ) > 100 ) {
            wp_send_json_error( [ 'message' => 'Give the collection a name (up to 100 characters).' ], 400 );
        }
        if ( ! statsight_text_is_clean( $name ) ) {
            wp_send_json_error( [ 'message' => 'That collection name isn\'t allowed. Please choose a different name.' ], 422 );
        }
    }

    $new_id = 0;
    if ( $op === 'create' ) {
        $keys = array_map( 'strval', $ids );
        $wpdb->insert( $table, [
            'user_id' => $user_id, 'name' => $name, 'prop_ids' => wp_json_encode( $keys ),
            'legs_json' => wp_json_encode( statsight_wl_collection_legs( $user_id, $keys, [] ) ), 'created_at' => gmdate( 'Y-m-d H:i:s' ),
        ] );
        $new_id = (int) $wpdb->insert_id;
    } else {
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d", $id, $user_id ), ARRAY_A );
        if ( ! $row ) {
            wp_send_json_error( [ 'message' => 'Collection not found.' ], 404 );
        }
        if ( $op === 'rename' ) {
            $wpdb->update( $table, [ 'name' => $name ], [ 'id' => $id, 'user_id' => $user_id ] );
        } elseif ( $op === 'delete' ) {
            $wpdb->delete( $table, [ 'id' => $id, 'user_id' => $user_id ] );
        } elseif ( $op === 'add' || $op === 'remove' ) {
            $keys = array_map( 'strval', json_decode( $row['prop_ids'] ?: '[]', true ) ?: [] );
            if ( $op === 'add' ) {
                $have = array_map( fn( $k ) => (int) strtok( $k, ':' ), $keys );
                foreach ( $ids as $i ) {
                    if ( ! in_array( $i, $have, true ) ) $keys[] = (string) $i;
                }
            } else {
                $keys = array_values( array_filter( $keys, fn( $k ) => ! in_array( (int) strtok( $k, ':' ), $ids, true ) ) );
            }
            $old = json_decode( $row['legs_json'] ?: '[]', true ) ?: [];
            $wpdb->update( $table, [ 'prop_ids' => wp_json_encode( $keys ), 'legs_json' => wp_json_encode( statsight_wl_collection_legs( $user_id, $keys, $old ) ) ],
                [ 'id' => $id, 'user_id' => $user_id ] );
        } else {
            wp_send_json_error( [ 'message' => 'Unknown action.' ], 400 );
        }
    }
    wp_send_json_success( [ 'collections' => statsight_wl_collections( $user_id ), 'id' => $new_id ] );
}
add_action( 'wp_ajax_statsight_wl_collection', 'statsight_ajax_wl_collection' );

/**
 * Price alerts on saved props. op = set: items = JSON [ { id, target } ], line = 1 to also fire when the main line
 * moves; op = off: ids. Returns each prop's alert.
 */
function statsight_ajax_wl_alert(): void {
    $user_id = statsight_wl_user();
    global $wpdb;
    $alerts_table = $wpdb->prefix . 'statsight_prop_alerts';
    $op           = sanitize_key( $_POST['op'] ?? '' );
    $line_move    = ! empty( $_POST['line'] ) ? 1 : 0;

    $targets = [];
    if ( $op === 'set' ) {
        foreach ( json_decode( wp_unslash( $_POST['items'] ?? '[]' ), true ) ?: [] as $it ) {
            $t = (int) ( $it['target'] ?? 0 );
            if ( abs( $t ) < 100 || abs( $t ) > 100000 ) {
                wp_send_json_error( [ 'message' => 'Enter American odds, like +150 or -110.' ], 400 );
            }
            $targets[ (int) ( $it['id'] ?? 0 ) ] = $t;
        }
    } else {
        $targets = array_fill_keys( statsight_wl_posted_ids(), 0 );
    }
    $ids = array_filter( array_keys( $targets ) );
    if ( ! $ids ) {
        wp_send_json_error( [ 'message' => 'No props given.' ], 400 );
    }
    $in   = implode( ',', array_map( 'intval', $ids ) );
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}statsight_watchlist WHERE user_id = %d AND id IN ($in) AND deleted_at IS NULL", $user_id ), ARRAY_A ) ?: [];

    $out = [];
    foreach ( $rows as $r ) {
        $where = [ 'user_id' => $user_id, 'event_id' => $r['event_id'], 'player' => $r['player'], 'market_key' => $r['market_key'],
                   'line' => $r['line'], 'direction' => $r['direction'], 'triggered' => 0 ];
        $wpdb->delete( $alerts_table, $where );
        if ( $op !== 'set' ) {
            $out[ (int) $r['id'] ] = null;
            continue;
        }
        $payload = get_transient( 'statsight_props2_' . $r['event_id'] );
        $main    = is_array( $payload ) ? ( $payload['default_lines'][ preg_replace( '/_alternate$/', '', $r['market_key'] ) ][ $r['player'] ] ?? '' ) : '';
        $wpdb->insert( $alerts_table, $where + [
            'sport' => $r['sport'], 'market_label' => $r['market_label'], 'target_odds' => $targets[ (int) $r['id'] ],
            'matchup' => $r['matchup'], 'line_move' => $line_move, 'base_line' => (string) $main, 'created_at' => current_time( 'mysql', true ),
        ] );
        $out[ (int) $r['id'] ] = [ 'id' => (int) $wpdb->insert_id, 'target' => $targets[ (int) $r['id'] ], 'line' => (bool) $line_move ];
    }
    wp_send_json_success( [ 'alerts' => (object) $out ] );
}
add_action( 'wp_ajax_statsight_wl_alert', 'statsight_ajax_wl_alert' );
