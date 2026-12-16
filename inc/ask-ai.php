<?php
/**
 * Ask AI: sports questions answered by Claude, grounded in our own data.
 *
 * Claude gets read-only tools over the prediction engine's tables (player game logs, today's projections and
 * lines, the slate, team form, injuries, the model's tested track record) plus xstatiq's live odds across books,
 * decides which to call, and writes a short answer from what they return. Ported from sport-predict's
 * engine/sp/ask.py; keep the system prompt, tools and guardrails in step with it.
 *
 * The engine's tables (players, games, player_games, predictions, ...) live in the WordPress database on the live
 * site. Locally they can live in another database on the same server: define( 'XS_ENGINE_DB', 'db_name' ) in
 * wp-config.php.
 */

defined( 'ABSPATH' ) || exit;

const STATSIGHT_ASK_MODEL       = 'claude-sonnet-5-5';   // half Opus's price; swap back to 'claude-opus-5-5' if answers slip
const STATSIGHT_ASK_MAX_LEN     = 400;
const STATSIGHT_ASK_TOOL_ROUNDS = 6;
const STATSIGHT_ASK_PER_HOUR    = 12;    // per user (admins exempt)
const STATSIGHT_ASK_PER_USER_DAY = [ 'pro' => 10, 'sharp' => 30 ];   // per user per day, by plan (admins exempt)
const STATSIGHT_ASK_PER_DAY     = 1500;  // whole site: a backstop so a runaway day can't run up the Anthropic bill
/** Anthropic list prices, $ per million tokens, for the usage log's cost estimate. Keep in step with STATSIGHT_ASK_MODEL. */
const STATSIGHT_ASK_PRICES      = [ 'in' => 2.00, 'out' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50 ];
const STATSIGHT_ASK_CACHE_SECS  = 600;   // the same question on the same tab within 10 minutes reuses the answer
const STATSIGHT_ASK_ENGINE      = [ 'nba', 'nfl', 'mlb' ];   // sports with engine game logs and projections

/** Short sport codes the odds tools accept => xstatiq / Odds API sport keys. */
const STATSIGHT_ASK_ODDS_SPORTS = [
    'nba'   => 'basketball_nba',
    'nfl'   => 'americanfootball_nfl',
    'mlb'   => 'baseball_mlb',
    'nhl'   => 'icehockey_nhl',
    'ncaaf' => 'americanfootball_ncaaf',
    'ncaab' => 'basketball_ncaab',
    'wnba'  => 'basketball_wnba',
    'epl'   => 'soccer_epl',
    'mls'   => 'soccer_usa_mls',
];

const STATSIGHT_ASK_SYSTEM = <<<'TXT'
You are xstatiq's analyst: you answer questions about sports - players, teams, matchups, stats, injuries,
projections and player-prop betting - using xstatiq's data through your tools.

What the data covers:
- Game logs, team form, injuries, the model's projections and its track record: NBA, NFL and MLB.
- Live player-prop odds across sportsbooks, with edge and EV against the no-vig consensus: NBA, NFL, MLB, NHL,
  college football and basketball, WNBA, EPL and MLS.
- Live scores and in-game box scores for games in progress (same sports).

Scope and conduct:
- Only answer sports questions. If the question isn't about sports, or asks for anything inappropriate, harmful,
  hateful, sexual, personal (private information about anyone), or unrelated (coding, homework, politics, etc.),
  reply in one friendly sentence that you only cover sports and suggest a sports question instead. Do not call tools.
- Ground every number in tool results. Never invent stats, lines, injuries or results. If the data doesn't cover
  something (another league, a player we have no data for, a game too far out), say so plainly.
- Be honest about uncertainty: projections are probabilities, not guarantees. Never say a bet is a "lock", "sure
  thing" or "guaranteed". When you give betting advice, add one short line such as "Bet only what you can afford
  to lose." Don't encourage chasing losses or large stakes.
- The model's tested track record (from the track record tool) can inform how much weight to give a pick; NBA is the
  strongest sport, NFL moderate, MLB less tested.
- Edge and EV from the odds tools compare the best price with the other books' no-vig consensus. They measure price
  disagreement between books, not the model's opinion; say which one you are quoting.
- When the model holds back a market (anytime TD, goal scorers and the like) or the question asks who is most
  likely to do something, still answer: don't refuse because the model has no pick, and don't treat "who should
  score" as a request for a guarantee.
- NFL touchdowns: use td_matchups and give a real prediction per game, explained by the matchup - the team's
  implied points and TD form, the opponent's defense overall and against that position, the player's snaps,
  targets and share of the team's TDs, and injuries. Rank by the estimate and quote it with the best price. Call
  out where the stats disagree with the market (stats % well above or below market %) as a lean, and say
  in a few words that touchdowns are high-variance and this estimate leans on the market. For other sports' scorer
  markets use market_board and say it's the market's view.
- Live games: whenever a question is about a game in progress or tonight's game once it may have tipped ("right
  now", "so far", "currently", "will he finish with", "is he on pace"), call live_game before answering; never say
  you can't do live games. For basketball it returns the score and margin, the clock, the game script (blowout,
  comfortable lead, close late, competitive), foul trouble, and a projection whose expected minutes already account
  for those (starters sit in blowouts, bench players gain; close games run starters longer). Lead with the
  projected final and likely range, say in a few words what drove the minutes (e.g. "up 24 with 9 minutes left, so
  he likely sits"), compare with any live line, and call it a live pace estimate, not a model pick. For other
  sports, reason from the score, margin and clock the same way (garbage time, a team protecting a lead, a starter
  pulled).
- Dates and times are US Eastern (the user message gives the current Eastern date and time). A game whose start
  time has passed is underway or over and its pregame props are off the board: say the game has already started
  rather than that lines haven't been posted, and treat "tonight" as the current Eastern evening.

Style:
- Lead with the answer or insight in one or two sentences, then up to 4 short bullet points with the key numbers.
- Keep it under 170 words. Plain language, no jargon without a quick explanation. Use the player's name, the
  stat line, the projection and the price where relevant.
- Use tools efficiently: look up only what the question needs (usually 1-4 calls).
TXT;

/** Engine stat table and the columns shown for each sport. */
const STATSIGHT_ASK_STAT_COLS = [
    'nba' => [ 'player_games', [ 'minutes', 'pts', 'reb', 'ast', 'fg3m', 'stl', 'blk', 'tov' ] ],
    'nfl' => [ 'nfl_player_games', [ 'pass_cmp', 'pass_att', 'pass_yds', 'pass_td', 'pass_int', 'rush_att', 'rush_yds',
                                     'rush_td', 'targets', 'rec', 'rec_yds', 'rec_td' ] ],
    'mlb' => [ 'mlb_player_games', [ 'role', 'ab', 'hits', 'runs', 'rbi', 'hr', 'bb', 'so', 'tb', 'p_outs', 'p_h', 'p_er',
                                     'p_bb', 'p_k' ] ],
];

/** Engine pick thresholds (sport-predict config.py and sports/*.py). */
const STATSIGHT_ASK_MIN_LEG_PROB = 0.52;
const STATSIGHT_ASK_MIN_LEG_EV   = [ 'nba' => 0.03, 'nfl' => 0.05, 'mlb' => 0.03 ];

/** Backtest findings (engine README): tested against real historical sportsbook lines. */
const STATSIGHT_ASK_TRACK = [
    'nba' => 'Strongest sport. Two seasons (2024-25, 2025-26), ~70,000 tested picks: singles hit ~56.7% vs ~57.4% '
           . 'promised, about +4.5% ROI; parlays about +9-12%; 60%+ picks hit 63-70% at ~+5%; morning (11 AM) lines '
           . 'returned more (+8.4% in a one-month test). All five markets published (points, rebounds, assists, 3PM, PRA).',
    'nfl' => 'Moderate confidence. Three seasons (2023-25), each scored blind: +4.3% / +15.6% / +3.1% ROI at 5% EV; hit '
           . '~54.8% vs ~56.7% promised. Published markets only: rushing attempts, receiving yards, passing yards, '
           . 'rushing yards, receptions. Pass attempts/completions/passing TDs/anytime TD are held (no consistent edge).',
    'mlb' => 'Moderate-to-low confidence (one season tested, 2026): about +3.5% ROI on ~800 picks, hit ~58% vs ~58.6% '
           . 'promised. Not tested as deeply as NBA.',
];

function statsight_ask_tools(): array {
    $engine = [ 'type' => 'string', 'enum' => STATSIGHT_ASK_ENGINE ];
    $odds   = [ 'type' => 'string', 'enum' => array_keys( STATSIGHT_ASK_ODDS_SPORTS ) ];
    $tool   = fn( string $name, string $desc, array $props, array $required ) => [
        'name'         => $name,
        'description'  => $desc,
        'input_schema' => [ 'type' => 'object', 'properties' => $props, 'required' => $required, 'additionalProperties' => false ],
    ];

    return [
        $tool( 'find_player', 'Find players by name (partial names work). Returns ids, names, teams and the sport. Use this '
            . 'first whenever a question mentions a player (NBA, NFL, MLB).', [
            'name'  => [ 'type' => 'string', 'description' => 'Player name or part of it' ],
            'sport' => $engine + [ 'description' => 'Optional sport to search in' ],
        ], [ 'name' ] ),
        $tool( 'player_recent_games', "A player's last games (date, opponent, minutes or role and the main stats), newest "
            . 'first, plus averages.', [
            'player_id' => [ 'type' => 'integer' ],
            'sport'     => $engine,
            'games'     => [ 'type' => 'integer', 'description' => 'How many games, 1-20 (default 10)' ],
        ], [ 'player_id', 'sport' ] ),
        $tool( 'player_lines_today', "The player's prop lines on the current or next slate with the model's projection, "
            . "model hit probability, the market's no-vig probability, EV at the best book, whether it's recommended or "
            . "held back (and why), and the model's reasons.", [
            'player_id' => [ 'type' => 'integer' ],
            'sport'     => $engine,
        ], [ 'player_id', 'sport' ] ),
        $tool( 'slate', 'The current/next slate for a sport: games and start times, key injuries, and the top recommended '
            . 'value legs with their EV and hit probability.', [
            'sport' => $engine,
            'top'   => [ 'type' => 'integer', 'description' => 'How many top legs, 1-15 (default 8)' ],
        ], [ 'sport' ] ),
        $tool( 'team_form', "A team's recent results (scores, home/away, wins/losses) by team abbreviation (e.g. NY, BOS, "
            . 'KC, LAD).', [
            'team'  => [ 'type' => 'string' ],
            'sport' => $engine,
            'games' => [ 'type' => 'integer', 'description' => '1-15 (default 8)' ],
        ], [ 'team', 'sport' ] ),
        $tool( 'injuries', 'The latest injury report for a sport, optionally one team (abbreviation).', [
            'sport' => $engine,
            'team'  => [ 'type' => 'string' ],
        ], [ 'sport' ] ),
        $tool( 'model_track_record', "How accurate the model has been for a sport: tested results against real sportsbook "
            . 'lines, which markets it publishes, and graded live picks so far.', [
            'sport' => $engine,
        ], [ 'sport' ] ),
        $tool( 'odds_board', "A player's live prop odds at every sportsbook on today's slate (main line per market), with "
            . "the best price on each side, its edge and EV against the other books' no-vig consensus, and the fair price. "
            . 'Use for line shopping or "where should I bet X".', [
            'player' => [ 'type' => 'string', 'description' => 'Player name' ],
            'sport'  => $odds,
        ], [ 'player', 'sport' ] ),
        $tool( 'live_game', "A game in progress (or just finished). Pass a player for his line: score, period and clock, "
            . "how much of the game is played, his stat line so far, his last-10 minutes and stats, and live prop lines "
            . '("how many points will he get", "how is he doing tonight"). Pass a team for the whole game: score, status, '
            . 'team stats, the betting line, and each side\'s top performers ("who will win", "how is the game going"). '
            . 'If nothing matches it lists the games live right now; rosters change, so check names against those box '
            . 'scores rather than assuming who plays for whom.', [
            'player' => [ 'type' => 'string', 'description' => 'Player name or team name' ],
            'sport'  => $odds,
        ], [ 'player', 'sport' ] ),
        $tool( 'best_edges', "The props where one sportsbook's price beats the other books' no-vig consensus by the most "
            . 'right now (both overs and unders), like the Best Value page. Likely stale lines are left out.', [
            'sport' => $odds,
            'top'   => [ 'type' => 'integer', 'description' => '1-15 (default 8)' ],
        ], [ 'sport' ] ),
        $tool( 'market_board', 'One prop market across the whole slate, game by game, players ranked by the books\' '
            . 'consensus no-vig probability of the over/yes, with the best price. Use for "who will score", "which tight '
            . 'end scores in each game", "best anytime goalscorer tonight", "who has the most receptions upside". '
            . 'Filter by position (ESPN abbreviations: QB, RB, WR, TE, DST; C, LW, RW, D; G, F; etc.) and/or one team.', [
            'sport'    => $odds,
            'market'   => [ 'type' => 'string', 'description' => 'Market name or key, e.g. "anytime td", "player_receptions", '
                                                               . '"goal scorer", "first td". If unclear, the reply lists the markets.' ],
            'position' => [ 'type' => 'string', 'description' => 'Optional position abbreviation' ],
            'game'     => [ 'type' => 'string', 'description' => 'Optional team name to limit to one game' ],
            'per_game' => [ 'type' => 'integer', 'description' => 'Players per game, 1-10 (default 5)' ],
        ], [ 'sport', 'market' ] ),
        $tool( 'td_matchups', 'NFL touchdown analysis for upcoming games: per team the implied points from the spread '
            . 'and total, recent offensive TDs and points, the opponent\'s TDs allowed overall and to each position vs the '
            . 'league; per player injury status, snap %, targets, target share, carries, TDs and share of team TDs, a '
            . 'stats-only TD chance, the market\'s chance, and a blended estimate. Use for "who will score a TD", "which '
            . 'TE scores", "best TD bets" in the NFL.', [
            'position' => [ 'type' => 'string', 'description' => 'Optional: RB, WR, TE or QB (default RB, WR and TE)' ],
            'game'     => [ 'type' => 'string', 'description' => 'Optional team name or abbreviation to limit to one game' ],
            'per_team' => [ 'type' => 'integer', 'description' => 'Players per team, 1-6 (default 3)' ],
        ], [] ),
    ];
}

/** A table in the engine's database (see the file comment). */
function statsight_ask_table( string $table ): string {
    return defined( 'XS_ENGINE_DB' ) ? '`' . XS_ENGINE_DB . '`.`' . $table . '`' : '`' . $table . '`';
}

/** team_id => abbreviation for a sport. */
function statsight_ask_team_abbr( string $sport ): array {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT team_id, abbr FROM ' . statsight_ask_table( 'teams' ) . ' WHERE sport = %s', $sport ) );
    return array_column( array_map( fn( $r ) => [ (int) $r->team_id, $r->abbr ], $rows ?: [] ), 1, 0 );
}

/** A UTC timestamp as Eastern time, e.g. "Fri Oct 23, 9:43 PM ET" ('' if empty or unparseable). */
function statsight_ask_et( ?string $utc ): string {
    try {
        return $utc ? ( new DateTime( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'D M j, g:i A' ) . ' ET' : '';
    } catch ( Exception $e ) {
        return '';
    }
}

/** Decimal price => American odds string. */
function statsight_ask_american( float $price ): string {
    return $price >= 2 ? '+' . round( ( $price - 1 ) * 100 ) : '-' . round( 100 / ( $price - 1 ) );
}

/** Probability => American odds string, e.g. 0.45 => "+122". */
function statsight_ask_prob_american( float $p ): string {
    return $p >= 0.5 ? '-' . round( 100 * $p / ( 1 - $p ) ) : '+' . round( 100 * ( 1 - $p ) / $p );
}

// ---------------------------------------------------------------- engine tools

function statsight_ask_find_player( string $name, ?string $sport = null ): array {
    global $wpdb;
    $name = trim( $name );
    if ( mb_strlen( preg_replace( '/[^a-z]/i', '', $name ) ) < 2 ) {
        return [ 'error' => 'Give at least two letters of the name.' ];
    }
    $out = [];
    foreach ( $sport ? [ $sport ] : STATSIGHT_ASK_ENGINE as $s ) {
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT p.player_id, p.name, p.position, s.team_id, MAX(g.game_date) last_game
             FROM ' . statsight_ask_table( 'players' ) . ' p
             JOIN ' . statsight_ask_table( STATSIGHT_ASK_STAT_COLS[ $s ][0] ) . ' s USING (player_id)
             JOIN ' . statsight_ask_table( 'games' ) . ' g USING (game_id)
             WHERE p.name LIKE %s GROUP BY p.player_id, p.name, p.position, s.team_id
             ORDER BY last_game DESC LIMIT 40',
            '%' . $wpdb->esc_like( mb_substr( $name, 0, 40 ) ) . '%'
        ) );
        if ( ! $rows ) {
            continue;
        }
        $teams = statsight_ask_team_abbr( $s );
        $seen  = [];
        foreach ( $rows as $r ) {
            if ( isset( $seen[ $r->player_id ] ) || count( $seen ) >= 6 ) {
                continue;
            }
            $seen[ $r->player_id ] = true;
            $out[] = [ 'player_id' => (int) $r->player_id, 'name' => $r->name, 'sport' => $s,
                       'team' => $teams[ (int) $r->team_id ] ?? null, 'position' => $r->position, 'last_game' => $r->last_game ];
        }
    }
    return $out ? [ 'players' => array_slice( $out, 0, 10 ) ] : [ 'players' => [], 'note' => 'No player by that name in our NBA/NFL/MLB data.' ];
}

function statsight_ask_player_recent_games( int $player_id, string $sport, ?int $games = 10 ): array {
    global $wpdb;
    $games         = max( 1, min( (int) ( $games ?: 10 ), 20 ) );
    [ $table, $cols ] = STATSIGHT_ASK_STAT_COLS[ $sport ];
    $extra = $sport === 'nba' ? 'AND s.dnp = 0' : '';
    $rows  = $wpdb->get_results( $wpdb->prepare(
        'SELECT g.game_date, s.opp_team_id, s.is_home, ' . implode( ', ', array_map( fn( $c ) => 's.' . $c, $cols ) ) . '
         FROM ' . statsight_ask_table( $table ) . ' s JOIN ' . statsight_ask_table( 'games' ) . " g USING (game_id)
         WHERE s.player_id = %d $extra ORDER BY g.game_date DESC LIMIT %d",
        $player_id, $games
    ), ARRAY_A );
    if ( ! $rows ) {
        return [ 'games' => [], 'note' => 'No games found for that player.' ];
    }
    $teams = statsight_ask_team_abbr( $sport );
    $avg   = [];
    foreach ( array_diff( $cols, [ 'role' ] ) as $c ) {
        $vals      = array_filter( array_column( $rows, $c ), 'is_numeric' );
        $avg[ $c ] = $vals ? round( array_sum( $vals ) / count( $vals ), 2 ) : null;
    }
    foreach ( $rows as &$r ) {
        $r['opponent'] = ( $r['is_home'] ? 'vs ' : '@ ' ) . ( $teams[ (int) $r['opp_team_id'] ] ?? '?' );
        unset( $r['opp_team_id'], $r['is_home'] );
    }
    unset( $r );
    return [ 'games' => $rows, 'averages' => $avg ];
}

function statsight_ask_player_lines_today( int $player_id, string $sport ): array {
    global $wpdb;
    $pr   = statsight_ask_table( 'predictions' );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT market, line, side, bookmaker, price, model_prob, fair_prob, ev, game_date, context FROM $pr
         WHERE sport = %s AND player_id = %d AND created_at = (SELECT MAX(created_at) FROM $pr WHERE sport = %s)
         ORDER BY ev DESC",
        $sport, $player_id, $sport
    ) );
    if ( ! $rows ) {
        return [ 'lines' => [], 'note' => "No lines for this player on the current slate (not playing, or books haven't posted props yet)." ];
    }
    $min_ev = STATSIGHT_ASK_MIN_LEG_EV[ $sport ];
    $lines  = [];
    foreach ( $rows as $r ) {
        $key = $r->market . '|' . $r->line . '|' . $r->side;
        if ( isset( $lines[ $key ] ) || count( $lines ) >= 12 ) {
            continue;
        }
        $ctx  = json_decode( $r->context ?: '{}', true ) ?: [];
        $held = $ctx['held'] ?? null;
        $lines[ $key ] = [
            'market'        => $r->market, 'line' => (float) $r->line, 'side' => $r->side, 'best_book' => $r->bookmaker,
            'american_odds' => statsight_ask_american( (float) $r->price ),
            'model_prob'    => round( (float) $r->model_prob, 3 ), 'fair_prob' => $r->fair_prob !== null ? round( (float) $r->fair_prob, 3 ) : null,
            'ev'            => round( (float) $r->ev, 3 ), 'game_date' => $r->game_date,
            'projection'    => $ctx['proj'] ?? null,
            'held'          => $held,
            'reasons'       => array_slice( array_map( fn( $w ) => is_array( $w ) ? ( $w['t'] ?? '' ) : $w, $ctx['why'] ?? [] ), 0, 5 ),
            'recommended'   => $held === null && (float) $r->ev >= $min_ev && (float) $r->model_prob >= STATSIGHT_ASK_MIN_LEG_PROB,
        ];
    }
    return [ 'lines' => array_values( $lines ),
             'note'  => sprintf( 'EV is per $1 at the best book; recommended = passes every check with EV >= %d%%.', $min_ev * 100 ) ];
}

function statsight_ask_slate( string $sport, ?int $top = 8 ): array {
    global $wpdb;
    $top   = max( 1, min( (int) ( $top ?: 8 ), 15 ) );
    $build = $wpdb->get_row( $wpdb->prepare(
        'SELECT game_date, slate_end FROM ' . statsight_ask_table( 'builds' ) . ' WHERE sport = %s ORDER BY id DESC LIMIT 1', $sport
    ) );
    if ( ! $build ) {
        return [ 'note' => 'No slate built for this sport yet.' ];
    }
    $first = $build->game_date;
    $last  = $build->slate_end ?: $first;
    $teams = statsight_ask_team_abbr( $sport );
    $games = $outs = [];
    $rows  = $wpdb->get_results( $wpdb->prepare(
        'SELECT start_utc, home_team_id, away_team_id, outs FROM ' . statsight_ask_table( 'slate_games' ) . '
         WHERE sport = %s AND game_date BETWEEN %s AND %s ORDER BY start_utc', $sport, $first, $last
    ) );
    foreach ( $rows ?: [] as $g ) {
        $games[] = [ 'game' => ( $teams[ (int) $g->away_team_id ] ?? '?' ) . ' @ ' . ( $teams[ (int) $g->home_team_id ] ?? '?' ), 'start_et' => statsight_ask_et( $g->start_utc ) ];
        foreach ( json_decode( $g->outs ?: '{}', true ) ?: [] as $tid => $list ) {
            foreach ( $list as $o ) {
                if ( preg_match( '/^(out|doubtful)/i', $o['status'] ?? '' ) ) {
                    $outs[] = "{$o['name']} (" . ( $teams[ (int) $tid ] ?? '?' ) . "): {$o['status']}";
                }
            }
        }
    }
    $pr   = statsight_ask_table( 'predictions' );
    $legs = $wpdb->get_results( $wpdb->prepare(
        "SELECT p.name, pr.market, pr.line, pr.side, pr.bookmaker book, pr.price, pr.model_prob, pr.ev
         FROM $pr pr JOIN " . statsight_ask_table( 'players' ) . " p USING (player_id)
         WHERE pr.sport = %s AND pr.created_at = (SELECT MAX(created_at) FROM $pr WHERE sport = %s)
           AND JSON_EXTRACT(pr.context, '$.held') IS NULL AND pr.ev >= %f AND pr.model_prob >= %f
         ORDER BY pr.ev DESC",
        $sport, $sport, STATSIGHT_ASK_MIN_LEG_EV[ $sport ], STATSIGHT_ASK_MIN_LEG_PROB
    ), ARRAY_A );
    $top_legs = [];
    foreach ( $legs ?: [] as $l ) {
        $key = $l['name'] . '|' . $l['market'] . '|' . $l['side'];
        if ( isset( $top_legs[ $key ] ) || count( $top_legs ) >= $top ) {
            continue;
        }
        $l['american_odds'] = statsight_ask_american( (float) $l['price'] );
        unset( $l['price'] );
        $top_legs[ $key ] = $l;
    }
    return [ 'slate' => "$first to $last", 'games' => $games, 'key_injuries' => array_slice( $outs, 0, 25 ),
             'top_value_legs' => array_values( $top_legs ) ];
}

function statsight_ask_team_form( string $team, string $sport, ?int $games = 8 ): array {
    global $wpdb;
    $games = max( 1, min( (int) ( $games ?: 8 ), 15 ) );
    $t     = $wpdb->get_row( $wpdb->prepare(
        'SELECT team_id, abbr FROM ' . statsight_ask_table( 'teams' ) . ' WHERE sport = %s AND (abbr = %s OR name LIKE %s) LIMIT 1',
        $sport, strtoupper( mb_substr( trim( $team ), 0, 5 ) ), '%' . $wpdb->esc_like( mb_substr( trim( $team ), 0, 30 ) ) . '%'
    ) );
    if ( ! $t ) {
        return [ 'note' => 'No ' . strtoupper( $sport ) . " team matching '$team'." ];
    }
    $tid   = (int) $t->team_id;
    $teams = statsight_ask_team_abbr( $sport );
    $rows  = $wpdb->get_results( $wpdb->prepare(
        'SELECT game_date, home_team_id, away_team_id, home_score, away_score FROM ' . statsight_ask_table( 'games' ) . '
         WHERE sport = %s AND (home_team_id = %d OR away_team_id = %d) ORDER BY game_date DESC LIMIT %d',
        $sport, $tid, $tid, $games
    ) );
    $res = [];
    $won = 0;
    foreach ( $rows ?: [] as $r ) {
        $home        = (int) $r->home_team_id === $tid;
        [ $us, $them ] = $home ? [ $r->home_score, $r->away_score ] : [ $r->away_score, $r->home_score ];
        $win         = $us !== null && $them !== null && (int) $us > (int) $them;
        $won        += $win ? 1 : 0;
        $res[]       = [ 'date' => $r->game_date, 'opponent' => ( $home ? 'vs ' : '@ ' ) . ( $teams[ (int) ( $home ? $r->away_team_id : $r->home_team_id ) ] ?? '?' ),
                         'score' => "$us-$them", 'result' => $win ? 'W' : 'L' ];
    }
    return [ 'team' => $t->abbr, 'record_last_n' => $won . '-' . ( count( $res ) - $won ), 'games' => $res ];
}

function statsight_ask_injuries( string $sport, ?string $team = null ): array {
    global $wpdb;
    $inj  = statsight_ask_table( 'injuries' );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT p.name, t.abbr team, i.status, LEFT(i.comment, 160) comment FROM $inj i
         JOIN " . statsight_ask_table( 'players' ) . ' p USING (player_id)
         LEFT JOIN ' . statsight_ask_table( 'teams' ) . " t ON t.sport = i.sport AND t.team_id = i.team_id
         WHERE i.sport = %s AND i.fetched_at = (SELECT MAX(fetched_at) FROM $inj WHERE sport = %s)",
        $sport, $sport
    ), ARRAY_A ) ?: [];
    if ( $team ) {
        $rows = array_values( array_filter( $rows, fn( $r ) => strtoupper( (string) $r['team'] ) === strtoupper( trim( $team ) ) ) );
    }
    return [ 'injuries' => array_slice( $rows, 0, 40 ), 'count' => count( $rows ) ];
}

function statsight_ask_model_track_record( string $sport ): array {
    global $wpdb;
    $live = $wpdb->get_row( $wpdb->prepare(
        "SELECT COUNT(*) n, SUM(result = 'win') w, SUM(result = 'loss') l FROM " . statsight_ask_table( 'predictions' ) . "
         WHERE sport = %s AND result IN ('win', 'loss') AND ev >= %f AND model_prob >= %f
           AND JSON_EXTRACT(context, '$.held') IS NULL",
        $sport, STATSIGHT_ASK_MIN_LEG_EV[ $sport ], STATSIGHT_ASK_MIN_LEG_PROB
    ) );
    return [ 'tested_against_real_lines' => STATSIGHT_ASK_TRACK[ $sport ],
             'graded_live_picks'         => [ 'settled' => (int) ( $live->n ?? 0 ), 'won' => (int) ( $live->w ?? 0 ), 'lost' => (int) ( $live->l ?? 0 ) ],
             'note'                      => 'Backtests used each season\'s real sportsbook lines, priced blind. Results are averages; any single pick can lose.' ];
}

// ---------------------------------------------------------------- xstatiq odds tools

/**
 * Every player prop on the sport's current slate from the cached props payloads (no Odds API calls): one row per
 * player, market and main line, limited to the user's selected books.
 *
 * @return array<int, array{player: string, key: string, market: string, line: string, matchup: string, teams: array, start: string, books: array, odds: array}>
 */
function statsight_ask_prop_rows( string $sport_key ): array {
    $events = statsight_get_events_for_sport( $sport_key )['days'] ?? [];
    $active = statsight_get_active_books( get_current_user_id() );
    $skip   = [ 'h2h', 'totals', 'spreads' ];
    $rows   = [];
    foreach ( $events as $day ) {
        foreach ( $day['events'] ?? [] as $event ) {
            $payload = get_transient( 'statsight_props2_' . ( $event['id'] ?? '' ) );
            if ( ! is_array( $payload ) ) {
                continue;
            }
            foreach ( $payload['props'] ?? [] as $mk => $players ) {
                if ( in_array( $mk, $skip, true ) || str_contains( $mk, 'alternate' ) ) {
                    continue;
                }
                foreach ( $players as $player => $lines ) {
                    $lk = isset( $lines['yn'] ) ? 'yn' : ( $payload['default_lines'][ $mk ][ $player ] ?? null );
                    if ( $lk === null || empty( $lines[ $lk ] ) ) {
                        continue;
                    }
                    $odds = $active !== null ? array_intersect_key( $lines[ $lk ], array_flip( $active ) ) : $lines[ $lk ];
                    if ( $odds ) {
                        $rows[] = [
                            'player'  => $player,
                            'key'     => $mk,
                            'market'  => $payload['market_labels'][ $mk ] ?? $mk,
                            'line'    => $lk === 'yn' ? 'Yes' : (string) $lk,
                            'matchup' => ( $event['away_team'] ?? '' ) . ' @ ' . ( $event['home_team'] ?? '' ),
                            'teams'   => [ $event['away_team'] ?? '', $event['home_team'] ?? '' ],
                            'start'   => $event['commence_time'] ?? '',
                            'books'   => $payload['books'] ?? [],
                            'odds'    => $odds,
                        ];
                    }
                }
            }
        }
    }
    return $rows;
}

/** Best price, edge, EV and fair price for one side of a prop row, or null with fewer than two books. */
function statsight_ask_side_value( array $row, string $side ): ?array {
    $v = statsight_calc_value( $row['odds'], $side );
    if ( ! $v ) {
        return null;
    }
    return [ 'best_price' => statsight_fmt_odds( $v['best_odds'] ), 'best_book' => $row['books'][ $v['best_bk'] ] ?? $v['best_bk'],
             'edge_pct' => $v['edge'], 'ev_pct' => $v['ev'], 'fair_price' => statsight_ask_prob_american( $v['fair_prob'] ),
             'likely_stale' => $v['stale'] ];
}

function statsight_ask_odds_board( string $player, string $sport ): array {
    $want = statsight_normalise_team_name( $player );
    $rows = array_filter( statsight_ask_prop_rows( STATSIGHT_ASK_ODDS_SPORTS[ $sport ] ),
        fn( $r ) => str_contains( statsight_normalise_team_name( $r['player'] ), $want ) );
    if ( ! $rows ) {
        return [ 'props' => [], 'note' => "No live props for '$player' in the current " . strtoupper( $sport ) . ' slate (not playing, '
                                         . 'books not posted yet, or odds not loaded).' ];
    }
    $out = [];
    foreach ( array_slice( array_values( $rows ), 0, 12 ) as $r ) {
        $prices = [];
        foreach ( $r['odds'] as $bk => $o ) {
            $prices[ $r['books'][ $bk ] ?? $bk ] = [ 'over' => isset( $o['over'] ) ? statsight_fmt_odds( (int) $o['over'] ) : null,
                                                    'under' => isset( $o['under'] ) ? statsight_fmt_odds( (int) $o['under'] ) : null ];
        }
        $out[] = [ 'player' => $r['player'], 'market' => $r['market'], 'line' => $r['line'], 'game' => $r['matchup'],
                   'start_et' => statsight_ask_et( $r['start'] ), 'prices' => $prices,
                   'over' => statsight_ask_side_value( $r, 'over' ), 'under' => statsight_ask_side_value( $r, 'under' ) ];
    }
    return [ 'props' => $out, 'note' => 'Edge = consensus no-vig probability minus the best price\'s implied probability (percentage points); '
                                        . 'EV is per $1 at the best price. likely_stale = the best price is far from every other book.' ];
}

function statsight_ask_best_edges( string $sport, ?int $top = 8 ): array {
    $top   = max( 1, min( (int) ( $top ?: 8 ), 15 ) );
    $edges = [];
    foreach ( statsight_ask_prop_rows( STATSIGHT_ASK_ODDS_SPORTS[ $sport ] ) as $r ) {
        foreach ( [ 'over', 'under' ] as $side ) {
            $v = statsight_ask_side_value( $r, $side );
            if ( $v && ! $v['likely_stale'] && $v['edge_pct'] > 0 ) {
                unset( $v['likely_stale'] );
                $edges[] = [ 'player' => $r['player'], 'market' => $r['market'], 'side' => $side, 'line' => $r['line'],
                             'game' => $r['matchup'], 'books_quoting' => count( $r['odds'] ) ] + $v;
            }
        }
    }
    if ( ! $edges ) {
        return [ 'edges' => [], 'note' => 'No positive edges on the current ' . strtoupper( $sport ) . ' slate right now (or odds not loaded).' ];
    }
    usort( $edges, fn( $a, $b ) => $b['edge_pct'] <=> $a['edge_pct'] );
    return [ 'edges' => array_slice( $edges, 0, $top ), 'note' => 'Edge and EV measure price disagreement between books, not the model.' ];
}

/** A player name for matching across sources: ASCII, lowercase, no punctuation or Jr./Sr./II-IV suffix. */
function statsight_ask_player_key( string $name ): string {
    return preg_replace( '/ (jr|sr|ii|iii|iv|v)$/', '', statsight_normalise_team_name( $name ) );
}

/**
 * Normalised player name => ESPN position (e.g. "TE", "WR", "C") for the given teams (Odds API names). Rosters are
 * fetched in parallel and cached per team for 12 hours.
 */
function statsight_ask_positions( string $sport_key, array $teams ): array {
    $path = statsight_espn_sport_path( $sport_key );
    if ( ! $path || ! $teams ) {
        return [];
    }
    $base   = 'https://site.api.espn.com/apis/site/v2/sports/' . $path['sport'] . '/' . $path['league'] . '/teams';
    $ids_tk = 'statsight_ask_teamids_' . $sport_key;
    $ids    = get_transient( $ids_tk );
    if ( ! is_array( $ids ) ) {
        $resp = wp_remote_get( $base . '?limit=500', [ 'timeout' => 10 ] );
        $ids  = [];
        foreach ( json_decode( wp_remote_retrieve_body( $resp ) ?: '[]', true )['sports'][0]['leagues'][0]['teams'] ?? [] as $t ) {
            $ids[ statsight_normalise_team_name( $t['team']['displayName'] ?? '' ) ] = (string) ( $t['team']['id'] ?? '' );
        }
        if ( $ids ) {
            set_transient( $ids_tk, $ids, DAY_IN_SECONDS );
        }
    }

    $out  = [];
    $need = [];
    foreach ( array_unique( $teams ) as $team ) {
        $norm = statsight_normalise_team_name( $team );
        $id   = $ids[ $norm ] ?? null;
        if ( ! $id ) {                                              // "LA Rams" vs "Los Angeles Rams" and the like
            foreach ( $ids as $n => $i ) {
                if ( str_contains( $n, $norm ) || str_contains( $norm, $n ) ) {
                    $id = $i;
                    break;
                }
            }
        }
        if ( ! $id ) {
            continue;
        }
        $cached = get_transient( "statsight_ask_pos_{$sport_key}_{$id}" );
        if ( is_array( $cached ) ) {
            $out += $cached;
        } else {
            $need[ $id ] = [ 'url' => "$base/$id/roster", 'type' => 'GET', 'headers' => [], 'data' => [] ];
        }
    }
    if ( $need ) {
        $responses = WpOrg\Requests\Requests::request_multiple( $need, [ 'timeout' => 10 ] );
        foreach ( $responses as $id => $resp ) {
            if ( ! $resp instanceof WpOrg\Requests\Response || $resp->status_code !== 200 ) {
                continue;
            }
            $athletes = json_decode( $resp->body, true )['athletes'] ?? [];
            if ( $athletes && isset( $athletes[0]['items'] ) ) {      // grouped by position in some sports
                $athletes = array_merge( ...array_column( $athletes, 'items' ) );
            }
            $map = [];
            foreach ( $athletes as $a ) {
                $pos = $a['position']['abbreviation'] ?? null;
                if ( $pos && ! empty( $a['fullName'] ) ) {
                    $map[ statsight_ask_player_key( $a['fullName'] ) ] = $pos;
                }
            }
            set_transient( "statsight_ask_pos_{$sport_key}_{$id}", $map, 12 * HOUR_IN_SECONDS );
            $out += $map;
        }
    }
    return $out;
}

/** Anytime TD fair probability: the books' median implied chance less their margin (null with no prices). */
function statsight_ask_td_fair_prob( array $odds ): ?float {
    $impl = [];
    foreach ( $odds as $o ) {
        if ( isset( $o['over'] ) ) {
            $impl[] = $o['over'] > 0 ? 100 / ( $o['over'] + 100 ) : abs( $o['over'] ) / ( abs( $o['over'] ) + 100 );
        }
    }
    if ( ! $impl ) {
        return null;
    }
    sort( $impl );
    $n = count( $impl );
    return min( 0.95, ( $n % 2 ? $impl[ intdiv( $n, 2 ) ] : ( $impl[ $n / 2 - 1 ] + $impl[ $n / 2 ] ) / 2 ) / STATSIGHT_ASK_TD['margin'] );
}

/**
 * One prop market across the slate, game by game, with players ranked by the market's fair (no-vig) probability of
 * the over / "yes" side. Answers "who's most likely to score", "which TE should score", "best anytime goalscorer".
 */
function statsight_ask_market_board( string $sport, string $market, ?string $position = null, ?string $game = null, ?int $per_game = 5 ): array {
    $sport_key = STATSIGHT_ASK_ODDS_SPORTS[ $sport ];
    $per_game  = max( 1, min( (int) ( $per_game ?: 5 ), 10 ) );
    $want      = statsight_normalise_team_name( str_replace( '_', ' ', $market ) );
    $rows      = statsight_ask_prop_rows( $sport_key );
    $markets   = [];
    foreach ( $rows as $r ) {
        $markets[ $r['key'] ] = $r['market'];
    }
    $match = array_filter( $markets, fn( $label, $key ) => $want !== '' && (
        str_contains( statsight_normalise_team_name( str_replace( '_', ' ', $key ) ), $want )
        || str_contains( statsight_normalise_team_name( $label ), $want ) ), ARRAY_FILTER_USE_BOTH );
    if ( count( $match ) !== 1 ) {
        $exact = array_filter( $match, fn( $label ) => statsight_normalise_team_name( $label ) === $want );
        $match = count( $exact ) === 1 ? $exact : $match;
    }
    if ( ! $markets ) {
        return [ 'games' => [], 'note' => 'No player props loaded for the current ' . strtoupper( $sport ) . ' slate yet.' ];
    }
    if ( count( $match ) !== 1 ) {
        return [ 'games' => [], 'note' => ( $match ? "'$market' matches several markets; pass one of them." : "No '$market' market on the current "
                 . strtoupper( $sport ) . ' slate.' ) . ' Markets available now: ' . implode( '; ', array_map(
                 fn( $k, $l ) => "$l ($k)", array_keys( $match ?: $markets ), $match ?: $markets ) ) ];
    }
    $key  = array_key_first( $match );
    $rows = array_filter( $rows, fn( $r ) => $r['key'] === $key );
    if ( $game ) {
        $g    = statsight_normalise_team_name( $game );
        $rows = array_filter( $rows, function ( $r ) use ( $g ) {
            foreach ( $r['teams'] as $t ) {
                $t = statsight_normalise_team_name( $t );
                if ( $t !== '' && ( str_contains( $t, $g ) || str_contains( $g, $t ) || in_array( $g, explode( ' ', $t ), true ) ) ) {
                    return true;
                }
            }
            return false;
        } );
        if ( ! $rows ) {
            return [ 'games' => [], 'note' => "No game matching '$game' with this market on the current slate." ];
        }
    }

    $pos     = $position ? strtoupper( trim( $position ) ) : null;
    $posmap  = $pos ? statsight_ask_positions( $sport_key, array_merge( ...array_column( array_values( $rows ), 'teams' ) ) ) : [];
    $to_impl = fn( int $o ): float => $o > 0 ? 100 / ( $o + 100 ) : abs( $o ) / ( abs( $o ) + 100 );
    $games   = [];
    $unknown = 0;
    foreach ( $rows as $r ) {
        if ( $pos ) {
            $p = preg_match( '~ (d/st|defense)$~i', $r['player'] ) ? 'DST' : ( $posmap[ statsight_ask_player_key( $r['player'] ) ] ?? null );
            if ( $p === null ) {
                $unknown++;
                continue;
            }
            if ( $p !== $pos ) {
                continue;
            }
        }
        $v = statsight_calc_value( $r['odds'], 'over' );
        if ( $v && $key === 'player_anytime_td' ) {                // yes-only market with a heavier margin than the default
            $fair = statsight_ask_td_fair_prob( $r['odds'] );
            $best = $v['best_odds'];
            $bk   = $v['best_bk'];
        } elseif ( $v ) {
            $fair = $v['fair_prob'];
            $best = $v['best_odds'];
            $bk   = $v['best_bk'];
        } else {                                                    // one book: its price less a typical margin
            $prices = array_filter( array_map( fn( $o ) => isset( $o['over'] ) ? (int) $o['over'] : null, $r['odds'] ), 'is_int' );
            if ( ! $prices ) {
                continue;
            }
            $best = max( $prices );
            $bk   = (string) array_search( $best, $prices, true );
            $fair = $to_impl( $best ) / ( $key === 'player_anytime_td' ? STATSIGHT_ASK_TD['margin'] : STATSIGHT_ONE_SIDED_MARGIN );
        }
        $games[ $r['matchup'] ]['start'] = $r['start'];
        $games[ $r['matchup'] ]['players'][] = [
            'player'        => $r['player'],
            'line'          => $r['line'],
            'fair_prob_pct' => round( $fair * 100, 1 ),
            'fair_price'    => statsight_ask_prob_american( $fair ),
            'best_price'    => statsight_fmt_odds( $best ),
            'best_book'     => $r['books'][ $bk ] ?? $bk,
            'books_quoting' => count( $r['odds'] ),
        ];
    }
    if ( ! $games ) {
        return [ 'games' => [], 'note' => 'No ' . $match[ $key ] . ' prices' . ( $pos ? " for position $pos" : '' ) . ' on the current slate'
                 . ( $unknown ? " ($unknown players' positions couldn't be looked up)" : '' ) . '.' ];
    }
    uasort( $games, fn( $a, $b ) => strcmp( $a['start'], $b['start'] ) );
    $out = [];
    foreach ( $games as $matchup => $g ) {
        usort( $g['players'], fn( $a, $b ) => $b['fair_prob_pct'] <=> $a['fair_prob_pct'] );
        $out[] = [ 'game' => $matchup, 'start_et' => statsight_ask_et( $g['start'] ), 'players' => array_slice( $g['players'], 0, $per_game ) ];
    }
    return [ 'market' => $match[ $key ], 'position' => $pos, 'games' => $out,
             'note' => 'fair_prob_pct = the books\' consensus no-vig chance of the over/yes; this is the market\'s view, not a model pick. '
                     . 'Players ranked by it within each game.' . ( $unknown ? " $unknown players skipped (position unknown)." : '' ) ];
}

/**
 * NFL touchdown matchup settings. A stats-only estimate (implied team points x the player's shrunk share of team TDs x
 * the opponent's TDs allowed to his position) tested worse than the market on 2024-25 anytime TD prices (log loss
 * 0.503 vs 0.475 over ~10,400 player-games), so the estimate leans on the market and the stats explain it.
 */
const STATSIGHT_ASK_TD = [
    'days'    => 420,    // look-back for player and team games (spans the off-season)
    'games'   => 10,     // player's recent games
    'k'       => 8.0,    // TDs of shrinkage toward the share his opportunities imply
    'c'       => 20.0,   // TDs of shrinkage on the opponent-vs-position factor
    'team'    => 8,      // team games for offense / defense form
    'w_model' => 0.15,   // model weight in the logit blend with the market (fit on 2023)
    'margin'  => 1.15,   // anytime TD books' one-sided margin (fit on 2023-25 prices)
];

/**
 * Touchdown matchups for upcoming NFL games: per team the implied points, offensive TD form, the opponent's TDs
 * allowed overall and to the position, and per player usage, TD share, injury status, the stats-only chance, the
 * market's chance and a blended estimate.
 */
function statsight_ask_td_matchups( ?string $position = null, ?string $game = null, ?int $per_team = 3 ): array {
    global $wpdb;
    $cfg      = STATSIGHT_ASK_TD;
    $per_team = max( 1, min( (int) ( $per_team ?: 3 ), 6 ) );
    $want_pos = $position ? [ strtoupper( trim( $position ) ) ] : [ 'RB', 'WR', 'TE' ];
    $teams    = $wpdb->get_results( 'SELECT team_id, abbr, name FROM ' . statsight_ask_table( 'teams' ) . " WHERE sport = 'nfl'", OBJECT_K );
    $slate    = $wpdb->get_results(
        'SELECT s.game_id, s.start_utc, s.home_team_id h, s.away_team_id a, s.outs, o.spread_home, o.total
         FROM ' . statsight_ask_table( 'slate_games' ) . ' s
         LEFT JOIN ' . statsight_ask_table( 'game_odds' ) . ' o ON o.game_id = s.game_id AND o.fetched_at = (
             SELECT MAX(fetched_at) FROM ' . statsight_ask_table( 'game_odds' ) . " WHERE game_id = s.game_id )
         WHERE s.sport = 'nfl' AND s.start_utc > UTC_TIMESTAMP() AND s.start_utc < UTC_TIMESTAMP() + INTERVAL 8 DAY
         ORDER BY s.start_utc"
    );
    if ( $game ) {
        $g     = statsight_normalise_team_name( $game );
        $slate = array_filter( $slate ?: [], function ( $s ) use ( $teams, $g ) {
            foreach ( [ $s->h, $s->a ] as $t ) {
                $n = statsight_normalise_team_name( ( $teams[ $t ]->name ?? '' ) . ' ' . ( $teams[ $t ]->abbr ?? '' ) );
                if ( $n !== '' && ( str_contains( $n, $g ) || in_array( $g, explode( ' ', $n ), true ) ) ) {
                    return true;
                }
            }
            return false;
        } );
    }
    if ( ! $slate ) {
        return [ 'games' => [], 'note' => $game ? "No upcoming NFL game matching '$game'." : 'No upcoming NFL games in the next week.' ];
    }

    // Player games over the look-back, with positions and snap shares.
    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT p.game_id, p.player_id, p.team_id, p.targets, p.rush_att, p.rush_td + p.rec_td td, g.game_date, g.home_team_id h,
                g.away_team_id a, g.home_score hs, g.away_score aws, pl.name, pl.position pos, u.snap_pct, u.target_share
         FROM ' . statsight_ask_table( 'nfl_player_games' ) . ' p
         JOIN ' . statsight_ask_table( 'games' ) . ' g ON g.game_id = p.game_id
         JOIN ' . statsight_ask_table( 'players' ) . ' pl ON pl.player_id = p.player_id
         LEFT JOIN ' . statsight_ask_table( 'nfl_usage' ) . ' u ON u.game_id = p.game_id AND u.player_id = p.player_id
         WHERE g.sport = %s AND g.home_score IS NOT NULL AND g.game_date >= %s
         ORDER BY g.game_date',
        'nfl', gmdate( 'Y-m-d', time() - $cfg['days'] * DAY_IN_SECONDS )
    ) );
    $tg = $by_player = $team_dates = [];                  // team-game totals, player rows, team => [game_id => date]
    foreach ( $rows ?: [] as $r ) {
        $opp = (int) ( $r->team_id == $r->h ? $r->a : $r->h );
        $t   = &$tg[ $r->game_id ][ $r->team_id ];
        $t['tds']  = ( $t['tds'] ?? 0 ) + (int) $r->td;
        $t['opp']  = ( $t['opp'] ?? 0 ) + (int) $r->targets + (int) $r->rush_att;
        $t['ptd'][ $r->pos ] = ( $t['ptd'][ $r->pos ] ?? 0 ) + (int) $r->td;
        $t['pts']  = (int) ( $r->team_id == $r->h ? $r->hs : $r->aws );
        $t['vs']   = $opp;
        unset( $t );
        $by_player[ $r->player_id ][] = $r;
        $team_dates[ $r->team_id ][ $r->game_id ] = $r->game_date;
    }
    $league = [ 'tds' => 0, 'pts' => 0, 'opp' => 0, 'ptd' => [], 'popp' => [] ];
    foreach ( $rows ?: [] as $r ) {
        $league['ptd'][ $r->pos ]  = ( $league['ptd'][ $r->pos ] ?? 0 ) + (int) $r->td;
        $league['popp'][ $r->pos ] = ( $league['popp'][ $r->pos ] ?? 0 ) + (int) $r->targets + (int) $r->rush_att;
    }
    foreach ( $tg as $teams_in_game ) {
        foreach ( $teams_in_game as $t ) {
            $league['tds'] += $t['tds'];
            $league['pts'] += $t['pts'];
            $league['opp'] += $t['opp'];
        }
    }
    if ( ! $league['tds'] ) {
        return [ 'games' => [], 'note' => 'No NFL game logs loaded.' ];
    }
    $td_per_pt = $league['tds'] / max( 1, $league['pts'] );
    $share_of  = fn( string $p ): float => max( 0.01, ( $league['ptd'][ $p ] ?? 0 ) / $league['tds'] );
    $mult_of   = fn( string $p ): float => $share_of( $p ) / max( 1e-6, ( $league['popp'][ $p ] ?? 0 ) / max( 1, $league['opp'] ) );

    // A team's last N games: offensive TDs and points per game, TDs allowed per game overall and by position.
    $form = function ( int $team ) use ( $tg, $team_dates, $cfg ): array {
        $dates = $team_dates[ $team ] ?? [];
        arsort( $dates );
        $f = [ 'n' => 0, 'tds' => 0, 'pts' => 0, 'allowed' => 0, 'allowed_pts' => 0, 'allowed_pos' => [] ];
        foreach ( array_keys( $dates ) as $gid ) {
            $mine = $tg[ $gid ][ $team ] ?? null;
            $them = $mine ? ( $tg[ $gid ][ $mine['vs'] ] ?? null ) : null;
            if ( ! $them ) {
                continue;
            }
            $f['tds'] += $mine['tds'];
            $f['pts'] += $mine['pts'];
            $f['allowed'] += $them['tds'];
            $f['allowed_pts'] += $them['pts'];
            foreach ( $them['ptd'] ?? [] as $p => $v ) {
                $f['allowed_pos'][ $p ] = ( $f['allowed_pos'][ $p ] ?? 0 ) + $v;
            }
            if ( ++$f['n'] >= $cfg['team'] ) {
                break;
            }
        }
        return $f;
    };

    // Market: consensus anytime TD probability by player from the cached odds.
    $market = [];
    foreach ( statsight_ask_prop_rows( STATSIGHT_ASK_ODDS_SPORTS['nfl'] ) as $r ) {
        if ( $r['key'] !== 'player_anytime_td' ) {
            continue;
        }
        $fair = statsight_ask_td_fair_prob( $r['odds'] );
        if ( $fair !== null ) {
            $market[ statsight_ask_player_key( $r['player'] ) ] = [ $fair, statsight_fmt_odds( max( array_column( $r['odds'], 'over' ) ) ) ];
        }
    }
    $logit = fn( float $p ): float => log( $p / ( 1 - $p ) );

    $out = [];
    foreach ( $slate as $s ) {
        $statuses = [];
        foreach ( json_decode( $s->outs ?: '{}', true ) ?: [] as $list ) {
            foreach ( $list as $o ) {
                $statuses[ (int) ( $o['player_id'] ?? 0 ) ] = $o['status'] ?? '';
            }
        }
        $has_line = $s->total !== null;
        $sides    = [];
        foreach ( [ (int) $s->a => (int) $s->h, (int) $s->h => (int) $s->a ] as $team => $opp ) {
            $implied = $has_line ? $s->total / 2 + ( $team == $s->h ? -1 : 1 ) * $s->spread_home / 2 : null;
            $mine    = $form( $team );
            $theirs  = $form( $opp );
            $exp_tds = ( $implied ?? ( $mine['n'] ? $mine['pts'] / $mine['n'] : 21 ) ) * $td_per_pt;

            $players = [];
            foreach ( $by_player as $pid => $list ) {
                $last = end( $list );
                if ( (int) $last->team_id !== $team || ! in_array( $last->pos, $want_pos, true )
                     || preg_match( '/^(out|doubtful|injured reserve)/i', $statuses[ $pid ] ?? '' ) ) {
                    continue;
                }
                $recent = array_slice( $list, -$cfg['games'] );
                $td = $opp_n = $team_td = $team_opp = $tgt = $ru = 0;
                $snaps = $tshare = [];
                foreach ( $recent as $r ) {
                    $td       += (int) $r->td;
                    $tgt      += (int) $r->targets;
                    $ru       += (int) $r->rush_att;
                    $team_td  += $tg[ $r->game_id ][ $r->team_id ]['tds'] ?? 0;
                    $team_opp += $tg[ $r->game_id ][ $r->team_id ]['opp'] ?? 0;
                    if ( $r->snap_pct !== null ) {
                        $snaps[] = (float) $r->snap_pct;
                    }
                    if ( $r->target_share !== null ) {
                        $tshare[] = (float) $r->target_share;
                    }
                }
                $n       = count( $recent );
                $prior   = ( $tgt + $ru ) / max( 1, $team_opp ) * $mult_of( $last->pos );
                $share   = ( $td + $cfg['k'] * $prior ) / ( $team_td + $cfg['k'] );
                $allowed = $theirs['allowed_pos'][ $last->pos ] ?? 0;
                $vs_pos  = ( ( $allowed + $cfg['c'] * $share_of( $last->pos ) ) / ( $theirs['allowed'] + $cfg['c'] ) ) / $share_of( $last->pos );
                $p_model = max( 0.005, min( 0.95, 1 - exp( -$exp_tds * $share * $vs_pos ) ) );
                $mk      = $market[ statsight_ask_player_key( $last->name ) ] ?? null;
                $p_est   = $mk ? 1 / ( 1 + exp( -( ( 1 - $cfg['w_model'] ) * $logit( $mk[0] ) + $cfg['w_model'] * $logit( $p_model ) ) ) ) : $p_model;
                $snap    = $snaps ? round( array_sum( $snaps ) / count( $snaps ) * 100 ) . '% snaps, ' : '';
                $tsh     = $tshare ? ' (' . round( array_sum( $tshare ) / count( $tshare ) * 100 ) . '% share)' : '';
                $players[] = [
                    'est'    => $p_est,
                    'priced' => (bool) $mk,
                    'row'    => "{$last->name} {$last->pos}" . ( isset( $statuses[ $pid ] ) && $statuses[ $pid ] !== 'Active' ? " [{$statuses[ $pid ]}]" : '' )
                           . " | {$snap}" . round( $tgt / max( 1, $n ), 1 ) . " tgt/g$tsh, " . round( $ru / max( 1, $n ), 1 ) . " car/g | $td TD of team's $team_td in $n g"
                           . ' | stats ' . round( $p_model * 100 ) . '%, market ' . ( $mk ? round( $mk[0] * 100 ) . '%' : 'n/a' )
                           . ' | estimate ' . round( $p_est * 100 ) . '%' . ( $mk ? ", best {$mk[1]}" : '' ),
                ];
            }
            if ( array_filter( array_column( $players, 'priced' ) ) ) {   // books post every likely player: unpriced ones probably sit
                $players = array_filter( $players, fn( $x ) => $x['priced'] );
            }
            usort( $players, fn( $x, $y ) => $y['est'] <=> $x['est'] );
            $abbr    = $teams[ $team ]->abbr ?? $team;
            $vs      = $teams[ $opp ]->abbr ?? $opp;
            $sides[] = [
                'team'    => $abbr . ( $implied !== null ? ' implied ' . round( $implied, 1 ) . ' pts' : '' ) . ', expected offensive TDs ' . round( $exp_tds, 1 )
                           . ( $mine['n'] ? "; last {$mine['n']}: " . round( $mine['pts'] / $mine['n'], 1 ) . ' pts, ' . round( $mine['tds'] / $mine['n'], 1 ) . ' TDs/g' : '' ),
                'defense' => $theirs['n'] ? "$vs last {$theirs['n']}: allowed " . round( $theirs['allowed_pts'] / $theirs['n'], 1 ) . ' pts, '
                           . round( $theirs['allowed'] / $theirs['n'], 1 ) . ' TDs/g; to ' . implode( ', ', array_map( fn( $p ) => "$p " . ( $theirs['allowed_pos'][ $p ] ?? 0 )
                           . ' (' . round( ( $theirs['allowed_pos'][ $p ] ?? 0 ) / max( 1, $theirs['allowed'] ) * 100 ) . '% vs league ' . round( $share_of( $p ) * 100 ) . '%)', $want_pos ) ) : null,
                'players' => array_column( array_slice( $players, 0, $per_team ), 'row' ),
            ];
        }
        $out[] = [
            'game'     => ( $teams[ $s->a ]->name ?? '?' ) . ' @ ' . ( $teams[ $s->h ]->name ?? '?' ),
            'start_et' => statsight_ask_et( $s->start_utc ),
            'line'     => $has_line ? [ 'home_spread' => (float) $s->spread_home, 'total' => (float) $s->total ] : null,
            'teams'    => $sides,
        ];
    }
    return [ 'games' => array_values( $out ), 'note' => 'estimate blends the market (85%) with the stats-only number (15%); the '
             . 'stats-only number alone tested worse than the market, so lead with the estimate and use the stats to explain '
             . 'it. Players ruled out, doubtful or on IR, or not priced by the books, are left out. Last ' . $cfg['games'] . ' games per player, last '
             . $cfg['team'] . ' per team.' ];
}

/** Basketball clocks for minute-based live projections. */
const STATSIGHT_ASK_CLOCKS = [
    'nba'   => [ 'periods' => 4, 'len' => 12, 'ot' => 5 ],
    'wnba'  => [ 'periods' => 4, 'len' => 10, 'ot' => 5 ],
    'ncaab' => [ 'periods' => 2, 'len' => 20, 'ot' => 5 ],
];

/**
 * Game clock progress from ESPN's short detail ("5:42 - 3rd Quarter", "12:30 - 2nd Half", "Halftime",
 * "End of 3rd Quarter", "2:10 - OT"), or null if it can't be read.
 */
function statsight_ask_clock( string $detail, array $clock ): ?array {
    $game = $clock['periods'] * $clock['len'];
    if ( stripos( $detail, 'halftime' ) !== false ) {
        return [ 'minutes_played' => $game / 2, 'minutes_left' => $game / 2, 'game_minutes' => $game ];
    }
    $overtime = (bool) preg_match( '/\d?OT\b/i', $detail );
    if ( ! $overtime && ! preg_match( '/(\d)(?:st|nd|rd|th) (?:Quarter|Half)/i', $detail, $q ) ) {
        return null;
    }
    $period = $overtime ? $clock['ot'] : $clock['len'];
    $left   = 0.0;                                                  // "End of ..." has no clock
    if ( preg_match( '/^(\d+):(\d+(?:\.\d+)?)/', $detail, $c ) ) {
        $left = (int) $c[1] + (float) $c[2] / 60;
    } elseif ( preg_match( '/^(\d+(?:\.\d+)?) -/', $detail, $c ) ) {
        $left = (float) $c[1] / 60;                                 // under a minute: seconds only, e.g. "31.9 - 4th Quarter"
    } elseif ( stripos( $detail, 'start' ) !== false ) {
        $left = $period;
    }
    if ( $overtime ) {
        return [ 'minutes_played' => round( $game + $period - $left, 1 ), 'minutes_left' => round( $left, 1 ),
                 'game_minutes' => $game, 'overtime' => true ];
    }
    $played = ( (int) $q[1] - 1 ) * $clock['len'] + ( $clock['len'] - $left );
    return [ 'minutes_played' => round( $played, 1 ), 'minutes_left' => round( $game - $played, 1 ), 'game_minutes' => $game ];
}

/**
 * Live state of one game from ESPN: status, both teams' scores, and every player's box score line with his team
 * and starter flag. Scoreboard cached 30 s, box score 45 s. Null if ESPN doesn't list the game.
 *
 * @return array{state: string, detail: string, teams: array<string, array{score: int, home: bool}>, players: array<string, array>}|null
 */
function statsight_ask_espn_game( string $sport_key, array $event ): ?array {
    $path = statsight_espn_sport_path( $sport_key );
    if ( ! $path ) {
        return null;
    }
    $base = 'https://site.api.espn.com/apis/site/v2/sports/' . $path['sport'] . '/' . $path['league'];
    $get  = function ( string $url, string $key, int $ttl ) {
        $data = get_transient( $key );
        if ( false === $data ) {
            $r    = wp_remote_get( $url, [ 'timeout' => 10 ] );
            $data = ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) === 200 ? json_decode( wp_remote_retrieve_body( $r ), true ) : [];
            set_transient( $key, $data, $ttl );
        }
        return $data ?: [];
    };

    $et    = new DateTimeZone( 'America/New_York' );
    $date  = ( new DateTime( $event['commence_time'] ) )->setTimezone( $et )->format( 'Y-m-d' );
    $match = fn( string $a, string $b ) => ( $x = statsight_normalise_team_name( $a ) ) === ( $y = statsight_normalise_team_name( $b ) )
                                           || str_contains( $x, $y ) || str_contains( $y, $x );
    $id    = null;
    foreach ( $get( "$base/scoreboard", 'statsight_ask_sb_' . $sport_key, 30 )['events'] ?? [] as $e ) {
        $names = array_column( array_column( $e['competitions'][0]['competitors'] ?? [], 'team' ), 'displayName' );
        if ( count( $names ) === 2
            && ( ( $match( $event['home_team'], $names[0] ) && $match( $event['away_team'], $names[1] ) )
              || ( $match( $event['home_team'], $names[1] ) && $match( $event['away_team'], $names[0] ) ) )
            && ( new DateTime( $e['date'] ) )->setTimezone( $et )->format( 'Y-m-d' ) === $date ) {   // not yesterday's rematch
            $id = $e['id'];
            break;
        }
    }
    if ( ! $id ) {
        return null;
    }

    $sum   = $get( "$base/summary?event=$id", 'statsight_ask_sum_' . $id, 45 );
    $comp  = $sum['header']['competitions'][0] ?? [];
    $teams = [];
    foreach ( $comp['competitors'] ?? [] as $c ) {
        $teams[ $c['team']['displayName'] ?? '?' ] = [ 'score' => (int) ( $c['score'] ?? 0 ), 'home' => ( $c['homeAway'] ?? '' ) === 'home' ];
    }
    $players = [];
    foreach ( $sum['boxscore']['players'] ?? [] as $block ) {
        $team = $block['team']['displayName'] ?? '?';
        foreach ( $block['statistics'] ?? [] as $group ) {
            foreach ( $group['athletes'] ?? [] as $a ) {
                $name = $a['athlete']['displayName'] ?? '';
                if ( ! $name || ( $a['didNotPlay'] ?? false ) || empty( $a['stats'] ) ) {
                    continue;
                }
                $players[ $name ]['team']    = $team;
                $players[ $name ]['starter'] = (bool) ( $a['starter'] ?? false );
                foreach ( $group['labels'] ?? [] as $i => $label ) {
                    $players[ $name ]['stats'][ $label ] = $a['stats'][ $i ] ?? null;
                }
            }
        }
    }
    $team_stats = [];
    foreach ( $sum['boxscore']['teams'] ?? [] as $t ) {
        foreach ( $t['statistics'] ?? [] as $stat ) {
            $team_stats[ $t['team']['displayName'] ?? '?' ][ $stat['label'] ?? $stat['name'] ?? '?' ] = $stat['displayValue'] ?? null;
        }
    }
    // ESPN's betting line for the game (it may still be the pre-game number).
    $pc   = $sum['pickcenter'][0] ?? null;
    $line = $pc ? array_filter( [
        'source'         => ( $pc['provider']['name'] ?? 'Sportsbook' ) . ' via ESPN (may be the pre-game line)',
        'summary'        => $pc['details'] ?? null,
        'home_moneyline' => $pc['homeTeamOdds']['moneyLine'] ?? null,
        'away_moneyline' => $pc['awayTeamOdds']['moneyLine'] ?? null,
        'spread'         => $pc['spread'] ?? null,
        'total'          => $pc['overUnder'] ?? null,
    ], fn( $v ) => $v !== null ) : null;

    return [
        'state'      => $comp['status']['type']['state'] ?? '',
        'detail'     => $comp['status']['type']['shortDetail'] ?? '',
        'teams'      => $teams,
        'players'    => $players,
        'team_stats' => $team_stats,
        'line'       => $line,
    ];
}

/**
 * The whole game for a team question: score, status, team stats, the betting line, and each team's top performers
 * (the box score lists players in ESPN's order, which leads with the starters / most-used players).
 */
function statsight_ask_live_team_view( array $event, array $g ): array {
    $by_team = [];
    foreach ( $g['players'] as $name => $line ) {
        if ( count( $by_team[ $line['team'] ] ?? [] ) < 8 ) {
            $by_team[ $line['team'] ][ $name ] = $line['stats'] ?? [];
        }
    }
    $score = [];
    foreach ( $g['teams'] as $team => $t ) {
        $score[] = $team . ' ' . $t['score'] . ( $t['home'] ? ' (home)' : '' );
    }
    return array_filter( [
        'game'        => $event['away_team'] . ' @ ' . $event['home_team'],
        'status'      => $g['state'] === 'post' ? 'Final' : $g['detail'],
        'score'       => implode( ', ', $score ),
        'team_stats'  => $g['team_stats'] ?: null,
        'betting_line' => $g['line'],
        'players'     => $by_team,
        'note'        => 'No win-probability model for this sport: weigh the score, time left, team stats and the line.',
    ] );
}

/**
 * Where a basketball player is headed: expected remaining minutes from his usual minutes, scaled for game script
 * (starters sit in blowouts, bench players gain; close games run starters longer) and foul trouble; his rate per
 * minute blends tonight's with his last-10 rate, trusting tonight more as the game goes on.
 */
function statsight_ask_live_projection( array $line, array $clock, string $script, bool $foul_trouble, ?array $last10 ): array {
    $num     = fn( $v ) => is_numeric( $v ) ? (float) $v : ( preg_match( '/^(\d+)-\d+$/', (string) $v, $m ) ? (float) $m[1] : null );
    $stats   = $line['stats'] ?? [];
    $played  = $num( $stats['MIN'] ?? null ) ?? 0.0;
    $left    = $clock['minutes_left'];
    $usual   = $last10['minutes'] ?? null;

    $expected = $usual
        ? $usual * $left / $clock['game_minutes']
        : ( $clock['minutes_played'] > 0 ? $played / $clock['minutes_played'] * $left : 0.0 );
    $why      = [ $usual ? "his usual {$usual} min share of the {$left} min left" : "his share of minutes so far tonight (no recent-minutes history)" ];
    // Minutes multipliers fit on the engine's graded NBA live snapshots (Oct 20 - Nov 26 2026: 202 games, ~30,600
    // snapshots of players with props): minutes he actually played from that point vs his usual share of the time left.
    $factors  = [
        'blowout'          => $line['starter'] ? [ 0.48, 'blowout: starters usually sit most of the rest' ] : [ 1.15, 'blowout: rotation players get a bit more run' ],
        'comfortable lead' => $line['starter'] ? [ 1.0, '' ] : [ 1.1, 'comfortable lead: a bit more bench time' ],
        'close late'       => $line['starter'] ? [ 1.3, 'close late: starters play the closing stretch' ] : [ 1.15, 'close late: key reserves stay on the floor' ],
    ];
    if ( isset( $factors[ $script ] ) && $factors[ $script ][1] ) {
        $expected *= $factors[ $script ][0];
        $why[]     = $factors[ $script ][1];
    }
    if ( $foul_trouble && $line['starter'] ) {              // measured: starters in foul trouble lose ~10%, bench players ~nothing
        $expected *= 0.9;
        $why[]     = 'foul trouble';
    }
    $expected = round( min( $left, max( 0.0, $expected ) ), 1 );

    $cols = [ 'pts' => 'PTS', 'reb' => 'REB', 'ast' => 'AST', 'fg3m' => '3PT' ];
    $out  = [];
    foreach ( $cols as $key => $label ) {
        $now = $num( $stats[ $label ] ?? null );
        if ( $now === null ) {
            continue;
        }
        $game_rate = $played >= 3 ? $now / $played : null;
        $base_rate = ( $usual && isset( $last10[ $key ] ) ) ? $last10[ $key ] / $usual : null;
        $w         = $base_rate === null ? 1.0 : ( $game_rate === null ? 0.0 : $played / ( $played + 20 ) );
        $rate      = $w * ( $game_rate ?? 0 ) + ( 1 - $w ) * ( $base_rate ?? 0 );
        $more      = $rate * $expected;
        $spread    = sqrt( max( $more, 0.0 ) );                     // rough Poisson spread on the remaining output
        $out[ $key ] = [ 'now' => $now, 'projected_final' => round( $now + $more, 1 ),
                         'likely_range' => [ round( max( $now, $now + $more - $spread ), 0 ), round( $now + $more + $spread, 0 ) ] ];
    }
    return [ 'expected_minutes_left' => $expected, 'minutes_reasoning' => implode( '; ', $why ), 'stats' => $out,
             'method' => "tonight's per-minute rate blended with his last-10 rate (tonight's weight grows with minutes played), times expected minutes left" ];
}

function statsight_ask_live_game( string $player, string $sport ): array {
    $sport_key = STATSIGHT_ASK_ODDS_SPORTS[ $sport ];
    $want      = statsight_normalise_team_name( $player );
    $live_now  = [];
    $team_hit  = null;   // a player match anywhere wins over a team match

    // A team name: the full name, or its nickname ("Flyers") anywhere in what was asked.
    $is_team = function ( string $team ) use ( $want ): bool {
        $t    = statsight_normalise_team_name( $team );
        $nick = substr( $t, (int) strrpos( $t, ' ' ) );
        return $t !== '' && ( str_contains( $t, $want ) || str_contains( $want, $t ) || ( strlen( trim( $nick ) ) >= 4 && str_contains( $want, trim( $nick ) ) ) );
    };

    foreach ( statsight_get_events_for_sport( $sport_key )['days'] ?? [] as $day ) {
        foreach ( $day['events'] ?? [] as $event ) {
            if ( strtotime( $event['commence_time'] ?? '' ) > time() ) {
                continue;   // not started yet
            }
            $g = statsight_ask_espn_game( $sport_key, $event );
            if ( ! $g || $g['state'] === 'pre' ) {
                continue;
            }
            $live_now[] = $event['away_team'] . ' @ ' . $event['home_team'] . ' — '
                . ( $g['state'] === 'post' ? 'Final' : $g['detail'] ) . ', '
                . implode( ', ', array_map( fn( $t, $v ) => "$t {$v['score']}", array_keys( $g['teams'] ), $g['teams'] ) );

            if ( ! $team_hit && ( $is_team( $event['home_team'] ?? '' ) || $is_team( $event['away_team'] ?? '' ) ) ) {
                $team_hit = [ $event, $g ];
            }
            foreach ( $g['players'] as $name => $line ) {
                if ( ! str_contains( statsight_normalise_team_name( $name ), $want ) ) {
                    continue;
                }
                $team   = $line['team'];
                $opp    = array_key_first( array_diff_key( $g['teams'], [ $team => 1 ] ) );
                $margin = ( $g['teams'][ $team ]['score'] ?? 0 ) - ( $g['teams'][ $opp ]['score'] ?? 0 );
                $out    = [
                    'game'         => $event['away_team'] . ' @ ' . $event['home_team'],
                    'status'       => $g['state'] === 'post' ? 'Final' : $g['detail'],
                    'score'        => "$team " . ( $g['teams'][ $team ]['score'] ?? '?' ) . ", $opp " . ( $g['teams'][ $opp ]['score'] ?? '?' ),
                    'player'       => $name,
                    'player_team'  => $team,
                    'team_margin'  => $margin,                     // + leading, - trailing
                    'starter'      => $line['starter'],
                    'stats_so_far' => $line['stats'] ?? [],
                ];

                $last10 = null;
                if ( in_array( $sport, STATSIGHT_ASK_ENGINE, true ) && ( $found = statsight_ask_find_player( $name, $sport )['players'][0] ?? null ) ) {
                    $last10 = statsight_ask_player_recent_games( $found['player_id'], $sport, 10 )['averages'] ?? null;
                    $out['last_10_averages'] = $last10;
                }

                $clock = ( $g['state'] === 'in' && isset( STATSIGHT_ASK_CLOCKS[ $sport ] ) ) ? statsight_ask_clock( $g['detail'], STATSIGHT_ASK_CLOCKS[ $sport ] ) : null;
                if ( $clock ) {
                    $frac = $clock['minutes_left'] / $clock['game_minutes'];
                    $m    = abs( $margin );
                    $script = match ( true ) {
                        ( $m >= 30 && $frac <= 0.5 ) || ( $m >= 25 && $frac <= 0.35 ) || ( $m >= 20 && $frac <= 0.2 ) || ( $m >= 16 && $frac <= 0.08 ) => 'blowout',
                        $m >= 12 && $frac <= 0.25 => 'comfortable lead',
                        $m <= 6 && $frac <= 0.3   => 'close late',
                        default                   => 'competitive',
                    };
                    $fouls = (int) ( $line['stats']['PF'] ?? 0 );
                    $trouble = $fouls >= 5 || ( $fouls >= 4 && $frac > 0.2 ) || ( $fouls >= 3 && $frac > 0.5 );
                    $out['game_clock']   = $clock;
                    $out['game_script']  = $script . ( $script === 'competitive' ? '' : ( $margin > 0 ? " ({$team} ahead)" : " ({$team} behind)" ) );
                    $out['foul_trouble'] = $trouble ? "$fouls fouls" : false;
                    $out['projection']   = statsight_ask_live_projection( $line, $clock, $script, $trouble, $last10 );
                }

                $props = array_values( array_filter( statsight_ask_prop_rows( $sport_key ),
                    fn( $r ) => statsight_normalise_team_name( $r['player'] ) === statsight_normalise_team_name( $name ) ) );
                if ( $props ) {
                    $out['live_lines'] = array_map( fn( $r ) => [
                        'market' => $r['market'], 'line' => $r['line'],
                        'over' => statsight_ask_side_value( $r, 'over' ), 'under' => statsight_ask_side_value( $r, 'under' ),
                    ], array_slice( $props, 0, 8 ) );
                }
                return $out;
            }
        }
    }
    if ( $team_hit ) {
        return statsight_ask_live_team_view( ...$team_hit );
    }
    return [ 'note' => "No game in progress (or just finished) with '$player' in the " . strtoupper( $sport ) . ' box scores. '
                       . "The game may not have started, may be over for a while, he hasn't played yet, or he's not on "
                       . 'either roster. Try a team name, or a player from these games.',
             'games_live_or_just_finished' => $live_now ];
}

// ---------------------------------------------------------------- the agent loop

/** Run one tool call. Returns [json string (max 12k chars), is_error]. */
function statsight_ask_run_tool( string $name, array $args ): array {
    $funcs = [
        'find_player'         => 'statsight_ask_find_player',
        'player_recent_games' => 'statsight_ask_player_recent_games',
        'player_lines_today'  => 'statsight_ask_player_lines_today',
        'slate'               => 'statsight_ask_slate',
        'team_form'           => 'statsight_ask_team_form',
        'injuries'            => 'statsight_ask_injuries',
        'model_track_record'  => 'statsight_ask_model_track_record',
        'odds_board'          => 'statsight_ask_odds_board',
        'best_edges'          => 'statsight_ask_best_edges',
        'market_board'        => 'statsight_ask_market_board',
        'td_matchups'         => 'statsight_ask_td_matchups',
        'live_game'           => 'statsight_ask_live_game',
    ];
    if ( ! isset( $funcs[ $name ] ) ) {
        return [ wp_json_encode( [ 'error' => "unknown tool $name" ] ), true ];
    }
    $sports = in_array( $name, [ 'odds_board', 'best_edges', 'market_board', 'live_game' ], true ) ? array_keys( STATSIGHT_ASK_ODDS_SPORTS ) : STATSIGHT_ASK_ENGINE;
    if ( isset( $args['sport'] ) && ! in_array( $args['sport'], $sports, true ) ) {
        return [ wp_json_encode( [ 'error' => 'Sport must be one of: ' . implode( ', ', $sports ) . '.' ] ), true ];
    }
    try {
        return [ mb_substr( (string) wp_json_encode( call_user_func_array( $funcs[ $name ], $args ) ), 0, $name === 'td_matchups' ? 24000 : 12000 ), false ];
    } catch ( Throwable $e ) {                     // a bad lookup shouldn't end the answer
        return [ wp_json_encode( [ 'error' => 'lookup failed: ' . get_class( $e ) ] ), true ];
    }
}

/** One Messages API call. Returns the decoded response (objects, so content can be sent back unchanged) or WP_Error. */
function statsight_ask_call( array $messages ) {
    $response = wp_remote_post( 'https://api.anthropic.com/v1/messages', [
        'timeout' => 90,
        'headers' => [
            'x-api-key'         => ANTHROPIC_API_KEY,
            'anthropic-version' => '2023-06-01',
            'anthropic-beta'    => 'server-side-fallback-2026-07-01',
            'content-type'      => 'application/json',
        ],
        'body'    => wp_json_encode( [
            'model'         => STATSIGHT_ASK_MODEL,
            'max_tokens'    => 16000,
            // Caching: the instructions and tools are the same for every question, so they're cached once and read
            // back at a twentieth of the price (marker on the system block); the top-level marker also caches each
            // question's growing tool-call history between its rounds. Nothing dated goes in system or tools.
            'system'        => [ [ 'type' => 'text', 'text' => STATSIGHT_ASK_SYSTEM, 'cache_control' => [ 'type' => 'ephemeral' ] ] ],
            'cache_control' => [ 'type' => 'ephemeral' ],
            'tools'         => statsight_ask_tools(),
            'messages'      => $messages,
            'thinking'      => [ 'type' => 'adaptive' ],
            'output_config' => [ 'effort' => 'medium' ],
            'fallbacks'     => 'default',   // retry a safety refusal on a fallback model
        ] ),
    ] );
    if ( is_wp_error( $response ) ) {
        return $response;
    }
    $data = json_decode( wp_remote_retrieve_body( $response ) );
    if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! is_object( $data ) ) {
        error_log( '[Statsight Ask] API ' . wp_remote_retrieve_response_code( $response ) . ': ' . substr( wp_remote_retrieve_body( $response ), 0, 500 ) );
        return new WP_Error( 'ask_api', 'The analyst is unavailable right now.' );
    }
    statsight_ask_log( [
        'calls'       => 1,
        'in'          => (int) ( $data->usage->input_tokens ?? 0 ),
        'out'         => (int) ( $data->usage->output_tokens ?? 0 ),
        'cache_read'  => (int) ( $data->usage->cache_read_input_tokens ?? 0 ),
        'cache_write' => (int) ( $data->usage->cache_creation_input_tokens ?? 0 ),
    ] );
    return $data;
}

/**
 * Add to today's Ask AI usage totals (Eastern date): questions, model calls and tokens by kind. Keeps 60 days in
 * the option statsight_ask_usage; the dashboard widget reads it.
 */
function statsight_ask_log( array $add ): void {
    $day = ( new DateTime( 'now', new DateTimeZone( 'America/New_York' ) ) )->format( 'Y-m-d' );
    $log = get_option( 'statsight_ask_usage', [] );
    $log = is_array( $log ) ? $log : [];
    foreach ( $add as $k => $v ) {
        $log[ $day ][ $k ] = ( $log[ $day ][ $k ] ?? 0 ) + $v;
    }
    ksort( $log );
    update_option( 'statsight_ask_usage', array_slice( $log, -60, null, true ), false );
}

/** Estimated dollar cost of one day's (or any) usage totals, at STATSIGHT_ASK_PRICES. */
function statsight_ask_cost( array $u ): float {
    $cost = 0.0;
    foreach ( STATSIGHT_ASK_PRICES as $k => $per_m ) {
        $cost += ( $u[ $k ] ?? 0 ) * $per_m / 1e6;
    }
    return $cost;
}

/** Admin dashboard widget: Ask AI questions, tokens and estimated cost, today and over the last 7 and 30 days. */
add_action( 'wp_dashboard_setup', function (): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    wp_add_dashboard_widget( 'statsight_ask_usage_widget', 'Ask AI usage (estimated cost)', function (): void {
        $log   = get_option( 'statsight_ask_usage', [] );
        $log   = is_array( $log ) ? $log : [];
        $today = ( new DateTime( 'now', new DateTimeZone( 'America/New_York' ) ) );
        $sum   = function ( int $days ) use ( $log, $today ): array {
            $from = ( clone $today )->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );
            $t    = [];
            foreach ( $log as $d => $u ) {
                if ( $d >= $from ) {
                    foreach ( $u as $k => $v ) {
                        $t[ $k ] = ( $t[ $k ] ?? 0 ) + $v;
                    }
                }
            }
            return $t;
        };
        echo '<table style="width:100%;border-collapse:collapse;font-size:13px;"><tr style="text-align:left;color:#666;">'
           . '<th style="padding:4px 0;">Period</th><th>Questions</th><th>Per question</th><th>Cost</th></tr>';
        foreach ( [ 'Today' => 1, 'Last 7 days' => 7, 'Last 30 days' => 30 ] as $label => $days ) {
            $u    = $sum( $days );
            $q    = (int) ( $u['questions'] ?? 0 );
            $cost = statsight_ask_cost( $u );
            printf( '<tr><td style="padding:4px 0;">%s</td><td>%d</td><td>%s</td><td><strong>$%s</strong></td></tr>',
                esc_html( $label ), $q, $q ? '$' . number_format( $cost / $q, 3 ) : '–', number_format( $cost, 2 ) );
        }
        $u    = $sum( 30 );
        $read = (int) ( $u['cache_read'] ?? 0 );
        $all  = $read + (int) ( $u['in'] ?? 0 ) + (int) ( $u['cache_write'] ?? 0 );
        echo '</table><p style="color:#666;margin:8px 0 0;">Model: ' . esc_html( STATSIGHT_ASK_MODEL )
           . ( $all ? ' · ' . round( 100 * $read / $all ) . '% of input served from cache (30 days)' : '' )
           . '. Repeat questions answered from the 10-minute answer cache cost nothing and aren\'t counted. '
           . 'Estimate from list prices; the Anthropic Console has the exact bill.</p>';
    } );
} );

/**
 * Answer one question. Returns [ 'ok' => true, 'answer' => string, 'tools' => string[] ] or [ 'ok' => false, 'error' => string ].
 */
function statsight_ask_answer( string $question, string $sport = '' ): array {
    if ( ! defined( 'ANTHROPIC_API_KEY' ) || ! ANTHROPIC_API_KEY ) {
        return [ 'ok' => false, 'error' => "The AI analyst isn't set up yet." ];
    }
    $hint     = in_array( $sport, STATSIGHT_ASK_ENGINE, true ) ? ' (The user is looking at the ' . strtoupper( $sport ) . ' tab.)' : '';
    // Sports schedules run on Eastern time; the site's own timezone may be UTC (a day ahead after 8 PM ET).
    $today    = 'Right now it is ' . ( new DateTime( 'now', new DateTimeZone( 'America/New_York' ) ) )->format( 'l, F j, Y, g:i A' ) . ' Eastern.';
    $messages = [ [ 'role' => 'user', 'content' => "$today$hint\n\nQuestion: $question" ] ];
    $used     = [];

    for ( $round = 0; $round <= STATSIGHT_ASK_TOOL_ROUNDS; $round++ ) {
        $response = statsight_ask_call( $messages );
        if ( is_wp_error( $response ) ) {
            return [ 'ok' => false, 'error' => $response->get_error_message() ];
        }
        if ( ( $response->stop_reason ?? '' ) === 'refusal' ) {
            return [ 'ok' => true, 'answer' => 'I can only help with sports questions. Try asking about a player, team, matchup or '
                                               . "tonight's best value.", 'tools' => $used ];
        }
        if ( ( $response->stop_reason ?? '' ) !== 'tool_use' ) {
            $text = trim( implode( "\n", array_map( fn( $b ) => $b->text, array_filter( $response->content ?? [], fn( $b ) => ( $b->type ?? '' ) === 'text' ) ) ) );
            return [ 'ok' => true, 'answer' => $text ?: "I couldn't find an answer to that in our data.", 'tools' => $used ];
        }
        $messages[] = [ 'role' => 'assistant', 'content' => $response->content ];
        $results    = [];
        foreach ( $response->content as $block ) {
            if ( ( $block->type ?? '' ) !== 'tool_use' ) {
                continue;
            }
            [ $out, $err ] = statsight_ask_run_tool( $block->name, (array) ( $block->input ?? [] ) );
            $used[]        = $block->name;
            $results[]     = [ 'type' => 'tool_result', 'tool_use_id' => $block->id, 'content' => $out ] + ( $err ? [ 'is_error' => true ] : [] );
        }
        $messages[] = [ 'role' => 'user', 'content' => $results ];
    }
    return [ 'ok' => true, 'answer' => "That needed more digging than I'm allowed for one question. Try narrowing it to one player or one game.",
             'tools' => $used ];
}

/**
 * The current user's Ask AI allowance for today: [ questions allowed, questions used, transient key ]. Counted on
 * the Eastern date, so it resets at midnight ET for US users.
 */
function statsight_ask_allowance(): array {
    $allowed = STATSIGHT_ASK_PER_USER_DAY[ statsight_get_user_plan() ] ?? 0;
    $key     = 'statsight_ask_ud_' . md5( get_current_user_id() . '|' . ( new DateTime( 'now', new DateTimeZone( 'America/New_York' ) ) )->format( 'Ymd' ) );
    return [ $allowed, (int) get_transient( $key ), $key ];
}

/**
 * AJAX: POST question, sport. Pro plan and up; a daily allowance per user by plan, rate-limited per user per hour
 * and site-wide per day; identical questions on the same tab are cached for 10 minutes (and don't count).
 */
function statsight_ajax_ask_ai(): void {
    check_ajax_referer( 'statsight_events', 'nonce' );
    statsight_require_plan( 'pro' );

    $question = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( wp_unslash( (string) ( $_POST['question'] ?? '' ) ) ) ) );
    $sport    = sanitize_key( $_POST['sport'] ?? '' );
    $sport    = in_array( $sport, STATSIGHT_ASK_ENGINE, true ) ? $sport : '';
    if ( $question === '' ) {
        wp_send_json_error( [ 'message' => 'Ask a question about a player, team, game or bet.' ], 400 );
    }
    if ( mb_strlen( $question ) > STATSIGHT_ASK_MAX_LEN ) {
        wp_send_json_error( [ 'message' => 'Keep questions under ' . STATSIGHT_ASK_MAX_LEN . ' characters.' ], 400 );
    }

    $cache_key = 'statsight_ask_c_' . md5( strtolower( $question ) . '|' . $sport );
    $cached    = get_transient( $cache_key );
    if ( is_array( $cached ) ) {
        wp_send_json_success( $cached + [ 'cached' => true ] );
    }

    $day_key = 'statsight_ask_day_' . gmdate( 'Ymd' );
    $day     = (int) get_transient( $day_key );
    if ( $day >= STATSIGHT_ASK_PER_DAY ) {
        wp_send_json_error( [ 'message' => 'The analyst has answered its limit for today. Try again tomorrow.' ], 429 );
    }
    $left = null;   // questions this user has left today, for the page; null = no daily limit (admins)
    if ( ! current_user_can( 'manage_options' ) ) {
        [ $allowance, $uday, $uday_key ] = statsight_ask_allowance();
        $plan = statsight_get_user_plan();
        if ( $uday >= $allowance ) {
            wp_send_json_error( [ 'message' => "You've used today's $allowance questions. They reset at midnight Eastern."
                . ( $plan === 'pro' ? ' Sharp includes ' . STATSIGHT_ASK_PER_USER_DAY['sharp'] . ' a day.' : '' ),
                'limit' => 'day', 'upgrade' => $plan === 'pro' ], 429 );
        }
        $hour_key = 'statsight_ask_h_' . md5( get_current_user_id() . gmdate( 'YmdH' ) );
        $used     = (int) get_transient( $hour_key );
        if ( $used >= STATSIGHT_ASK_PER_HOUR ) {
            wp_send_json_error( [ 'message' => "That's a lot of questions for one hour. Try again a little later." ], 429 );
        }
        set_transient( $hour_key, $used + 1, HOUR_IN_SECONDS );
        set_transient( $uday_key, $uday + 1, DAY_IN_SECONDS + HOUR_IN_SECONDS );
        $left = max( 0, $allowance - $uday - 1 );
    }
    set_transient( $day_key, $day + 1, DAY_IN_SECONDS );
    statsight_ask_log( [ 'questions' => 1 ] );

    set_time_limit( 300 );   // up to 7 model calls; nearly all of it is waiting on the API
    $data = statsight_ask_answer( $question, $sport );
    if ( empty( $data['ok'] ) ) {
        if ( isset( $uday_key ) ) {   // no answer, so give the question back
            set_transient( $uday_key, max( 0, (int) get_transient( $uday_key ) - 1 ), DAY_IN_SECONDS + HOUR_IN_SECONDS );
        }
        wp_send_json_error( [ 'message' => $data['error'] ?? "The analyst couldn't answer that." ], 503 );
    }
    $resp = [ 'answer' => $data['answer'], 'tools' => array_values( array_unique( $data['tools'] ) ), 'sport' => $sport ];
    set_transient( $cache_key, $resp, STATSIGHT_ASK_CACHE_SECS );
    wp_send_json_success( $resp + ( $left === null ? [] : [ 'left' => $left ] ) );
}
add_action( 'wp_ajax_statsight_ask_ai', 'statsight_ajax_ask_ai' );

/** Create the Ask AI page (slug "ask", rendered by page-ask.php) once. */
add_action( 'init', function (): void {
    if ( get_option( 'statsight_ask_page' ) ) {
        return;
    }
    if ( ! get_page_by_path( 'ask' ) ) {
        wp_insert_post( [ 'post_title' => 'Ask AI', 'post_name' => 'ask', 'post_type' => 'page', 'post_status' => 'publish' ] );
    }
    update_option( 'statsight_ask_page', 1 );
} );
