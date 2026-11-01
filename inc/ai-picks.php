<?php
/**
 * AI Picks: five pregame legs per game, chosen by the prediction engine and locked an hour before tip
 * (engine/sp/picks.py), tracked live from ESPN's box score and graded after the final, plus the AI's record.
 *
 * Free for everyone once public (Ask AI stays Pro). Until then only admins see it:
 *     wp option update statsight_ai_picks_public 1     publish
 *     wp option delete statsight_ai_picks_public        hide again
 *
 * Reads the engine's tables through statsight_ask_table() (inc/ask-ai.php), so a local XS_ENGINE_DB works too.
 */

defined( 'ABSPATH' ) || exit;

const STATSIGHT_AI_PICKS_SPORTS     = [ 'nba' => 'NBA', 'nfl' => 'NFL', 'mlb' => 'MLB' ];
const STATSIGHT_AI_PICKS_LIVE       = [ 'nba' => 'basketball/nba', 'nfl' => 'football/nfl', 'mlb' => 'baseball/mlb' ];   // ESPN paths for live tracking
const STATSIGHT_AI_PICKS_MARKETS    = [
    'pts' => 'pts', 'reb' => 'reb', 'ast' => 'ast', 'fg3m' => '3PM', 'pra' => 'PRA',                       // NBA
    'pass_yds' => 'pass yds', 'pass_td' => 'pass TDs', 'pass_att' => 'pass att', 'pass_cmp' => 'completions',
    'rush_yds' => 'rush yds', 'rush_att' => 'rush att', 'rec' => 'receptions', 'rec_yds' => 'rec yds',
    'td' => 'anytime TD',                                                                                   // NFL
    'hits' => 'hits', 'tb' => 'total bases', 'hr' => 'HR', 'rbi' => 'RBI', 'runs' => 'runs', 'hrr' => 'H+R+RBI',
    'p_k' => 'strikeouts', 'p_outs' => 'outs', 'p_h' => 'hits allowed', 'p_er' => 'earned runs',            // MLB
];
/** Stats tracked live per sport; a player seen in the box score starts at 0 for each. MLB total bases needs
 *  ESPN's doubles/triples notes, so it shows up at the nightly grade instead of live. */
const STATSIGHT_AI_PICKS_LIVE_STATS = [
    'nba' => [ 'pts', 'reb', 'ast', 'fg3m', 'pra' ],
    'nfl' => [ 'pass_yds', 'pass_td', 'pass_att', 'pass_cmp', 'rush_yds', 'rush_att', 'rec', 'rec_yds', 'td' ],
    'mlb' => [ 'hits', 'hr', 'rbi', 'runs', 'hrr', 'p_k', 'p_outs', 'p_h', 'p_er' ],
];

/** Whether the current visitor may see AI Picks (everyone once published; admins before that). */
function statsight_ai_picks_visible(): bool {
    return (bool) get_option( 'statsight_ai_picks_public', false ) || current_user_can( 'manage_options' );
}

function statsight_ai_picks_market_label( string $market ): string {
    return STATSIGHT_AI_PICKS_MARKETS[ $market ] ?? str_replace( '_', ' ', $market );
}

/** True once the engine has created ai_picks (the first lock-picks run). */
function statsight_ai_picks_ready(): bool {
    global $wpdb;
    $from = defined( 'XS_ENGINE_DB' ) ? ' FROM `' . XS_ENGINE_DB . '`' : '';
    return (bool) $wpdb->get_var( "SHOW TABLES$from LIKE 'ai_picks'" );
}

/** A team_id => nickname map for one sport ("Celtics"), falling back to the abbreviation. */
function statsight_ai_picks_teams( string $sport ): array {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT team_id, COALESCE(NULLIF(nickname, \'\'), abbr) label FROM ' . statsight_ask_table( 'teams' ) . ' WHERE sport = %s', $sport
    ) ) ?: [];
    return array_column( array_map( fn( $r ) => [ (int) $r->team_id, $r->label ], $rows ), 1, 0 );
}

/** A UTC timestamp as a short Eastern time, e.g. "9:00 PM ET". */
function statsight_ai_picks_time( string $utc ): string {
    try {
        return ( new DateTime( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'g:i A' ) . ' ET';
    } catch ( Exception $e ) {
        return '';
    }
}

/**
 * Live box score for one game from ESPN (cached 45 s): state, clock text and player_id => current stats.
 * The engine's game_id and player_id are ESPN's event and athlete ids.
 */
function statsight_ai_picks_espn_box( string $sport, int $game_id ): ?array {
    $path = STATSIGHT_AI_PICKS_LIVE[ $sport ] ?? null;
    if ( ! $path ) {
        return null;
    }
    $key  = 'statsight_aip_box_' . $sport . '_' . $game_id;
    $data = get_transient( $key );
    if ( false === $data ) {
        $r    = wp_remote_get( "https://site.api.espn.com/apis/site/v2/sports/$path/summary?event=$game_id", [ 'timeout' => 8 ] );
        $data = ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) === 200
            ? json_decode( wp_remote_retrieve_body( $r ), true ) : [];
        set_transient( $key, $data ?: [], 45 );
    }
    if ( ! $data ) {
        return null;
    }
    $status  = $data['header']['competitions'][0]['status']['type'] ?? [];
    $score   = [];
    foreach ( $data['header']['competitions'][0]['competitors'] ?? [] as $c ) {
        $score[ $c['homeAway'] ?? '' ] = (string) ( $c['score'] ?? '' );
    }
    $players = [];
    foreach ( $data['boxscore']['players'] ?? [] as $team ) {
        foreach ( $team['statistics'] ?? [] as $st ) {
            $keys = $st['keys'] ?? [];
            $cat  = (string) ( $st['type'] ?? $st['name'] ?? '' );
            foreach ( $st['athletes'] ?? [] as $a ) {
                $id    = (int) ( $a['athlete']['id'] ?? 0 );
                $stats = $a['stats'] ?? [];
                $n     = min( count( $keys ), count( $stats ) );
                if ( ! $id || ! $n ) {
                    continue;
                }
                $v              = array_combine( array_slice( $keys, 0, $n ), array_slice( $stats, 0, $n ) );
                $players[ $id ] = array_merge( $players[ $id ] ?? [], statsight_ai_picks_box_stats( $sport, $cat, $v ) );
            }
        }
    }
    $zero = array_fill_keys( STATSIGHT_AI_PICKS_LIVE_STATS[ $sport ] ?? [], 0 );
    foreach ( $players as &$p ) {
        if ( 'nba' === $sport ) {
            $p['pra'] = ( $p['pts'] ?? 0 ) + ( $p['reb'] ?? 0 ) + ( $p['ast'] ?? 0 );
        } elseif ( 'nfl' === $sport ) {
            $p['td'] = ( $p['rush_td'] ?? 0 ) + ( $p['rec_td'] ?? 0 );
        } elseif ( 'mlb' === $sport && isset( $p['hits'] ) ) {
            $p['hrr'] = $p['hits'] + $p['runs'] + $p['rbi'];
        }
        // MLB batters and pitchers are separate groups, so only fill zeros within the group the player is in
        $p += 'mlb' === $sport ? [] : $zero;
    }
    unset( $p );
    return [
        'state'   => (string) ( $status['state'] ?? '' ),          // pre | in | post
        'detail'  => (string) ( $status['shortDetail'] ?? '' ),    // e.g. "Q3 6:12", "Halftime", "Final"
        'score'   => isset( $score['away'], $score['home'] ) && '' !== $score['away'] ? $score['away'] . ' – ' . $score['home'] : '',
        'players' => $players,
    ];
}

/** One ESPN box-score stat group ($cat: e.g. "passing", "batting") for one player, as engine market keys. */
function statsight_ai_picks_box_stats( string $sport, string $cat, array $v ): array {
    $n = fn( $k ) => (int) ( $v[ $k ] ?? 0 );
    if ( 'nba' === $sport ) {
        $made = explode( '-', (string) ( $v['threePointFieldGoalsMade-threePointFieldGoalsAttempted'] ?? '0-0' ) );
        return [ 'pts' => $n( 'points' ), 'reb' => $n( 'rebounds' ), 'ast' => $n( 'assists' ), 'fg3m' => (int) $made[0] ];
    }
    if ( 'nfl' === $sport ) {
        switch ( $cat ) {
            case 'passing':
                $ca = explode( '/', (string) ( $v['completions/passingAttempts'] ?? '0/0' ) );
                return [ 'pass_cmp' => (int) $ca[0], 'pass_att' => (int) ( $ca[1] ?? 0 ),
                         'pass_yds' => $n( 'passingYards' ), 'pass_td' => $n( 'passingTouchdowns' ) ];
            case 'rushing':
                return [ 'rush_att' => $n( 'rushingAttempts' ), 'rush_yds' => $n( 'rushingYards' ), 'rush_td' => $n( 'rushingTouchdowns' ) ];
            case 'receiving':
                return [ 'rec' => $n( 'receptions' ), 'rec_yds' => $n( 'receivingYards' ), 'rec_td' => $n( 'receivingTouchdowns' ) ];
        }
        return [];
    }
    if ( 'mlb' === $sport ) {
        if ( 'batting' === $cat ) {
            return [ 'hits' => $n( 'hits' ), 'runs' => $n( 'runs' ), 'rbi' => $n( 'RBIs' ), 'hr' => $n( 'homeRuns' ) ];
        }
        if ( 'pitching' === $cat ) {
            $ip = explode( '.', (string) ( $v['fullInnings.partInnings'] ?? '0' ) );
            return [ 'p_outs' => (int) $ip[0] * 3 + (int) ( $ip[1] ?? 0 ), 'p_h' => $n( 'hits' ),
                     'p_er' => $n( 'earnedRuns' ), 'p_k' => $n( 'strikeouts' ) ];
        }
    }
    return [];
}

const STATSIGHT_AI_PICKS_HALF_SPORTS = [ 'nba', 'nfl' ];   // sports the engine makes halftime picks for

/**
 * Cards for one kind ('pregame' or 'halftime'): locked games from the last 36 hours, plus games still waiting
 * (pregame: starting in the next 24 hours; halftime: started recently or later today, not at the half yet).
 */
function statsight_ai_picks_cards( string $sport, string $kind = 'pregame' ): array {
    global $wpdb;
    $t     = 'statsight_ask_table';
    $now   = gmdate( 'Y-m-d H:i:s' );
    $since = gmdate( 'Y-m-d H:i:s', time() - 36 * HOUR_IN_SECONDS );
    $rows  = $wpdb->get_results( $wpdb->prepare(
        'SELECT p.game_id, p.slot, p.locked_at, p.start_utc, p.player_id, p.market, p.line, p.side, p.bookmaker,
                p.price, p.model_prob, p.reason, p.actual, p.result, p.game_state, pl.name,
                COALESCE(s.home_team_id, g.home_team_id) home_id, COALESCE(s.away_team_id, g.away_team_id) away_id
         FROM ' . $t( 'ai_picks' ) . ' p
         LEFT JOIN ' . $t( 'players' ) . ' pl ON pl.player_id = p.player_id
         LEFT JOIN ' . $t( 'slate_games' ) . ' s ON s.game_id = p.game_id
         LEFT JOIN ' . $t( 'games' ) . ' g ON g.game_id = p.game_id
         WHERE p.sport = %s AND p.kind = %s AND p.start_utc >= %s
         ORDER BY p.start_utc, p.game_id, p.slot',
        $sport, $kind, $since
    ) ) ?: [];
    $teams = statsight_ai_picks_teams( $sport );
    $team  = fn( $id ) => $teams[ (int) $id ] ?? '';
    $games = [];
    foreach ( $rows as $r ) {
        $gid = (int) $r->game_id;
        if ( ! isset( $games[ $gid ] ) ) {
            $games[ $gid ] = [
                'game_id'   => $gid,
                'matchup'   => trim( $team( $r->away_id ) . ' at ' . $team( $r->home_id ) ),
                'start'     => statsight_ai_picks_time( $r->start_utc ),
                'start_utc' => $r->start_utc,
                'score'     => '',
                'started'   => strtotime( $r->start_utc . ' UTC' ) <= time(),
                'state'     => 'pre',
                'detail'    => '',
                'picks'     => [],
            ];
        }
        $games[ $gid ]['picks'][] = [
            'slot'   => (int) $r->slot,
            'player' => $r->name ?: 'Player ' . $r->player_id,
            'pid'    => (int) $r->player_id,
            'market' => statsight_ai_picks_market_label( $r->market ),
            'mkey'   => $r->market,
            'side'   => $r->side,
            'line'   => (float) $r->line,
            'odds'   => statsight_ask_american( (float) $r->price ),
            'book'   => $r->bookmaker,
            'prob'   => round( (float) $r->model_prob * 100 ),
            'reason' => $r->reason,
            'actual' => null === $r->actual ? null : (float) $r->actual,
            'result' => $r->result,
            'now'    => null,
            'half'   => 'halftime' === $kind ? ( json_decode( (string) $r->game_state, true )['cur'] ?? null ) : null,
        ];
    }

    // live tracking for games under way (graded results take over after the nightly settle)
    foreach ( $games as &$g ) {
        $open = array_filter( $g['picks'], fn( $p ) => null === $p['result'] );
        if ( ! $g['started'] || ! $open ) {
            $g['state'] = $open ? 'pre' : 'post';
            continue;
        }
        $box = statsight_ai_picks_espn_box( $sport, $g['game_id'] );
        if ( ! $box ) {
            $g['state'] = 'in';
            continue;
        }
        $g['state']  = $box['state'] ?: 'in';
        $g['detail'] = $box['detail'];
        $g['score']  = $box['score'];
        foreach ( $g['picks'] as &$p ) {
            if ( null === $p['result'] && isset( $box['players'][ $p['pid'] ][ $p['mkey'] ] ) ) {
                $p['now'] = $box['players'][ $p['pid'] ][ $p['mkey'] ];
            }
        }
        unset( $p );
    }
    unset( $g );

    // games that haven't locked yet: pregame in the next 24 hours; halftime also those under way (not past the half)
    $from    = 'halftime' === $kind ? gmdate( 'Y-m-d H:i:s', time() - 135 * MINUTE_IN_SECONDS ) : $now;
    $waiting = 'halftime' === $kind && ! in_array( $sport, STATSIGHT_AI_PICKS_HALF_SPORTS, true ) ? [] : ( $wpdb->get_results( $wpdb->prepare(
        'SELECT s.game_id, s.start_utc, s.home_team_id, s.away_team_id FROM ' . $t( 'slate_games' ) . ' s
         WHERE s.sport = %s AND s.start_utc > %s AND s.start_utc <= %s
           AND NOT EXISTS (SELECT 1 FROM ' . $t( 'ai_picks' ) . ' p WHERE p.game_id = s.game_id AND p.kind = %s)
         ORDER BY s.start_utc',
        $sport, $from, gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ), $kind
    ) ) ?: [] );
    $pending = array_map( fn( $w ) => [
        'game_id' => (int) $w->game_id,
        'matchup'   => trim( $team( $w->away_team_id ) . ' at ' . $team( $w->home_team_id ) ),
        'start'     => statsight_ai_picks_time( $w->start_utc ),
        'start_utc' => $w->start_utc,
        'started'   => strtotime( $w->start_utc . ' UTC' ) <= time(),
        'locks'     => statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s', strtotime( $w->start_utc . ' UTC' ) - HOUR_IN_SECONDS ) ),
    ], $waiting );

    $today = wp_date( 'l, F j', null, new DateTimeZone( 'America/New_York' ) );
    return [ 'day' => $today, 'games' => array_values( $games ), 'waiting' => $pending ];
}

const STATSIGHT_AI_PICKS_PER_PAGE = 10;

/** Record: totals per kind (pregame / halftime) and one page of graded picks, newest first. */
function statsight_ai_picks_record( string $sport, int $page = 1 ): array {
    global $wpdb;
    $t      = 'statsight_ask_table';
    $totals = [];
    foreach ( $wpdb->get_results( $wpdb->prepare(
        "SELECT kind, COUNT(*) total, SUM(result = 'win') w, SUM(result = 'loss') l, SUM(result IS NULL) pending
         FROM " . $t( 'ai_picks' ) . ' WHERE sport = %s GROUP BY kind',
        $sport
    ) ) ?: [] as $r ) {
        $totals[ $r->kind ] = [ 'total' => (int) $r->total, 'wins' => (int) $r->w, 'losses' => (int) $r->l, 'pending' => (int) $r->pending ];
    }
    $blank  = [ 'total' => 0, 'wins' => 0, 'losses' => 0, 'pending' => 0 ];
    $graded = (int) $wpdb->get_var( $wpdb->prepare(
        'SELECT COUNT(*) FROM ' . $t( 'ai_picks' ) . ' WHERE sport = %s AND result IS NOT NULL', $sport
    ) );
    $pages  = max( 1, (int) ceil( $graded / STATSIGHT_AI_PICKS_PER_PAGE ) );
    $page   = min( max( 1, $page ), $pages );
    $rows   = $wpdb->get_results( $wpdb->prepare(
        'SELECT p.game_date, p.kind, p.player_id, p.market, p.line, p.side, p.price, p.actual, p.result, pl.name,
                COALESCE(s.home_team_id, g.home_team_id) home_id, COALESCE(s.away_team_id, g.away_team_id) away_id
         FROM ' . $t( 'ai_picks' ) . ' p
         LEFT JOIN ' . $t( 'players' ) . ' pl ON pl.player_id = p.player_id
         LEFT JOIN ' . $t( 'slate_games' ) . ' s ON s.game_id = p.game_id
         LEFT JOIN ' . $t( 'games' ) . ' g ON g.game_id = p.game_id
         WHERE p.sport = %s AND p.result IS NOT NULL
         ORDER BY p.game_date DESC, p.start_utc DESC, p.game_id, p.kind, p.slot
         LIMIT %d OFFSET %d',
        $sport, STATSIGHT_AI_PICKS_PER_PAGE, ( $page - 1 ) * STATSIGHT_AI_PICKS_PER_PAGE
    ) ) ?: [];
    $teams = statsight_ai_picks_teams( $sport );
    $team  = fn( $id ) => $teams[ (int) $id ] ?? '';
    return [
        'totals' => [ 'pregame' => $totals['pregame'] ?? $blank, 'halftime' => $totals['halftime'] ?? $blank ],
        'page'   => $page,
        'pages'  => $pages,
        'rows'   => array_map( fn( $r ) => [
            'date'   => wp_date( 'M j', strtotime( $r->game_date . ' 12:00:00' ) ),
            'game'   => trim( $team( $r->away_id ) . ' at ' . $team( $r->home_id ) ),
            'player' => $r->name ?: 'Player ' . $r->player_id,
            'side'   => $r->side,
            'line'   => (float) $r->line,
            'market' => statsight_ai_picks_market_label( $r->market ),
            'odds'   => statsight_ask_american( (float) $r->price ),
            'kind'   => $r->kind,
            'actual' => null === $r->actual ? null : (float) $r->actual,
            'result' => $r->result,
        ], $rows ),
    ];
}

/** AJAX: cards or record for one sport. Read-only and public once published, so no nonce (the page may be cached). */
function statsight_ajax_ai_picks(): void {
    if ( ! statsight_ai_picks_visible() ) {
        wp_send_json_error( [ 'message' => 'AI Picks is not available yet.' ], 403 );
    }
    $sport = sanitize_key( wp_unslash( $_REQUEST['sport'] ?? 'nba' ) );
    $sport = isset( STATSIGHT_AI_PICKS_SPORTS[ $sport ] ) ? $sport : 'nba';
    $view  = in_array( $_REQUEST['view'] ?? '', [ 'record', 'halftime' ], true ) ? $_REQUEST['view'] : 'pregame';
    if ( ! statsight_ai_picks_ready() ) {
        wp_send_json_success( [ 'ready' => false ] );
    }
    $page = max( 1, (int) ( $_REQUEST['page'] ?? 1 ) );
    $key  = 'record' === $view ? "statsight_aip_record_{$sport}_{$page}" : "statsight_aip_{$view}_{$sport}";
    $data = get_transient( $key );
    if ( false === $data ) {
        $data = 'record' === $view ? statsight_ai_picks_record( $sport, $page ) : statsight_ai_picks_cards( $sport, $view );
        set_transient( $key, $data, 'record' === $view ? 10 * MINUTE_IN_SECONDS : 30 );
    }
    wp_send_json_success( [ 'ready' => true ] + $data );
}
add_action( 'wp_ajax_statsight_ai_picks', 'statsight_ajax_ai_picks' );
add_action( 'wp_ajax_nopriv_statsight_ai_picks', 'statsight_ajax_ai_picks' );
