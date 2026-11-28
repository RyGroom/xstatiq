<?php
/**
 * Props → Sharp Moves: props whose main line moved across several books, which books moved (and when), and which
 * haven't yet — the actionable bet. Moves are measured from the first stable line (posted at 2+ books), not a
 * placeholder opener.
 *
 * A book's "main line" is the line it prices closest to 50/50 (some books quote whole ladders in the main market).
 * Pass 1 (aggregate SQL over odds history) finds props whose opening consensus differs from the current consensus;
 * pass 2 replays each candidate's history to time every book's move. Injury notes from the engine's injuries table
 * that first appeared around the move are attached as news.
 */

defined( 'ABSPATH' ) || exit;

const STATSIGHT_SM_ENGINE_SPORT = [ 'americanfootball_nfl' => 'nfl', 'basketball_nba' => 'nba', 'baseball_mlb' => 'mlb' ];
/** Teammate injuries worth flagging: positions whose absence moves a teammate's props. */
const STATSIGHT_SM_SKILL = [ 'nfl' => [ 'QB', 'RB', 'WR', 'TE', 'FB' ], 'nba' => null, 'mlb' => [] ];

function statsight_sm_ip( int $o ): float {
    return $o < 0 ? -$o / ( -$o + 100 ) : 100 / ( $o + 100 );
}

/** The line a book prices closest to 50/50, from line => [ over, under ]. Null without two-sided prices. */
function statsight_sm_main( array $lines ): ?string {
    $best = null;
    $score = 9;
    foreach ( $lines as $line => $p ) {
        if ( ! isset( $p[0], $p[1] ) || $p[0] === null || $p[1] === null || abs( (int) $p[0] ) < 100 || abs( (int) $p[1] ) < 100 ) continue;
        $o = statsight_sm_ip( (int) $p[0] );
        $u = statsight_sm_ip( (int) $p[1] );
        $s = abs( $o / ( $o + $u ) - 0.5 );
        if ( $s < $score ) { $score = $s; $best = (string) $line; }
    }
    return $best;
}

/** Most common value (2+ books needed when $min2); ties go to the median of the tied values. */
function statsight_sm_mode( array $vals, bool $min2 = false ): ?string {
    if ( ! $vals ) return null;
    $c = array_count_values( array_map( 'strval', $vals ) );
    $top = max( $c );
    if ( $min2 && $top < 2 ) return null;
    $tied = array_keys( array_filter( $c, fn( $n ) => $n === $top ) );
    usort( $tied, fn( $a, $b ) => (float) $a <=> (float) $b );
    return (string) $tied[ intdiv( count( $tied ) - 1, 2 ) ];
}

function statsight_sm_median( array $v ): ?int {
    $v = array_values( array_filter( $v, fn( $x ) => $x !== null ) );
    if ( ! $v ) return null;
    sort( $v );
    return (int) $v[ intdiv( count( $v ) - 1, 2 ) ];
}

/**
 * All current sharp moves for a sport (moves whose last book moved within 24 hours). Cached 3 minutes.
 *
 * @return array{moves: array, checked: int}
 */
function statsight_sharp_moves( string $sport ): array {
    $key = 'statsight_sm_' . $sport;
    $c   = get_transient( $key );
    if ( is_array( $c ) ) return $c;

    global $wpdb;
    $h      = $wpdb->prefix . 'statsight_odds_history';
    $now    = time();
    $events = [];
    $cache  = get_transient( 'statsight_events_' . $sport ) ?: statsight_get_events_for_sport( $sport );
    foreach ( $cache['days'] ?? [] as $day ) {
        foreach ( $day['events'] ?? [] as $e ) {
            $start = strtotime( $e['commence_time'] ?? '' );
            if ( ! empty( $e['id'] ) && $start && $start > $now ) $events[ $e['id'] ] = $e;   // pregame only: live lines move with the game
        }
    }
    $out = [ 'moves' => [], 'checked' => $now ];
    if ( ! $events ) { set_transient( $key, $out, 3 * MINUTE_IN_SECONDS ); return $out; }

    $in    = implode( ',', array_map( fn( $id ) => "'" . esc_sql( $id ) . "'", array_keys( $events ) ) );
    $since = gmdate( 'Y-m-d H:i:s', $now - 48 * HOUR_IN_SECONDS );
    $wpdb->query( 'SET SESSION group_concat_max_len = 1000000' );
    // Pass 1: each book's first price at each line in the window.
    $runs = $wpdb->get_results( $wpdb->prepare(
        "SELECT event_id, market_key, player, book_key, line, MIN(recorded_at) f,
                SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(over_odds, 'x') ORDER BY recorded_at, id), ',', 1) o0,
                SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(under_odds, 'x') ORDER BY recorded_at, id), ',', 1) u0
         FROM {$h} WHERE event_id IN ({$in}) AND market_key NOT LIKE %s AND recorded_at >= %s
         GROUP BY event_id, market_key, player, book_key, line",
        '%\\_alternate', $since
    ), ARRAY_A ) ?: [];

    $props = [];
    foreach ( $runs as $r ) {
        $props[ $r['event_id'] . '|' . $r['market_key'] . '|' . $r['player'] ][ $r['book_key'] ][] = $r;
    }
    unset( $runs );

    $payloads   = [];
    $labels     = statsight_market_labels();
    $candidates = [];
    foreach ( $props as $pk => $books ) {
        [ $event, $market, $player ] = explode( '|', $pk, 3 );
        $payloads[ $event ] ??= get_transient( 'statsight_props2_' . $event ) ?: null;
        $now_lines = $payloads[ $event ]['props'][ $market ][ $player ] ?? null;
        if ( ! $now_lines ) continue;

        // Opening main line per book: its first snapshot in the window.
        $opens = [];
        foreach ( $books as $bk => $rows ) {
            $first = min( array_column( $rows, 'f' ) );
            $snap  = [];
            foreach ( $rows as $r ) {
                if ( strtotime( $r['f'] ) - strtotime( $first ) > 120 ) continue;
                $snap[ $r['line'] ] = [ $r['o0'] === 'x' ? null : (int) $r['o0'], $r['u0'] === 'x' ? null : (int) $r['u0'] ];
            }
            $m = statsight_sm_main( $snap );
            if ( $m !== null ) $opens[ $bk ] = [ $m, $snap[ $m ] ];
        }
        // Current main line per book, from the live props cache.
        $cur = [];
        $by_book = [];
        foreach ( $now_lines as $line => $bks ) {
            foreach ( (array) $bks as $bk => $o ) $by_book[ $bk ][ $line ] = [ $o['over'] ?? null, $o['under'] ?? null ];
        }
        foreach ( $by_book as $bk => $lines ) {
            $m = statsight_sm_main( $lines );
            if ( $m !== null ) $cur[ $bk ] = [ $m, $lines[ $m ] ];
            // A book with no history in the window hasn't changed: its open is its current line.
            if ( $m !== null && ! isset( $opens[ $bk ] ) && ! isset( $books[ $bk ] ) ) $opens[ $bk ] = [ $m, $lines[ $m ] ];
        }
        $open_line = statsight_sm_mode( array_column( $opens, 0 ), true );
        $cur_line  = statsight_sm_mode( array_column( $cur, 0 ), true );
        if ( $open_line === null || $cur_line === null || (float) $open_line < 1 ) continue;
        $delta = (float) $cur_line - (float) $open_line;
        if ( abs( $delta ) < 0.5 ) continue;
        $pct = abs( $delta ) / (float) $open_line * 100;
        if ( $pct < 3 ) continue;
        $candidates[] = compact( 'event', 'market', 'player', 'opens', 'cur', 'open_line', 'cur_line', 'delta', 'pct' );
    }
    usort( $candidates, fn( $a, $b ) => $b['pct'] <=> $a['pct'] );
    $candidates = array_slice( $candidates, 0, 150 );

    // Pass 2: replay each candidate to time every book's move and draw the consensus line.
    $news = statsight_sm_news_index( $sport );
    foreach ( $candidates as $cand ) {
        $up    = $cand['delta'] > 0;
        $side  = $up ? 0 : 1;   // over / under index
        $curL  = (float) $cand['cur_line'];
        $openL = (float) $cand['open_line'];
        $reached = fn( $m ) => $up ? (float) $m >= $curL : (float) $m <= $curL;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT book_key, line, over_odds, under_odds, recorded_at FROM {$h}
             WHERE event_id = %s AND market_key = %s AND player = %s AND recorded_at >= %s ORDER BY recorded_at, id",
            $cand['event'], $cand['market'], $cand['player'], $since
        ), ARRAY_A ) ?: [];
        $state = [];
        $mains = [];   // book => [ [t, main], … ]
        $touched = [];
        $flush = function ( int $t ) use ( &$state, &$mains, &$touched ) {
            foreach ( array_keys( $touched ) as $bk ) {
                $m = statsight_sm_main( $state[ $bk ] );
                $last = ! empty( $mains[ $bk ] ) ? end( $mains[ $bk ] )[1] : null;
                if ( $m !== null && $m !== $last ) $mains[ $bk ][] = [ $t, $m ];
            }
            $touched = [];
        };
        $tprev = null;
        foreach ( $rows as $r ) {
            $t = strtotime( $r['recorded_at'] . ' UTC' );   // stored in UTC
            if ( $tprev !== null && $t !== $tprev ) $flush( $tprev );
            $tprev = $t;
            $state[ $r['book_key'] ][ $r['line'] ] = [ $r['over_odds'] !== null ? (int) $r['over_odds'] : null, $r['under_odds'] !== null ? (int) $r['under_odds'] : null ];
            $touched[ $r['book_key'] ] = true;
        }
        if ( $tprev !== null ) $flush( $tprev );

        $moved = [];
        $pending = [];
        $fetched = (int) ( $payloads[ $cand['event'] ]['fetched_at'] ?? 0 );   // when we last confirmed these prices
        foreach ( $cand['cur'] as $bk => [ $m, $prices ] ) {
            if ( $reached( $m ) ) {
                // When it moved: the start of its latest stretch at or past the current line.
                $at = null;
                foreach ( $mains[ $bk ] ?? [] as [ $t, $mm ] ) {
                    if ( $reached( $mm ) ) { $at ??= $t; } else { $at = null; }
                }
                $moved[ $bk ] = $at;
            } else {
                // Still behind: at the opener or part-way. A line past the opener is an outlier, not a laggard.
                $lv = (float) $m;
                if ( $up ? $lv < $openL : $lv > $openL ) continue;
                $price = $prices[ $side ];
                if ( $price === null ) continue;
                $pending[] = [ 'bk' => $bk, 'line' => $m, 'price' => (int) $price, 'seen' => $fetched ? max( 0, $now - $fetched ) : null ];
            }
        }
        $timed = array_filter( $moved );
        if ( count( $moved ) < 2 || ! $timed ) continue;
        $first = min( $timed );
        $last  = max( $timed );
        if ( $now - $last > DAY_IN_SECONDS ) continue;
        asort( $timed );
        $span = (int) round( ( $last - $first ) / 60 );

        $j0 = statsight_sm_median( array_map( fn( $o ) => (float) $o[0] === $openL ? ( $o[1][ $side ] ?? null ) : null, $cand['opens'] ) );
        $j1 = statsight_sm_median( array_map( fn( $c ) => (float) $c[0] === $curL ? ( $c[1][ $side ] ?? null ) : null, $cand['cur'] ) );
        $confirm = $j0 !== null && $j1 !== null && statsight_sm_ip( $j1 ) > statsight_sm_ip( $j0 );
        $n = count( $moved );
        $steam  = $n >= 5 && $span <= 15 && $confirm;
        $strong = $n >= 4 || $cand['pct'] >= 8;
        $level  = $steam ? 3 : ( $strong ? 2 : 1 );
        if ( ! $confirm ) $level = max( 1, $level - 1 );

        // Best book still behind: the most favourable line for the moved side, then the best price.
        usort( $pending, fn( $a, $b ) => ( $up ? (float) $a['line'] <=> (float) $b['line'] : (float) $b['line'] <=> (float) $a['line'] )
            ?: ( statsight_sm_ip( $a['price'] ) <=> statsight_sm_ip( $b['price'] ) ) );

        // Consensus main line, hourly over the last 24 hours.
        $chart = [];
        for ( $i = 0; $i < 24; $i++ ) {
            $t = $now - ( 23 - $i ) * HOUR_IN_SECONDS;
            $at = [];
            foreach ( $mains as $bk => $hist ) {
                $mm = null;
                foreach ( $hist as [ $ht, $hv ] ) { if ( $ht <= $t ) $mm = $hv; else break; }
                if ( $mm !== null ) $at[] = $mm;
            }
            $chart[] = count( $at ) >= 2 ? (float) statsight_sm_mode( $at ) : null;
        }

        $ev = $events[ $cand['event'] ];
        $out['moves'][] = [
            'key' => md5( $cand['event'] . $cand['market'] . $cand['player'] ),
            'event' => $cand['event'], 'player' => $cand['player'], 'market' => $cand['market'],
            'label' => $labels[ $cand['market'] ] ?? $cand['market'],
            'matchup' => ( $ev['away_team'] ?? '' ) . ' @ ' . ( $ev['home_team'] ?? '' ), 'start' => $ev['commence_time'] ?? '',
            'open' => $openL, 'cur' => $curL, 'up' => $up, 'pct' => round( $cand['pct'], 1 ),
            'j0' => $j0, 'j1' => $j1, 'confirm' => $confirm,
            'moved' => $n, 'total' => count( $cand['cur'] ), 'span' => $span, 'first' => $first, 'last' => $last,
            'level' => $level, 'steam' => $steam,
            'movedList' => array_map( fn( $bk, $t ) => [ 'bk' => $bk, 'at' => $t ], array_keys( $timed ), array_values( $timed ) ),
            'pending' => $pending, 'chart' => $chart,
            'news' => statsight_sm_news_for( $news, $cand['player'], $first, $last ),
        ];
    }
    set_transient( $key, $out, 3 * MINUTE_IN_SECONDS );
    return $out;
}

/**
 * The engine's injury notes for a sport from the last 3 days, by when each note first appeared, with each
 * player's name, team and position. Empty for sports the engine doesn't cover.
 */
function statsight_sm_news_index( string $sport ): array {
    $es = STATSIGHT_SM_ENGINE_SPORT[ $sport ] ?? null;
    if ( ! $es || ! function_exists( 'statsight_ask_table' ) ) return [];
    global $wpdb;
    $inj = statsight_ask_table( 'injuries' );
    $pl  = statsight_ask_table( 'players' );
    $suppress = $wpdb->suppress_errors( true );
    $notes = $wpdb->get_results( $wpdb->prepare(
        "SELECT i.player_id, i.team_id, i.status, i.comment, MIN(i.fetched_at) first_seen, p.name, p.position
         FROM {$inj} i JOIN {$pl} p ON p.player_id = i.player_id
         WHERE i.sport = %s AND i.fetched_at >= %s AND i.status <> 'Active'
         GROUP BY i.player_id, i.team_id, i.status, i.comment, p.name, p.position",
        $es, gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS )
    ), ARRAY_A ) ?: [];
    // Every rostered player's team (the feed lists whole rosters, Active included).
    $teams = $wpdb->get_results( $wpdb->prepare(
        "SELECT p.name, i.team_id FROM {$inj} i JOIN {$pl} p ON p.player_id = i.player_id
         WHERE i.sport = %s AND i.fetched_at = (SELECT MAX(fetched_at) FROM {$inj} WHERE sport = %s)",
        $es, $es
    ), ARRAY_A ) ?: [];
    $wpdb->suppress_errors( $suppress );
    $team_of = [];
    foreach ( $teams as $t ) $team_of[ statsight_normalize_name( $t['name'] ) ] = (int) $t['team_id'];
    return [ 'sport' => $es, 'notes' => $notes, 'team_of' => $team_of ];
}

/** The most relevant injury note around a move: the player's own, else a key teammate ruled out or doubtful. */
function statsight_sm_news_for( array $idx, string $player, int $first, int $last ): ?array {
    if ( ! $idx || ! $idx['notes'] ) return null;
    $me   = statsight_normalize_name( $player );
    $team = $idx['team_of'][ $me ] ?? null;
    $from = $first - 3 * HOUR_IN_SECONDS;   // the feed refreshes every couple of hours
    $to   = $last + 30 * MINUTE_IN_SECONDS;
    $skill = STATSIGHT_SM_SKILL[ $idx['sport'] ] ?? [];
    $own = null;
    $mate = null;
    foreach ( $idx['notes'] as $n ) {
        $t = strtotime( $n['first_seen'] . ' UTC' );
        if ( $t < $from || $t > $to ) continue;
        if ( statsight_normalize_name( $n['name'] ) === $me ) {
            if ( ! $own || $t > $own['t'] ) $own = [ 't' => $t, 'n' => $n ];
        } elseif ( $team && (int) $n['team_id'] === $team && in_array( $n['status'], [ 'Out', 'Doubtful', 'Injured Reserve' ], true )
            && ( $skill === null || in_array( $n['position'], $skill, true ) ) ) {
            if ( ! $mate || $t > $mate['t'] ) $mate = [ 't' => $t, 'n' => $n ];
        }
    }
    $pick = $own ?: $mate;
    if ( ! $pick ) return null;
    $n = $pick['n'];
    $text = trim( preg_replace( '/\s+/', ' ', (string) $n['comment'] ) );
    if ( mb_strlen( $text ) > 180 ) $text = mb_substr( $text, 0, 177 ) . '…';
    return [ 'who' => $own ? 'player' : 'teammate', 'name' => $n['name'], 'status' => $n['status'], 'text' => $text, 'at' => (int) $pick['t'] ];
}

function statsight_ajax_get_sharp_moves(): void {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'sharp' );
    $sport = sanitize_key( $_GET['sport'] ?? '' );
    if ( ! $sport ) wp_send_json_error( [ 'message' => 'Missing sport.' ], 400 );
    $data = statsight_sharp_moves( $sport );
    $data['now'] = time();
    wp_send_json_success( $data );
}
add_action( 'wp_ajax_statsight_get_sharp_moves', 'statsight_ajax_get_sharp_moves' );
