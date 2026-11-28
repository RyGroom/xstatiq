<?php
/**
 * Community page (page-community.php): Discover, Following, Leaderboard and bettor profiles, built on public
 * watchlists. A bettor is listed when both their watchlist and record are public. Records count props saved before
 * their game started, graded at the saved odds (1 unit each). Sharp plan.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether Community is open to users. Off until there are public bettors to show (wp option
 * statsight_community_public = 1 turns it on); admins always see it so it can be tested.
 */
function statsight_community_on(): bool {
    return (bool) get_option( 'statsight_community_public', false ) || current_user_can( 'manage_options' );
}

const STATSIGHT_CM_SPORTS = [
    'basketball_nba' => 'NBA', 'basketball_wnba' => 'WNBA', 'basketball_ncaab' => 'NCAAB', 'americanfootball_nfl' => 'NFL',
    'americanfootball_ncaaf' => 'NCAAF', 'baseball_mlb' => 'MLB', 'icehockey_nhl' => 'NHL', 'soccer_epl' => 'EPL', 'soccer_usa_mls' => 'MLS',
];
/** Graded picks a bettor needs in the period to be ranked. */
const STATSIGHT_CM_MIN_PICKS = [ '7d' => 10, '30d' => 25, 'season' => 25 ];

function statsight_cm_user(): int {
    check_ajax_referer( 'statsight_account', 'nonce' );
    statsight_require_plan( 'sharp' );
    $id = get_current_user_id();
    if ( ! $id ) {
        wp_send_json_error( [ 'message' => 'Not logged in.' ], 401 );
    }
    return $id;
}

function statsight_cm_period( $p ): string {
    return in_array( $p, [ '7d', '30d', 'season' ], true ) ? $p : '30d';
}

/** Start of a period (UTC). "Season" is the last 12 months, so it spans every sport's season. */
function statsight_cm_cutoff( string $period ): string {
    $days = [ '7d' => 7, '30d' => 30, 'season' => 365 ][ $period ] ?? 30;
    return gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
}

/** Users listed in Community: watchlist and record both public. */
function statsight_cm_public_ids(): array {
    global $wpdb;
    return array_map( 'intval', $wpdb->get_col(
        "SELECT a.user_id FROM {$wpdb->usermeta} a
         JOIN {$wpdb->usermeta} b ON b.user_id = a.user_id AND b.meta_key = 'statsight_record_public' AND b.meta_value = '1'
         WHERE a.meta_key = 'statsight_watchlist_public' AND a.meta_value = '1'"
    ) ?: [] );
}

/** SQL for one pick's units at its saved odds (1u stake). */
function statsight_cm_units_sql( string $alias = '' ): string {
    $a = $alias ? $alias . '.' : '';
    return "CASE WHEN {$a}result = 'win' THEN IF({$a}odds > 0, {$a}odds / 100, 100 / ABS({$a}odds)) WHEN {$a}result = 'loss' THEN -1 ELSE 0 END";
}

/** The graded-pick conditions every record uses: graded, not void, saved before the start. */
function statsight_cm_graded_sql( string $alias = '' ): string {
    $a = $alias ? $alias . '.' : '';
    return "{$a}result IS NOT NULL AND {$a}result != 'void' AND {$a}game_start_time IS NOT NULL AND {$a}added_at < {$a}game_start_time";
}

/**
 * Every user's record for a period: user_id => [ w, l, p, n (decided), units, roi, clv ]. Cached 10 minutes.
 */
function statsight_cm_stats( string $period ): array {
    $key   = 'statsight_cm_stats_' . $period;
    $cache = get_transient( $key );
    if ( is_array( $cache ) ) return $cache;
    global $wpdb;
    $t    = $wpdb->prefix . 'statsight_watchlist';
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT user_id, SUM(result = 'win') w, SUM(result = 'loss') l, SUM(result = 'push') p,
                SUM(" . statsight_cm_units_sql() . ") units, AVG(clv) clv
         FROM {$t} WHERE " . statsight_cm_graded_sql() . " AND game_start_time >= %s GROUP BY user_id",
        statsight_cm_cutoff( $period )
    ), ARRAY_A ) ?: [];
    $out = [];
    foreach ( $rows as $r ) {
        $n = (int) $r['w'] + (int) $r['l'];
        $u = round( (float) $r['units'], 2 );
        $out[ (int) $r['user_id'] ] = [
            'w' => (int) $r['w'], 'l' => (int) $r['l'], 'p' => (int) $r['p'], 'n' => $n, 'units' => $u,
            'roi' => $n ? round( $u / $n * 100, 1 ) : null, 'clv' => $r['clv'] !== null ? round( (float) $r['clv'], 1 ) : null,
        ];
    }
    set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
    return $out;
}

/** Each user's most-picked sport and market: user_id => [ sport key, "NBA rebounds" ]. */
function statsight_cm_focus( array $ids ): array {
    if ( ! $ids ) return [];
    global $wpdb;
    $in   = implode( ',', array_map( 'intval', $ids ) );
    $rows = $wpdb->get_results(
        "SELECT user_id, sport, market_label, COUNT(*) c FROM {$wpdb->prefix}statsight_watchlist
         WHERE user_id IN ($in) GROUP BY user_id, sport, market_label ORDER BY c DESC", ARRAY_A ) ?: [];
    $sport_n = [];
    $top     = [];
    foreach ( $rows as $r ) {
        $u = (int) $r['user_id'];
        $sport_n[ $u ][ $r['sport'] ] = ( $sport_n[ $u ][ $r['sport'] ] ?? 0 ) + (int) $r['c'];
        $top[ $u ] ??= $r;
    }
    $out = [];
    foreach ( $top as $u => $r ) {
        arsort( $sport_n[ $u ] );
        $sport = (string) array_key_first( $sport_n[ $u ] );
        $label = STATSIGHT_CM_SPORTS[ $r['sport'] ] ?? strtoupper( (string) $r['sport'] );
        $out[ $u ] = [ $sport, trim( $label . ' ' . strtolower( (string) $r['market_label'] ) ) ];
    }
    return $out;
}

function statsight_cm_followers( array $ids ): array {
    if ( ! $ids ) return [];
    global $wpdb;
    $in  = implode( ',', array_map( 'intval', $ids ) );
    $out = [];
    foreach ( $wpdb->get_results( "SELECT following_id, COUNT(*) n FROM {$wpdb->prefix}statsight_follows WHERE following_id IN ($in) GROUP BY following_id", ARRAY_A ) ?: [] as $r ) {
        $out[ (int) $r['following_id'] ] = (int) $r['n'];
    }
    return $out;
}

function statsight_cm_following( int $viewer ): array {
    global $wpdb;
    return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
        "SELECT following_id FROM {$wpdb->prefix}statsight_follows WHERE follower_id = %d", $viewer
    ) ) ?: [] );
}

/** Cumulative units by day over the last 30 days (30 points) for sparklines. */
function statsight_cm_sparks( array $ids ): array {
    if ( ! $ids ) return [];
    global $wpdb;
    $in    = implode( ',', array_map( 'intval', $ids ) );
    $start = strtotime( gmdate( 'Y-m-d' ) ) - 29 * DAY_IN_SECONDS;
    $rows  = $wpdb->get_results( $wpdb->prepare(
        "SELECT user_id, DATE(game_start_time) d, SUM(" . statsight_cm_units_sql() . ") u FROM {$wpdb->prefix}statsight_watchlist
         WHERE user_id IN ($in) AND " . statsight_cm_graded_sql() . " AND game_start_time >= %s GROUP BY user_id, d",
        gmdate( 'Y-m-d H:i:s', $start )
    ), ARRAY_A ) ?: [];
    $daily = [];
    foreach ( $rows as $r ) {
        $i = (int) floor( ( strtotime( $r['d'] . ' UTC' ) - $start ) / DAY_IN_SECONDS );
        if ( $i >= 0 && $i < 30 ) $daily[ (int) $r['user_id'] ][ $i ] = (float) $r['u'];
    }
    $out = [];
    foreach ( $daily as $u => $days ) {
        $sum = 0;
        $pts = [];
        for ( $i = 0; $i < 30; $i++ ) {
            $sum  += $days[ $i ] ?? 0;
            $pts[] = round( $sum, 2 );
        }
        $out[ $u ] = $pts;
    }
    return $out;
}

/** Open picks (not graded, game not started) for users, newest first. */
function statsight_cm_open_rows( array $ids, int $limit = 200 ): array {
    if ( ! $ids ) return [];
    global $wpdb;
    $in = implode( ',', array_map( 'intval', $ids ) );
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}statsight_watchlist WHERE user_id IN ($in) AND deleted_at IS NULL AND result IS NULL
           AND game_start_time > %s ORDER BY added_at DESC LIMIT %d",
        gmdate( 'Y-m-d H:i:s' ), $limit
    ), ARRAY_A ) ?: [];
}

/** The viewer's open watchlist rows keyed like a pick, so tailed picks show as on their watchlist. */
function statsight_cm_viewer_saved( int $viewer ): array {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, event_id, player, market_key, line, direction FROM {$wpdb->prefix}statsight_watchlist WHERE user_id = %d AND deleted_at IS NULL AND result IS NULL",
        $viewer
    ), ARRAY_A ) ?: [];
    $out = [];
    foreach ( $rows as $r ) $out[ statsight_cm_pick_key( $r ) ] = (int) $r['id'];
    return $out;
}

function statsight_cm_pick_key( array $r ): string {
    return strtolower( $r['event_id'] . '|' . $r['player'] . '|' . $r['market_key'] . '|' . (float) $r['line'] . '|' . $r['direction'] );
}

/** An open pick for the page, with its live best price. */
function statsight_cm_pick_out( array $r, array &$price_cache, array $saved ): array {
    $now = statsight_wl_prices( $r, $price_cache );
    return [
        'id' => (int) $r['id'], 'user' => (int) $r['user_id'], 'event' => $r['event_id'], 'sport' => $r['sport'], 'player' => $r['player'],
        'market' => $r['market_key'], 'label' => $r['market_label'], 'line' => $r['line'], 'side' => $r['direction'] === 'under' ? 'under' : 'over',
        'yesno' => statsight_wl_is_yes_no( (string) $r['market_key'] ), 'odds' => (int) $r['odds'], 'book' => $r['book'], 'matchup' => $r['matchup'],
        'start' => (string) $r['game_start_time'], 'added' => (string) $r['added_at'], 'now' => $now['best'], 'nbook' => $now['book'],
        'mine' => $saved[ statsight_cm_pick_key( $r ) ] ?? null,
    ];
}

/** People rows: name, avatar hue, followers, focus, joined, stats for the period, follow state. */
function statsight_cm_people_rows( array $ids, string $period, int $viewer ): array {
    if ( ! $ids ) return [];
    $stats     = statsight_cm_stats( $period );
    $focus     = statsight_cm_focus( $ids );
    $followers = statsight_cm_followers( $ids );
    $following = array_flip( statsight_cm_following( $viewer ) );
    $out       = [];
    foreach ( $ids as $id ) {
        $u = get_userdata( $id );
        if ( ! $u ) continue;
        $s = $stats[ $id ] ?? [ 'w' => 0, 'l' => 0, 'p' => 0, 'n' => 0, 'units' => 0.0, 'roi' => null, 'clv' => null ];
        $out[] = $s + [
            'id' => $id, 'name' => $u->display_name, 'hue' => ( $id * 67 ) % 360, 'followers' => (int) ( $followers[ $id ] ?? 0 ),
            'focus' => $focus[ $id ][1] ?? '', 'sport' => $focus[ $id ][0] ?? '', 'joined' => (string) $u->user_registered,
            'following' => isset( $following[ $id ] ), 'url' => home_url( '/community/user/' . $id . '/' ),
        ];
    }
    return $out;
}

/** Add sparkline points and the latest open pick to card rows. */
function statsight_cm_decorate_cards( array $rows ): array {
    $ids    = array_column( $rows, 'id' );
    $sparks = statsight_cm_sparks( $ids );
    $open   = [];
    foreach ( statsight_cm_open_rows( $ids ) as $r ) $open[ (int) $r['user_id'] ][] = $r;
    $cache  = [];
    foreach ( $rows as &$row ) {
        $row['spark'] = $sparks[ $row['id'] ] ?? [];
        $mine         = $open[ $row['id'] ] ?? [];
        $row['open']  = count( $mine );
        $row['latest'] = $mine ? statsight_cm_pick_out( $mine[0], $cache, [] ) : null;
    }
    unset( $row );
    return $rows;
}

function statsight_cm_by( string $key ): callable {
    return fn( $a, $b ) => ( $b[ $key ] ?? -INF ) <=> ( $a[ $key ] ?? -INF );
}

/** Hub: privacy, counts, Discover sections, following count. */
function statsight_ajax_cm_hub(): void {
    $viewer = statsight_cm_user();
    $public = array_values( array_diff( statsight_cm_public_ids(), [ $viewer ] ) );
    $people = statsight_cm_people_rows( $public, '30d', $viewer );
    $min    = STATSIGHT_CM_MIN_PICKS['30d'];
    $is_new = fn( $p ) => strtotime( $p['joined'] . ' UTC' ) > time() - 90 * DAY_IN_SECONDS;
    $ranked = array_values( array_filter( $people, fn( $p ) => $p['n'] >= $min ) );

    $top = array_values( array_filter( $ranked, fn( $p ) => ! $is_new( $p ) && $p['clv'] !== null ) );
    usort( $top, statsight_cm_by( 'clv' ) );
    $top = array_slice( $top, 0, 3 );
    $rising = array_values( array_filter( $people, fn( $p ) => $is_new( $p ) && $p['n'] >= 10 && $p['clv'] > 0 ) );
    usort( $rising, statsight_cm_by( 'clv' ) );
    $rising = array_slice( $rising, 0, 3 );
    $used   = array_flip( array_column( array_merge( $top, $rising ), 'id' ) );

    $my_focus = statsight_cm_focus( [ $viewer ] )[ $viewer ][0] ?? '';
    $yours    = [];
    if ( $my_focus ) {
        $yours = array_values( array_filter( $ranked, fn( $p ) => $p['sport'] === $my_focus && ! isset( $used[ $p['id'] ] ) ) );
        usort( $yours, statsight_cm_by( 'units' ) );
        $yours = array_slice( $yours, 0, 3 );
    }

    $sections = [];
    if ( $top )    $sections[] = [ 'key' => 'top', 'title' => 'TOP THIS MONTH', 'sub' => 'Best closing-line value among established bettors', 'people' => $top, 'more' => 'board' ];
    if ( $rising ) $sections[] = [ 'key' => 'rising', 'title' => 'RISING', 'sub' => 'Joined in the last 90 days, beating the close', 'people' => $rising, 'more' => '' ];
    if ( $yours )  $sections[] = [ 'key' => 'yours', 'title' => 'IN YOUR SPORTS', 'sub' => ( STATSIGHT_CM_SPORTS[ $my_focus ] ?? '' ) . ' — based on your watchlist', 'people' => $yours, 'more' => 'sport:' . $my_focus ];
    // A small community has few ranked bettors yet: show the public ones with the most graded picks.
    if ( ! $sections && $people ) {
        $all = $people;
        usort( $all, fn( $a, $b ) => [ $b['n'], $b['units'] ] <=> [ $a['n'], $a['units'] ] );
        $sections[] = [ 'key' => 'all', 'title' => 'BETTORS', 'sub' => 'Public records on xstatiq', 'people' => array_slice( $all, 0, 6 ), 'more' => '' ];
    }
    foreach ( $sections as &$s ) $s['people'] = statsight_cm_decorate_cards( $s['people'] );
    unset( $s );

    $mine = statsight_cm_stats( '30d' )[ $viewer ] ?? [ 'n' => 0 ];
    wp_send_json_success( [
        'me' => [
            'public' => get_user_meta( $viewer, 'statsight_watchlist_public', true ) && get_user_meta( $viewer, 'statsight_record_public', true ),
            'n' => (int) $mine['n'], 'min' => $min, 'sport' => $my_focus,
        ],
        'bettors'   => count( $people ),
        'ranked'    => count( $ranked ),
        'following' => count( statsight_cm_following( $viewer ) ),
        'sections'  => $sections,
    ] );
}
add_action( 'wp_ajax_statsight_cm_hub', 'statsight_ajax_cm_hub' );

/** Search: name, focus, players and markets they bet; sport filter; sorted; 25 per page. */
function statsight_ajax_cm_people(): void {
    $viewer = statsight_cm_user();
    global $wpdb;
    $q      = trim( sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ) );
    $sport  = sanitize_key( $_POST['sport'] ?? '' );
    $qual   = ! empty( $_POST['qual'] );
    $sort   = sanitize_key( $_POST['sort'] ?? 'clv' );
    $offset = max( 0, (int) ( $_POST['offset'] ?? 0 ) );
    $ids    = array_values( array_diff( statsight_cm_public_ids(), [ $viewer ] ) );
    $t      = $wpdb->prefix . 'statsight_watchlist';

    if ( $ids && $sport ) {
        $in  = implode( ',', $ids );
        $ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$t} WHERE user_id IN ($in) AND sport = %s", $sport ) ) ?: [] );
    }
    $rows = statsight_cm_people_rows( $ids, '30d', $viewer );
    if ( $q !== '' && $rows ) {
        $like  = '%' . $wpdb->esc_like( $q ) . '%';
        $in    = implode( ',', array_column( $rows, 'id' ) );
        $by_pick = array_flip( array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT user_id FROM {$t} WHERE user_id IN ($in) AND (player LIKE %s OR market_label LIKE %s)", $like, $like
        ) ) ?: [] ) );
        $needle = strtolower( $q );
        $rows   = array_values( array_filter( $rows, fn( $r ) => isset( $by_pick[ $r['id'] ] )
            || str_contains( strtolower( $r['name'] . ' ' . $r['focus'] ), $needle ) ) );
    }
    if ( $qual ) {
        $rows = array_values( array_filter( $rows, fn( $r ) => $r['n'] >= STATSIGHT_CM_MIN_PICKS['30d'] ) );
    }
    usort( $rows, statsight_cm_by( [ 'units' => 'units', 'followers' => 'followers' ][ $sort ] ?? 'clv' ) );
    wp_send_json_success( [ 'total' => count( $rows ), 'rows' => array_slice( $rows, $offset, 25 ) ] );
}
add_action( 'wp_ajax_statsight_cm_people', 'statsight_ajax_cm_people' );

/** Leaderboard: public bettors with enough graded picks in the period, ranked by CLV, units or ROI. */
function statsight_ajax_cm_board(): void {
    $viewer = statsight_cm_user();
    $period = statsight_cm_period( $_POST['period'] ?? '30d' );
    $rank   = in_array( $_POST['rank'] ?? '', [ 'clv', 'units', 'roi' ], true ) ? $_POST['rank'] : 'clv';
    $offset = max( 0, (int) ( $_POST['offset'] ?? 0 ) );
    $min    = STATSIGHT_CM_MIN_PICKS[ $period ];
    $stats  = statsight_cm_stats( $period );
    $ids    = array_values( array_filter( statsight_cm_public_ids(), fn( $id ) => ( $stats[ $id ]['n'] ?? 0 ) >= $min ) );
    $rows   = statsight_cm_people_rows( $ids, $period, $viewer );
    usort( $rows, statsight_cm_by( $rank ) );
    foreach ( $rows as $i => &$r ) $r['rank'] = $i + 1;
    unset( $r );
    $me_rank = null;
    foreach ( $rows as $r ) if ( $r['id'] === $viewer ) $me_rank = $r['rank'];
    wp_send_json_success( [
        'total' => count( $rows ), 'min' => $min, 'rows' => array_slice( $rows, $offset, 25 ),
        'me' => [ 'n' => (int) ( $stats[ $viewer ]['n'] ?? 0 ), 'rank' => $me_rank,
                  'public' => get_user_meta( $viewer, 'statsight_watchlist_public', true ) && get_user_meta( $viewer, 'statsight_record_public', true ) ],
    ] );
}
add_action( 'wp_ajax_statsight_cm_board', 'statsight_ajax_cm_board' );

/** Following: open picks from followed bettors with public watchlists, plus who's followed and suggestions. */
function statsight_ajax_cm_feed(): void {
    $viewer    = statsight_cm_user();
    $following = statsight_cm_following( $viewer );
    $visible   = array_values( array_filter( $following, fn( $id ) => get_user_meta( $id, 'statsight_watchlist_public', true ) ) );
    $saved     = statsight_cm_viewer_saved( $viewer );
    $cache     = [];
    $feed      = array_map( fn( $r ) => statsight_cm_pick_out( $r, $cache, $saved ), statsight_cm_open_rows( $visible, 60 ) );
    $people    = statsight_cm_people_rows( $following, '30d', $viewer );
    $names     = array_column( $people, null, 'id' );
    foreach ( $feed as &$f ) {
        $f['name'] = $names[ $f['user'] ]['name'] ?? '';
        $f['hue']  = $names[ $f['user'] ]['hue'] ?? 0;
    }
    unset( $f );
    $suggest = [];
    if ( ! $following ) {
        $pool    = statsight_cm_people_rows( array_values( array_diff( statsight_cm_public_ids(), [ $viewer ] ) ), '30d', $viewer );
        usort( $pool, fn( $a, $b ) => [ $b['clv'] ?? -INF, $b['n'] ] <=> [ $a['clv'] ?? -INF, $a['n'] ] );
        $suggest = array_slice( $pool, 0, 3 );
    }
    wp_send_json_success( [ 'feed' => $feed, 'people' => $people, 'suggest' => $suggest ] );
}
add_action( 'wp_ajax_statsight_cm_feed', 'statsight_ajax_cm_feed' );

/** Graded picks for a profile, newest first, 25 per page. */
function statsight_cm_history( int $user, int $offset ): array {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, sport, event_id, player, market_key, market_label, line, direction, odds, book, matchup, game_start_time, result, actual_stat, clv
         FROM {$wpdb->prefix}statsight_watchlist WHERE user_id = %d AND " . statsight_cm_graded_sql() . "
         ORDER BY game_start_time DESC, id DESC LIMIT 26 OFFSET %d",
        $user, $offset
    ), ARRAY_A ) ?: [];
    $more = count( $rows ) > 25;
    $rows = array_map( fn( $r ) => [
        'sport' => $r['sport'], 'event' => $r['event_id'], 'player' => $r['player'], 'market' => $r['market_key'], 'label' => $r['market_label'],
        'line' => $r['line'], 'side' => $r['direction'] === 'under' ? 'under' : 'over', 'yesno' => statsight_wl_is_yes_no( (string) $r['market_key'] ),
        'odds' => (int) $r['odds'], 'book' => $r['book'], 'matchup' => $r['matchup'], 'start' => $r['game_start_time'], 'result' => $r['result'],
        'actual' => $r['actual_stat'] !== null ? (float) $r['actual_stat'] : null, 'clv' => $r['clv'] !== null ? (float) $r['clv'] : null,
    ], array_slice( $rows, 0, 25 ) );
    return [ 'rows' => $rows, 'more' => $more ];
}

/** A bettor's profile: header, 30-day tiles, open picks, first history page, collections. */
function statsight_ajax_cm_profile(): void {
    $viewer = statsight_cm_user();
    $id     = (int) ( $_POST['user'] ?? 0 );
    $u      = $id ? get_userdata( $id ) : null;
    $own    = $id === $viewer;
    if ( ! $u || ( ! $own && ! get_user_meta( $id, 'statsight_watchlist_public', true ) ) ) {
        wp_send_json_error( [ 'message' => 'This profile is private or doesn\'t exist.' ], 404 );
    }
    if ( isset( $_POST['offset'] ) ) {   // History "Load more"
        wp_send_json_success( statsight_cm_history( $id, max( 0, (int) $_POST['offset'] ) ) );
    }
    $record_public = $own || get_user_meta( $id, 'statsight_record_public', true );
    $person        = statsight_cm_people_rows( [ $id ], '30d', $viewer )[0];
    $cache         = [];
    $saved         = statsight_cm_viewer_saved( $viewer );
    $open          = array_map( fn( $r ) => statsight_cm_pick_out( $r, $cache, $saved ), statsight_cm_open_rows( [ $id ], 100 ) );

    $collections = [];
    if ( $own || get_user_meta( $id, 'statsight_collections_public', true ) ) {
        global $wpdb;
        foreach ( $wpdb->get_results( $wpdb->prepare(
            "SELECT id, name, prop_ids, legs_json, created_at FROM {$wpdb->prefix}statsight_parlays WHERE user_id = %d ORDER BY created_at DESC", $id
        ), ARRAY_A ) ?: [] as $p ) {
            $keys = json_decode( $p['prop_ids'] ?: '[]', true ) ?: [];
            $snap = json_decode( $p['legs_json'] ?: '[]', true ) ?: [];
            if ( ! $snap && $keys ) $snap = statsight_wl_collection_legs( $id, $keys, [] );   // no snapshot saved
            $legs = statsight_enrich_collection_legs( $id, $keys, $snap );
            if ( ! $legs ) continue;
            $collections[] = [ 'id' => (int) $p['id'], 'name' => $p['name'], 'created' => $p['created_at'], 'legs' => array_map( fn( $l ) => [
                'player' => $l['player'] ?? '', 'label' => $l['market_label'] ?? '', 'line' => $l['line'] ?? '', 'side' => ( $l['direction'] ?? 'over' ) === 'under' ? 'under' : 'over',
                'yesno' => statsight_wl_is_yes_no( (string) ( $l['market_key'] ?? '' ) ), 'odds' => (int) ( $l['odds'] ?? 0 ), 'result' => $l['result'] ?? null,
                'actual' => isset( $l['actual_stat'] ) && $l['actual_stat'] !== null ? (float) $l['actual_stat'] : null,
                'sport' => $l['sport'] ?? '', 'event' => $l['event_id'] ?? '', 'market' => $l['market_key'] ?? '',
            ], $legs ) ];
        }
    }
    wp_send_json_success( [
        'person'      => $person,
        'own'         => $own,
        'record'      => (bool) $record_public,
        'open'        => $open,
        'history'     => $record_public ? statsight_cm_history( $id, 0 ) : [ 'rows' => [], 'more' => false ],
        'history_n'   => $record_public ? (int) ( statsight_cm_stats( 'season' )[ $id ]['n'] ?? 0 ) + (int) ( statsight_cm_stats( 'season' )[ $id ]['p'] ?? 0 ) : 0,
        'collections' => $collections,
    ] );
}
add_action( 'wp_ajax_statsight_cm_profile', 'statsight_ajax_cm_profile' );

function statsight_ajax_cm_follow(): void {
    $viewer = statsight_cm_user();
    $id     = (int) ( $_POST['user'] ?? 0 );
    if ( ! $id || $id === $viewer || ! get_userdata( $id ) ) {
        wp_send_json_error( [ 'message' => 'Invalid.' ], 400 );
    }
    global $wpdb;
    $t = $wpdb->prefix . 'statsight_follows';
    if ( empty( $_POST['on'] ) ) {
        $wpdb->delete( $t, [ 'follower_id' => $viewer, 'following_id' => $id ] );
    } else {
        $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (follower_id, following_id, created_at) VALUES (%d, %d, %s)", $viewer, $id, current_time( 'mysql', true ) ) );
    }
    wp_send_json_success( [ 'followers' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE following_id = %d", $id ) ) ] );
}
add_action( 'wp_ajax_statsight_cm_follow', 'statsight_ajax_cm_follow' );

/** Make the viewer's watchlist and record public (listed in Community) or private. */
function statsight_ajax_cm_privacy(): void {
    $viewer = statsight_cm_user();
    $on     = ! empty( $_POST['public'] ) ? 1 : 0;
    update_user_meta( $viewer, 'statsight_watchlist_public', $on );
    update_user_meta( $viewer, 'statsight_record_public', $on );
    wp_send_json_success( [ 'public' => (bool) $on ] );
}
add_action( 'wp_ajax_statsight_cm_privacy', 'statsight_ajax_cm_privacy' );

/**
 * Tail picks: copy bettors' open picks into the viewer's watchlist at the best price now (the price is what the
 * viewer's own record is graded at). ids = JSON array of source watchlist ids. Returns source id => new id.
 */
function statsight_ajax_cm_tail(): void {
    $viewer = statsight_cm_user();
    global $wpdb;
    $t     = $wpdb->prefix . 'statsight_watchlist';
    $ids   = array_values( array_unique( array_filter( array_map( 'intval', (array) json_decode( wp_unslash( $_POST['ids'] ?? '[]' ), true ) ) ) ) );
    $saved = statsight_cm_viewer_saved( $viewer );
    $cache = [];
    $out   = [];
    $error = '';
    foreach ( array_slice( $ids, 0, 50 ) as $src_id ) {
        $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND deleted_at IS NULL AND result IS NULL", $src_id ), ARRAY_A );
        if ( ! $r || ( (int) $r['user_id'] !== $viewer && ! get_user_meta( (int) $r['user_id'], 'statsight_watchlist_public', true ) ) ) continue;
        if ( strtotime( $r['game_start_time'] . ' UTC' ) <= time() ) { $error = 'That game has started.'; continue; }
        if ( isset( $saved[ statsight_cm_pick_key( $r ) ] ) ) { $out[ $src_id ] = $saved[ statsight_cm_pick_key( $r ) ]; continue; }
        $now = statsight_wl_prices( $r, $cache );
        if ( $now['best'] === null ) { $error = 'No book is offering that line right now.'; continue; }
        $verified = statsight_verified_odds( $r['event_id'], $r['market_key'], $r['player'], $r['line'], $r['direction'], $now['book'], $now['best'] );
        if ( $verified === false ) { $error = 'No book is offering that line right now.'; continue; }
        $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$t} (user_id, event_id, sport, player, market_key, market_label, line, direction, odds, book, matchup, all_books, added_at, game_start_time)
             VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %s)",
            $viewer, $r['event_id'], $r['sport'], $r['player'], $r['market_key'], $r['market_label'], $r['line'], $r['direction'],
            $verified ?? $now['best'], $now['book'], $r['matchup'], '[]', gmdate( 'Y-m-d H:i:s' ), $r['game_start_time']
        ) );
        $new = $wpdb->insert_id ?: (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$t} WHERE user_id = %d AND event_id = %s AND player = %s AND market_key = %s AND direction = %s AND line = %s",
            $viewer, $r['event_id'], $r['player'], $r['market_key'], $r['direction'], $r['line']
        ) );
        if ( $new ) {
            // A soft-deleted copy is restored rather than duplicated.
            $wpdb->update( $t, [ 'deleted_at' => null ], [ 'id' => $new, 'user_id' => $viewer ] );
            $out[ $src_id ] = $new;
        }
    }
    if ( ! $out && $error ) {
        wp_send_json_error( [ 'message' => $error ], 400 );
    }
    wp_send_json_success( [ 'tailed' => (object) $out ] );
}
add_action( 'wp_ajax_statsight_cm_tail', 'statsight_ajax_cm_tail' );
