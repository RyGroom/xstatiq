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
    $data = statsight_espn_summary( $path, $game_id );
    if ( ! $data ) {
        return null;
    }
    $full    = $data['header']['competitions'][0]['status'] ?? [];
    $status  = $full['type'] ?? [];
    $score   = [];
    $abbr    = [];
    foreach ( $data['header']['competitions'][0]['competitors'] ?? [] as $c ) {
        $score[ $c['homeAway'] ?? '' ] = (string) ( $c['score'] ?? '' );
        $abbr[ $c['homeAway'] ?? '' ]  = (string) ( $c['team']['abbreviation'] ?? '' );
    }
    // Share of the game played, for on-pace status: the Live Tracker's clock for NBA/NFL, innings for MLB.
    $sport_cfg = [ 'nba' => 'nba', 'nfl' => 'nfl' ][ $sport ] ?? null;
    $frac      = null;
    $clock     = (string) ( $status['shortDetail'] ?? '' );
    if ( $sport_cfg && defined( 'STATSIGHT_LIVE_SPORTS' ) ) {
        $cfg   = STATSIGHT_LIVE_SPORTS[ $sport_cfg ];
        $c     = statsight_live_clock( $full, $cfg );
        $frac  = $c['total'] > 0 ? $c['played'] / $c['total'] : null;
        $clock = statsight_live_clock_text( $full, $cfg ) ?: $clock;
    } elseif ( 'mlb' === $sport && ! empty( $full['period'] ) ) {
        $frac = min( 1, max( 0, ( (int) $full['period'] - 0.5 ) / 9 ) );
    }
    $players = [];
    $team_of = [];
    foreach ( $data['boxscore']['players'] ?? [] as $team ) {
        $team_abbr = (string) ( $team['team']['abbreviation'] ?? '' );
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
                $team_of[ $id ] = $team_abbr;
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
        'abbr'    => $abbr,
        'frac'    => $frac,
        'clock'   => $clock,
        'teams'   => $team_of,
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
const STATSIGHT_AI_PICKS_HEADSHOT    = [ 'nba' => 'nba', 'nfl' => 'nfl', 'mlb' => 'mlb' ];
/** Real minutes per game minute, for "halftime picks in ~20 min". */
const STATSIGHT_AI_PICKS_PACE        = [ 'nba' => 2.8, 'nfl' => 3.0 ];

/** A decimal price's implied probability. */
function statsight_aip_impl( float $dec ): float {
    return $dec > 1 ? 1 / $dec : 0.0;
}

/** Lowercased name without punctuation, accents or suffixes, for matching odds-feed names to the engine's. */
function statsight_aip_norm( string $name ): string {
    return function_exists( 'statsight_normalize_name' ) ? statsight_normalize_name( $name ) : strtolower( trim( $name ) );
}

/** player_id => [ team abbreviation, position ] from each player's latest game in the engine's tables. */
function statsight_aip_player_info( string $sport, array $ids ): array {
    global $wpdb;
    $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
    if ( ! $ids ) return [];
    $table = [ 'nba' => 'player_games', 'nfl' => 'nfl_player_games', 'mlb' => 'mlb_player_games' ][ $sport ] ?? null;
    $in    = implode( ',', $ids );
    $teams = [];
    foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT team_id, abbr FROM ' . statsight_ask_table( 'teams' ) . ' WHERE sport = %s', $sport ) ) ?: [] as $t ) {
        $teams[ (int) $t->team_id ] = $t->abbr;
    }
    $out      = [];
    $suppress = $wpdb->suppress_errors( true );
    if ( $table ) {
        // The latest game per player (game ids are ESPN's and increase over time).
        foreach ( $wpdb->get_results( "SELECT pg.player_id, pg.team_id FROM " . statsight_ask_table( $table ) . " pg
              JOIN (SELECT player_id, MAX(game_id) g FROM " . statsight_ask_table( $table ) . " WHERE player_id IN ($in) GROUP BY player_id) x
                ON x.player_id = pg.player_id AND x.g = pg.game_id" ) ?: [] as $r ) {
            $out[ (int) $r->player_id ] = [ $teams[ (int) $r->team_id ] ?? '', '' ];
        }
    }
    foreach ( $wpdb->get_results( 'SELECT player_id, position FROM ' . statsight_ask_table( 'players' ) . " WHERE player_id IN ($in)" ) ?: [] as $r ) {
        $out[ (int) $r->player_id ][0] ??= '';
        $out[ (int) $r->player_id ][1]   = (string) $r->position;
    }
    $wpdb->suppress_errors( $suppress );
    return $out;
}

/**
 * The odds feed's event id for each game, matched by team nicknames and start time from the engine's prop_odds
 * snapshots between $from and $to (UTC). $games: game_id => [ home name, away name, start_utc ].
 */
function statsight_aip_event_ids( string $sport, array $games, string $from, string $to ): array {
    global $wpdb;
    if ( ! $games ) return [];
    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT DISTINCT event_id, home_team, away_team, commence_time FROM ' . statsight_ask_table( 'prop_odds' ) . '
          WHERE fetched_at BETWEEN %s AND %s AND sport = %s',
        $from, $to, $sport
    ) ) ?: [];
    $tail = fn( $n ) => strtolower( preg_replace( '/^.*\s/', '', trim( (string) $n ) ) );   // "Clippers"
    $out  = [];
    foreach ( $games as $gid => [ $home, $away, $start ] ) {
        foreach ( $rows as $r ) {
            if ( $tail( $r->home_team ) === $tail( $home ) && $tail( $r->away_team ) === $tail( $away )
                && abs( strtotime( $r->commence_time . ' UTC' ) - strtotime( $start . ' UTC' ) ) < 6 * HOUR_IN_SECONDS ) {
                $out[ $gid ] = $r->event_id;
                break;
            }
        }
    }
    return $out;
}

/** Team full names by id, for matching games to the odds feed. */
function statsight_aip_team_names( string $sport ): array {
    global $wpdb;
    $out = [];
    foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT team_id, name FROM ' . statsight_ask_table( 'teams' ) . ' WHERE sport = %s', $sport ) ) ?: [] as $t ) {
        $out[ (int) $t->team_id ] = $t->name;
    }
    return $out;
}

/**
 * Best current price per locked, not-yet-started pick, from the latest odds snapshot: pick key => [ odds, book ].
 * $picks: [ key => [ game_id, player name, market, line, side ] ], $games: game_id => [ home, away, start ].
 */
function statsight_aip_best_now( string $sport, array $picks, array $games ): array {
    global $wpdb;
    if ( ! $picks ) return [];
    // The engine's odds snapshots may not be on every install; quietly skip prices then.
    $suppress = $wpdb->suppress_errors( true );
    $out      = statsight_aip_best_now_query( $sport, $picks, $games );
    $wpdb->suppress_errors( $suppress );
    return $out;
}

function statsight_aip_best_now_query( string $sport, array $picks, array $games ): array {
    global $wpdb;
    $events = statsight_aip_event_ids( $sport, $games, gmdate( 'Y-m-d H:i:s', time() - 90 * MINUTE_IN_SECONDS ), gmdate( 'Y-m-d H:i:s' ) );
    if ( ! $events ) return [];
    $t      = statsight_ask_table( 'prop_odds' );
    $latest = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(fetched_at) FROM $t WHERE fetched_at >= %s AND sport = %s", gmdate( 'Y-m-d H:i:s', time() - 90 * MINUTE_IN_SECONDS ), $sport ) );
    if ( ! $latest ) return [];
    $ph   = implode( ',', array_fill( 0, count( $events ), '%s' ) );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT event_id, book_title, market, player_name, line, over_price, under_price FROM $t
          WHERE fetched_at BETWEEN %s AND %s AND event_id IN ($ph)",
        gmdate( 'Y-m-d H:i:s', strtotime( $latest . ' UTC' ) - 10 * MINUTE_IN_SECONDS ), $latest, ...array_values( $events )
    ) ) ?: [];
    $idx = [];
    foreach ( $rows as $r ) {
        $idx[ $r->event_id . '|' . statsight_aip_norm( $r->player_name ) . '|' . $r->market . '|' . (float) $r->line ][] = $r;
    }
    $out = [];
    foreach ( $picks as $key => [ $gid, $name, $market, $line, $side ] ) {
        $best = null;
        foreach ( $idx[ ( $events[ $gid ] ?? '' ) . '|' . statsight_aip_norm( $name ) . '|' . $market . '|' . (float) $line ] ?? [] as $r ) {
            $dec = (float) ( 'under' === $side ? $r->under_price : $r->over_price );
            if ( $dec > 1 && ( ! $best || $dec > $best[0] ) ) $best = [ $dec, $r->book_title ];
        }
        if ( $best ) $out[ $key ] = [ 'odds' => statsight_ask_american( $best[0] ), 'book' => $best[1], 'dec' => $best[0] ];
    }
    return $out;
}

/**
 * Closing-line value for graded pregame picks, in percentage points of implied probability (positive = the lock price
 * beat the close). The close is the same book's last price at the same line before the start, else the median of
 * every book's. Worked out once per pick and kept in an option; null where the odds history doesn't cover it.
 *
 * @param array $picks rows with id, game_id, start_utc, player name, market, line, side, bookmaker, price, home_id, away_id
 */
function statsight_aip_clv( string $sport, array $picks ): array {
    global $wpdb;
    $cache = get_option( 'statsight_aip_clv', [] );
    $cache = is_array( $cache ) ? $cache : [];
    $need  = array_filter( $picks, fn( $p ) => ! array_key_exists( (int) $p->id, $cache ) && 'pregame' === $p->kind );
    $suppress = $wpdb->suppress_errors( true );
    if ( $need ) {
        $names  = statsight_aip_team_names( $sport );
        $byGame = [];
        foreach ( $need as $p ) $byGame[ (int) $p->game_id ][] = $p;
        $t    = statsight_ask_table( 'prop_odds' );
        $done = 0;
        foreach ( $byGame as $gid => $ps ) {
            if ( ++$done > 12 ) break;                       // keep a request bounded; the rest fill in next time
            $start  = $ps[0]->start_utc;
            $from   = gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) - 3 * HOUR_IN_SECONDS );
            $events = statsight_aip_event_ids( $sport, [ $gid => [ $names[ (int) $ps[0]->home_id ] ?? '', $names[ (int) $ps[0]->away_id ] ?? '', $start ] ], $from, $start );
            $rows   = empty( $events[ $gid ] ) ? [] : ( $wpdb->get_results( $wpdb->prepare(
                "SELECT fetched_at, bookmaker, market, player_name, line, over_price, under_price FROM $t
                  WHERE fetched_at BETWEEN %s AND %s AND event_id = %s ORDER BY fetched_at DESC",
                $from, $start, $events[ $gid ]
            ) ) ?: [] );
            foreach ( $ps as $p ) {
                $match = array_values( array_filter( $rows, fn( $r ) => $r->market === $p->market && (float) $r->line === (float) $p->line
                    && statsight_aip_norm( $r->player_name ) === statsight_aip_norm( (string) $p->name ) ) );
                $col   = 'under' === $p->side ? 'under_price' : 'over_price';
                $close = null;
                foreach ( $match as $r ) {
                    if ( $r->bookmaker === $p->bookmaker && (float) $r->$col > 1 ) { $close = (float) $r->$col; break; }
                }
                if ( ! $close && $match ) {
                    $last  = $match[0]->fetched_at;
                    $decs  = array_values( array_filter( array_map( fn( $r ) => $r->fetched_at === $last ? (float) $r->$col : 0, $match ), fn( $d ) => $d > 1 ) );
                    sort( $decs );
                    $close = $decs ? $decs[ intdiv( count( $decs ), 2 ) ] : null;
                }
                $cache[ (int) $p->id ] = $close ? round( ( statsight_aip_impl( $close ) - statsight_aip_impl( (float) $p->price ) ) * 100, 1 ) : null;
            }
        }
        update_option( 'statsight_aip_clv', $cache, false );
    }
    $wpdb->suppress_errors( $suppress );
    $out = [];
    foreach ( $picks as $p ) $out[ (int) $p->id ] = $cache[ (int) $p->id ] ?? null;
    return $out;
}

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
        'SELECT p.id, p.game_id, p.slot, p.locked_at, p.start_utc, p.player_id, p.market, p.line, p.side, p.bookmaker,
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
    $names = statsight_aip_team_names( $sport );
    $team  = fn( $id ) => $teams[ (int) $id ] ?? '';
    $info  = statsight_aip_player_info( $sport, array_column( $rows, 'player_id' ) );
    $league = STATSIGHT_AI_PICKS_HEADSHOT[ $sport ] ?? $sport;
    $games = [];
    foreach ( $rows as $r ) {
        $gid = (int) $r->game_id;
        if ( ! isset( $games[ $gid ] ) ) {
            $games[ $gid ] = [
                'game_id'   => $gid,
                'matchup'   => trim( $team( $r->away_id ) . ' at ' . $team( $r->home_id ) ),
                'start'     => statsight_ai_picks_time( $r->start_utc ),
                'start_utc' => $r->start_utc,
                'home'      => $names[ (int) $r->home_id ] ?? '',
                'away'      => $names[ (int) $r->away_id ] ?? '',
                'score'     => '',
                'started'   => strtotime( $r->start_utc . ' UTC' ) <= time(),
                'state'     => 'pre',
                'detail'    => '',
                'clock'     => '',
                'frac'      => null,
                'picks'     => [],
            ];
        }
        $pid = (int) $r->player_id;
        $games[ $gid ]['picks'][] = [
            'slot'     => (int) $r->slot,
            'player'   => $r->name ?: 'Player ' . $r->player_id,
            'pid'      => $pid,
            'team'     => $info[ $pid ][0] ?? '',
            'pos'      => $info[ $pid ][1] ?? '',
            'headshot' => "https://a.espncdn.com/combiner/i?img=/i/headshots/{$league}/players/full/{$pid}.png&w=96&h=70",
            'market'   => statsight_ai_picks_market_label( $r->market ),
            'mkey'     => $r->market,
            'side'     => $r->side,
            'line'     => (float) $r->line,
            'odds'     => statsight_ask_american( (float) $r->price ),
            'dec'      => (float) $r->price,
            'book'     => $r->bookmaker,
            'prob'     => round( (float) $r->model_prob * 100 ),
            'reason'   => $r->reason,
            'actual'   => null === $r->actual ? null : (float) $r->actual,
            'result'   => $r->result,
            'now'      => null,
            'best_now' => null,
            'half'     => 'halftime' === $kind ? ( json_decode( (string) $r->game_state, true )['cur'] ?? null ) : null,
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
        $g['clock']  = $box['clock'];
        $g['frac']   = $box['frac'];
        $g['score']  = $box['abbr'] && $box['score'] ? ( $box['abbr']['away'] ?? '' ) . ' ' . $box['score'] . ' ' . ( $box['abbr']['home'] ?? '' ) : $box['score'];
        foreach ( $g['picks'] as &$p ) {
            if ( ! $p['team'] && isset( $box['teams'][ $p['pid'] ] ) ) $p['team'] = $box['teams'][ $p['pid'] ];
            if ( null === $p['result'] && isset( $box['players'][ $p['pid'] ][ $p['mkey'] ] ) ) {
                $p['now'] = $box['players'][ $p['pid'] ][ $p['mkey'] ];
            }
        }
        unset( $p );
    }
    unset( $g );

    // Locked games not started yet: the best price on each pick right now.
    $want = [];
    $gmap = [];
    foreach ( $games as $gid => $g ) {
        if ( $g['started'] || 'pregame' !== $kind ) continue;
        $gmap[ $gid ] = [ $g['home'], $g['away'], $g['start_utc'] ];
        foreach ( $g['picks'] as $i => $p ) $want[ "$gid|$i" ] = [ $gid, $p['player'], $p['mkey'], $p['line'], $p['side'] ];
    }
    if ( $want ) {
        foreach ( statsight_aip_best_now( $sport, $want, $gmap ) as $key => $best ) {
            [ $gid, $i ] = explode( '|', $key );
            $games[ (int) $gid ]['picks'][ (int) $i ]['best_now'] = $best;
        }
    }

    // games that haven't locked yet: pregame in the next 24 hours; halftime also those under way (not past the half)
    $from    = 'halftime' === $kind ? gmdate( 'Y-m-d H:i:s', time() - 135 * MINUTE_IN_SECONDS ) : $now;
    $waiting = 'halftime' === $kind && ! in_array( $sport, STATSIGHT_AI_PICKS_HALF_SPORTS, true ) ? [] : ( $wpdb->get_results( $wpdb->prepare(
        'SELECT s.game_id, s.start_utc, s.home_team_id, s.away_team_id FROM ' . $t( 'slate_games' ) . ' s
         WHERE s.sport = %s AND s.start_utc > %s AND s.start_utc <= %s
           AND NOT EXISTS (SELECT 1 FROM ' . $t( 'ai_picks' ) . ' p WHERE p.game_id = s.game_id AND p.kind = %s)
         ORDER BY s.start_utc',
        $sport, $from, gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ), $kind
    ) ) ?: [] );
    $pending = [];
    foreach ( $waiting as $w ) {
        $started = strtotime( $w->start_utc . ' UTC' ) <= time();
        $row     = [
            'game_id'   => (int) $w->game_id,
            'matchup'   => trim( $team( $w->away_team_id ) . ' at ' . $team( $w->home_team_id ) ),
            'start'     => statsight_ai_picks_time( $w->start_utc ),
            'start_utc' => $w->start_utc,
            'started'   => $started,
            'locks'     => statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s', strtotime( $w->start_utc . ' UTC' ) - HOUR_IN_SECONDS ) ),
            'lock_utc'  => gmdate( 'Y-m-d H:i:s', strtotime( $w->start_utc . ' UTC' ) - HOUR_IN_SECONDS ),
        ];
        // Halftime: a game under way shows its clock and roughly when the half comes.
        if ( 'halftime' === $kind && $started ) {
            $box = statsight_ai_picks_espn_box( $sport, (int) $w->game_id );
            if ( $box && 'in' === $box['state'] ) {
                $row['clock'] = $box['clock'];
                $row['score'] = $box['abbr'] && $box['score'] ? ( $box['abbr']['away'] ?? '' ) . ' ' . $box['score'] . ' ' . ( $box['abbr']['home'] ?? '' ) : $box['score'];
                if ( null !== $box['frac'] && $box['frac'] < 0.5 && isset( STATSIGHT_LIVE_SPORTS[ $sport ] ) ) {
                    $cfg = STATSIGHT_LIVE_SPORTS[ $sport ];
                    $row['to_half'] = (int) round( ( 0.5 - $box['frac'] ) * $cfg['periods'] * $cfg['len'] * ( STATSIGHT_AI_PICKS_PACE[ $sport ] ?? 3 ) );
                }
            }
        }
        $pending[] = $row;
    }

    $today = wp_date( 'l, F j', null, new DateTimeZone( 'America/New_York' ) );
    return [ 'day' => $today, 'games' => array_values( $games ), 'waiting' => $pending, 'next' => $games || $pending ? null : statsight_aip_next_slate( $sport ) ];
}

/** The next day with games: its date, how many, and when the first picks lock. */
function statsight_aip_next_slate( string $sport ): ?array {
    global $wpdb;
    $first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(start_utc) FROM ' . statsight_ask_table( 'slate_games' ) . ' WHERE sport = %s AND start_utc > %s', $sport, gmdate( 'Y-m-d H:i:s' ) ) );
    if ( ! $first ) return null;
    $et    = new DateTimeZone( 'America/New_York' );
    $day   = ( new DateTime( $first, new DateTimeZone( 'UTC' ) ) )->setTimezone( $et );
    $start = ( clone $day )->setTime( 0, 0 )->setTimezone( new DateTimeZone( 'UTC' ) );
    $n     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . statsight_ask_table( 'slate_games' ) . ' WHERE sport = %s AND start_utc >= %s AND start_utc < %s',
        $sport, $start->format( 'Y-m-d H:i:s' ), ( clone $start )->modify( '+1 day' )->format( 'Y-m-d H:i:s' ) ) );
    return [ 'day' => $day->format( 'l, M j' ), 'games' => $n, 'lock' => statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s', strtotime( $first . ' UTC' ) - HOUR_IN_SECONDS ) ) ];
}

/** Games today (Eastern) per sport, for the sport tabs. */
function statsight_aip_counts(): array {
    global $wpdb;
    $et    = new DateTimeZone( 'America/New_York' );
    $start = ( new DateTime( 'now', $et ) )->setTime( 0, 0 )->setTimezone( new DateTimeZone( 'UTC' ) );
    $end   = ( clone $start )->modify( '+1 day' );
    $out   = array_fill_keys( array_keys( STATSIGHT_AI_PICKS_SPORTS ), 0 );
    foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT sport, COUNT(*) n FROM ' . statsight_ask_table( 'slate_games' ) . ' WHERE start_utc >= %s AND start_utc < %s GROUP BY sport',
        $start->format( 'Y-m-d H:i:s' ), $end->format( 'Y-m-d H:i:s' ) ) ) ?: [] as $r ) {
        if ( isset( $out[ $r->sport ] ) ) $out[ $r->sport ] = (int) $r->n;
    }
    return $out;
}

const STATSIGHT_AI_PICKS_PER_PAGE = 25;

/** The first day of the current season (Eastern) for the Season filter. */
function statsight_aip_season_start( string $sport ): string {
    $month = [ 'nba' => 10, 'nfl' => 9, 'mlb' => 3 ][ $sport ] ?? 1;
    $y     = (int) wp_date( 'Y' );
    if ( (int) wp_date( 'n' ) < $month ) $y--;
    return sprintf( '%d-%02d-01', $y, $month );
}

/**
 * Record for a sport, range ('7d' | '30d' | 'season') and type ('all' | 'pregame' | 'halftime'): record, units at
 * lock odds (1u a pick), ROI, average CLV, a by-market breakdown, and one page of graded picks, newest first.
 */
function statsight_ai_picks_record( string $sport, int $page = 1, string $range = '30d', string $type = 'all' ): array {
    global $wpdb;
    $t    = 'statsight_ask_table';
    $from = 'season' === $range ? statsight_aip_season_start( $sport ) : wp_date( 'Y-m-d', time() - ( '7d' === $range ? 7 : 30 ) * DAY_IN_SECONDS );
    $kind = in_array( $type, [ 'pregame', 'halftime' ], true ) ? $wpdb->prepare( ' AND p.kind = %s', $type ) : '';
    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT p.id, p.game_id, p.game_date, p.start_utc, p.kind, p.player_id, p.market, p.line, p.side, p.bookmaker, p.price, p.model_prob,
                p.actual, p.result, pl.name,
                COALESCE(s.home_team_id, g.home_team_id) home_id, COALESCE(s.away_team_id, g.away_team_id) away_id
         FROM ' . $t( 'ai_picks' ) . ' p
         LEFT JOIN ' . $t( 'players' ) . ' pl ON pl.player_id = p.player_id
         LEFT JOIN ' . $t( 'slate_games' ) . ' s ON s.game_id = p.game_id
         LEFT JOIN ' . $t( 'games' ) . " g ON g.game_id = p.game_id
         WHERE p.sport = %s AND p.result IS NOT NULL AND p.game_date >= %s$kind
         ORDER BY p.game_date DESC, p.start_utc DESC, p.game_id, p.kind, p.slot",
        $sport, $from
    ) ) ?: [];

    $clv   = statsight_aip_clv( $sport, $rows );
    $units = fn( $r ) => 'win' === $r->result ? (float) $r->price - 1 : ( 'loss' === $r->result ? -1.0 : 0.0 );
    $w = $l = 0;
    $u = 0.0;
    $clvs   = [];
    $market = [];
    foreach ( $rows as $r ) {
        if ( 'win' === $r->result ) $w++;
        if ( 'loss' === $r->result ) $l++;
        $u += $units( $r );
        if ( null !== ( $clv[ (int) $r->id ] ?? null ) ) $clvs[] = $clv[ (int) $r->id ];
        $m = statsight_ai_picks_market_label( $r->market );
        $market[ $m ] ??= [ 'market' => $m, 'w' => 0, 'l' => 0, 'u' => 0.0 ];
        if ( 'win' === $r->result ) $market[ $m ]['w']++;
        if ( 'loss' === $r->result ) $market[ $m ]['l']++;
        $market[ $m ]['u'] += $units( $r );
    }
    usort( $market, fn( $a, $b ) => ( $b['w'] + $b['l'] ) <=> ( $a['w'] + $a['l'] ) );
    $n     = $w + $l;
    $pages = max( 1, (int) ceil( count( $rows ) / STATSIGHT_AI_PICKS_PER_PAGE ) );
    $page  = min( max( 1, $page ), $pages );
    $teams = statsight_ai_picks_teams( $sport );
    $team  = fn( $id ) => $teams[ (int) $id ] ?? '';

    return [
        'range'   => $range,
        'type'    => $type,
        'stats'   => [
            'w' => $w, 'l' => $l, 'n' => $n,
            'units' => round( $u, 2 ),
            'roi'   => $n ? round( $u / $n * 100, 1 ) : null,
            'clv'   => $clvs ? round( array_sum( $clvs ) / count( $clvs ), 1 ) : null,
            'clv_n' => count( $clvs ),
        ],
        'markets' => array_map( fn( $m ) => [ 'market' => $m['market'], 'w' => $m['w'], 'l' => $m['l'], 'u' => round( $m['u'], 2 ) ], array_values( $market ) ),
        'page'    => $page,
        'pages'   => $pages,
        'rows'    => array_map( fn( $r ) => [
            'date'   => wp_date( 'M j', strtotime( $r->game_date . ' 12:00:00' ) ),
            'game'   => trim( $team( $r->away_id ) . ' at ' . $team( $r->home_id ) ),
            'player' => $r->name ?: 'Player ' . $r->player_id,
            'side'   => $r->side,
            'line'   => (float) $r->line,
            'market' => statsight_ai_picks_market_label( $r->market ),
            'odds'   => statsight_ask_american( (float) $r->price ),
            'prob'   => round( (float) $r->model_prob * 100 ),
            'clv'    => $clv[ (int) $r->id ] ?? null,
            'kind'   => $r->kind,
            'actual' => null === $r->actual ? null : (float) $r->actual,
            'result' => $r->result,
        ], array_slice( $rows, ( $page - 1 ) * STATSIGHT_AI_PICKS_PER_PAGE, STATSIGHT_AI_PICKS_PER_PAGE ) ),
    ];
}

/** Last 30 days, all pick types: "61–48" and units, for the header chip. */
function statsight_aip_rec30( string $sport ): array {
    $key = "statsight_aip_rec30_$sport";
    $r   = get_transient( $key );
    if ( false === $r ) {
        $s = statsight_ai_picks_record( $sport, 1, '30d', 'all' )['stats'];
        $r = [ 'w' => $s['w'], 'l' => $s['l'], 'units' => $s['units'] ];
        set_transient( $key, $r, 10 * MINUTE_IN_SECONDS );
    }
    return $r;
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
    $page  = max( 1, (int) ( $_REQUEST['page'] ?? 1 ) );
    $range = in_array( $_REQUEST['range'] ?? '', [ '7d', '30d', 'season' ], true ) ? $_REQUEST['range'] : '30d';
    $type  = in_array( $_REQUEST['type'] ?? '', [ 'all', 'pregame', 'halftime' ], true ) ? $_REQUEST['type'] : 'all';
    $key   = 'record' === $view ? "statsight_aip2_record_{$sport}_{$range}_{$type}_{$page}" : "statsight_aip2_{$view}_{$sport}";
    $data  = get_transient( $key );
    if ( false === $data ) {
        $data = 'record' === $view ? statsight_ai_picks_record( $sport, $page, $range, $type ) : statsight_ai_picks_cards( $sport, $view );
        set_transient( $key, $data, 'record' === $view ? 10 * MINUTE_IN_SECONDS : 30 );
    }
    $counts = get_transient( 'statsight_aip_counts' );
    if ( false === $counts ) {
        $counts = statsight_aip_counts();
        set_transient( 'statsight_aip_counts', $counts, 5 * MINUTE_IN_SECONDS );
    }
    wp_send_json_success( [ 'ready' => true, 'counts' => $counts, 'rec30' => statsight_aip_rec30( $sport ), 'now' => statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s' ) ) ] + $data );
}
add_action( 'wp_ajax_statsight_ai_picks', 'statsight_ajax_ai_picks' );
add_action( 'wp_ajax_nopriv_statsight_ai_picks', 'statsight_ajax_ai_picks' );

/**
 * "Notify me" on AI Picks (signed-in users): when a game's picks lock, when its halftime picks drop, or when the
 * next slate's first picks lock. Kept in user meta statsight_aip_notify:
 *   { games: { game_id: 1 }, half: { game_id: 1 }, slate: { sport: 1 } }
 * GET returns it; POST op=set|unset, what=game|half|slate, id (game id or sport).
 */
add_action( 'wp_ajax_statsight_aip_notify', 'statsight_ajax_aip_notify' );
function statsight_ajax_aip_notify(): void {
    check_ajax_referer( 'statsight_aip', 'nonce' );
    $user = get_current_user_id();
    $subs = json_decode( (string) get_user_meta( $user, 'statsight_aip_notify', true ), true );
    $subs = is_array( $subs ) ? $subs + [ 'games' => [], 'half' => [], 'slate' => [] ] : [ 'games' => [], 'half' => [], 'slate' => [] ];
    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        $what = [ 'game' => 'games', 'half' => 'half', 'slate' => 'slate' ][ $_POST['what'] ?? '' ] ?? null;
        $id   = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
        if ( ! $what || '' === $id ) wp_send_json_error( [ 'message' => 'Bad request.' ], 400 );
        if ( 'set' === ( $_POST['op'] ?? '' ) ) $subs[ $what ][ $id ] = time();
        else unset( $subs[ $what ][ $id ] );
        foreach ( [ 'games', 'half' ] as $k ) {                      // forget subscriptions for games long gone
            $subs[ $k ] = array_filter( $subs[ $k ], fn( $t ) => $t > time() - 2 * DAY_IN_SECONDS );
        }
        update_user_meta( $user, 'statsight_aip_notify', wp_json_encode( $subs ) );
    }
    wp_send_json_success( $subs );
}

/** Runs with the per-minute notifications cron: tells subscribers when the picks they asked about have locked. */
add_action( 'statsight_send_notifications', 'statsight_aip_notify_cron', 20 );
function statsight_aip_notify_cron(): void {
    if ( ! statsight_ai_picks_ready() || ! get_option( 'statsight_ai_picks_public', false ) ) return;
    global $wpdb;
    $users = get_users( [ 'meta_key' => 'statsight_aip_notify', 'meta_compare' => 'EXISTS', 'fields' => 'ID', 'number' => -1 ] );
    if ( ! $users ) return;
    // Picks locked in the last 6 hours: game => [ sport, kind, matchup, first picks ]
    $rows   = $wpdb->get_results( $wpdb->prepare(
        'SELECT p.sport, p.game_id, p.kind, p.locked_at, p.side, p.line, p.market, pl.name, s.home_team_id, s.away_team_id FROM ' . statsight_ask_table( 'ai_picks' ) . ' p
         LEFT JOIN ' . statsight_ask_table( 'players' ) . ' pl ON pl.player_id = p.player_id
         LEFT JOIN ' . statsight_ask_table( 'slate_games' ) . ' s ON s.game_id = p.game_id
         WHERE p.locked_at >= %s ORDER BY p.locked_at, p.slot',
        gmdate( 'Y-m-d H:i:s', time() - 6 * HOUR_IN_SECONDS )
    ) ) ?: [];
    $locked = [];
    $teams  = [];
    foreach ( $rows as $r ) {
        $teams[ $r->sport ] ??= statsight_ai_picks_teams( $r->sport );
        $k = $r->kind . '|' . $r->game_id;
        $locked[ $k ] ??= [ 'sport' => $r->sport, 'kind' => $r->kind, 'game' => (string) $r->game_id, 'at' => $r->locked_at,
            'matchup' => trim( ( $teams[ $r->sport ][ (int) $r->away_team_id ] ?? '' ) . ' at ' . ( $teams[ $r->sport ][ (int) $r->home_team_id ] ?? '' ) ), 'picks' => [] ];
        $locked[ $k ]['picks'][] = "{$r->name} " . ucfirst( $r->side ) . ' ' . ( (float) $r->line ) . ' ' . statsight_ai_picks_market_label( $r->market );
    }
    if ( ! $locked ) return;
    foreach ( $users as $user_id ) {
        $subs = json_decode( (string) get_user_meta( $user_id, 'statsight_aip_notify', true ), true );
        if ( ! is_array( $subs ) ) continue;
        $changed = false;
        foreach ( $locked as $l ) {
            $hit = 'halftime' === $l['kind'] ? isset( $subs['half'][ $l['game'] ] )
                 : ( isset( $subs['games'][ $l['game'] ] ) || ( isset( $subs['slate'][ $l['sport'] ] ) && strtotime( $l['at'] . ' UTC' ) >= $subs['slate'][ $l['sport'] ] ) );
            if ( ! $hit ) continue;
            $title = ( 'halftime' === $l['kind'] ? 'Halftime picks: ' : 'AI Picks locked: ' ) . $l['matchup'];
            $body  = implode( ' · ', array_slice( $l['picks'], 0, 2 ) ) . ( count( $l['picks'] ) > 2 ? ' +' . ( count( $l['picks'] ) - 2 ) . ' more' : '' );
            $url   = home_url( '/ai-picks/' );
            statsight_send_push_to_user( (int) $user_id, $title, $body, $url );
            statsight_send_notif_email( (int) $user_id, $title, '<h2 style="margin:0 0 8px;font-size:1.1rem;color:#f0f2f7;">' . esc_html( $title ) . '</h2><ul style="padding-left:18px;color:#f0f2f7;">'
                . implode( '', array_map( fn( $p ) => '<li style="margin:4px 0;">' . esc_html( $p ) . '</li>', $l['picks'] ) ) . '</ul><a href="' . esc_url( $url ) . '" style="display:inline-block;margin-top:16px;padding:10px 20px;background:#2e7cf6;color:#fff;border-radius:6px;text-decoration:none;font-weight:600;">See the picks &rarr;</a>' );
            if ( 'halftime' === $l['kind'] ) unset( $subs['half'][ $l['game'] ] );
            else { unset( $subs['games'][ $l['game'] ] ); unset( $subs['slate'][ $l['sport'] ] ); }
            $changed = true;
        }
        if ( $changed ) update_user_meta( $user_id, 'statsight_aip_notify', wp_json_encode( $subs ) );
    }
}
