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
const STATSIGHT_AI_PICKS_LIVE       = [ 'nba' => 'basketball/nba' ];   // sports with live leg tracking so far
const STATSIGHT_AI_PICKS_MIN_RECORD = 50;     // graded legs before a hit rate is shown as a percentage
const STATSIGHT_AI_PICKS_MARKETS    = [ 'pts' => 'pts', 'reb' => 'reb', 'ast' => 'ast', 'fg3m' => '3PM', 'pra' => 'PRA' ];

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
        $st   = $team['statistics'][0] ?? [];
        $keys = $st['keys'] ?? [];
        foreach ( $st['athletes'] ?? [] as $a ) {
            $id = (int) ( $a['athlete']['id'] ?? 0 );
            if ( ! $id ) {
                continue;
            }
            $v    = array_combine( array_slice( $keys, 0, count( $a['stats'] ?? [] ) ), $a['stats'] ?? [] ) ?: [];
            $made = explode( '-', (string) ( $v['threePointFieldGoalsMade-threePointFieldGoalsAttempted'] ?? '0-0' ) );
            $players[ $id ] = [
                'pts'  => (int) ( $v['points'] ?? 0 ),
                'reb'  => (int) ( $v['rebounds'] ?? 0 ),
                'ast'  => (int) ( $v['assists'] ?? 0 ),
                'fg3m' => (int) ( $made[0] ?? 0 ),
            ];
            $players[ $id ]['pra'] = $players[ $id ]['pts'] + $players[ $id ]['reb'] + $players[ $id ]['ast'];
        }
    }
    return [
        'state'   => (string) ( $status['state'] ?? '' ),          // pre | in | post
        'detail'  => (string) ( $status['shortDetail'] ?? '' ),    // e.g. "Q3 6:12", "Halftime", "Final"
        'score'   => isset( $score['away'], $score['home'] ) && '' !== $score['away'] ? $score['away'] . ' – ' . $score['home'] : '',
        'players' => $players,
    ];
}

/** Pregame cards: today's and yesterday's locked games, plus games still waiting to lock in the next 24 hours. */
function statsight_ai_picks_cards( string $sport ): array {
    global $wpdb;
    $t     = 'statsight_ask_table';
    $now   = gmdate( 'Y-m-d H:i:s' );
    $since = gmdate( 'Y-m-d H:i:s', time() - 36 * HOUR_IN_SECONDS );
    $rows  = $wpdb->get_results( $wpdb->prepare(
        'SELECT p.game_id, p.slot, p.locked_at, p.start_utc, p.player_id, p.market, p.line, p.side, p.bookmaker,
                p.price, p.model_prob, p.reason, p.actual, p.result, pl.name,
                COALESCE(s.home_team_id, g.home_team_id) home_id, COALESCE(s.away_team_id, g.away_team_id) away_id
         FROM ' . $t( 'ai_picks' ) . ' p
         LEFT JOIN ' . $t( 'players' ) . ' pl ON pl.player_id = p.player_id
         LEFT JOIN ' . $t( 'slate_games' ) . ' s ON s.game_id = p.game_id
         LEFT JOIN ' . $t( 'games' ) . ' g ON g.game_id = p.game_id
         WHERE p.sport = %s AND p.kind = %s AND p.start_utc >= %s
         ORDER BY p.start_utc, p.game_id, p.slot',
        $sport, 'pregame', $since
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

    // games inside the next 24 hours that haven't locked yet
    $waiting = $wpdb->get_results( $wpdb->prepare(
        'SELECT s.game_id, s.start_utc, s.home_team_id, s.away_team_id FROM ' . $t( 'slate_games' ) . ' s
         WHERE s.sport = %s AND s.start_utc > %s AND s.start_utc <= %s
           AND NOT EXISTS (SELECT 1 FROM ' . $t( 'ai_picks' ) . " p WHERE p.game_id = s.game_id AND p.kind = 'pregame')
         ORDER BY s.start_utc",
        $sport, $now, gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS )
    ) ) ?: [];
    $pending = array_map( fn( $w ) => [
        'game_id' => (int) $w->game_id,
        'matchup'   => trim( $team( $w->away_team_id ) . ' at ' . $team( $w->home_team_id ) ),
        'start'     => statsight_ai_picks_time( $w->start_utc ),
        'start_utc' => $w->start_utc,
        'locks'     => statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s', strtotime( $w->start_utc . ' UTC' ) - HOUR_IN_SECONDS ) ),
    ], $waiting );

    $today = wp_date( 'l, F j', null, new DateTimeZone( 'America/New_York' ) );
    return [ 'day' => $today, 'games' => array_values( $games ), 'waiting' => $pending ];
}

/** Hit rate, break-even rate, ROI and perfect cards per window, plus calibration over everything graded. */
function statsight_ai_picks_record( string $sport ): array {
    global $wpdb;
    $t       = statsight_ask_table( 'ai_picks' );
    $windows = [ '7d' => 7, '30d' => 30, 'season' => 400 ];
    $out     = [ 'min' => STATSIGHT_AI_PICKS_MIN_RECORD, 'windows' => [] ];
    foreach ( $windows as $label => $days ) {
        $since = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS, new DateTimeZone( 'America/New_York' ) );
        $legs  = $wpdb->get_results( $wpdb->prepare(
            "SELECT kind, SUM(result = 'win') w, SUM(result = 'loss') l, SUM(result = 'push') pu, SUM(result = 'void') v,
                    AVG(CASE WHEN result IN ('win','loss') THEN 1 / price END) breakeven,
                    AVG(CASE WHEN result = 'win' THEN price - 1 WHEN result = 'loss' THEN -1 END) roi
             FROM $t WHERE sport = %s AND result IS NOT NULL AND game_date >= %s GROUP BY kind",
            $sport, $since
        ), OBJECT_K ) ?: [];
        $cards = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) cards, COALESCE(SUM(l = 0), 0) perfect FROM (
                 SELECT game_id, SUM(result = 'win') w, SUM(result = 'loss') l, SUM(result IS NULL) o
                 FROM $t WHERE sport = %s AND kind = 'pregame' AND game_date >= %s GROUP BY game_id
                 HAVING o = 0 AND w + l > 0) x",
            $sport, $since
        ) );
        $win = [];
        foreach ( [ 'pregame', 'halftime' ] as $kind ) {
            $r      = $legs[ $kind ] ?? null;
            $graded = $r ? (int) $r->w + (int) $r->l : 0;
            $win[ $kind ] = [
                'wins'      => $r ? (int) $r->w : 0,
                'losses'    => $r ? (int) $r->l : 0,
                'pushes'    => $r ? (int) $r->pu : 0,
                'voids'     => $r ? (int) $r->v : 0,
                'graded'    => $graded,
                'hit'       => $graded ? round( 100 * (int) $r->w / $graded, 1 ) : null,
                'breakeven' => $graded ? round( 100 * (float) $r->breakeven, 1 ) : null,
                'roi'       => $graded ? round( 100 * (float) $r->roi, 1 ) : null,
                'units'     => $graded ? round( $graded * (float) $r->roi, 1 ) : null,
            ];
        }
        $win['cards'] = [ 'graded' => (int) ( $cards->cards ?? 0 ), 'perfect' => (int) ( $cards->perfect ?? 0 ) ];
        $out['windows'][ $label ] = $win;
    }
    $out['calibration'] = array_map( fn( $c ) => [
        'bucket' => (int) $c->bucket,
        'n'      => (int) $c->n,
        'model'  => round( 100 * (float) $c->model, 1 ),
        'hit'    => round( 100 * (float) $c->hit, 1 ),
    ], $wpdb->get_results( $wpdb->prepare(
        "SELECT LEAST(FLOOR(model_prob * 20) * 5, 95) bucket, COUNT(*) n, AVG(model_prob) model, AVG(result = 'win') hit
         FROM $t WHERE sport = %s AND kind = 'pregame' AND result IN ('win','loss') GROUP BY bucket ORDER BY bucket",
        $sport
    ) ) ?: [] );
    return $out;
}

/** AJAX: cards or record for one sport. Read-only and public once published, so no nonce (the page may be cached). */
function statsight_ajax_ai_picks(): void {
    if ( ! statsight_ai_picks_visible() ) {
        wp_send_json_error( [ 'message' => 'AI Picks is not available yet.' ], 403 );
    }
    $sport = sanitize_key( wp_unslash( $_REQUEST['sport'] ?? 'nba' ) );
    $sport = isset( STATSIGHT_AI_PICKS_SPORTS[ $sport ] ) ? $sport : 'nba';
    $view  = ( $_REQUEST['view'] ?? '' ) === 'record' ? 'record' : 'pregame';
    if ( ! statsight_ai_picks_ready() ) {
        wp_send_json_success( [ 'ready' => false ] );
    }
    $key  = "statsight_aip_{$view}_{$sport}";
    $data = get_transient( $key );
    if ( false === $data ) {
        $data = 'record' === $view ? statsight_ai_picks_record( $sport ) : statsight_ai_picks_cards( $sport );
        set_transient( $key, $data, 'record' === $view ? 10 * MINUTE_IN_SECONDS : 30 );
    }
    wp_send_json_success( [ 'ready' => true ] + $data );
}
add_action( 'wp_ajax_statsight_ai_picks', 'statsight_ajax_ai_picks' );
add_action( 'wp_ajax_nopriv_statsight_ai_picks', 'statsight_ajax_ai_picks' );
