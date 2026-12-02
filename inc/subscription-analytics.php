<?php
/**
 * What happens to a subscription after checkout, sent from the server to
 * GA4 (Measurement Protocol): the customer isn't on the site when a renewal
 * is charged or a subscription ends. Same contract as the Framework store.
 *
 *  - trial_converted: the first paid renewal of a subscription that started
 *    with a free trial ($0 first order). Value = that payment. This, not the
 *    $0 purchase, is the conversion Google Ads should optimize for (imported
 *    from GA4 as a key event).
 *  - subscription_cancelled: once per subscription, at pending-cancel or
 *    cancelled, whichever comes first. stage is trial (never paid) or paid.
 *
 * Checkout saves the visitor's GA client and session IDs (the _ga cookies)
 * on the order; later events find them through the subscription's parent
 * order, and carry that session ID so GA4 credits the visit that brought the
 * customer. Only when the cookie banner's analytics choice is Accept at
 * checkout (a _ga cookie alone isn't enough: it can be older than the
 * banner); ad consent is sent as that same banner choice. Otherwise
 * nothing is saved and nothing is sent. Nothing personal is sent: no email or name, and the
 * user is the same opaque hash the page data layer uses (inc/analytics.php).
 *
 * Off until wp-config.php has the stream's Measurement Protocol API secret:
 *
 *   define( 'STATSIGHT_GA4_API_SECRET', '…' );
 *
 * The measurement ID defaults to the live stream; STATSIGHT_GA4_MEASUREMENT_ID
 * overrides it. Event names are a contract with GA4 and Ads: don't rename alone.
 */

defined( 'ABSPATH' ) || exit;

const STATSIGHT_GA_CLIENT_META  = '_statsight_ga_client_id';
const STATSIGHT_GA_SESSION_META = '_statsight_ga_session_id';
const STATSIGHT_GA_ADS_META     = '_statsight_ga_ads_consent';

function statsight_ga4_measurement_id(): string {
    $id = defined( 'STATSIGHT_GA4_MEASUREMENT_ID' ) ? (string) STATSIGHT_GA4_MEASUREMENT_ID : 'G-YRLXJLDE2S';

    return preg_match( '/^G-[A-Z0-9]+$/', $id ) ? $id : '';
}

function statsight_ga4_api_secret(): string {
    return defined( 'STATSIGHT_GA4_API_SECRET' ) ? trim( (string) STATSIGHT_GA4_API_SECRET ) : '';
}

/**
 * The visitor's cookie banner choice (CookieYes' cookieyes-consent cookie,
 * e.g. "consent:yes,analytics:yes,advertisement:no,…"). No cookie: neither.
 *
 * @return array{analytics: bool, ads: bool}
 */
function statsight_cookieyes_choice(): array {
    $raw    = isset( $_COOKIE['cookieyes-consent'] ) ? (string) wp_unslash( $_COOKIE['cookieyes-consent'] ) : '';
    $choice = [];
    foreach ( explode( ',', rawurldecode( $raw ) ) as $pair ) {
        $parts = array_pad( explode( ':', $pair, 2 ), 2, '' );
        $choice[ trim( $parts[0] ) ] = trim( $parts[1] );
    }

    return [
        'analytics' => ( $choice['analytics'] ?? '' ) === 'yes',
        'ads'       => ( $choice['advertisement'] ?? '' ) === 'yes',
    ];
}

/**
 * The GA client and session IDs from this request's cookies.
 *
 * @return array{client_id?: string, session_id?: string}
 */
function statsight_ga_ids_from_cookies(): array {
    $ids = [];
    $ga  = isset( $_COOKIE['_ga'] ) ? (string) wp_unslash( $_COOKIE['_ga'] ) : '';
    if ( preg_match( '/^GA\d\.\d+\.(\d+\.\d+)$/', $ga, $m ) ) {
        $ids['client_id'] = $m[1];
    }

    // _ga_<stream>: GS1.1.<session>.… (older) or GS2.1.s<session>$o…$g… (newer).
    $name    = '_ga_' . substr( statsight_ga4_measurement_id(), 2 );
    $session = isset( $_COOKIE[ $name ] ) ? (string) wp_unslash( $_COOKIE[ $name ] ) : '';
    if ( preg_match( '/^GS1\.\d+\.(\d+)\./', $session, $m ) || preg_match( '/^GS2\.\d+\.s(\d+)/', $session, $m ) ) {
        $ids['session_id'] = $m[1];
    }

    return $ids;
}

/** At checkout: remember who this visitor is to GA, for the events that come later. */
function statsight_ga_save_ids_on_order( $order ): void {
    $order = $order instanceof WC_Order ? $order : wc_get_order( $order );
    if ( ! $order || $order->get_meta( STATSIGHT_GA_CLIENT_META ) ) {
        return;
    }
    $choice = statsight_cookieyes_choice();
    if ( ! $choice['analytics'] ) {
        return;
    }
    $ids = statsight_ga_ids_from_cookies();
    if ( empty( $ids['client_id'] ) ) {
        return;
    }
    $order->update_meta_data( STATSIGHT_GA_CLIENT_META, $ids['client_id'] );
    $order->update_meta_data( STATSIGHT_GA_ADS_META, $choice['ads'] ? 'yes' : 'no' );
    if ( ! empty( $ids['session_id'] ) ) {
        $order->update_meta_data( STATSIGHT_GA_SESSION_META, $ids['session_id'] );
    }
    $order->save();
}
add_action( 'woocommerce_checkout_order_processed', 'statsight_ga_save_ids_on_order' );
add_action( 'woocommerce_store_api_checkout_order_processed', 'statsight_ga_save_ids_on_order' );

/** Send one event for the visitor who placed $order. False when off, unknown or refused. */
function statsight_ga4_send( WC_Order $order, string $event, array $params ): bool {
    $measurement = statsight_ga4_measurement_id();
    $secret      = statsight_ga4_api_secret();
    $client      = (string) $order->get_meta( STATSIGHT_GA_CLIENT_META );
    if ( $measurement === '' || $secret === '' || $client === '' ) {
        return false;
    }
    $ads     = $order->get_meta( STATSIGHT_GA_ADS_META ) === 'yes' ? 'GRANTED' : 'DENIED';
    $session = (string) $order->get_meta( STATSIGHT_GA_SESSION_META );
    if ( $session !== '' ) {
        $params['session_id'] = $session;
    }

    $response = wp_remote_post(
        add_query_arg( [ 'measurement_id' => $measurement, 'api_secret' => $secret ], 'https://www.google-analytics.com/mp/collect' ),
        [
            'timeout' => 5,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'client_id' => $client,
                // The ad choice made in the banner at checkout (unknown: denied).
                'consent'   => array_fill_keys( [ 'ad_user_data', 'ad_personalization' ], $ads ),
                'events'    => [ [ 'name' => $event, 'params' => $params ] ],
            ] + ( $order->get_customer_id() ? [ 'user_id' => statsight_analytics_user_hash( (int) $order->get_customer_id() ) ] : [] ) ),
        ]
    );
    $code = (int) wp_remote_retrieve_response_code( $response );

    return ! is_wp_error( $response ) && $code >= 200 && $code < 300;
}

/** pro or sharp, from a subscription or order ('' when neither). */
function statsight_ga_plan( WC_Order $order ): string {
    $plan = '';
    foreach ( $order->get_items() as $item ) {
        $pid = (int) $item->get_product_id();
        if ( $pid === STATSIGHT_PRODUCT_SHARP ) return 'sharp';
        if ( $pid === STATSIGHT_PRODUCT_PRO ) $plan = 'pro';
    }

    return $plan;
}

/** Whether any money was ever taken for this subscription. */
function statsight_subscription_has_paid( WC_Subscription $subscription ): bool {
    if ( $subscription->get_meta( '_statsight_ga_first_paid' ) ) {
        return true;
    }
    $parent = $subscription->get_parent();
    if ( $parent && $parent->is_paid() && (float) $parent->get_total() > 0 ) {
        return true;
    }
    foreach ( $subscription->get_related_orders( 'all', 'renewal' ) as $renewal ) {
        if ( $renewal instanceof WC_Order && $renewal->is_paid() && (float) $renewal->get_total() > 0 ) {
            return true;
        }
    }

    return false;
}

// First paid renewal after a free trial. Marked even when nothing could be
// sent, so a later renewal never counts as the conversion.
add_action( 'woocommerce_subscription_renewal_payment_complete', function ( $subscription, $renewal ): void {
    if ( ! $subscription instanceof WC_Subscription || ! $renewal instanceof WC_Order || (float) $renewal->get_total() <= 0 ) {
        return;
    }
    if ( $subscription->get_meta( '_statsight_ga_first_paid' ) ) {
        return;
    }
    $parent = $subscription->get_parent();
    $trial  = $parent && (float) $parent->get_total() <= 0;
    $subscription->update_meta_data( '_statsight_ga_first_paid', time() );
    $subscription->save();
    if ( ! $trial ) {
        return; // A paid first order was already counted as the purchase.
    }

    statsight_ga4_send( $parent, 'trial_converted', [
        'plan'           => statsight_ga_plan( $subscription ),
        'transaction_id' => (string) $renewal->get_order_number(),
        'value'          => round( (float) $renewal->get_total(), 2 ),
        'currency'       => $renewal->get_currency(),
    ] );
}, 10, 2 );

function statsight_ga_subscription_ended( $subscription ): void {
    if ( ! $subscription instanceof WC_Subscription || $subscription->get_meta( '_statsight_ga_cancel_sent' ) ) {
        return;
    }
    $subscription->update_meta_data( '_statsight_ga_cancel_sent', time() );
    $subscription->save();

    $parent = $subscription->get_parent();
    if ( $parent ) {
        statsight_ga4_send( $parent, 'subscription_cancelled', [
            'plan'  => statsight_ga_plan( $subscription ),
            'stage' => statsight_subscription_has_paid( $subscription ) ? 'paid' : 'trial',
        ] );
    }
}
add_action( 'woocommerce_subscription_status_pending-cancel', 'statsight_ga_subscription_ended' );
add_action( 'woocommerce_subscription_status_cancelled', 'statsight_ga_subscription_ended' );
