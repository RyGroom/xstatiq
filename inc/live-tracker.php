<?php
/**
 * Live Tracker (Pro): every player in today's live NBA and NFL games with where he stands against his line - stat so
 * far, game time left, his playing time vs usual, the projected final - plus warning flags (injury tag today, back
 * from an injury absence, foul trouble, blowout) and highlights at the top.
 *
 * No Odds API calls of its own: box scores and clock from ESPN (cached 30-45 s), each player's last 10 games and
 * today's injury report from the engine's tables, live lines from the props cache the crons keep fresh, and the
 * pregame main line saved by statsight_fetch_and_cache_props() before the start.
 *
 * NBA projections are Ask AI's (statsight_ask_live_projection: minutes left, game script, fouls). NFL projections are
 * a simpler heuristic (statsight_live_nfl_projection) and have no graded record yet.
 *
 * NBA highlights follow the live-alert record (engine live_alerts, Oct 20 - Nov 26 2026, one row per player, market
 * and side): overs on players running well ahead of their usual pace beat the promised hit rate by 2-5 pts, and slow
 * starters with under 24 minutes left mostly stayed under. A month of data: treat it as a lean, not a rule. NFL
 * highlights use the same rules untested, and the page says so.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sports: ESPN path, Odds API sport, clock (periods x length, overtime length), when "late" starts (game minutes
 * left), how much of the game must be played before highlights (one long NFL play skews the first quarter), and
 * markets: our key => [ Odds API key, label ].
 */
const STATSIGHT_LIVE_SPORTS = [
    'nba' => [
        'label' => 'NBA', 'path' => 'basketball/nba', 'odds' => 'basketball_nba', 'periods' => 4, 'len' => 12, 'ot' => 5, 'late' => 24, 'settle' => 0.15,
        'markets' => [
            'pts'  => [ 'player_points', 'PTS' ],
            'reb'  => [ 'player_rebounds', 'REB' ],
            'ast'  => [ 'player_assists', 'AST' ],
            'fg3m' => [ 'player_threes', '3PM' ],
            'pra'  => [ 'player_points_rebounds_assists', 'PRA' ],
        ],
    ],
    'nfl' => [
        'label' => 'NFL', 'path' => 'football/nfl', 'odds' => 'americanfootball_nfl', 'periods' => 4, 'len' => 15, 'ot' => 10, 'late' => 30, 'settle' => 0.3,
        'markets' => [
            'rec_yds'  => [ 'player_reception_yds', 'Rec yds' ],
            'rec'      => [ 'player_receptions', 'Receptions' ],
            'rush_yds' => [ 'player_rush_yds', 'Rush yds' ],
            'rush_att' => [ 'player_rush_attempts', 'Carries' ],
            'pass_yds' => [ 'player_pass_yds', 'Pass yds' ],
            'pass_att' => [ 'player_pass_attempts', 'Pass att' ],
            'pass_cmp' => [ 'player_pass_completions', 'Completions' ],
            'pass_td'  => [ 'player_pass_tds', 'Pass TDs' ],
            'td'       => [ 'player_anytime_td', 'Anytime TD' ],
        ],
    ],
];
const STATSIGHT_LIVE_HOT        = 1.25;   // running hot: 125%+ of his usual output for the time he's played
const STATSIGHT_LIVE_COLD       = 0.6;    // slow start: under 60%
const STATSIGHT_LIVE_BACK_GAMES = 3;      // NBA "back from injury": an injury absence within his last 3 games
const STATSIGHT_LIVE_BACK_DAYS  = 21;     // NFL "back from injury": listed out within the last 3 weeks

/** ESPN's game summary for one game (raw, cached 45 s). Shared with AI Picks' live tracking. */
function statsight_espn_summary( string $path, int $game_id ): array {
    $key  = 'statsight_espn_sum_' . md5( $path ) . '_' . $game_id;
    $data = get_transient( $key );
    if ( false === $data ) {
        $r    = wp_remote_get( "https://site.api.espn.com/apis/site/v2/sports/$path/summary?event=$game_id", [ 'timeout' => 8 ] );
        $data = ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) === 200
            ? ( json_decode( wp_remote_retrieve_body( $r ), true ) ?: [] ) : [];
        set_transient( $key, $data, 45 );
    }
    return $data;
}

/**
 * Game minutes played and left from an ESPN status: its period and clock (scoreboard), or else its short text
 * ("6:12 - 3rd", "45.2 - 4th", "Halftime", "End of 3rd", "2:10 - OT", "Final"). $cfg: a STATSIGHT_LIVE_SPORTS entry.
 */
function statsight_live_clock( array $status, array $cfg ): array {
    $type   = $status['type'] ?? [];
    $period = (int) ( $status['period'] ?? 0 );
    $left   = isset( $status['clock'] ) ? (float) $status['clock'] / 60 : null;   // minutes left in the period
    $detail = (string) ( $type['shortDetail'] ?? '' );
    $reg    = $cfg['periods'] * $cfg['len'];
    $at     = function ( int $period, float $left ) use ( $cfg, $reg ): array {
        if ( $period <= $cfg['periods'] ) {
            $played = ( $period - 1 ) * $cfg['len'] + ( $cfg['len'] - $left );
            return [ 'played' => round( $played, 1 ), 'left' => round( $reg - $played, 1 ), 'total' => (float) $reg ];
        }
        $total = $reg + ( $period - $cfg['periods'] ) * $cfg['ot'];
        return [ 'played' => round( $total - $left, 1 ), 'left' => round( $left, 1 ), 'total' => (float) $total ];
    };
    if ( ( $type['state'] ?? '' ) === 'post' ) {
        return [ 'played' => (float) $reg, 'left' => 0.0, 'total' => (float) $reg ];
    }
    if ( ( $type['name'] ?? '' ) === 'STATUS_HALFTIME' || stripos( $detail, 'half' ) !== false ) {
        return [ 'played' => $reg / 2, 'left' => $reg / 2, 'total' => (float) $reg ];
    }
    if ( $period > 0 && null !== $left ) {
        return $at( $period, $left );
    }
    $p = preg_match( '/(\d)(?:st|nd|rd|th)\b/i', $detail, $q ) ? (int) $q[1]
       : ( preg_match( '/(\d?)OT\b/i', $detail, $o ) ? $cfg['periods'] + max( 1, (int) $o[1] ) : 0 );
    if ( ! $p ) {
        return [ 'played' => 0.0, 'left' => (float) $reg, 'total' => (float) $reg ];
    }
    $len = $p > $cfg['periods'] ? $cfg['ot'] : $cfg['len'];
    if ( stripos( $detail, 'end' ) === 0 ) {
        $l = 0.0;
    } elseif ( preg_match( '/^(\d+):(\d+)/', $detail, $c ) ) {
        $l = (int) $c[1] + (int) $c[2] / 60;
    } elseif ( preg_match( '/^(\d+(?:\.\d+)?) -/', $detail, $c ) ) {
        $l = (float) $c[1] / 60;
    } else {
        $l = (float) $len;
    }
    return $at( $p, $l );
}

/** NBA game script for a team from the margin and the share of the game left (same rules as Ask AI). */
function statsight_live_script( int $margin, float $frac_left ): string {
    $m = abs( $margin );
    return match ( true ) {
        ( $m >= 30 && $frac_left <= 0.5 ) || ( $m >= 25 && $frac_left <= 0.35 ) || ( $m >= 20 && $frac_left <= 0.2 ) || ( $m >= 16 && $frac_left <= 0.08 ) => 'blowout',
        $m >= 12 && $frac_left <= 0.25 => 'comfortable lead',
        $m <= 6 && $frac_left <= 0.3   => 'close late',
        default                        => 'competitive',
    };
}

/** NFL blowout: starters likely to come out. */
function statsight_live_nfl_blowout( int $margin, float $frac_left ): bool {
    $m = abs( $margin );
    return ( $m >= 28 && $frac_left <= 0.5 ) || ( $m >= 21 && $frac_left <= 0.25 ) || ( $m >= 17 && $frac_left <= 0.1 );
}

/** NBA foul trouble for the share of the game left. */
function statsight_live_foul_trouble( int $fouls, float $frac_left ): bool {
    return $fouls >= 5 || ( $fouls >= 4 && $frac_left > 0.2 ) || ( $fouls >= 3 && $frac_left > 0.5 );
}

/**
 * NFL projected finals: tonight's per-game rate (stat / share of the game played) blended with his last-10 average,
 * trusting tonight more as the game goes on (touchdowns: last-10 rate only), times the share left - nudged for game script (a trailing team throws
 * more and runs less, a leading one the reverse) and, in a blowout, cut for the leading team's regulars (its
 * backups gain) and slightly for the trailing team's. A heuristic with no graded record yet: once NFL live
 * snapshots are logged, fit these the way the NBA minutes multipliers were (statsight_ask_live_projection).
 */
function statsight_live_nfl_projection( array $now, ?array $usual, float $played, float $left, int $margin, bool $starter ): array {
    $pass  = 1.0;
    $rush  = 1.0;
    if ( $left <= 0.5 || abs( $margin ) >= 17 ) {
        $m = $margin;                                                // + leading
        if ( $m <= -17 ) {
            [ $pass, $rush ] = [ 1.25, 0.65 ];
        } elseif ( $m <= -9 ) {
            [ $pass, $rush ] = [ 1.15, 0.8 ];
        } elseif ( $m >= 17 ) {
            [ $pass, $rush ] = [ 0.75, 1.25 ];
        } elseif ( $m >= 9 ) {
            [ $pass, $rush ] = [ 0.85, 1.15 ];
        }
    }
    // Blowout: the leading team pulls its regulars and its backups take the work (mostly the run game); the trailing
    // team keeps its regulars in longer to throw (garbage-time passing comes from the pass tilt above).
    $sit = 1.0;
    if ( statsight_live_nfl_blowout( $margin, $left ) ) {
        $sit = $margin > 0 ? ( $starter ? 0.4 : 1.5 ) : ( $starter ? 0.8 : 1.1 );
    }
    $out = [];
    foreach ( $now as $mk => $v ) {
        $u    = $usual[ $mk ] ?? null;
        $tng  = $played >= 0.1 ? $v / $played : null;               // tonight, per full game
        // one long play swings tonight's rate, so it earns weight slowly (a third at halftime); touchdowns are too
        // rare to extrapolate at all: the rest of the game is his usual rate
        $w    = null === $u ? 1.0 : ( null === $tng || 'td' === $mk ? 0.0 : $played / ( $played + 1.0 ) );
        $rate = $w * ( $tng ?? 0 ) + ( 1 - $w ) * ( $u ?? 0 );
        $tilt = str_starts_with( $mk, 'rush' ) ? $rush : ( 'td' === $mk ? 1.0 : $pass );
        $out[ $mk ] = round( $v + max( 0.0, $rate * $left * $tilt * $sit ), 'td' === $mk ? 2 : 1 );
    }
    return $out;
}

/**
 * NBA: each player's last 10 games played (averages) and his recent injury absences, from the engine's game logs.
 *
 * @return array<int, array{last10: ?array, flag: ?array}>
 */
function statsight_live_history_nba( array $player_ids, array $game_ids = [] ): array {
    global $wpdb;
    if ( ! $player_ids ) {
        return [];
    }
    $ids  = implode( ',', array_map( 'intval', $player_ids ) );
    $skip = $game_ids ? ' AND g.game_id NOT IN (' . implode( ',', array_map( 'intval', $game_ids ) ) . ')' : '';   // not today's game
    $rows = $wpdb->get_results(
        'SELECT p.player_id, p.dnp, p.dnp_reason, p.minutes, p.pts, p.reb, p.ast, p.fg3m, p.pf, g.game_date
         FROM ' . statsight_ask_table( 'player_games' ) . ' p JOIN ' . statsight_ask_table( 'games' ) . " g ON g.game_id = p.game_id
         WHERE g.sport = 'nba' AND p.player_id IN ($ids) AND g.game_date >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)$skip
         ORDER BY g.game_date DESC"
    ) ?: [];
    $by = [];
    foreach ( $rows as $r ) {
        $by[ (int) $r->player_id ][] = $r;
    }
    $out = [];
    foreach ( $by as $pid => $list ) {
        $played = array_values( array_filter( $list, fn( $r ) => ! $r->dnp && (float) $r->minutes > 0 ) );
        $ten    = array_slice( $played, 0, 10 );
        $avg    = fn( string $c ) => $ten ? round( array_sum( array_map( fn( $r ) => (float) $r->$c, $ten ) ) / count( $ten ), 1 ) : null;
        $last10 = $ten ? [ 'games' => count( $ten ), 'minutes' => $avg( 'minutes' ), 'pts' => $avg( 'pts' ), 'reb' => $avg( 'reb' ),
                           'ast' => $avg( 'ast' ), 'fg3m' => $avg( 'fg3m' ), 'pf' => $avg( 'pf' ) ] : null;
        if ( $last10 ) {
            $last10['pra'] = round( $last10['pts'] + $last10['reb'] + $last10['ast'], 1 );
        }
        // injury absences in his last 10 team games, and how many games he's been back since the latest one
        $missed = 0;
        $reason = '';
        $back   = null;
        foreach ( array_slice( $list, 0, 10 ) as $i => $r ) {
            $injury = $r->dnp && $r->dnp_reason && ! preg_match( "/coach|decision|rest|suspend|personal|not with team|g league/i", $r->dnp_reason );
            if ( $injury ) {
                $missed++;
                $reason = $reason ?: ucfirst( strtolower( $r->dnp_reason ) );
                $back   = $back ?? $i;                               // games played since the latest injury absence
            }
        }
        $flag = $missed && null !== $back && $back <= STATSIGHT_LIVE_BACK_GAMES
            ? [ 'kind' => 'returning', 'label' => 'Back from injury',
                'detail' => "Missed $missed of his team's last 10 games ($reason); "
                          . ( $back ? "$back game" . ( 1 === $back ? '' : 's' ) . ' back before tonight.' : 'first game back.' ) ]
            : null;
        $out[ $pid ] = [ 'last10' => $last10, 'flag' => $flag ];
    }
    return $out;
}

/**
 * NFL: each player's last 10 games (averages, snap share, position) from the engine's game logs, and whether the
 * injury report had him out in the last three weeks (box scores don't list who sat, so the report is the record).
 *
 * @return array<int, array{last10: ?array, flag: ?array}>
 */
function statsight_live_history_nfl( array $player_ids, array $game_ids = [] ): array {
    global $wpdb;
    if ( ! $player_ids ) {
        return [];
    }
    $ids  = implode( ',', array_map( 'intval', $player_ids ) );
    $skip = $game_ids ? ' AND g.game_id NOT IN (' . implode( ',', array_map( 'intval', $game_ids ) ) . ')' : '';   // not today's game
    $rows = $wpdb->get_results(
        'SELECT p.player_id, p.pass_yds, p.pass_att, p.pass_cmp, p.pass_td, p.rush_yds, p.rush_att, p.rec, p.rec_yds,
                p.rush_td + p.rec_td td, u.snap_pct, g.game_date
         FROM ' . statsight_ask_table( 'nfl_player_games' ) . ' p JOIN ' . statsight_ask_table( 'games' ) . ' g ON g.game_id = p.game_id
         LEFT JOIN ' . statsight_ask_table( 'nfl_usage' ) . " u ON u.game_id = p.game_id AND u.player_id = p.player_id
         WHERE g.sport = 'nfl' AND p.player_id IN ($ids) AND g.game_date >= DATE_SUB(CURDATE(), INTERVAL 400 DAY)$skip
         ORDER BY g.game_date DESC"
    ) ?: [];
    $by = [];
    foreach ( $rows as $r ) {
        if ( count( $by[ (int) $r->player_id ] ?? [] ) < 10 ) {
            $by[ (int) $r->player_id ][] = $r;
        }
    }
    $outs = [];
    foreach ( $wpdb->get_results( $wpdb->prepare(
        'SELECT player_id, status, comment, MAX(fetched_at) last FROM ' . statsight_ask_table( 'injuries' ) . "
         WHERE sport = 'nfl' AND player_id IN ($ids) AND fetched_at >= %s AND status IN ('Out', 'Doubtful', 'Injured Reserve')
         GROUP BY player_id, status, comment ORDER BY last DESC",
        gmdate( 'Y-m-d H:i:s', time() - STATSIGHT_LIVE_BACK_DAYS * DAY_IN_SECONDS )
    ) ) ?: [] as $o ) {
        $outs[ (int) $o->player_id ] ??= $o;
    }
    $out = [];
    foreach ( array_unique( array_map( 'intval', $player_ids ) ) as $pid ) {
        $ten    = $by[ $pid ] ?? [];
        $avg    = fn( string $c ) => $ten ? round( array_sum( array_map( fn( $r ) => (float) $r->$c, $ten ) ) / count( $ten ), 2 ) : null;
        $snaps  = array_filter( array_map( fn( $r ) => $r->snap_pct, $ten ), fn( $v ) => null !== $v );
        $last10 = $ten ? [ 'games' => count( $ten ), 'snap' => $snaps ? round( array_sum( $snaps ) / count( $snaps ), 2 ) : null ] : null;
        foreach ( [ 'pass_yds', 'pass_att', 'pass_cmp', 'pass_td', 'rush_yds', 'rush_att', 'rec', 'rec_yds', 'td' ] as $c ) {
            if ( $last10 ) {
                $last10[ $c ] = $avg( $c );
            }
        }
        $o    = $outs[ $pid ] ?? null;
        $flag = $o ? [ 'kind' => 'returning', 'label' => 'Back from injury',
                       'detail' => "Listed {$o->status} on " . wp_date( 'M j', strtotime( $o->last . ' UTC' ) ) . ( $o->comment ? ": {$o->comment}" : '.' ) ]
                   : null;
        $out[ $pid ] = [ 'last10' => $last10, 'flag' => $flag ];
    }
    return $out;
}

/** Today's injury-report entry per player (engine slate_games.outs) for the given games. */
function statsight_live_report( string $sport, array $game_ids ): array {
    global $wpdb;
    if ( ! $game_ids ) {
        return [];
    }
    $ids  = implode( ',', array_map( 'intval', $game_ids ) );
    $out  = [];
    foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT outs FROM ' . statsight_ask_table( 'slate_games' ) . " WHERE sport = %s AND game_id IN ($ids)", $sport ) ) ?: [] as $json ) {
        foreach ( json_decode( (string) $json, true ) ?: [] as $list ) {
            foreach ( $list as $o ) {
                if ( ! empty( $o['player_id'] ) && ( $o['status'] ?? 'Active' ) !== 'Active' ) {
                    $out[ (int) $o['player_id'] ] = [ 'status' => $o['status'], 'comment' => (string) ( $o['comment'] ?? '' ) ];
                }
            }
        }
    }
    return $out;
}

/**
 * Live and pregame main lines per normalised player name and market for the odds event matching these teams,
 * with the best over / under price at the live line. Reads the props cache only.
 */
function statsight_live_lines( array $cfg, string $home, string $away ): array {
    $same = fn( $a, $b ) => ( $x = statsight_normalise_team_name( $a ) ) === ( $y = statsight_normalise_team_name( $b ) )
                            || str_contains( $x, $y ) || str_contains( $y, $x );
    foreach ( statsight_get_events_for_sport( $cfg['odds'] )['days'] ?? [] as $day ) {   // cached; the events list costs no credits
        foreach ( $day['events'] ?? [] as $ev ) {
            if ( ! $same( $ev['home_team'] ?? '', $home ) || ! $same( $ev['away_team'] ?? '', $away )
                 || abs( strtotime( $ev['commence_time'] ?? '' ) - time() ) > 8 * HOUR_IN_SECONDS ) {
                continue;
            }
            $live = get_transient( 'statsight_props2_' . $ev['id'] ) ?: [];
            $pre  = get_transient( 'statsight_pregame_lines_' . $ev['id'] ) ?: [];
            $out  = [];
            foreach ( $cfg['markets'] as $mk => [ $api ] ) {
                foreach ( $live['default_lines'][ $api ] ?? [] as $player => $line ) {
                    $books = $live['props'][ $api ][ $player ][ $line ] ?? [];
                    $over  = array_filter( array_column( $books, 'over' ), 'is_numeric' );
                    $under = array_filter( array_column( $books, 'under' ), 'is_numeric' );
                    $out[ statsight_normalize_name( $player ) ][ $mk ]['live'] = [
                        'line'  => (float) $line,
                        'over'  => $over ? statsight_fmt_odds( (int) max( $over ) ) : null,
                        'under' => $under ? statsight_fmt_odds( (int) max( $under ) ) : null,
                    ];
                }
                foreach ( $pre[ $api ] ?? [] as $player => $line ) {
                    $out[ statsight_normalize_name( $player ) ][ $mk ]['pre'] = (float) $line;
                }
            }
            return [ 'lines' => $out, 'updated' => (int) ( $live['fetched_at'] ?? 0 ) ];
        }
    }
    return [ 'lines' => [], 'updated' => 0 ];
}

/** NBA box-score line for one athlete (keys => values) as our stats plus minutes and fouls. */
function statsight_live_box_nba( array $v ): array {
    $made = explode( '-', (string) ( $v['threePointFieldGoalsMade-threePointFieldGoalsAttempted'] ?? '0-0' ) );
    $s    = [ 'pts' => (int) ( $v['points'] ?? 0 ), 'reb' => (int) ( $v['rebounds'] ?? 0 ), 'ast' => (int) ( $v['assists'] ?? 0 ),
              'fg3m' => (int) $made[0] ];
    $s['pra'] = $s['pts'] + $s['reb'] + $s['ast'];
    return [ 'stats' => $s, 'min' => (float) ( $v['minutes'] ?? 0 ), 'pf' => (int) ( $v['fouls'] ?? 0 ) ];
}

/**
 * Every player in today's live games for a sport, plus the next start if nothing is live. Cached 30 s for everyone.
 * $game_ids (ESPN ids) skips the scoreboard and the cache, for checking the page against finished games.
 */
function statsight_live_tracker_data( string $sport = 'nba', ?array $game_ids = null ): array {
    $cfg    = STATSIGHT_LIVE_SPORTS[ $sport ];
    $cached = null === $game_ids ? get_transient( "statsight_live_tracker_$sport" ) : false;
    if ( false !== $cached ) {
        return $cached;
    }
    $sb = null === $game_ids ? get_transient( "statsight_live_sb_$sport" ) : [];
    if ( false === $sb ) {
        $r  = wp_remote_get( "https://site.api.espn.com/apis/site/v2/sports/{$cfg['path']}/scoreboard", [ 'timeout' => 8 ] );
        $sb = ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) === 200 ? ( json_decode( wp_remote_retrieve_body( $r ), true ) ?: [] ) : [];
        set_transient( "statsight_live_sb_$sport", $sb, 30 );
    }

    $games     = $game_ids ?? [];
    $next      = [];
    $sb_status = [];                                                // the scoreboard has the period and clock
    foreach ( null === $game_ids ? $sb['events'] ?? [] : [] as $e ) {
        $state = $e['status']['type']['state'] ?? '';
        if ( 'pre' === $state ) {
            $next[] = $e['date'] ?? '';
        }
        if ( 'in' === $state ) {
            $games[]                     = (int) $e['id'];
            $sb_status[ (int) $e['id'] ] = $e['status'];
        }
    }

    $report    = statsight_live_report( $sport, $games );
    $players   = [];
    $out_games = [];
    foreach ( $games as $gid ) {
        $sum   = statsight_espn_summary( $cfg['path'], $gid );
        $comp  = $sum['header']['competitions'][0] ?? [];
        $clock = statsight_live_clock( $sb_status[ $gid ] ?? $comp['status'] ?? [], $cfg );
        $teams = [];
        foreach ( $comp['competitors'] ?? [] as $c ) {
            $teams[ (string) ( $c['team']['id'] ?? '' ) ] = [ 'abbr' => $c['team']['abbreviation'] ?? '', 'name' => $c['team']['displayName'] ?? '',
                                                             'score' => (int) ( $c['score'] ?? 0 ), 'home' => ( $c['homeAway'] ?? '' ) === 'home' ];
        }
        $home  = current( array_filter( $teams, fn( $t ) => $t['home'] ) ) ?: [ 'name' => '', 'abbr' => '', 'score' => 0 ];
        $away  = current( array_filter( $teams, fn( $t ) => ! $t['home'] ) ) ?: [ 'name' => '', 'abbr' => '', 'score' => 0 ];
        $lines = statsight_live_lines( $cfg, $home['name'], $away['name'] );
        $out_games[] = [ 'id' => $gid, 'label' => "{$away['abbr']} {$away['score']} – {$home['abbr']} {$home['score']}",
                         'detail' => ( $sb_status[ $gid ] ?? $comp['status'] ?? [] )['type']['shortDetail'] ?? '',
                         'left' => $clock['left'], 'total' => $clock['total'], 'lines_updated' => $lines['updated'] ];

        foreach ( $sum['boxscore']['players'] ?? [] as $block ) {
            $tid    = (string) ( $block['team']['id'] ?? '' );
            $team   = $teams[ $tid ] ?? [ 'abbr' => '', 'score' => 0 ];
            $opp    = current( array_filter( $teams, fn( $t, $k ) => $k !== $tid, ARRAY_FILTER_USE_BOTH ) ) ?: [ 'score' => 0 ];
            $by_pid = [];                                            // NFL lists a player once per stat group
            foreach ( $block['statistics'] ?? [] as $st ) {
                $keys = $st['keys'] ?? [];
                $cat  = (string) ( $st['type'] ?? $st['name'] ?? '' );
                foreach ( $st['athletes'] ?? [] as $a ) {
                    $pid = (int) ( $a['athlete']['id'] ?? 0 );
                    $raw = $a['stats'] ?? [];
                    if ( ! $pid || ( $a['didNotPlay'] ?? false ) || ! $raw ) {
                        continue;
                    }
                    $v = array_combine( array_slice( $keys, 0, count( $raw ) ), array_slice( $raw, 0, count( $keys ) ) );
                    if ( 'nba' === $sport ) {
                        $by_pid[ $pid ] = statsight_live_box_nba( $v ) + [ 'starter' => (bool) ( $a['starter'] ?? false ) ];
                    } elseif ( in_array( $cat, [ 'passing', 'rushing', 'receiving' ], true ) ) {
                        $by_pid[ $pid ]['stats'] = array_merge( $by_pid[ $pid ]['stats'] ?? [], statsight_ai_picks_box_stats( 'nfl', $cat, $v ) );
                    } else {
                        continue;
                    }
                    $by_pid[ $pid ]['name'] = $a['athlete']['displayName'] ?? '';
                }
            }
            foreach ( $by_pid as $pid => $b ) {
                if ( 'nfl' === $sport ) {
                    $s     = $b['stats'] + array_fill_keys( [ 'pass_yds', 'pass_att', 'pass_cmp', 'pass_td', 'rush_yds', 'rush_att', 'rush_td', 'rec', 'rec_yds', 'rec_td' ], 0 );
                    $s['td'] = $s['rush_td'] + $s['rec_td'];
                    $b     = [ 'stats' => array_intersect_key( $s, $cfg['markets'] ), 'name' => $b['name'] ];
                }
                $players[] = $b + [
                    'pid'    => $pid,
                    'game'   => $gid,
                    'team'   => $team['abbr'],
                    'margin' => $team['score'] - $opp['score'],
                    'clock'  => $clock,
                    'lines'  => $lines['lines'][ statsight_normalize_name( $b['name'] ) ] ?? [],
                ];
            }
        }
    }

    $history = 'nba' === $sport ? statsight_live_history_nba( array_column( $players, 'pid' ), $games )
                                : statsight_live_history_nfl( array_column( $players, 'pid' ), $games );
    $rows    = [];
    foreach ( $players as $p ) {
        $h         = $history[ $p['pid'] ] ?? [ 'last10' => null, 'flag' => null ];
        $l10       = $h['last10'];
        $clock     = $p['clock'];
        $frac_left = $clock['total'] > 0 ? $clock['left'] / $clock['total'] : 0;
        $played    = 1 - $frac_left;
        $flags     = [];
        if ( isset( $report[ $p['pid'] ] ) ) {
            $flags[] = [ 'kind' => 'injury', 'label' => $report[ $p['pid'] ]['status'], 'detail' => $report[ $p['pid'] ]['comment'] ];
        }
        if ( $h['flag'] ) {
            $flags[] = $h['flag'];
        }

        if ( 'nba' === $sport ) {
            $script  = statsight_live_script( $p['margin'], $frac_left );
            $trouble = statsight_live_foul_trouble( $p['pf'], $frac_left );
            $proj    = statsight_ask_live_projection(
                [ 'starter' => $p['starter'], 'stats' => [ 'MIN' => $p['min'], 'PTS' => $p['stats']['pts'], 'REB' => $p['stats']['reb'],
                                                           'AST' => $p['stats']['ast'], '3PT' => $p['stats']['fg3m'] ] ],
                [ 'minutes_played' => $clock['played'], 'minutes_left' => $clock['left'], 'game_minutes' => $clock['total'] ],
                $script, $trouble, $l10
            );
            $finals = array_map( fn( $s ) => $s['projected_final'], $proj['stats'] );
            $finals['pra'] = array_sum( array_map( fn( $k ) => $finals[ $k ] ?? 0, [ 'pts', 'reb', 'ast' ] ) );
            $min_left = $proj['expected_minutes_left'];
            $done     = $p['min'] + $min_left > 0 ? $p['min'] / ( $p['min'] + $min_left ) : 0;
            $time     = round( $p['min'] ) . ' min' . ( ! empty( $l10['minutes'] ) ? ' of his usual ' . round( $l10['minutes'] ) : '' )
                      . ' · ~' . round( $min_left ) . ' left';
            $by_now   = fn( $usual ) => ( $usual && ! empty( $l10['minutes'] ) && $p['min'] > 0 ) ? $usual / $l10['minutes'] * $p['min'] : null;
            if ( $trouble ) {
                $flags[] = [ 'kind' => 'fouls', 'label' => "{$p['pf']} fouls", 'detail' => $p['starter']
                    ? 'Foul trouble: starters in this spot have played about 10% fewer of the remaining minutes.'
                    : 'Foul trouble, though bench players in this spot have kept their usual minutes.' ];
            }
            if ( 'blowout' === $script ) {
                $flags[] = [ 'kind' => 'blowout', 'label' => 'Blowout', 'detail' => $p['starter']
                    ? 'Starters have played about half their usual share of the time left in blowouts.'
                    : 'Rotation players have played a bit more than usual (about 15%) in blowouts.' ];
            }
            $starter = $p['starter'];
        } else {
            $starter = ( $l10['snap'] ?? 0 ) >= 0.6;                 // regular: 60%+ of snaps over his last 10
            $finals  = statsight_live_nfl_projection( $p['stats'], $l10, $played, $frac_left, $p['margin'], $starter );
            $done    = $played;
            $time    = ! empty( $l10['snap'] ) ? 'Usually plays ' . round( $l10['snap'] * 100 ) . '% of snaps' : 'No snap history';
            $by_now  = fn( $usual ) => $usual ? $usual * $played : null;
            if ( statsight_live_nfl_blowout( $p['margin'], $frac_left ) ) {
                $flags[] = [ 'kind' => 'blowout', 'label' => 'Blowout', 'detail' => $p['margin'] > 0
                    ? ( $starter ? 'His team is well ahead: regulars usually come out, so expect less from here.' : 'His team is well ahead: backups usually get extra snaps, mostly runs.' )
                    : ( $starter ? 'His team is well behind: regulars usually stay in and throw, though some come out late.' : 'His team is well behind: a few extra snaps for backups late.' ) ];
            }
        }

        $markets = [];
        foreach ( $cfg['markets'] as $mk => [ , $label ] ) {
            $now   = $p['stats'][ $mk ] ?? 0;
            $usual = $l10[ $mk ] ?? null;
            $exp   = $by_now( $usual );
            $markets[ $mk ] = [
                'label' => $label,
                'now'   => $now,
                'proj'  => $finals[ $mk ] ?? $now,
                'usual' => null === $usual ? null : round( $usual, 1 ),
                'pace'  => ( $exp && $exp >= 0.5 ) ? round( $now / $exp, 2 ) : null,   // vs his usual output for the time played
                'line'  => $p['lines'][ $mk ]['live'] ?? null,
                'pre'   => $p['lines'][ $mk ]['pre'] ?? null,
            ];
        }
        $rows[] = [
            'pid'        => $p['pid'],
            'game'       => $p['game'],
            'name'       => $p['name'],
            'team'       => $p['team'],
            'role'       => 'nba' === $sport ? ( $starter ? 'starter' : 'bench' ) : ( $l10 ? '' : 'no history' ),
            'played'     => 'nba' === $sport ? $p['min'] : $played * 60,
            'done'       => round( $done, 3 ),                        // share of his night done
            'time'       => $time,
            'game_left'  => $clock['left'],
            'game_total' => $clock['total'],
            'flags'      => $flags,
            'markets'    => $markets,
        ];
    }

    $data = [
        'sport'      => $sport,
        'label'      => $cfg['label'],
        'markets'    => array_map( fn( $m ) => $m[1], $cfg['markets'] ),
        'games'      => $out_games,
        'players'    => $rows,
        'highlights' => statsight_live_highlights( $rows, $cfg ),
        'tested'     => 'nba' === $sport,                            // highlights backed by graded live results
        'next_tip'   => $next ? statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s', (int) min( array_map( 'strtotime', $next ) ) ) ) : null,
        'updated'    => time(),
    ];
    if ( null === $game_ids ) {
        set_transient( "statsight_live_tracker_$sport", $data, 30 );
    }
    return $data;
}

/**
 * Highlights: players running hot whose projection is over the live line, and slow starters late in the game
 * whose projection is under it. Ranked by how far the projection is from the line, in rough standard deviations
 * (yardage lines are wider than counts). Anytime TD is yes/no, so it's left out.
 */
function statsight_live_highlights( array $rows, array $cfg ): array {
    $out = [];
    foreach ( $rows as $r ) {
        if ( $r['game_total'] <= 0 || ( $r['game_total'] - $r['game_left'] ) / $r['game_total'] < $cfg['settle'] ) {
            continue;                                                // too early to say anyone is hot or cold
        }
        foreach ( $r['markets'] as $mk => $m ) {
            if ( ! $m['line'] || null === $m['pace'] || 'td' === $mk ) {
                continue;
            }
            $line = $m['line']['line'];
            $sd   = str_contains( $mk, 'yds' ) ? max( 10.0, 0.45 * $line ) : sqrt( max( 1.0, $line ) );
            $step = str_contains( $mk, 'yds' ) ? max( 1.0, 0.08 * $line ) : 1.0;   // same band as the card's "on the line"
            $kind = null;
            if ( $m['pace'] >= STATSIGHT_LIVE_HOT && $m['proj'] - $line >= $step && $m['now'] <= $line ) {
                $kind = 'hot';
            } elseif ( $m['pace'] <= STATSIGHT_LIVE_COLD && $r['game_left'] < $cfg['late'] && $line - $m['proj'] >= $step ) {
                $kind = 'late';
            }
            if ( $kind ) {
                $out[] = [ 'pid' => $r['pid'], 'market' => $mk, 'kind' => $kind, 'score' => abs( $m['proj'] - $line ) / $sd ];
            }
        }
    }
    usort( $out, fn( $a, $b ) => $b['score'] <=> $a['score'] );
    // one highlight per player
    $seen = [];
    $out  = array_values( array_filter( $out, function ( $h ) use ( &$seen ) {
        if ( isset( $seen[ $h['pid'] ] ) ) {
            return false;
        }
        return $seen[ $h['pid'] ] = true;
    } ) );
    return array_slice( $out, 0, 6 );
}

/** AJAX: the tracker's data for one sport. Pro and up (admins always). */
function statsight_ajax_live_tracker(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        statsight_require_plan( 'pro' );
    }
    $sport = sanitize_key( wp_unslash( $_REQUEST['sport'] ?? 'nba' ) );
    wp_send_json_success( statsight_live_tracker_data( isset( STATSIGHT_LIVE_SPORTS[ $sport ] ) ? $sport : 'nba' ) );
}
add_action( 'wp_ajax_statsight_live_tracker', 'statsight_ajax_live_tracker' );
add_action( 'wp_ajax_nopriv_statsight_live_tracker', 'statsight_ajax_live_tracker' );
