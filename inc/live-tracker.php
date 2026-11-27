<?php
/**
 * Live Tracker (Pro): every player in tonight's NBA games with where he stands against his line - stat so far,
 * game time left, minutes played vs his usual, the projected final (statsight_ask_live_projection) - plus warning
 * flags (injury tag today, back from an injury absence, foul trouble, blowout) and highlights at the top.
 *
 * No Odds API calls of its own: box scores and clock from ESPN (cached 30-45 s), each player's last 10 games and
 * today's injury report from the engine's tables, live lines from the props cache the crons keep fresh, and the
 * pregame main line saved by statsight_fetch_and_cache_props() before tip.
 *
 * Highlights follow the live-alert record (engine live_alerts, Oct 20 - Nov 26 2026, one row per player, market and
 * side): overs on players running well ahead of their usual pace beat the promised hit rate by 2-5 pts, and slow
 * starters with under 24 minutes left mostly stayed under. A month of data: treat it as a lean, not a rule.
 */

defined( 'ABSPATH' ) || exit;

/** Markets tracked: our key => [ Odds API key, label, box-score field ]. */
const STATSIGHT_LIVE_MARKETS = [
    'pts'  => [ 'player_points', 'PTS', 'pts' ],
    'reb'  => [ 'player_rebounds', 'REB', 'reb' ],
    'ast'  => [ 'player_assists', 'AST', 'ast' ],
    'fg3m' => [ 'player_threes', '3PM', 'fg3m' ],
    'pra'  => [ 'player_points_rebounds_assists', 'PRA', 'pra' ],
];
const STATSIGHT_LIVE_HOT  = 1.25;   // running hot: 125%+ of his usual output for the minutes he's played
const STATSIGHT_LIVE_COLD = 0.6;    // slow start: under 60%
const STATSIGHT_LIVE_LATE = 24;     // "late": under 24 game minutes left
const STATSIGHT_LIVE_BACK_GAMES = 3;   // "back from injury": an injury absence within his last 3 games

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
 * Game minutes played and left (NBA: 4 x 12, overtime 5) from an ESPN status: its period and clock (scoreboard), or
 * else its short text ("6:12 - 3rd", "45.2 - 4th", "Halftime", "End of 3rd", "2:10 - OT", "Final").
 */
function statsight_live_clock( array $status ): array {
    $type   = $status['type'] ?? [];
    $period = (int) ( $status['period'] ?? 0 );
    $left   = isset( $status['clock'] ) ? (float) $status['clock'] / 60 : null;   // minutes left in the period
    $detail = (string) ( $type['shortDetail'] ?? '' );
    $at     = function ( int $period, float $left ): array {
        if ( $period <= 4 ) {
            $played = ( $period - 1 ) * 12 + ( 12 - $left );
            return [ 'played' => round( $played, 1 ), 'left' => round( 48 - $played, 1 ), 'total' => 48.0 ];
        }
        $total = 48 + ( $period - 4 ) * 5;
        return [ 'played' => round( $total - $left, 1 ), 'left' => round( $left, 1 ), 'total' => (float) $total ];
    };
    if ( ( $type['state'] ?? '' ) === 'post' ) {
        return [ 'played' => 48.0, 'left' => 0.0, 'total' => 48.0 ];
    }
    if ( ( $type['name'] ?? '' ) === 'STATUS_HALFTIME' || stripos( $detail, 'half' ) !== false ) {
        return [ 'played' => 24.0, 'left' => 24.0, 'total' => 48.0 ];
    }
    if ( $period > 0 && null !== $left ) {
        return $at( $period, $left );
    }
    $p = preg_match( '/(\d)(?:st|nd|rd|th)\b/i', $detail, $q ) ? (int) $q[1]
       : ( preg_match( '/(\d?)OT\b/i', $detail, $o ) ? 4 + max( 1, (int) $o[1] ) : 0 );
    if ( ! $p ) {
        return [ 'played' => 0.0, 'left' => 48.0, 'total' => 48.0 ];
    }
    $len = $p > 4 ? 5 : 12;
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

/** Game script for a team from the margin and the share of the game left (same rules as Ask AI). */
function statsight_live_script( int $margin, float $frac_left ): string {
    $m = abs( $margin );
    return match ( true ) {
        ( $m >= 30 && $frac_left <= 0.5 ) || ( $m >= 25 && $frac_left <= 0.35 ) || ( $m >= 20 && $frac_left <= 0.2 ) || ( $m >= 16 && $frac_left <= 0.08 ) => 'blowout',
        $m >= 12 && $frac_left <= 0.25 => 'comfortable lead',
        $m <= 6 && $frac_left <= 0.3   => 'close late',
        default                        => 'competitive',
    };
}

/** Foul trouble for the share of the game left. */
function statsight_live_foul_trouble( int $fouls, float $frac_left ): bool {
    return $fouls >= 5 || ( $fouls >= 4 && $frac_left > 0.2 ) || ( $fouls >= 3 && $frac_left > 0.5 );
}

/**
 * Each player's last 10 games played (averages) and his recent injury absences, from the engine's game logs.
 *
 * @return array<int, array{last10: ?array, missed: int, missed_reason: string, back_games: ?int}>
 */
function statsight_live_history( array $player_ids ): array {
    global $wpdb;
    if ( ! $player_ids ) {
        return [];
    }
    $ids  = implode( ',', array_map( 'intval', $player_ids ) );
    $rows = $wpdb->get_results(
        'SELECT p.player_id, p.dnp, p.dnp_reason, p.minutes, p.pts, p.reb, p.ast, p.fg3m, p.pf, g.game_date
         FROM ' . statsight_ask_table( 'player_games' ) . ' p JOIN ' . statsight_ask_table( 'games' ) . " g ON g.game_id = p.game_id
         WHERE g.sport = 'nba' AND p.player_id IN ($ids) AND g.game_date >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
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
        $out[ $pid ] = [ 'last10' => $last10, 'missed' => $missed, 'missed_reason' => $reason, 'back_games' => $back ];
    }
    return $out;
}

/** Today's injury-report entry per player (engine slate_games.outs) for the given games. */
function statsight_live_report( array $game_ids ): array {
    global $wpdb;
    if ( ! $game_ids ) {
        return [];
    }
    $ids  = implode( ',', array_map( 'intval', $game_ids ) );
    $out  = [];
    foreach ( $wpdb->get_col( 'SELECT outs FROM ' . statsight_ask_table( 'slate_games' ) . " WHERE sport = 'nba' AND game_id IN ($ids)" ) ?: [] as $json ) {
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
function statsight_live_lines( string $home, string $away ): array {
    $same = fn( $a, $b ) => ( $x = statsight_normalise_team_name( $a ) ) === ( $y = statsight_normalise_team_name( $b ) )
                            || str_contains( $x, $y ) || str_contains( $y, $x );
    foreach ( get_transient( 'statsight_events_basketball_nba' )['days'] ?? [] as $day ) {
        foreach ( $day['events'] ?? [] as $ev ) {
            if ( ! $same( $ev['home_team'] ?? '', $home ) || ! $same( $ev['away_team'] ?? '', $away )
                 || abs( strtotime( $ev['commence_time'] ?? '' ) - time() ) > 8 * HOUR_IN_SECONDS ) {
                continue;
            }
            $live = get_transient( 'statsight_props2_' . $ev['id'] ) ?: [];
            $pre  = get_transient( 'statsight_pregame_lines_' . $ev['id'] ) ?: [];
            $out  = [];
            foreach ( STATSIGHT_LIVE_MARKETS as $mk => [ $api ] ) {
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

/**
 * Every player in tonight's live NBA games, plus the next tip if nothing is live. Cached 30 s for everyone.
 * $game_ids (ESPN ids) skips the scoreboard and the cache, for checking the page against finished games.
 */
function statsight_live_tracker_data( ?array $game_ids = null ): array {
    $cached = null === $game_ids ? get_transient( 'statsight_live_tracker_nba' ) : false;
    if ( false !== $cached ) {
        return $cached;
    }
    $sb = null === $game_ids ? get_transient( 'statsight_live_sb_nba' ) : [];
    if ( false === $sb ) {
        $r  = wp_remote_get( 'https://site.api.espn.com/apis/site/v2/sports/basketball/nba/scoreboard', [ 'timeout' => 8 ] );
        $sb = ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) === 200 ? ( json_decode( wp_remote_retrieve_body( $r ), true ) ?: [] ) : [];
        set_transient( 'statsight_live_sb_nba', $sb, 30 );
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
            $games[]                       = (int) $e['id'];
            $sb_status[ (int) $e['id'] ] = $e['status'];
        }
    }

    $report  = statsight_live_report( $games );
    $players = [];
    $out_games = [];
    foreach ( $games as $gid ) {
        $sum   = statsight_espn_summary( 'basketball/nba', $gid );
        $comp  = $sum['header']['competitions'][0] ?? [];
        $clock = statsight_live_clock( $sb_status[ $gid ] ?? $comp['status'] ?? [] );
        $teams = [];
        foreach ( $comp['competitors'] ?? [] as $c ) {
            $teams[ (string) ( $c['team']['id'] ?? '' ) ] = [ 'abbr' => $c['team']['abbreviation'] ?? '', 'name' => $c['team']['displayName'] ?? '',
                                                             'score' => (int) ( $c['score'] ?? 0 ), 'home' => ( $c['homeAway'] ?? '' ) === 'home' ];
        }
        $home  = current( array_filter( $teams, fn( $t ) => $t['home'] ) ) ?: [ 'name' => '', 'abbr' => '', 'score' => 0 ];
        $away  = current( array_filter( $teams, fn( $t ) => ! $t['home'] ) ) ?: [ 'name' => '', 'abbr' => '', 'score' => 0 ];
        $lines = statsight_live_lines( $home['name'], $away['name'] );
        $out_games[] = [ 'id' => $gid, 'label' => "{$away['abbr']} {$away['score']} – {$home['abbr']} {$home['score']}",
                         'detail' => $comp['status']['type']['shortDetail'] ?? '', 'left' => $clock['left'], 'total' => $clock['total'],
                         'lines_updated' => $lines['updated'] ];
        $frac_left = $clock['total'] > 0 ? $clock['left'] / $clock['total'] : 0;

        foreach ( $sum['boxscore']['players'] ?? [] as $block ) {
            $tid  = (string) ( $block['team']['id'] ?? '' );
            $team = $teams[ $tid ] ?? [ 'abbr' => '', 'score' => 0 ];
            $opp  = current( array_filter( $teams, fn( $t, $k ) => $k !== $tid, ARRAY_FILTER_USE_BOTH ) ) ?: [ 'score' => 0 ];
            $margin = $team['score'] - $opp['score'];
            foreach ( $block['statistics'] ?? [] as $st ) {
                $keys = $st['keys'] ?? [];
                foreach ( $st['athletes'] ?? [] as $a ) {
                    $pid = (int) ( $a['athlete']['id'] ?? 0 );
                    $raw = $a['stats'] ?? [];
                    if ( ! $pid || ( $a['didNotPlay'] ?? false ) || ! $raw ) {
                        continue;
                    }
                    $v    = array_combine( array_slice( $keys, 0, count( $raw ) ), array_slice( $raw, 0, count( $keys ) ) );
                    $made = explode( '-', (string) ( $v['threePointFieldGoalsMade-threePointFieldGoalsAttempted'] ?? '0-0' ) );
                    $s    = [ 'pts' => (int) ( $v['points'] ?? 0 ), 'reb' => (int) ( $v['rebounds'] ?? 0 ), 'ast' => (int) ( $v['assists'] ?? 0 ),
                              'fg3m' => (int) $made[0] ];
                    $s['pra'] = $s['pts'] + $s['reb'] + $s['ast'];
                    $players[] = [
                        'pid'     => $pid,
                        'game'    => $gid,
                        'name'    => $a['athlete']['displayName'] ?? '',
                        'team'    => $team['abbr'],
                        'starter' => (bool) ( $a['starter'] ?? false ),
                        'min'     => (float) ( $v['minutes'] ?? 0 ),
                        'pf'      => (int) ( $v['fouls'] ?? 0 ),
                        'stats'   => $s,
                        'margin'  => $margin,
                        'script'  => statsight_live_script( $margin, $frac_left ),
                        'trouble' => statsight_live_foul_trouble( (int) ( $v['fouls'] ?? 0 ), $frac_left ),
                        'clock'   => $clock,
                        'lines'   => $lines['lines'][ statsight_normalize_name( $a['athlete']['displayName'] ?? '' ) ] ?? [],
                    ];
                }
            }
        }
    }

    $history = statsight_live_history( array_column( $players, 'pid' ) );
    $rows    = [];
    foreach ( $players as $p ) {
        $h      = $history[ $p['pid'] ] ?? [ 'last10' => null, 'missed' => 0, 'missed_reason' => '', 'back_games' => null ];
        $l10    = $h['last10'];
        $proj   = statsight_ask_live_projection(
            [ 'starter' => $p['starter'], 'stats' => [ 'MIN' => $p['min'], 'PTS' => $p['stats']['pts'], 'REB' => $p['stats']['reb'],
                                                       'AST' => $p['stats']['ast'], '3PT' => $p['stats']['fg3m'] ] ],
            [ 'minutes_played' => $p['clock']['played'], 'minutes_left' => $p['clock']['left'], 'game_minutes' => $p['clock']['total'] ],
            $p['script'], $p['trouble'], $l10
        );
        $flags = [];
        if ( isset( $report[ $p['pid'] ] ) ) {
            $flags[] = [ 'kind' => 'injury', 'label' => $report[ $p['pid'] ]['status'], 'detail' => $report[ $p['pid'] ]['comment'] ];
        }
        if ( $h['missed'] && null !== $h['back_games'] && $h['back_games'] <= STATSIGHT_LIVE_BACK_GAMES ) {
            $flags[] = [ 'kind' => 'returning', 'label' => 'Back from injury',
                         'detail' => "Missed {$h['missed']} of his team's last 10 games ({$h['missed_reason']}); "
                                   . ( $h['back_games'] ? "{$h['back_games']} game" . ( 1 === $h['back_games'] ? '' : 's' ) . ' back before tonight.' : 'first game back.' ) ];
        }
        if ( $p['trouble'] ) {
            $flags[] = [ 'kind' => 'fouls', 'label' => "{$p['pf']} fouls", 'detail' => 'Foul trouble: his minutes may be cut.' ];
        }
        if ( 'blowout' === $p['script'] ) {
            $flags[] = [ 'kind' => 'blowout', 'label' => 'Blowout', 'detail' => $p['starter'] ? 'Starters usually sit most of the rest.' : 'Bench players usually get extra minutes.' ];
        }

        $min_left = $proj['expected_minutes_left'];
        $markets  = [];
        foreach ( STATSIGHT_LIVE_MARKETS as $mk => [ , $label ] ) {
            $now  = $p['stats'][ $mk ];
            $fin  = 'pra' === $mk
                ? array_sum( array_map( fn( $k ) => $proj['stats'][ $k ]['projected_final'] ?? 0, [ 'pts', 'reb', 'ast' ] ) )
                : ( $proj['stats'][ $mk ]['projected_final'] ?? $now );
            $usual    = $l10[ $mk ] ?? null;
            $by_now   = ( $usual && ! empty( $l10['minutes'] ) && $p['min'] > 0 ) ? $usual / $l10['minutes'] * $p['min'] : null;
            $pace     = ( $by_now && $by_now >= 0.5 ) ? round( $now / $by_now, 2 ) : null;   // vs his usual output for these minutes
            $live     = $p['lines'][ $mk ]['live'] ?? null;
            $markets[ $mk ] = [
                'label' => $label,
                'now'   => $now,
                'proj'  => round( $fin, 1 ),
                'usual' => $usual,
                'pace'  => $pace,
                'line'  => $live,
                'pre'   => $p['lines'][ $mk ]['pre'] ?? null,
            ];
        }
        $rows[] = [
            'pid'      => $p['pid'],
            'game'     => $p['game'],
            'name'     => $p['name'],
            'team'     => $p['team'],
            'starter'  => $p['starter'],
            'min'      => $p['min'],
            'usual_min' => $l10['minutes'] ?? null,
            'min_left' => $min_left,
            'game_left' => $p['clock']['left'],
            'game_total' => $p['clock']['total'],
            'flags'    => $flags,
            'markets'  => $markets,
        ];
    }

    $data = [
        'games'      => $out_games,
        'players'    => $rows,
        'highlights' => statsight_live_highlights( $rows ),
        'next_tip'   => $next ? statsight_ai_picks_time( gmdate( 'Y-m-d H:i:s', (int) min( array_map( 'strtotime', $next ) ) ) ) : null,
        'updated'    => time(),
    ];
    if ( null === $game_ids ) {
        set_transient( 'statsight_live_tracker_nba', $data, 30 );
    }
    return $data;
}

/**
 * Highlights: players running hot whose projection is over the live line, and slow starters late in the game
 * whose projection is under it. Ranked by how far the projection is from the line, in rough standard deviations.
 */
function statsight_live_highlights( array $rows ): array {
    $out = [];
    foreach ( $rows as $r ) {
        foreach ( $r['markets'] as $mk => $m ) {
            if ( ! $m['line'] || null === $m['pace'] || $r['min'] < 6 ) {
                continue;
            }
            $line = $m['line']['line'];
            $gap  = ( $m['proj'] - $line ) / sqrt( max( 1.0, $line ) );
            $kind = null;
            if ( $m['pace'] >= STATSIGHT_LIVE_HOT && $m['proj'] > $line + 0.5 && $m['now'] <= $line ) {
                $kind = 'hot';
            } elseif ( $m['pace'] <= STATSIGHT_LIVE_COLD && $r['game_left'] < STATSIGHT_LIVE_LATE && $m['proj'] < $line - 0.5 ) {
                $kind = 'late';
            }
            if ( $kind ) {
                $out[] = [ 'pid' => $r['pid'], 'market' => $mk, 'kind' => $kind, 'score' => abs( $gap ) ];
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

/** AJAX: the tracker's data. Pro and up (admins always). */
function statsight_ajax_live_tracker(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        statsight_require_plan( 'pro' );
    }
    wp_send_json_success( statsight_live_tracker_data() );
}
add_action( 'wp_ajax_statsight_live_tracker', 'statsight_ajax_live_tracker' );
add_action( 'wp_ajax_nopriv_statsight_live_tracker', 'statsight_ajax_live_tracker' );
