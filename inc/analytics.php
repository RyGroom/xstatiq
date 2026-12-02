<?php
/**
 * Google Tag Manager + the data layer.
 *
 * The container ID defaults to the existing one (off on a local or
 * development copy); wp-config.php can override it
 * (define( 'STATSIGHT_GTM_ID', 'GTM-…' )) or switch it off with ''.
 * GA4, Clarity and any ad tags live inside the container, so changing them
 * needs no code. The event names below are a contract with the container
 * (see the CoWork analytics brief): don't rename them alone.
 *
 * Consent: every visitor starts denied, everywhere. The CookieYes banner
 * loads right after the defaults and before GTM, and grants analytics only
 * when the visitor accepts. Its site key goes in wp-config.php:
 *
 *   define( 'STATSIGHT_COOKIEYES_ID', '<key from CookieYes>' );
 *
 * Without it there's no banner, so nothing is ever granted. In the GTM
 * container every tag also requires analytics_storage consent, so nothing
 * is sent before Accept, not even Google's cookieless pings.
 *
 * GTM isn't loaded:
 *  - for admins, so their own visits aren't counted (add ?gtm_debug=x, as
 *    Tag Assistant does, to test while signed in as one);
 *  - on pages whose address carries a secret or an email: password reset
 *    links (key, login) and the confirm-new-email link. Google's tags read
 *    the browser's address themselves.
 *
 * Nothing typed by the user (Ask AI questions, names, emails) goes into the
 * data layer, and no email, not even hashed (add one only if ad conversion
 * tags arrive, and update the privacy page with it). The user is an opaque
 * hash.
 *
 * Events: sign_up, login, upgrade_prompt, begin_checkout, purchase,
 * generate_lead. Every page also pushes page_context first.
 */

defined( 'ABSPATH' ) || exit;

const STATSIGHT_ANALYTICS_QUEUE = '_statsight_analytics_queue';

/** The container ID, or '' when switched off. */
function statsight_gtm_id(): string {
    // A local copy only sends when wp-config.php names a container on purpose.
    $host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
    $local   = in_array( wp_get_environment_type(), [ 'local', 'development' ], true ) || in_array( $host, [ 'localhost', '127.0.0.1' ], true );
    $default = $local ? '' : 'GTM-K733XSGV';
    $id      = defined( 'STATSIGHT_GTM_ID' ) ? (string) STATSIGHT_GTM_ID : $default;

    return preg_match( '/^GTM-[A-Z0-9]+$/', $id ) ? $id : '';
}

/** The CookieYes banner script, or '' when its key isn't set. */
function statsight_cookieyes_tag(): string {
    $key = defined( 'STATSIGHT_COOKIEYES_ID' ) ? (string) STATSIGHT_COOKIEYES_ID : '';
    if ( ! preg_match( '/^[A-Za-z0-9]+$/', $key ) ) {
        return '';
    }

    return '<script id="cookieyes" type="text/javascript" src="https://cdn-cookieyes.com/client_data/' . $key . '/script.js"></script>' . "\n" . statsight_cookieyes_style();
}

/**
 * The banner in the site's colors. CookieYes' free plan only offers its
 * own color themes, and its banner is plain page markup with inline
 * colors, so these override them. Accept and Reject stay equal.
 */
function statsight_cookieyes_style(): string {
    return '<style id="cky-brand">' . <<<'CSS'
.cky-consent-bar,.cky-preference-center{background-color:#111318!important;border:1px solid #22262f!important;border-radius:8px!important;color:#f0f2f7!important;font-family:'Inter',system-ui,-apple-system,sans-serif!important}
.cky-preference-header,.cky-footer-wrapper,.cky-prefrence-btn-wrapper,.cky-preference-body-wrapper{border-color:#22262f!important;background-color:#111318!important}
.cky-title,.cky-notice-des,.cky-notice-des p,.cky-preference-title,.cky-preference-content-wrapper,.cky-accordion-btn,.cky-accordion-header-des,.cky-accordion-header-des p,.cky-audit-table,.cky-audit-table *,[data-cky-tag="powered-by"]{color:#f0f2f7!important}
.cky-notice-des a,.cky-preference-content-wrapper a,.cky-show-desc-btn,.cky-show-desc-btn:hover{color:#2e7cf6!important}
.cky-btn{border-radius:8px!important;font-family:'Inter',system-ui,-apple-system,sans-serif!important}
.cky-btn-accept,.cky-btn-reject{background-color:#2e7cf6!important;border-color:#2e7cf6!important;color:#ffffff!important;opacity:1!important}
.cky-btn-accept:hover,.cky-btn-reject:hover{background-color:#1f6be0!important;border-color:#1f6be0!important}
.cky-btn-customize,.cky-btn-preferences{background-color:transparent!important;border-color:#f0f2f7!important;color:#f0f2f7!important;opacity:1!important}
.cky-btn-customize:hover,.cky-btn-preferences:hover{background-color:#1a1d24!important}
.cky-audit-table{background-color:#1a1d24!important;border-color:#22262f!important}
.cky-switch input{background-color:#3a3f4a!important}
.cky-switch input:checked{background-color:#2e7cf6!important}
.cky-horizontal-separator,.cky-accordion{border-color:#22262f!important}
.cky-btn-close img{filter:invert(1) brightness(2)!important}
.cky-chevron-right{border-color:#f0f2f7!important}
.cky-footer-shadow{background:linear-gradient(180deg,rgba(17,19,24,0) 0%,#111318 100%)!important}
.cky-btn-revisit-wrapper{background-color:#2e7cf6!important}
CSS
        . "</style>\n";
}

function statsight_should_tag(): bool {
    if ( statsight_gtm_id() === '' || is_admin() ) {
        return false;
    }
    if ( current_user_can( 'manage_options' ) && ! isset( $_GET['gtm_debug'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
        return false;
    }
    foreach ( [ 'key', 'login', 'statsight_confirm_email' ] as $secret ) {
        if ( isset( $_GET[ $secret ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            return false;
        }
    }
    if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'lost-password' ) ) {
        return false;
    }

    return true;
}

/** Short opaque ID for GA4's user_id: never the WordPress user ID itself. */
function statsight_analytics_user_hash( int $user_id ): string {
    return substr( hash_hmac( 'sha256', 'user:' . $user_id, wp_salt( 'auth' ) ), 0, 24 );
}

/** What kind of page this is, e.g. home, props, pricing, blog_post. */
function statsight_page_type(): string {
    if ( is_front_page() ) return 'home';
    if ( is_404() ) return 'not_found';
    if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) return 'order_received';
    if ( function_exists( 'is_checkout' ) && is_checkout() ) return 'checkout';
    if ( function_exists( 'is_cart' ) && is_cart() ) return 'cart';
    if ( function_exists( 'is_account_page' ) && is_account_page() ) return is_user_logged_in() ? 'account' : 'login';
    if ( get_query_var( 'community_user_id' ) ) return 'community_profile';
    if ( is_page() ) return sanitize_key( (string) get_post_field( 'post_name', get_queried_object_id() ) ) ?: 'page';
    if ( is_singular( 'post' ) ) return 'blog_post';
    if ( is_home() || is_archive() ) return 'blog';
    if ( is_search() ) return 'search';

    return 'other';
}

/** An event for this user's next tagged page (after a redirect). */
function statsight_analytics_queue( int $user_id, array $entry ): void {
    if ( ! $user_id || statsight_gtm_id() === '' ) return;
    $queue   = get_user_meta( $user_id, STATSIGHT_ANALYTICS_QUEUE, true );
    $queue   = is_array( $queue ) ? array_slice( $queue, -9 ) : [];
    $queue[] = $entry;
    update_user_meta( $user_id, STATSIGHT_ANALYTICS_QUEUE, $queue );
}

/** @return list<array<string, mixed>> this page's data layer entries, page_context first */
function statsight_analytics_entries(): array {
    $user_id = get_current_user_id();
    $context = [
        'event'      => 'page_context',
        'page_type'  => statsight_page_type(),
        'user_plan'  => $user_id ? statsight_get_user_plan( $user_id ) : 'guest',
        'logged_in'  => (bool) $user_id,
    ];
    if ( $user_id ) {
        $context['user_id'] = statsight_analytics_user_hash( $user_id );
    }
    $entries = [ $context ];

    if ( $user_id ) {
        $queue = get_user_meta( $user_id, STATSIGHT_ANALYTICS_QUEUE, true );
        if ( is_array( $queue ) && $queue ) {
            delete_user_meta( $user_id, STATSIGHT_ANALYTICS_QUEUE );
            foreach ( $queue as $entry ) {
                if ( is_array( $entry ) ) $entries[] = $entry;
            }
        }
    }

    // Sent to pricing by a paid page (statsight_require_plan_redirect).
    $feature = isset( $_GET['feature'] ) ? sanitize_key( wp_unslash( $_GET['feature'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
    if ( $feature !== '' && is_page( 'pricing' ) && isset( STATSIGHT_PLAN_PAGES[ $feature ] ) ) {
        $entries[] = [ 'event' => 'upgrade_prompt', 'feature' => $feature, 'required_plan' => STATSIGHT_PLAN_PAGES[ $feature ][0] ];
    }

    if ( statsight_page_type() === 'checkout' && function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() ) {
        $entries[] = [ 'event' => 'begin_checkout', 'ecommerce' => statsight_analytics_cart_ecommerce() ];
    }

    return $entries;
}

/** @return array<string, mixed> */
function statsight_analytics_cart_ecommerce(): array {
    $items = [];
    foreach ( WC()->cart->get_cart() as $line ) {
        $product = $line['data'] ?? null;
        if ( ! $product ) continue;
        $items[] = [
            'item_id'   => (string) ( $product->get_sku() ?: $product->get_id() ),
            'item_name' => (string) $product->get_name(),
            'price'     => round( (float) $product->get_price(), 2 ),
            'quantity'  => (int) $line['quantity'],
        ];
    }

    return [
        'currency' => get_woocommerce_currency(),
        'value'    => round( (float) WC()->cart->get_subtotal(), 2 ),
        'items'    => $items,
    ];
}

/** Consent defaults, the data layer, then the GTM loader. Printed first in <head>. */
function statsight_gtm_head(): void {
    if ( ! statsight_should_tag() ) return;

    $denied = [ 'ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied', 'analytics_storage' => 'denied', 'wait_for_update' => 500 ];

    echo "<script>\n";
    echo "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}\n";
    echo "gtag('consent','default'," . wp_json_encode( $denied ) . ");\n";
    echo "</script>\n";
    echo statsight_cookieyes_tag(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from a validated key
    echo "<script>\n";
    foreach ( statsight_analytics_entries() as $entry ) {
        echo 'dataLayer.push(' . wp_json_encode( $entry ) . ");\n";
    }
    echo "document.addEventListener('wpcf7mailsent',function(){dataLayer.push({event:'generate_lead',form_name:'contact'});});\n";
    echo "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode( statsight_gtm_id() ) . ");\n";
    echo "</script>\n";
}

function statsight_gtm_body(): void {
    if ( ! statsight_should_tag() ) return;
    printf(
        '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=%s" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n",
        esc_attr( statsight_gtm_id() )
    );
}

// New account (the My Account form or checkout): shown on their next page.
add_action( 'woocommerce_created_customer', function ( $customer_id ): void {
    statsight_analytics_queue( (int) $customer_id, [ 'event' => 'sign_up', 'method' => 'email' ] );
} );

add_action( 'wp_login', function ( $login, $user ): void {
    if ( $user instanceof WP_User && ! user_can( $user, 'manage_options' ) ) {
        statsight_analytics_queue( (int) $user->ID, [ 'event' => 'login', 'method' => 'email' ] );
    }
}, 10, 2 );

// The purchase, once per order (a reload doesn't count it twice).
add_action( 'woocommerce_thankyou', function ( $order_id ): void {
    $order = $order_id ? wc_get_order( $order_id ) : null;
    if ( ! statsight_should_tag() || ! $order || $order->has_status( 'failed' ) || $order->get_meta( '_statsight_purchase_tracked' ) ) {
        return;
    }

    $value = (float) $order->get_total();
    $plan  = '';
    $items = [];
    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        $qty     = max( 1, (int) $item->get_quantity() );
        $pid     = (int) $item->get_product_id();
        $plan    = $pid === STATSIGHT_PRODUCT_SHARP ? 'sharp' : ( $pid === STATSIGHT_PRODUCT_PRO && $plan === '' ? 'pro' : $plan );
        $items[] = [
            'item_id'   => $product ? (string) ( $product->get_sku() ?: $product->get_id() ) : (string) $pid,
            'item_name' => (string) $item->get_name(),
            'price'     => round( (float) $item->get_total() / $qty, 2 ),
            'quantity'  => $qty,
        ];
    }
    // A free trial's first order is $0: count the subscription's recurring price instead.
    if ( function_exists( 'wcs_get_subscriptions_for_order' ) ) {
        foreach ( wcs_get_subscriptions_for_order( $order, [ 'order_type' => 'parent' ] ) as $subscription ) {
            $value = max( $value, (float) $subscription->get_total() );
        }
    }

    $entry = [
        'event'          => 'purchase',
        'plan'           => $plan,
        'ecommerce'      => [
            'transaction_id' => (string) $order->get_order_number(),
            'value'          => round( $value, 2 ),
            'currency'       => $order->get_currency(),
            'items'          => $items,
        ],
        'transaction_id' => (string) $order->get_order_number(),
        'value'          => round( $value, 2 ),
        'currency'       => $order->get_currency(),
    ];

    printf( "<script>window.dataLayer=window.dataLayer||[];dataLayer.push({ecommerce:null});dataLayer.push(%s);</script>\n", wp_json_encode( $entry ) );

    $order->update_meta_data( '_statsight_purchase_tracked', time() );
    $order->save();
}, 5 );
