<?php
/**
 * Props → Arbitrage (Sharp): server pieces the page needs beyond the odds themselves.
 *
 *  - statsight_arb_ages: how long each arb has existed ("Found 18m"), from odds history. History records price
 *    changes only, so an arb has stood since the later of its two prices was posted.
 *  - statsight_arb_progress: the user's arbs with one leg placed (the hedge tray), kept per user so they survive
 *    devices and reloads.
 *  - statsight_arb_alert: the page's "Alert me" switch, stored as an `arbitrage` notification rule (the same rules
 *    the Account page manages) and sent by the notifications cron.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minutes each price has stood, for a set of props in one event: [ key => [ 'over' => min|null, 'under' => min|null ] ]
 * per book. $wanted: list of [ player, market (base), line, book, over_now, under_now ].
 */
function statsight_price_ages( string $event_id, array $wanted ): array {
    global $wpdb;
    if ( ! $wanted ) return [];
    $players = array_values( array_unique( array_column( $wanted, 0 ) ) );
    $table   = $wpdb->prefix . 'statsight_odds_history';
    $hist    = $wpdb->get_results( $wpdb->prepare(
        "SELECT market_key, player, line, book_key, over_odds, under_odds, recorded_at FROM {$table}
          WHERE event_id = %s AND player IN (" . implode( ',', array_fill( 0, count( $players ), '%s' ) ) . ')
          ORDER BY recorded_at DESC',
        $event_id, ...$players
    ), ARRAY_A ) ?: [];

    $norm = fn( $l ) => ( $l === 'yn' || (string) $l === '0.5' ) ? 'yn' : ( is_numeric( $l ) ? number_format( (float) $l, 1, '.', '' ) : (string) $l );
    $runs = [];
    foreach ( $hist as $h ) {
        $runs[ $h['player'] . '|' . preg_replace( '/_alternate$/', '', $h['market_key'] ) . '|' . $norm( $h['line'] ) . '|' . $h['book_key'] ][] = $h;
    }
    $now = time();
    $age = function ( array $list, string $col, $current ) use ( $now ): ?int {
        if ( $current === null || ! $list || $list[0][ $col ] === null || (int) $list[0][ $col ] !== (int) $current ) return null;
        $since = null;
        foreach ( $list as $h ) {
            if ( $h[ $col ] === null || (int) $h[ $col ] !== (int) $current ) break;
            $since = $h['recorded_at'];
        }
        return $since ? max( 0, (int) round( ( $now - strtotime( $since . ' UTC' ) ) / 60 ) ) : null;
    };

    $out = [];
    foreach ( $wanted as $i => [ $player, $market, $line, $book, $over, $under ] ) {
        $list      = $runs[ $player . '|' . $market . '|' . $norm( $line ) . '|' . $book ] ?? [];
        $out[ $i ] = [ 'over' => $age( $list, 'over_odds', $over ), 'under' => $age( $list, 'under_odds', $under ) ];
    }
    return $out;
}

/**
 * POST arbs (JSON, up to 400): [ { e: event, m: market, p: player, l: line, ob, oo, ub, uo } ].
 * Returns [ minutes|null, … ] in the same order: how long ago the arb appeared (the newer of its two prices).
 */
add_action( 'wp_ajax_statsight_arb_ages', 'statsight_ajax_arb_ages' );
function statsight_ajax_arb_ages(): void {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'sharp' );
    $arbs = json_decode( wp_unslash( $_POST['arbs'] ?? '[]' ), true );
    if ( ! is_array( $arbs ) ) wp_send_json_error( [ 'message' => 'Bad request.' ], 400 );
    $arbs = array_slice( $arbs, 0, 400 );

    $by_event = [];
    foreach ( $arbs as $i => $a ) {
        $event = sanitize_key( $a['e'] ?? '' );
        if ( ! $event ) continue;
        $m = preg_replace( '/_alternate$/', '', sanitize_key( $a['m'] ?? '' ) );
        $p = sanitize_text_field( (string) ( $a['p'] ?? '' ) );
        $l = sanitize_text_field( (string) ( $a['l'] ?? '' ) );
        $by_event[ $event ][ $i . 'o' ] = [ $p, $m, $l, sanitize_key( $a['ob'] ?? '' ), (int) ( $a['oo'] ?? 0 ), null ];
        $by_event[ $event ][ $i . 'u' ] = [ $p, $m, $l, sanitize_key( $a['ub'] ?? '' ), null, (int) ( $a['uo'] ?? 0 ) ];
    }

    $ages = array_fill( 0, count( $arbs ), null );
    foreach ( $by_event as $event => $wanted ) {
        $got = statsight_price_ages( $event, $wanted );
        foreach ( $wanted as $k => $_ ) {
            $i = (int) $k;
            if ( ! isset( $got[ $i . 'o' ], $got[ $i . 'u' ] ) ) continue;
            $o = $got[ $i . 'o' ]['over'];
            $u = $got[ $i . 'u' ]['under'];
            if ( $o !== null && $u !== null ) $ages[ $i ] = min( $o, $u );
        }
    }
    wp_send_json_success( $ages );
}

/**
 * The user's arbs in progress (one leg placed). GET returns the map; POST `progress` (JSON) replaces it.
 * Entries older than 3 days are dropped.
 */
add_action( 'wp_ajax_statsight_arb_progress', 'statsight_ajax_arb_progress' );
function statsight_ajax_arb_progress(): void {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'sharp' );
    $user_id = get_current_user_id();

    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        $in  = json_decode( wp_unslash( $_POST['progress'] ?? '{}' ), true );
        $out = [];
        foreach ( is_array( $in ) ? array_slice( $in, 0, 100, true ) : [] as $key => $p ) {
            if ( ! is_array( $p ) || ( (int) ( $p['t'] ?? 0 ) ) < time() - 3 * DAY_IN_SECONDS ) continue;
            $out[ substr( sanitize_text_field( (string) $key ), 0, 200 ) ] = [
                'placed'  => ( (int) ( $p['placed'] ?? 0 ) ) === 1 ? 1 : 0,
                'done'    => ! empty( $p['done'] ),
                'odds'    => array_map( 'intval', array_slice( (array) ( $p['odds'] ?? [] ), 0, 2 ) ),
                'books'   => array_map( 'sanitize_key', array_slice( (array) ( $p['books'] ?? [] ), 0, 2 ) ),
                'stakes'  => array_map( fn( $v ) => round( (float) $v, 2 ), array_slice( (array) ( $p['stakes'] ?? [] ), 0, 2 ) ),
                'sport'   => sanitize_key( $p['sport'] ?? '' ),
                'event'   => sanitize_key( $p['event'] ?? '' ),
                'market'  => sanitize_key( $p['market'] ?? '' ),
                'label'   => sanitize_text_field( (string) ( $p['label'] ?? '' ) ),
                'player'  => sanitize_text_field( (string) ( $p['player'] ?? '' ) ),
                'line'    => sanitize_text_field( (string) ( $p['line'] ?? '' ) ),
                'matchup' => sanitize_text_field( (string) ( $p['matchup'] ?? '' ) ),
                'when'    => sanitize_text_field( (string) ( $p['when'] ?? '' ) ),
                't'       => (int) ( $p['t'] ?? time() ),
            ];
        }
        update_user_meta( $user_id, 'statsight_arb_progress', wp_json_encode( $out ) );
        wp_send_json_success( $out );
    }
    $raw = json_decode( (string) get_user_meta( $user_id, 'statsight_arb_progress', true ), true );
    wp_send_json_success( is_array( $raw ) ? array_filter( $raw, fn( $p ) => ( $p['t'] ?? 0 ) >= time() - 3 * DAY_IN_SECONDS ) : new stdClass() );
}

/**
 * "Alert me" on the Arbitrage page: one `arbitrage` notification rule (id arb_page) for every sport and the user's
 * books. op=get | set (min: 1–3 %, channel: push|email|both) | off.
 */
add_action( 'wp_ajax_statsight_arb_alert', 'statsight_ajax_arb_alert' );
function statsight_ajax_arb_alert(): void {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'sharp' );
    global $wpdb;
    $user_id = get_current_user_id();
    $rules   = json_decode( (string) get_user_meta( $user_id, 'statsight_notif_rules', true ), true );
    $rules   = is_array( $rules ) ? $rules : [];
    $op      = sanitize_key( $_REQUEST['op'] ?? 'get' );

    if ( 'set' === $op ) {
        $min     = min( 3, max( 1, (int) ( $_REQUEST['min'] ?? 2 ) ) );
        $channel = in_array( $_REQUEST['channel'] ?? '', [ 'push', 'email', 'both' ], true ) ? $_REQUEST['channel'] : 'both';
        $rules   = array_values( array_filter( $rules, fn( $r ) => ( $r['id'] ?? '' ) !== 'arb_page' ) );
        $rules[] = [ 'id' => 'arb_page', 'type' => 'arbitrage', 'threshold' => (float) $min, 'sport' => 'all', 'outcome' => 'any', 'channel' => $channel ];
        update_user_meta( $user_id, 'statsight_notif_rules', wp_json_encode( $rules ) );
    } elseif ( 'off' === $op ) {
        $rules = array_values( array_filter( $rules, fn( $r ) => ( $r['id'] ?? '' ) !== 'arb_page' ) );
        update_user_meta( $user_id, 'statsight_notif_rules', wp_json_encode( $rules ) );
    }

    $rule = current( array_filter( $rules, fn( $r ) => ( $r['id'] ?? '' ) === 'arb_page' ) ) ?: null;
    $push = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'statsight_push_subscriptions WHERE user_id = %d', $user_id ) );
    wp_send_json_success( [
        'on'       => (bool) $rule,
        'min'      => $rule ? (int) $rule['threshold'] : 2,
        'channel'  => $rule['channel'] ?? 'both',
        'has_push' => $push > 0,
        'books'    => ( $b = statsight_get_active_books( $user_id ) ) ? count( $b ) : null,
    ] );
}
