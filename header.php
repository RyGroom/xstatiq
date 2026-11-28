<?php
/**
 * Theme header template
 */
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <!-- Google Tag Manager -->
    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
    })(window,document,'script','dataLayer','GTM-K733XSGV');</script>
    <!-- End Google Tag Manager -->
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a0c10">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="xstatiq">
    <link rel="manifest" href="<?php echo esc_url( home_url( '/?statsight_manifest=1' ) ); ?>">
    <link rel="apple-touch-icon" href="<?php echo esc_url( get_template_directory_uri() . '/assets/icons/icon-192.png' ); ?>">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-K733XSGV"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->
<div class="site-wrapper">

<header class="site-header">
    <div class="container">
        <a href="<?php echo esc_url( is_user_logged_in() ? home_url( '/props/' ) : home_url( '/' ) ); ?>" class="site-branding">
            <span class="site-branding__logo">xstatiq<em>_</em></span>
        </a>

        <!-- Desktop nav (hidden on mobile via CSS) -->
        <nav class="site-nav site-nav--desktop" aria-label="Primary navigation">
            <?php
            $page_id      = get_the_ID() ?: get_queried_object_id();
            $current_slug = get_post_field( 'post_name', $page_id );

            $ai_picks_open = function_exists( 'statsight_ai_picks_visible' ) && statsight_ai_picks_visible();
            if ( is_user_logged_in() ) {
                $nav_links = [
                    'props'      => 'Props',
                    'best-value' => 'Best Value',
                    'ask'        => 'Ask AI',
                    'watchlist'  => 'Watchlist',
                    'community'  => 'Community',
                    'blog'       => 'Blog',
                ];
                if ( ! statsight_community_on() ) {
                    unset( $nav_links['community'] );
                }
                // Pages shown in a dropdown under a top-level link (desktop: on hover/focus; mobile: indented below it).
                $nav_children = [ 'props' => [ 'live' => 'Live Tracker' ] ];
                if ( $ai_picks_open ) {
                    $nav_children['ask'] = [ 'ai-picks' => 'AI Picks' ];   // free page, so no plan tag
                }
            } else {
                // Logged out: only pages a visitor can open, plus the public feature tour.
                $nav_links = [ 'props' => 'Props', 'features' => 'Features' ];
                if ( $ai_picks_open ) {
                    $nav_links['ai-picks'] = 'AI Picks';
                }
                $nav_links['pricing'] = 'Pricing';
                $nav_links['blog']    = 'Blog';
                $nav_children         = [];
            }
            if ( function_exists( 'statsight_current_feature' ) && statsight_current_feature() ) {
                $current_slug = 'features';
            }

            // Features: a two-column panel of every feature with a one-line description (mobile: a plain list).
            $features_item = function () use ( $current_slug ): string {
                if ( ! function_exists( 'statsight_features' ) ) return '';
                $caret = '<svg class="nav-caret" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5l3 3 3-3"/></svg>';
                $out   = '<li class="nav-has-sub' . ( 'features' === $current_slug ? ' current-menu-item' : '' ) . '"><a class="nav-primary-link" href="' . esc_url( home_url( '/features/' ) ) . '">Features' . $caret . '</a><ul class="nav-sub nav-sub--mega">';
                foreach ( statsight_features() as $slug => $f ) {
                    $out .= '<li><a class="nav-feat" href="' . esc_url( home_url( '/features/' . $slug . '/' ) ) . '"><span class="nav-feat__top">' . esc_html( $f['label'] )
                        . ' <span class="xf-plan xf-plan--' . esc_attr( $f['plan'] ) . '">' . esc_html( statsight_feature_plan_label( $f['plan'] ) ) . '</span></span>'
                        . '<span class="nav-feat__desc">' . esc_html( $f['menu'] ) . '</span></a></li>';
                }
                return $out . '<li class="nav-feat-all"><a href="' . esc_url( home_url( '/features/' ) ) . '">All features &rsaquo;</a></li></ul></li>';
            };

            // Pages above the user's plan say so in the nav and lead to the pricing page's explanation, rather
            // than a link that quietly bounces there. Logged-out visitors get plain links (they're asked to log in).
            $nav_item = function ( string $slug, string $label ) use ( $current_slug, $nav_children, &$nav_item ): string {
                $href  = home_url( '/' . $slug . '/' );
                $tag   = '';
                $needs = STATSIGHT_PLAN_PAGES[ $slug ][0] ?? null;
                if ( $needs && is_user_logged_in() && ! statsight_plan_allows( $needs ) ) {
                    $href = add_query_arg( 'feature', $slug, home_url( '/pricing/' ) );
                    $tag  = ' <span class="nav-plan-tag">' . ( $needs === 'pro' ? 'Pro' : 'Sharp' ) . '</span>';
                }
                $kids    = $nav_children[ $slug ] ?? [];
                $classes = [];
                if ( $current_slug === $slug || isset( $kids[ $current_slug ] ) ) {
                    $classes[] = 'current-menu-item';
                }
                $sub   = '';
                $caret = '';
                if ( $kids ) {
                    $classes[] = 'nav-has-sub';
                    $caret     = '<svg class="nav-caret" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5l3 3 3-3"/></svg>';
                    $sub       = '<ul class="nav-sub">';
                    foreach ( $kids as $kid_slug => $kid_label ) {
                        $sub .= $nav_item( $kid_slug, $kid_label );
                    }
                    $sub .= '</ul>';
                }
                $active = $classes ? ' class="' . implode( ' ', $classes ) . '"' : '';
                return '<li' . $active . '><a class="nav-primary-link" href="' . esc_url( $href ) . '">' . esc_html( $label ) . $tag . $caret . '</a>' . $sub . '</li>';
            };

            echo '<ul>';
            foreach ( $nav_links as $slug => $label ) {
                echo 'features' === $slug ? $features_item() : $nav_item( $slug, $label );
            }
            $myaccount_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
            if ( is_user_logged_in() ) {
                $active = is_account_page() ? ' class="current-menu-item"' : '';
                echo '<li' . $active . '><a class="nav-primary-link" href="' . esc_url( $myaccount_url ) . '">Account</a></li>';
            } else {
                echo '<li class="nav-login-item"><a class="nav-primary-link nav-login-btn" href="' . esc_url( $myaccount_url ) . '">Log In</a></li>';
            }
            echo '</ul>';
            ?>
        </nav>

        <button
            class="nav-hamburger"
            id="nav-hamburger"
            aria-label="Toggle navigation"
            aria-expanded="false"
            aria-controls="mobile-nav"
        >
            <span class="nav-hamburger__bar"></span>
            <span class="nav-hamburger__bar"></span>
            <span class="nav-hamburger__bar"></span>
        </button>
    </div>
</header>

<!-- Mobile nav — sibling of header so fixed positioning isn't clipped by backdrop-filter -->
<nav class="site-nav site-nav--mobile" id="mobile-nav" aria-label="Primary navigation" hidden>
    <?php
    echo '<ul>';
    foreach ( $nav_links as $slug => $label ) {
        echo 'features' === $slug ? $features_item() : $nav_item( $slug, $label );
    }
    if ( is_user_logged_in() ) {
        $active = is_account_page() ? ' class="current-menu-item"' : '';
        echo '<li' . $active . '><a class="nav-primary-link" href="' . esc_url( $myaccount_url ) . '">Account</a></li>';
    } else {
        echo '<li class="nav-login-item"><a class="nav-primary-link nav-login-btn" href="' . esc_url( $myaccount_url ) . '">Log In</a></li>';
    }
    echo '</ul>';
    ?>
</nav>

<script>
(function () {
    const btn    = document.getElementById('nav-hamburger');
    const mobileNav = document.getElementById('mobile-nav');

    function openNav() {
        mobileNav.removeAttribute('hidden');
        // Trigger transition on next frame
        requestAnimationFrame(function () {
            mobileNav.classList.add('is-open');
        });
        btn.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    }

    function closeNav() {
        mobileNav.classList.remove('is-open');
        btn.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
        // Re-hide after transition so it's removed from tab order
        mobileNav.addEventListener('transitionend', function hide() {
            mobileNav.setAttribute('hidden', '');
            mobileNav.removeEventListener('transitionend', hide);
        });
    }

    btn.addEventListener('click', function () {
        mobileNav.classList.contains('is-open') ? closeNav() : openNav();
    });

    // Close when a nav link is tapped
    mobileNav.addEventListener('click', function (e) {
        if (e.target.tagName === 'A') closeNav();
    });
})();
</script>

<main class="site-main" id="main-content">
