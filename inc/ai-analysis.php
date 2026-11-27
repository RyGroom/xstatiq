<?php
/**
 * AI analysis panel on a game's props page (Pro).
 *
 * One analysis per game and risk level: a one-line game-script takeaway, three picks and an avoid list, returned as
 * structured JSON. Picks are chosen from a candidate list built here (props whose best price sits in the risk
 * level's band), so every pick is a real prop at a real line; the page joins them to live odds itself, and the AI
 * text never quotes prices.
 *
 * GET admin-ajax.php?action=statsight_ai_analysis_v2&event_id&sport&home&away&risk=low|medium|high[&force=1]
 */

defined( 'ABSPATH' ) || exit;

const STATSIGHT_AI_MODEL        = 'claude-opus-5-5';   // same model as Ask AI
const STATSIGHT_AI_TTL_PREGAME  = HOUR_IN_SECONDS;
const STATSIGHT_AI_TTL_LIVE     = 10 * MINUTE_IN_SECONDS;
const STATSIGHT_AI_REGEN_AFTER  = 2 * MINUTE_IN_SECONDS;   // "Regenerate" is ignored for a fresher analysis than this

/**
 * Best-price bands per risk level (American odds, inclusive): Low is likely hits (about 55%+ implied), Medium is
 * around even to plus money, High is long shots.
 */
const STATSIGHT_AI_BANDS = [
    'low'    => [ -400, -118 ],
    'medium' => [ -125, 260 ],
    'high'   => [ 250, 2000 ],
];

const STATSIGHT_AI_RISK_BRIEF = [
    'low'    => 'LOW RISK: the user wants likely hits at shorter prices. Pick the props most likely to win: high fair probability, strong hit rates at this line, and (if live) players already close to the line with time left. Avoid high-variance stats.',
    'medium' => 'MEDIUM RISK: balanced. Pick props at around even money or plus money where the hit rate and situation say they win more often than the price implies.',
    'high'   => 'HIGH RISK: long shots with big payouts. Pick the long shots with a credible path to hitting (role, game script, matchup). Say plainly that they are long shots; small stakes.',
];

add_action( 'wp_ajax_statsight_ai_analysis_v2', 'statsight_ajax_ai_analysis_v2' );
function statsight_ajax_ai_analysis_v2(): void {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'pro' );
    if ( ! defined( 'ANTHROPIC_API_KEY' ) || ! ANTHROPIC_API_KEY ) {
        wp_send_json_error( [ 'message' => 'AI analysis is not configured.' ], 503 );
    }

    $event_id = sanitize_key( $_GET['event_id'] ?? '' );
    $sport    = sanitize_key( $_GET['sport'] ?? '' );
    $home     = sanitize_text_field( wp_unslash( $_GET['home'] ?? '' ) );
    $away     = sanitize_text_field( wp_unslash( $_GET['away'] ?? '' ) );
    $risk     = isset( STATSIGHT_AI_BANDS[ $_GET['risk'] ?? '' ] ) ? $_GET['risk'] : 'medium';
    $force    = ! empty( $_GET['force'] );
    if ( ! $event_id || ! $sport ) {
        wp_send_json_error( [ 'message' => 'Missing parameters.' ], 400 );
    }

    $cache_key = "statsight_ai3_{$event_id}_{$risk}";
    $cached    = get_transient( $cache_key );
    if ( $cached && ( ! $force || time() - $cached['generated'] < STATSIGHT_AI_REGEN_AFTER ) ) {
        wp_send_json_success( $cached );
    }

    // One request builds an analysis at a time per game and risk level; others wait for it rather than paying twice.
    $lock = "statsight_ai3_lock_{$event_id}_{$risk}";
    if ( get_transient( $lock ) ) {
        for ( $i = 0; $i < 45 && get_transient( $lock ); $i++ ) sleep( 1 );
        $cached = get_transient( $cache_key );
        if ( $cached ) wp_send_json_success( $cached );
    }
    set_transient( $lock, 1, 90 );

    $result = statsight_ai_build_analysis( $sport, $event_id, $home, $away, $risk );
    delete_transient( $lock );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( [ 'message' => $result->get_error_message() ], 502 );
    }
    set_transient( $cache_key, $result, $result['live'] ? STATSIGHT_AI_TTL_LIVE : STATSIGHT_AI_TTL_PREGAME );
    wp_send_json_success( $result );
}

/**
 * Builds the analysis for one game and risk level.
 *
 * @return array{script: array, picks: array, avoid: array, generated: int, live: bool, abbr: array}|WP_Error
 */
function statsight_ai_build_analysis( string $sport, string $event_id, string $home, string $away, string $risk ) {
    $payload = get_transient( 'statsight_props2_' . $event_id ) ?: statsight_props2_from_history( $sport, $event_id );
    if ( ! $payload ) {
        return new WP_Error( 'ai_no_props', 'No props are available for this game yet.' );
    }

    // Game date (ET) keeps a back-to-back rematch from matching yesterday's final.
    $game_date_et = null;
    foreach ( ( get_transient( 'statsight_events_' . $sport ) ?: [] )['days'] ?? [] as $day ) {
        foreach ( $day['events'] ?? [] as $ev ) {
            if ( ( $ev['id'] ?? '' ) === $event_id && ! empty( $ev['commence_time'] ) ) {
                $game_date_et = ( new DateTime( $ev['commence_time'] ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'Y-m-d' );
            }
        }
    }
    $live   = $sport === 'mma_mixed_martial_arts' ? null : statsight_ai_live_context( $sport, $home, $away, $game_date_et );
    $is_in  = $live && $live['period'] !== 'Final';
    $roster = get_transient( 'statsight_rosters_v2_' . md5( $sport . $home . $away ) );

    if ( $sport === 'mma_mixed_martial_arts' ) {
        $candidates = statsight_ai_mma_candidates( $payload, $home, $away, $risk );
        $context    = statsight_ai_mma_profile_text( $home, $away );
    } else {
        $positions  = statsight_ai_roster_context( $sport, $home, $away )['positions'] ?? [];
        $candidates = statsight_ai_candidates( $payload, $sport, $risk, $live, is_array( $roster ) ? $roster : null, $positions );
        $context    = statsight_ai_game_context( $sport, $event_id, $home, $away, $live );
    }
    if ( ! $candidates ) {
        return new WP_Error( 'ai_no_candidates', 'No props fit this risk level right now. Try another risk level.' );
    }

    $lines = [];
    foreach ( $candidates as $id => $c ) {
        $lines[] = "$id | " . $c['text'];
    }
    $brief  = STATSIGHT_AI_RISK_BRIEF[ $risk ];
    $prompt = "You are a sharp sports betting analyst writing for a props page. Game: {$away} @ {$home}.\n\n"
        . $context
        . "\n\nCANDIDATE PROPS (the only props you may pick; id | player | prop | best price and book | no-vig fair chance | EV | recent form):\n"
        . implode( "\n", $lines )
        . "\n\n{$brief}\n\n"
        . "Reply with JSON:\n"
        . "- script: takeaway = ONE sentence (25 words max) on how this game is likely to play out and what that favors; emphasis = the actionable clause, copied exactly from the takeaway.\n"
        . "- picks: the 3 best candidates for this risk level, best first, by id. For each: key_stat = the single number that matters most, short (e.g. \"8/10 L10\", \"7 so far\", \"2.5 avg\"); summary = 14 words max; reasoning = 60 words max, citing form, role, matchup or game script.\n"
        . "  If two picks are correlated (same player, or the same outcome), say so in the reasoning, naming the other prop (never its id).\n"
        . "- avoid: 2 to 4 props or prop types to stay away from at this risk level, each with a reason of 15 words max. Never list anything you picked.\n\n"
        . "Rules: never quote odds or prices in any text (the page shows live prices); no \"lock\", \"guaranteed\" or similar; no markdown; use players' names as given; base claims on the data above only.";

    // Structured output: the reply is one JSON object matching this schema.
    $str    = [ 'type' => 'string' ];
    $schema = [
        'type'                 => 'object',
        'additionalProperties' => false,
        'required'             => [ 'script', 'picks', 'avoid' ],
        'properties'           => [
            'script' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => [ 'takeaway', 'emphasis' ],
                'properties' => [ 'takeaway' => $str, 'emphasis' => $str ],
            ],
            'picks'  => [
                'type'  => 'array',
                'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => [ 'id', 'key_stat', 'summary', 'reasoning' ],
                    'properties' => [ 'id' => $str, 'key_stat' => $str, 'summary' => $str, 'reasoning' => $str ],
                ],
            ],
            'avoid'  => [
                'type'  => 'array',
                'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => [ 'title', 'reason' ],
                    'properties' => [ 'title' => $str, 'reason' => $str ],
                ],
            ],
        ],
    ];

    $response = wp_remote_post( 'https://api.anthropic.com/v1/messages', [
        'timeout' => 120,
        'headers' => [
            'x-api-key'         => ANTHROPIC_API_KEY,
            'anthropic-version' => '2023-06-01',
            'anthropic-beta'    => 'server-side-fallback-2026-07-01',
            'content-type'      => 'application/json',
        ],
        'body'    => wp_json_encode( [
            'model'         => STATSIGHT_AI_MODEL,
            'max_tokens'    => 16000,
            'output_config' => [ 'effort' => 'medium', 'format' => [ 'type' => 'json_schema', 'schema' => $schema ] ],
            'fallbacks'     => 'default',   // retry a safety refusal on a fallback model
            'messages'      => [ [ 'role' => 'user', 'content' => $prompt ] ],
        ] ),
    ] );
    if ( is_wp_error( $response ) ) {
        error_log( '[Statsight AI v2] ' . $response->get_error_message() );
        return new WP_Error( 'ai_api', 'Analysis unavailable. Please try again.' );
    }
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $data ) ) {
        error_log( '[Statsight AI v2] API ' . wp_remote_retrieve_response_code( $response ) . ': ' . substr( wp_remote_retrieve_body( $response ), 0, 500 ) );
        return new WP_Error( 'ai_api', 'Analysis unavailable. Please try again.' );
    }
    if ( ( $data['stop_reason'] ?? '' ) === 'refusal' || ( $data['stop_reason'] ?? '' ) === 'max_tokens' ) {
        error_log( '[Statsight AI v2] stop_reason ' . $data['stop_reason'] );
        return new WP_Error( 'ai_parse', 'Analysis unavailable. Please try again.' );
    }
    $input = null;
    foreach ( $data['content'] ?? [] as $block ) {
        if ( ( $block['type'] ?? '' ) === 'text' ) $input = json_decode( $block['text'], true );
    }
    if ( ! is_array( $input ) ) {
        return new WP_Error( 'ai_parse', 'Analysis unavailable. Please try again.' );
    }

    // Candidate ids mean nothing to readers: "C2" becomes "Mitchell points over".
    $deid = function ( string $text ) use ( $candidates ): string {
        return preg_replace_callback( '/\b(?:candidate\s+)?C(\d{1,2})\b/i', function ( $m ) use ( $candidates ) {
            $c = $candidates[ 'C' . $m[1] ] ?? null;
            if ( ! $c ) return $m[0];
            $last = preg_replace( '/\s+(Jr\.?|Sr\.?|II|III|IV)$/', '', $c['player'] );
            $last = substr( $last, strrpos( $last, ' ' ) !== false ? strrpos( $last, ' ' ) + 1 : 0 );
            return $last . ' ' . strtolower( $c['market'] ) . ( $c['side'] === 'yes' ? '' : ' ' . $c['side'] );
        }, $text );
    };

    // Keep only picks that are real candidates, at most three, no repeats.
    $picks = [];
    foreach ( $input['picks'] ?? [] as $p ) {
        $id = strtoupper( trim( (string) ( $p['id'] ?? '' ) ) );
        if ( ! isset( $candidates[ $id ] ) || isset( $picks[ $id ] ) ) continue;
        $c = $candidates[ $id ];
        $picks[ $id ] = [
            'player'     => $c['player'],
            'market_key' => $c['market_key'],
            'market'     => $c['market'],
            'side'       => $c['side'],
            'line'       => $c['line'],
            'team'       => $c['team'],
            'position'   => $c['position'],
            'key_stat'   => statsight_ai_clip( $p['key_stat'] ?? '', 24 ),
            'summary'    => statsight_ai_clip( $deid( (string) ( $p['summary'] ?? '' ) ), 140 ),
            'reasoning'  => statsight_ai_clip( $deid( (string) ( $p['reasoning'] ?? '' ) ), 600 ),
            'price_at'   => $c['best_odds'],
        ];
        if ( count( $picks ) === 3 ) break;
    }
    if ( ! $picks ) {
        return new WP_Error( 'ai_parse', 'Analysis unavailable. Please try again.' );
    }
    $avoid = [];
    foreach ( array_slice( $input['avoid'] ?? [], 0, 4 ) as $a ) {
        $title = statsight_ai_clip( $a['title'] ?? '', 80 );
        if ( $title !== '' ) $avoid[] = [ 'title' => $deid( $title ), 'reason' => statsight_ai_clip( $deid( (string) ( $a['reason'] ?? '' ) ), 140 ) ];
    }

    $abbr = [ 'home' => '', 'away' => '' ];
    foreach ( [ 'home', 'away' ] as $side ) {
        // ESPN's logo file is named for the team's abbreviation (…/nba/500/ny.png).
        if ( preg_match( '#/([a-z0-9]+)\.png#i', (string) ( $roster[ $side ]['logo'] ?? '' ), $m ) ) $abbr[ $side ] = strtoupper( $m[1] );
    }

    return [
        'risk'      => $risk,
        'script'    => [
            'takeaway' => statsight_ai_clip( $input['script']['takeaway'] ?? '', 220 ),
            'emphasis' => statsight_ai_clip( $input['script']['emphasis'] ?? '', 160 ),
        ],
        'picks'     => array_values( $picks ),
        'avoid'     => $avoid,
        'generated' => time(),
        'live'      => (bool) $is_in,
        'abbr'      => $abbr,
    ];
}

function statsight_ai_clip( $text, int $max ): string {
    $text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
    return mb_strlen( $text ) > $max ? rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…' : $text;
}

/**
 * Props whose best price on a side sits in the risk level's band, best first for that level, as prompt lines keyed
 * by id (C1, C2…). Each side of a prop is its own candidate; live props already won or lost are left out.
 */
function statsight_ai_candidates( array $payload, string $sport, string $risk, ?array $live, ?array $roster, array $positions = [] ): array {
    [ $lo, $hi ] = STATSIGHT_AI_BANDS[ $risk ];
    $labels    = $payload['market_labels'] ?? statsight_market_labels();
    $books     = $payload['books'] ?? [];
    $def_lines = $payload['default_lines'] ?? [];
    $impl      = fn( int $o ): float => $o > 0 ? 100 / ( $o + 100 ) : abs( $o ) / ( abs( $o ) + 100 );

    // Player => team abbreviation and position, from the cached rosters.
    $team_of = [];
    foreach ( [ 'home', 'away' ] as $side ) {
        $abbr = preg_match( '#/([a-z0-9]+)\.png#i', (string) ( $roster[ $side ]['logo'] ?? '' ), $m ) ? strtoupper( $m[1] ) : '';
        foreach ( $roster[ $side ]['players'] ?? [] as $name ) $team_of[ statsight_normalize_name( $name ) ] = $abbr;
    }

    // Today's numbers for live games, by normalized name.
    $today = [];
    foreach ( $live['player_stats'] ?? [] as $name => $stats ) $today[ statsight_normalize_name( $name ) ] = $stats['_v'] ?? [];

    $band = [];
    $long = [];
    foreach ( $payload['props'] ?? [] as $market_key => $players ) {
        if ( in_array( $market_key, [ 'h2h', 'totals', 'spreads' ], true ) ) continue;
        if ( $risk === 'high' ) {
            // Long shots: every posted line counts (main and alternate ladders), one over per player and stat, the line
            // priced nearest +350. Yes/no props (first basket, anytime TD) have one line.
            $base = preg_replace( '/_alternate$/', '', $market_key );
            foreach ( $players as $player => $lines ) {
                foreach ( $lines as $line => $book_odds ) {
                    $v = statsight_calc_value( $book_odds, 'over' );
                    if ( ! $v || $v['stale'] || $v['best_odds'] < $lo || $v['best_odds'] > $hi ) continue;
                    $yes_no  = ( (string) $line === 'yn' );
                    $numeric = $yes_no ? 0.5 : (float) $line;
                    $norm    = statsight_normalize_name( $player );
                    $now     = $today[ $norm ][ $base ] ?? null;
                    if ( $now !== null && $live && $live['period'] !== 'Final' && $now > $numeric ) continue;
                    $key = $player . '|' . $base;
                    if ( isset( $long[ $key ] ) && abs( $long[ $key ]['v']['best_odds'] - 350 ) <= abs( $v['best_odds'] - 350 ) ) continue;
                    $long[ $key ] = [ 'player' => $player, 'market_key' => $market_key, 'side' => 'over', 'line' => (string) $line, 'v' => $v,
                                      'now' => $now, 'yes_no' => $yes_no, 'numeric' => $numeric, 'norm' => $norm ];
                }
            }
            continue;
        }
        if ( str_ends_with( $market_key, '_alternate' ) ) continue;
        foreach ( $players as $player => $lines ) {
            $line = $def_lines[ $market_key ][ $player ] ?? null;
            if ( $line === null || ! isset( $lines[ $line ] ) ) continue;
            $yes_no = ( $line === 'yn' );
            $numeric = $yes_no ? 0.5 : (float) $line;
            $norm    = statsight_normalize_name( $player );
            $now     = $today[ $norm ][ $market_key ] ?? null;

            foreach ( $yes_no ? [ 'over' ] : [ 'over', 'under' ] as $side ) {
                $v = statsight_calc_value( $lines[ $line ], $side );
                if ( ! $v || $v['stale'] || $v['best_odds'] < $lo || $v['best_odds'] > $hi ) continue;
                if ( $now !== null && $live && $live['period'] !== 'Final' && $now > $numeric ) continue;   // over already won / under already lost
                $band[] = compact( 'player', 'market_key', 'side', 'line', 'v', 'now', 'yes_no', 'numeric', 'norm' );
            }
        }
    }

    $band = array_merge( $band, array_values( $long ) );

    // Recent form needs each player's game log: load it for the players with the most promising props first
    // (cached 30 minutes, and usually already warm from the props page's hit-rate chips).
    usort( $band, fn( $a, $b ) => $b['v']['ev'] <=> $a['v']['ev'] );
    $warm = array_slice( array_values( array_unique( array_column( $band, 'player' ) ) ), 0, 16 );
    foreach ( $warm as $player ) {
        if ( ! statsight_cached_market_values( $sport, $player, 'player_points' ) ) statsight_player_recent_log( $sport, $player );
    }

    $rows = [];
    foreach ( $band as $b ) {
        $values = statsight_cached_market_values( $sport, $b['player'], preg_replace( '/_alternate$/', '', $b['market_key'] ) );
        $hits   = null;
        if ( $values ) {
            $n    = count( $values );
            $hit  = count( array_filter( $values, fn( $x ) => $b['side'] === 'over' ? $x > $b['numeric'] : $x < $b['numeric'] ) );
            $hits = [ $hit, $n, round( array_sum( $values ) / $n, 1 ) ];
        }
        $v    = $b['v'];
        $rate = $hits ? $hits[0] / max( 1, $hits[1] ) : null;
        // Rare, streaky stats (blocks, steals, threes, first scorer) are long shots by nature, not safe plays.
        $volatile = (bool) preg_match( '/blocks|steals|threes|first_basket|first_td|turnovers|goal_scorer|_tds(_alternate)?$|anytime_td/', $b['market_key'] );
        $score    = ( $volatile && $risk !== 'high' ? -15 : 0 ) + match ( $risk ) {
            'low'   => $v['fair_prob'] * 100 + ( $rate !== null ? ( $rate - $impl( $v['best_odds'] ) ) * 40 : 0 ),
            'high'  => min( $v['ev'], 30 ) + ( $rate !== null ? ( $rate - 0.2 ) * 60 : 0 ),   // thin alt-line consensus inflates EV
            default => $v['ev'] + ( $rate !== null ? ( $rate - $impl( $v['best_odds'] ) ) * 50 : 0 ),
        };
        $rows[] = $b + [ 'hits' => $hits, 'score' => $score, 'team' => $team_of[ $b['norm'] ] ?? '', 'position' => $positions[ $b['player'] ] ?? '' ];
    }
    usort( $rows, fn( $a, $b ) => $b['score'] <=> $a['score'] );

    // At most three per player and four per market, so one star or one prop type doesn't fill the list.
    $out = [];
    $per = [];
    $per_market = [];
    foreach ( $rows as $r ) {
        if ( ( $per[ $r['player'] ] ?? 0 ) >= 3 || ( $per_market[ $r['market_key'] ] ?? 0 ) >= 4 ) continue;
        $per[ $r['player'] ]             = ( $per[ $r['player'] ] ?? 0 ) + 1;
        $per_market[ $r['market_key'] ] = ( $per_market[ $r['market_key'] ] ?? 0 ) + 1;
        $base    = preg_replace( '/_alternate$/', '', $r['market_key'] );
        $market  = $labels[ $base ] ?? $labels[ $r['market_key'] ] ?? $base;
        $prop    = $r['yes_no'] ? "$market YES" : $market . ' ' . strtoupper( $r['side'] ) . ' ' . $r['line'];
        $who     = $r['player'] . ( $r['position'] || $r['team'] ? ' (' . trim( $r['position'] . ' ' . $r['team'] ) . ')' : '' );
        $odds    = $r['v']['best_odds'];
        $text    = "$who | $prop | best " . ( $odds > 0 ? "+$odds" : $odds ) . ' at ' . ( $books[ $r['v']['best_bk'] ] ?? $r['v']['best_bk'] )
                 . ' | fair ' . round( $r['v']['fair_prob'] * 100 ) . '% | EV ' . round( $r['v']['ev'], 1 ) . '%';
        if ( $r['hits'] ) $text .= " | L{$r['hits'][1]} {$r['hits'][0]}/{$r['hits'][1]} " . ( $r['yes_no'] ? 'yes' : $r['side'] ) . ", avg {$r['hits'][2]}";
        if ( $r['now'] !== null ) $text .= " | today so far: {$r['now']}";
        $id         = 'C' . ( count( $out ) + 1 );
        $out[ $id ] = [
            'player' => $r['player'], 'market_key' => $r['market_key'], 'market' => $market, 'side' => $r['yes_no'] ? 'yes' : $r['side'],
            'line' => (string) $r['line'], 'team' => $r['team'], 'position' => $r['position'], 'best_odds' => $odds, 'text' => $text,
        ];
        if ( count( $out ) >= 24 ) break;
    }
    return $out;
}

/** Game lines, injuries and the live score for the prompt. */
function statsight_ai_game_context( string $sport, string $event_id, string $home, string $away, ?array $live ): string {
    $out   = '';
    $lines = statsight_ai_game_lines( $sport, $event_id );
    if ( $lines ) {
        $out .= 'GAME LINES:';
        if ( $lines['spread_line'] !== null ) $out .= " spread {$lines['spread_favorite']} -{$lines['spread_line']};";
        if ( $lines['total'] !== null ) $out .= " total {$lines['total']}";
        $out .= "\n";
    }
    $injuries = statsight_ai_roster_context( $sport, $home, $away )['injuries'] ?? [];
    if ( $injuries ) {
        $out .= 'INJURIES: ' . implode( '; ', array_map( fn( $p, $s ) => "$p: $s", array_keys( $injuries ), $injuries ) ) . "\n";
    }
    if ( $live ) {
        $out .= "LIVE: {$live['score']} ({$live['period']}). \"today so far\" in the candidates is the player's number in this game.\n";
    } else {
        $out .= "The game hasn't started.\n";
    }
    return $out;
}

/** MMA: moneyline and round-total candidates in the risk band. */
function statsight_ai_mma_candidates( array $payload, string $home, string $away, string $risk ): array {
    [ $lo, $hi ] = STATSIGHT_AI_BANDS[ $risk ];
    $books = $payload['books'] ?? [];
    $out   = [];
    $add   = function ( string $player, string $mk, string $market, string $side, string $line, array $book_odds ) use ( &$out, $lo, $hi, $books ) {
        $v = statsight_calc_value( $book_odds, $side === 'yes' ? 'over' : $side );
        if ( ! $v || $v['stale'] || $v['best_odds'] < $lo || $v['best_odds'] > $hi ) return;
        $odds = $v['best_odds'];
        $id   = 'C' . ( count( $out ) + 1 );
        $out[ $id ] = [
            'player' => $player, 'market_key' => $mk, 'market' => $market, 'side' => $side, 'line' => $line, 'team' => '', 'position' => '',
            'best_odds' => $odds,
            'text' => "$player | $market " . ( $side === 'yes' ? 'WIN' : strtoupper( $side ) . " $line rounds" ) . ' | best ' . ( $odds > 0 ? "+$odds" : $odds )
                    . ' at ' . ( $books[ $v['best_bk'] ] ?? $v['best_bk'] ) . ' | fair ' . round( $v['fair_prob'] * 100 ) . '% | EV ' . round( $v['ev'], 1 ) . '%',
        ];
    };
    foreach ( $payload['props']['h2h'] ?? [] as $fighter => $lines ) {
        if ( isset( $lines['yn'] ) ) $add( $fighter, 'h2h', 'Moneyline', 'yes', 'yn', $lines['yn'] );
    }
    foreach ( $payload['props']['totals'] ?? [] as $label => $lines ) {
        foreach ( $lines as $line => $book_odds ) {
            foreach ( [ 'over', 'under' ] as $side ) $add( $label, 'totals', 'Round total', $side, (string) $line, $book_odds );
        }
    }
    return $out;
}

function statsight_ai_mma_profile_text( string $home, string $away ): string {
    return "FIGHTER PROFILES:\n" . statsight_ai_mma_fighter_profile( $away, statsight_ai_get_mma_fighter( $away ) )
        . statsight_ai_mma_fighter_profile( $home, statsight_ai_get_mma_fighter( $home ) );
}
