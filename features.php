<?php
/**
 * Public feature pages (routing and content: inc/features.php). /features/ lists every feature; /features/{slug}/
 * walks through one with screenshots from the app.
 */

defined( 'ABSPATH' ) || exit;

$xf_slug  = statsight_current_feature();
$xf_all   = statsight_features();
$xf_in    = is_user_logged_in();
$xf_login = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
$xf_price = home_url( '/pricing/' );

/** The two calls to action for a feature: open it, upgrade to it, or sign up. */
$xf_ctas = function ( ?array $f, ?string $slug ) use ( $xf_in, $xf_login, $xf_price ): string {
    if ( $f && $xf_in && statsight_plan_allows( $f['plan'] ) ) {
        return '<a class="xf-btn xf-btn--primary" href="' . esc_url( home_url( $f['app'] ) ) . '">' . esc_html( $f['open'] ) . ' &rsaquo;</a>';
    }
    if ( $f && $xf_in ) {
        $url = isset( STATSIGHT_PLAN_PAGES[ ltrim( rtrim( $f['app'], '/' ), '/' ) ] ) ? add_query_arg( 'feature', trim( $f['app'], '/' ), $xf_price ) : $xf_price;
        return '<a class="xf-btn xf-btn--primary" href="' . esc_url( $url ) . '">Get ' . esc_html( statsight_feature_plan_label( $f['plan'] ) ) . ' &rsaquo;</a>'
            . '<a class="xf-btn xf-btn--ghost" href="' . esc_url( $xf_price ) . '">Compare plans</a>';
    }
    if ( $xf_in ) {
        return '<a class="xf-btn xf-btn--primary" href="' . esc_url( home_url( '/props/' ) ) . '">Open xstatiq &rsaquo;</a><a class="xf-btn xf-btn--ghost" href="' . esc_url( $xf_price ) . '">Compare plans</a>';
    }
    return '<a class="xf-btn xf-btn--primary" href="' . esc_url( $xf_login ) . '">Get started free &rsaquo;</a>'
        . '<a class="xf-btn xf-btn--ghost" href="' . esc_url( $xf_price ) . '">See plans</a>';
};

$xf_tag = fn( string $plan ) => '<span class="xf-plan xf-plan--' . esc_attr( $plan ) . '">' . esc_html( statsight_feature_plan_label( $plan ) ) . '</span>';

$xf_card = function ( string $slug, array $f ) use ( $xf_tag ): string {
    return '<a class="xf-card" href="' . esc_url( home_url( '/features/' . $slug . '/' ) ) . '" style="--xf-accent:' . esc_attr( $f['accent'] ) . '">'
        . '<span class="xf-card__img"><img src="' . esc_url( statsight_feature_img( 'hero-' . $slug ) ) . '" alt="" loading="lazy" width="1600" height="1096"></span>'
        . '<span class="xf-card__body"><span class="xf-card__top"><b>' . esc_html( $f['label'] ) . '</b>' . $xf_tag( $f['plan'] ) . '</span>'
        . '<span class="xf-card__txt">' . esc_html( $f['menu'] ) . '</span><span class="xf-card__more">Learn more &rsaquo;</span></span></a>';
};

get_header();
?>
<main class="xf">
<?php if ( 'index' === $xf_slug ) : ?>
    <section class="xf-hero xf-hero--index">
        <div class="container">
            <span class="xf-eyebrow">Features</span>
            <h1 class="xf-h1">Smarter tools for <span>betting player props.</span></h1>
            <p class="xf-sub">Odds from major US sportsbooks on one screen, with player research, live tracking, value and arbitrage finders, and an AI that answers with the numbers. Here’s what each one does.</p>
            <div class="xf-ctas"><?php echo $xf_ctas( null, null ); ?></div>
        </div>
    </section>
    <section class="xf-grid-wrap">
        <div class="container">
            <div class="xf-grid">
                <?php foreach ( $xf_all as $slug => $f ) echo $xf_card( $slug, $f ); ?>
            </div>
        </div>
    </section>
<?php else :
    $f    = $xf_all[ $xf_slug ];
    $keys = array_keys( $xf_all );
    $i    = array_search( $xf_slug, $keys, true );
    $more = [];
    for ( $k = 1; count( $more ) < 3 && $k < count( $keys ); $k++ ) {
        $s          = $keys[ ( $i + $k ) % count( $keys ) ];
        $more[ $s ] = $xf_all[ $s ];
    }
    ?>
    <section class="xf-hero" style="--xf-accent:<?php echo esc_attr( $f['accent'] ); ?>">
        <div class="container">
            <nav class="xf-crumbs" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/features/' ) ); ?>">Features</a><span>/</span><?php echo esc_html( $f['label'] ); ?></nav>
            <span class="xf-eyebrow"><?php echo esc_html( $f['label'] ); ?> <?php echo $xf_tag( $f['plan'] ); ?><?php if ( ! empty( $f['plan_note'] ) ) : ?><em><?php echo esc_html( $f['plan_note'] ); ?></em><?php endif; ?></span>
            <h1 class="xf-h1"><?php echo wp_kses( $f['title'], [ 'span' => [] ] ); ?></h1>
            <p class="xf-sub"><?php echo esc_html( $f['sub'] ); ?></p>
            <div class="xf-ctas"><?php echo $xf_ctas( $f, $xf_slug ); ?></div>
            <div class="xf-shot-hero"><img src="<?php echo esc_url( statsight_feature_img( 'hero-' . $xf_slug ) ); ?>" alt="<?php echo esc_attr( $f['label'] . ' in xstatiq' ); ?>" width="1600" height="1096" fetchpriority="high"></div>
        </div>
    </section>

    <section class="xf-sections" style="--xf-accent:<?php echo esc_attr( $f['accent'] ); ?>">
        <div class="container">
            <?php foreach ( $f['sections'] as $n => $sec ) : ?>
                <div class="xf-row xf-row--<?php echo esc_attr( $sec['kind'] ); ?><?php echo $n % 2 ? ' is-flip' : ''; ?>">
                    <div class="xf-row__text">
                        <h2><?php echo esc_html( $sec['h'] ); ?></h2>
                        <p><?php echo esc_html( $sec['p'] ); ?></p>
                        <ul><?php foreach ( $sec['points'] as $pt ) echo '<li>' . esc_html( $pt ) . '</li>'; ?></ul>
                    </div>
                    <figure class="xf-row__img">
                        <?php if ( 'desktop' === $sec['kind'] ) : ?><span class="xf-bar"><i></i><i></i><i></i></span><?php endif; ?>
                        <img src="<?php echo esc_url( statsight_feature_img( $sec['img'] ) ); ?>" alt="<?php echo esc_attr( $sec['h'] ); ?>" loading="lazy">
                    </figure>
                </div>
            <?php endforeach; ?>
            <?php if ( ! empty( $f['note'] ) ) : ?><p class="xf-note"><?php echo esc_html( $f['note'] ); ?></p><?php endif; ?>
        </div>
    </section>

    <section class="xf-more">
        <div class="container">
            <div class="xf-more__head"><h2>More features</h2><a href="<?php echo esc_url( home_url( '/features/' ) ); ?>">All features &rsaquo;</a></div>
            <div class="xf-grid xf-grid--3"><?php foreach ( $more as $slug => $mf ) echo $xf_card( $slug, $mf ); ?></div>
        </div>
    </section>
<?php endif; ?>

    <section class="xf-band">
        <div class="container">
            <div class="xf-band__in">
                <div><h2>Bet with the full picture.</h2><p>Start free with odds from three sportsbooks. Upgrade for more books, player intel and the rest.</p></div>
                <div class="xf-ctas"><?php echo $xf_ctas( null, null ); ?></div>
            </div>
            <p class="xf-legal">21+ only. xstatiq is for informational purposes and isn’t betting advice. Gambling problem? Call 1-800-GAMBLER.</p>
        </div>
    </section>
</main>
<?php
get_footer();
