<?php
/**
 * Public feature pages: /features/ (overview) and /features/{slug}/ (one per feature), with the screenshots in
 * assets/features/. Served by a rewrite rule rather than WP pages, so there's nothing to create in the admin;
 * the rules re-register themselves whenever they're missing from the saved rewrite rules.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every feature, in menu order. `plan` is the lowest plan that includes it; `app` is where it lives in the app.
 * Section images: `kind` desktop (browser frame), modal (floating card) or phone.
 */
function statsight_features(): array {
    $all = [
        'props' => [
            'seo_title' => 'Compare Player Prop Odds Side by Side | xstatiq',
            'seo_desc'  => 'See player prop prices from major US sportsbooks side by side, with the best price and no-vig EV on each line. Free shows 3 books; Pro adds the rest.',
            'label' => 'Props', 'menu' => 'Sportsbook prices side by side', 'plan' => 'free', 'accent' => '#2e7cf6',
            'plan_note' => 'Free shows 3 sportsbooks · Pro adds the rest, plus player stats & price history',
            'app'   => '/props/', 'open' => 'Open Props',
            'title' => 'Line shopping, <span>on one table.</span>',
            'sub'   => 'Compare player props across the major US sportsbooks we track, side by side, with the best price and no-vig EV on each line. Tap any price for the full story.',
            'sections' => [
                [ 'img' => 'props-game', 'kind' => 'desktop', 'h' => 'The whole market, one screen',
                  'p' => 'Pick a game and its player props are laid out by team and category, with each book in its own column. The best over is highlighted in every row, so the number to bet is never hard to find.',
                  'points' => [ 'Best over and under for each player', 'EV against the no-vig market price', 'Step through alternate lines and compare the books at each one' ] ],
                [ 'img' => 'prop-modal', 'kind' => 'modal', 'h' => 'Tap a price for the full story',
                  'p' => 'Every price opens the prop: a Prop Score out of 10 for the side you’re looking at, the signals behind it, how that book’s price has moved today, and every other book at the same line.',
                  'points' => [ 'Prop Score: hit rate, averages, matchup, rest and game script', 'Price history for that book', 'A better price elsewhere is flagged, with a link to the book' ] ],
                [ 'img' => 'm-prop-modal', 'kind' => 'phone', 'h' => 'Built for your phone',
                  'p' => 'The same tables and prop details work on a phone, so you can check a price at the counter or on the couch before you bet.',
                  'points' => [ 'Stake calculator with your payout', 'One tap to your sportsbook', 'Add to your watchlist from anywhere' ] ],
            ],
        ],
        'player-research' => [
            'seo_title' => 'Hit Rates & Game Logs for Player Props | xstatiq',
            'seo_desc'  => 'Check a player\'s last 10 games against tonight\'s line, hit rates and matchup ranks, then compare two props head to head to see which is better. Pro.',
            'label' => 'Player research', 'menu' => 'Game logs, hit rates & head-to-head compare', 'plan' => 'pro', 'accent' => '#2e7cf6',
            'app'   => '/props/', 'open' => 'Open Props',
            'title' => 'Know the player <span>before you bet the line.</span>',
            'sub'   => 'Game logs, hit rates and matchup ranks for each prop, plus a side-by-side comparison that tells you which of two bets is the better one.',
            'sections' => [
                [ 'img' => 'player-modal', 'kind' => 'modal', 'h' => 'Every recent game against tonight’s line',
                  'p' => 'Tap a player to see his last ten games charted against the line you’re looking at, with the hit rate, averages and a full game log for every market he has a prop in.',
                  'points' => [ 'Last 10 games vs the line', 'How the opponent ranks against this exact stat', 'Switch markets without leaving the player' ] ],
                [ 'img' => 'compare-modal', 'kind' => 'modal', 'h' => 'Compare two players head to head',
                  'p' => 'Pick two players in the same market and get one table measured against each player’s own line: hit rates, average margin, matchup and EV at the best price, with a verdict and the reasons behind it.',
                  'points' => [ 'Flips for the over or the under', 'Last 5 games for both, side by side', 'Add both to your watchlist in one tap' ] ],
            ],
        ],
        'live-tracker' => [
            'seo_title' => 'Track Player Props Live Against the Line | xstatiq',
            'seo_desc'  => 'Follow tonight\'s player props in real time: current stats vs the line, a projected finish and recent form at that number, updated every 30 seconds. Pro.',
            'label' => 'Live Tracker', 'menu' => 'Props against the line, in real time', 'plan' => 'pro', 'accent' => '#22c55e',
            'app'   => '/live/', 'open' => 'Open the Live Tracker',
            'title' => 'Watch your props <span>move in real time.</span>',
            'sub'   => 'Players with props in tonight’s games, against their lines: where they are now, where they’re projected to finish, and how they’ve done at this number lately. Updates every 30 seconds.',
            'note'  => 'Screens show a replay of real recorded games.',
            'sections' => [
                [ 'img' => 'live', 'kind' => 'desktop', 'h' => 'Players and lines, live',
                  'p' => 'Players are grouped by whether they’re tracking over, close to the line or tracking under, with tonight’s numbers, a projection to the final whistle and his last ten games at this line.',
                  'points' => [ 'Projections blend tonight’s pace with his last 10 games', 'Minutes left, foul trouble and blowout risk', 'Live odds next to the pregame line' ] ],
                [ 'img' => 'm-live', 'kind' => 'phone', 'h' => 'Sweat it from anywhere',
                  'p' => 'Star the players you’ve bet and they stay at the top while the rest of the slate updates around them.',
                  'points' => [ 'Updates every 30 seconds', 'Filter by stat and game', 'Sort by closest to the line' ] ],
            ],
        ],
        'best-value' => [
            'seo_title' => 'Positive EV Prop Finder With No-Vig Odds | xstatiq',
            'seo_desc'  => 'We remove the vig from each book\'s line to find a fair price, then rank props priced better than fair across the sports we cover, every 5 minutes. Pro.',
            'label' => 'Best Value', 'menu' => 'Props priced better than fair', 'plan' => 'pro', 'accent' => '#2e7cf6',
            'app'   => '/best-value/', 'open' => 'Open Best Value',
            'title' => 'Find the prices <span>that beat the market.</span>',
            'sub'   => 'We strip the vig from each book’s line to get a fair price, then surface the props priced better than fair — across the sports we cover, refreshed every 5 minutes.',
            'sections' => [
                [ 'img' => 'best-value', 'kind' => 'desktop', 'h' => 'Value, ranked',
                  'p' => 'Each book’s margin is removed to find a fair price for each prop, and anything priced better than the consensus of the other books makes the list — with its edge, confidence and best book.',
                  'points' => [ 'No-vig fair line from every other book', 'Sort by confidence, edge or price', 'Filter by sport, market and book' ] ],
                [ 'img' => 'prop-modal', 'kind' => 'modal', 'h' => 'Check the details before you bet',
                  'p' => 'Open any prop for its Prop Score, the price history and every other book at the same line.',
                  'points' => [ 'Prop Score for the side you’re betting', 'Price movement today', 'Other books at this line' ] ],
            ],
        ],
        'ask-ai' => [
            'seo_title' => 'AI Sports Betting Assistant for Props | xstatiq',
            'seo_desc'  => 'Ask about a player, matchup or injury and get a straight answer backed by game logs, live odds from the books we track and projections. Pro plan.',
            'label' => 'Ask AI', 'menu' => 'Straight answers, with the numbers', 'plan' => 'pro', 'accent' => '#8b5cf6',
            'app'   => '/ask/', 'open' => 'Open Ask AI',
            'title' => 'Ask a question. <span>Get a straight answer.</span>',
            'sub'   => 'Ask about a player, a matchup, an injury or tonight’s best value. The AI digs through game logs, live odds across the books we track and model projections — and shows the numbers behind its answer.',
            'sections' => [
                [ 'img' => 'ask-answer', 'kind' => 'modal', 'h' => 'Answers with receipts',
                  'p' => 'Answers lead with a straight take, then backs it up: the best price and its EV, recent form, the matchup and the game setup. When there’s no edge, it says so.',
                  'points' => [ 'Live odds across books', 'Game logs and model projections', 'Shows what it looked at' ] ],
                [ 'img' => 'ai-analysis', 'kind' => 'modal', 'h' => 'AI analysis by game',
                  'p' => 'Open any game for a one-line read on the game script, three picks at the risk level you choose and a list of props to avoid — all real props at real prices.',
                  'points' => [ 'Low, medium or high risk', 'Full reasoning for every pick', 'An avoid list and a ready-made parlay' ] ],
                [ 'img' => 'm-ask', 'kind' => 'phone', 'h' => 'In your pocket',
                  'p' => 'Ask from your phone before you place the bet.',
                  'points' => [ 'NBA, NFL, MLB and more' ] ],
            ],
        ],
        'watchlist' => [
            'seo_title' => 'Prop Odds Alerts & Betting Watchlist | xstatiq',
            'seo_desc'  => 'Save the props you\'re watching, see the best price across the books we track and how it has moved, and get alerts when a book hits your target. Sharp plan.',
            'label' => 'Watchlist', 'menu' => 'Save props, get price alerts', 'plan' => 'sharp', 'accent' => '#2e7cf6',
            'app'   => '/watchlist/', 'open' => 'Open your watchlist',
            'title' => 'Save the prop. <span>We’ll watch the price.</span>',
            'sub'   => 'Keep the props you’re eyeing in one place, with the best price across the books we track, how it’s moved since you saved it, and alerts when it hits your number.',
            'sections' => [
                [ 'img' => 'watchlist', 'kind' => 'desktop', 'h' => 'Everything you’re eyeing, live',
                  'p' => 'Saved props are grouped by game with the best price right now, the book that has it, EV and whether it’s better or worse than when you saved it. Finished games move to History with their results.',
                  'points' => [ 'Prices refresh every minute during games', 'Price change since you saved it', 'Results and closing line value in History' ] ],
                [ 'img' => 'm-watchlist', 'kind' => 'phone', 'h' => 'Alerts that matter',
                  'p' => 'Set a target price and get pinged when a book reaches it, or when the line moves.',
                  'points' => [ 'Target-price and line-move alerts', 'Group props into collections', 'One tap to the book' ] ],
            ],
        ],
        'community' => [
            'label' => 'Community', 'menu' => 'Follow bettors with a graded record', 'plan' => 'sharp', 'accent' => '#2e7cf6',
            'app'   => '/community/', 'open' => 'Open Community',
            'title' => 'Follow bettors <span>with a real record.</span>',
            'sub'   => 'Every record is graded automatically at the odds each pick was saved, and only picks made before the game started count. Find bettors beating the close and tail their picks in a tap.',
            'note'  => 'Screens show sample community data.',
            'sections' => [
                [ 'img' => 'community', 'kind' => 'desktop', 'h' => 'Discover bettors worth following',
                  'p' => 'Browse public records by sport and market, with units, record and closing line value up front — and each bettor’s latest open pick.',
                  'points' => [ 'Graded automatically, never self-reported', 'Filter by sport or market', 'Follow to see their picks first' ] ],
                [ 'img' => 'leaderboard', 'kind' => 'desktop', 'h' => 'A leaderboard you can trust',
                  'p' => 'Rank bettors by closing line value, units or ROI over 7 days, 30 days or the season. Only bettors with enough graded picks are ranked.',
                  'points' => [ 'Rank by CLV, units or ROI', 'Minimum pick counts to qualify', 'Your own rank at the bottom' ] ],
                [ 'img' => 'profile', 'kind' => 'desktop', 'h' => 'Tail picks in a tap',
                  'p' => 'Every bettor’s profile shows their record, open picks and history. Add any open pick straight to your watchlist.',
                  'points' => [ 'Open picks with live prices', 'Full graded history', 'Keep your own record public or private' ] ],
            ],
        ],
        'arbitrage' => [
            'seo_title' => 'Sports Betting Arbitrage Finder & Calculator | xstatiq',
            'seo_desc'  => 'Find arbs where two books disagree. Placing both bets at the shown prices can lock in a return; we size both stakes and show how fresh each arb is. Sharp.',
            'label' => 'Arbitrage', 'menu' => 'Bet both sides when books disagree', 'plan' => 'sharp', 'accent' => '#22c55e',
            'app'   => '/props/?view=arb', 'open' => 'Open Arbitrage',
            'title' => 'Bet both sides <span>when books disagree.</span>',
            'sub'   => 'When two books disagree enough, betting both sides at the shown prices can lock in a return whichever side wins. We scan the books we track for arbs, size both stakes for you, and flag how fresh each one is.',
            'sections' => [
                [ 'img' => 'arbitrage', 'kind' => 'desktop', 'h' => 'Arbs, sized and ready',
                  'p' => 'Each arb shows both sides, the books, the profit and how long ago it was found. Enter a total stake and the stakes for each side are worked out for you.',
                  'points' => [ 'Stakes sized from your total, rounded if you like', 'Freshness on every arb — prices and stake limits can change before you bet', 'Filter by book and minimum profit, with alerts' ] ],
            ],
        ],
        'sharp-moves' => [
            'seo_title' => 'Steam Moves & Line Movement Tracker | xstatiq',
            'seo_desc'  => 'See props whose lines moved fast across several books: where they opened, how many books followed, which still lag, and the injury news behind it. Sharp.',
            'label' => 'Sharp Moves', 'menu' => 'Line steam and the books that lag', 'plan' => 'sharp', 'accent' => '#f5b83d',
            'app'   => '/props/?view=sharp', 'open' => 'Open Sharp Moves',
            'title' => 'See the steam <span>before books catch up.</span>',
            'sub'   => 'Lines that move fast across several books usually mean sharp money or news. We spot the move, tie it to injury news, and show which books haven’t caught up yet.',
            'sections' => [
                [ 'img' => 'sharp-moves', 'kind' => 'desktop', 'h' => 'Moves as they happen',
                  'p' => 'Props whose line moved across several books in a short window, with where it opened, where it is now, how many books confirmed it and which ones are still at the old number.',
                  'points' => [ 'Steam detection across books', 'Lagging books — where the value is', 'Injury and lineup news matched to the move' ] ],
            ],
        ],
    ];
    if ( ! statsight_community_on() ) {
        unset( $all['community'] );
    }
    return $all;
}

/** Image URL for a feature screenshot. */
function statsight_feature_img( string $name ): string {
    return get_template_directory_uri() . '/assets/features/' . $name . '.webp';
}

/** Plan label for a feature: Free, Pro or Sharp. */
function statsight_feature_plan_label( string $plan ): string {
    return [ 'free' => 'Free', 'pro' => 'Pro', 'sharp' => 'Sharp' ][ $plan ] ?? 'Free';
}

add_action( 'init', function () {
    add_rewrite_rule( '^features/?$', 'index.php?xs_feature=index', 'top' );
    add_rewrite_rule( '^features/([a-z0-9-]+)/?$', 'index.php?xs_feature=$matches[1]', 'top' );
    // Self-healing: anything that rebuilds the rewrite rules without these (a plugin update, a permalinks save
    // in a context where the theme isn't loaded) drops /features/. Re-add them whenever they're missing.
    $rules = get_option( 'rewrite_rules' );
    if ( is_array( $rules ) && ( ! isset( $rules['^features/?$'] ) || ! isset( $rules['^features/([a-z0-9-]+)/?$'] ) ) ) {
        flush_rewrite_rules( false );
    }
} );

add_filter( 'query_vars', function ( $vars ) {
    $vars[] = 'xs_feature';
    return $vars;
} );

/** The requested feature slug ('index' for the overview), or null when this isn't a feature page. */
function statsight_current_feature(): ?string {
    $f = get_query_var( 'xs_feature' );
    if ( ! $f ) return null;
    return 'index' === $f || isset( statsight_features()[ $f ] ) ? $f : null;
}

// An unknown (or hidden) feature is a real 404 from the start, so the theme and SEO plugins treat it like any
// other missing page instead of building it as the blog first.
add_filter( 'request', function ( $vars ) {
    $f = $vars['xs_feature'] ?? '';
    if ( '' !== $f && 'index' !== $f && ! isset( statsight_features()[ $f ] ) ) {
        return [ 'error' => '404' ];
    }
    return $vars;
} );

add_filter( 'template_include', function ( $template ) {
    return statsight_current_feature() ? get_template_directory() . '/features.php' : $template;
} );

/** Title, description, URL and image for the current feature page (null when this isn't one). */
function statsight_feature_seo(): ?array {
    $f = statsight_current_feature();
    if ( ! $f ) return null;
    $all = statsight_features();
    // Search title and description: written for each page (seo_title / seo_desc), else built from the page copy.
    return [
        'title' => 'index' === $f ? 'Prop Betting Tools: Odds, Research & Value | xstatiq'
            : ( $all[ $f ]['seo_title'] ?? $all[ $f ]['label'] . ' — Features | xstatiq' ),
        'desc'  => 'index' === $f ? 'Compare player prop odds from major US sportsbooks, research players, track props live and find value and arbs. Start free with 3 books, upgrade for more.'
            : ( $all[ $f ]['seo_desc'] ?? wp_strip_all_tags( $all[ $f ]['sub'] ) ),
        'url'   => home_url( 'index' === $f ? '/features/' : '/features/' . $f . '/' ),
        'img'   => statsight_feature_img( 'index' === $f ? 'hero-props' : 'hero-' . $f ),
    ];
}

// The page title. The main query on these URLs is the blog's, so without this the tab (and Rank Math, which
// uses pre_get_document_title at 15) would show the blog's title.
add_filter( 'pre_get_document_title', function ( $title ) {
    $seo = statsight_feature_seo();
    return $seo ? $seo['title'] : $title;
}, 99 );

// Rank Math: the feature page's own title, description, canonical, social tags and schema, not the blog's.
add_filter( 'rank_math/frontend/title', fn( $t ) => statsight_feature_seo()['title'] ?? $t, 99 );
add_filter( 'rank_math/frontend/description', fn( $d ) => statsight_feature_seo()['desc'] ?? $d, 99 );
add_filter( 'rank_math/frontend/canonical', fn( $c ) => statsight_feature_seo()['url'] ?? $c, 99 );
add_filter( 'rank_math/opengraph/url', fn( $u ) => statsight_feature_seo()['url'] ?? $u, 99 );
foreach ( [ 'facebook/og_title' => 'title', 'facebook/og_description' => 'desc', 'twitter/twitter_title' => 'title', 'twitter/twitter_description' => 'desc' ] as $hook => $key ) {
    add_filter( 'rank_math/opengraph/' . $hook, fn( $v ) => statsight_feature_seo()[ $key ] ?? $v, 99 );
}
foreach ( [ 'facebook', 'twitter' ] as $network ) {
    add_action( "rank_math/opengraph/{$network}/add_images", function ( $image ) {
        $seo = statsight_feature_seo();
        if ( $seo && method_exists( $image, 'add_image' ) ) $image->add_image( $seo['img'] );
    } );
}
add_filter( 'rank_math/json_ld', function ( $data ) {
    $seo = statsight_feature_seo();
    if ( ! $seo || ! is_array( $data ) ) return $data;
    $keep            = array_intersect_key( $data, array_flip( [ 'publisher', 'WebSite' ] ) );
    $keep['WebPage'] = [ '@type' => 'WebPage', '@id' => $seo['url'] . '#webpage', 'url' => $seo['url'], 'name' => $seo['title'],
                         'description' => $seo['desc'], 'isPartOf' => [ '@id' => home_url( '/#website' ) ], 'inLanguage' => get_bloginfo( 'language' ) ];
    return $keep;
}, 99 );

add_filter( 'body_class', function ( $classes ) {
    if ( statsight_current_feature() ) $classes[] = 'xs-features-page';
    return $classes;
} );

// Without Rank Math (local), print the basics ourselves; with it, the filters above fill its tags instead.
add_action( 'wp_head', function () {
    $seo = statsight_feature_seo();
    if ( ! $seo || defined( 'RANK_MATH_VERSION' ) ) return;
    echo '<meta name="description" content="' . esc_attr( $seo['desc'] ) . '">' . "\n";
    echo '<link rel="canonical" href="' . esc_url( $seo['url'] ) . '">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr( $seo['title'] ) . '">' . "\n";
    echo '<meta property="og:description" content="' . esc_attr( $seo['desc'] ) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url( $seo['url'] ) . '">' . "\n";
    echo '<meta property="og:image" content="' . esc_url( $seo['img'] ) . '">' . "\n";
}, 5 );
