<?php
/**
 * Account page (woocommerce/myaccount/my-account.php): one page with five sections — Plan & billing,
 * Notifications, Sportsbooks, Privacy & community, Profile & security. Billing reads WooCommerce Subscriptions,
 * the same source statsight_get_user_plan() uses, so the plan and its subscription can't disagree.
 */

defined( 'ABSPATH' ) || exit;

/** Sportsbook groups for the Sportsbooks section. Keys are odds-feed book keys. */
const STATSIGHT_BOOK_GROUPS = [
    'licensed' => [ 'fanduel', 'draftkings', 'betmgm', 'caesars', 'bet365', 'fanatics', 'espnbet', 'betrivers', 'hardrockbet',
                    'ballybet', 'betparx', 'superbook', 'unibet_us', 'wynnbet', 'pointsbetus' ],
    'dfs'      => [ 'prizepicks', 'underdog_fantasy' ],
];

/**
 * Books legal in a US state (two-letter code), or null when no list is configured for it. Supply the lists with
 * the `statsight_state_books` filter: [ 'PA' => [ 'fanduel', 'draftkings', … ], … ].
 */
function statsight_state_books( string $state ): ?array {
    $map = apply_filters( 'statsight_state_books', [] );
    return isset( $map[ strtoupper( $state ) ] ) ? array_values( (array) $map[ strtoupper( $state ) ] ) : null;
}

/** The subscription that decides the user's plan: active or pending-cancel first, then on-hold. */
function statsight_acct_subscription( int $user_id ) {
    if ( ! function_exists( 'wcs_get_users_subscriptions' ) ) return null;
    $best = null;
    $rank = [ 'active' => 3, 'pending-cancel' => 3, 'on-hold' => 2 ];
    foreach ( wcs_get_users_subscriptions( $user_id ) as $s ) {
        $r = $rank[ $s->get_status() ] ?? 0;
        if ( $r && ( ! $best || $r > ( $rank[ $best->get_status() ] ?? 0 ) ) ) $best = $s;
    }
    return $best;
}

/** Plan, subscription, payment method, billing address and invoices for the Plan & billing section. */
function statsight_acct_billing( int $user_id ): array {
    $plan   = statsight_get_user_plan( $user_id );
    $sub    = statsight_acct_subscription( $user_id );
    $out    = [ 'plan' => $plan, 'source' => $sub ? 'subscription' : ( $plan !== 'free' && user_can( $user_id, 'manage_options' ) ? 'admin' : 'none' ) ];
    $period = [ 'day' => 'day', 'week' => 'wk', 'month' => 'mo', 'year' => 'yr' ];

    if ( $sub ) {
        $interval = (int) $sub->get_billing_interval();
        $out['price']    = html_entity_decode( wp_strip_all_tags( wc_price( $sub->get_total(), [ 'currency' => $sub->get_currency() ] ) ) );
        $out['per']      = ( $interval > 1 ? $interval . ' ' : '' ) . ( $period[ $sub->get_billing_period() ] ?? $sub->get_billing_period() );
        $out['interval'] = $sub->get_billing_period() === 'year' ? 'yearly' : ( $sub->get_billing_period() === 'month' && $interval === 1 ? 'monthly' : 'every ' . $interval . ' ' . $sub->get_billing_period() . 's' );
        $out['status']   = $sub->get_status();
        $next            = $sub->get_time( 'next_payment' );
        $end             = $sub->get_time( 'end' );
        $out['renews']   = $next ? wp_date( 'M j, Y', $next ) : '';
        $out['ends']     = $end ? wp_date( 'M j, Y', $end ) : '';
        $out['method']   = $sub->get_payment_method_to_display( 'customer' );
        $actions         = function_exists( 'wcs_get_all_user_actions_for_subscription' ) ? wcs_get_all_user_actions_for_subscription( $sub, $user_id ) : [];
        $out['actions']  = [];
        foreach ( [ 'cancel', 'reactivate', 'change_payment_method', 'resubscribe' ] as $a ) {
            if ( ! empty( $actions[ $a ]['url'] ) ) $out['actions'][ $a ] = esc_url_raw( $actions[ $a ]['url'] );
        }
        $out['view'] = esc_url_raw( $sub->get_view_order_url() );
    }

    // Saved card, if the gateway stores tokens.
    $card = null;
    if ( class_exists( 'WC_Payment_Tokens' ) ) {
        $token = WC_Payment_Tokens::get_customer_default_token( $user_id );
        if ( $token && $token->get_type() === 'CC' ) {
            $card = [ 'brand' => strtoupper( (string) $token->get_card_type() ), 'last4' => (string) $token->get_last4(),
                      'exp' => sprintf( '%02d/%s', (int) $token->get_expiry_month(), substr( (string) $token->get_expiry_year(), -2 ) ) ];
        }
    }
    $out['card']        = $card;
    $out['payment_url'] = esc_url_raw( $out['actions']['change_payment_method'] ?? wc_get_endpoint_url( 'add-payment-method', '', wc_get_page_permalink( 'myaccount' ) ) );

    $customer = new WC_Customer( $user_id );
    $out['address'] = [
        'first_name' => $customer->get_billing_first_name(), 'last_name' => $customer->get_billing_last_name(),
        'address_1'  => $customer->get_billing_address_1(), 'address_2' => $customer->get_billing_address_2(),
        'city'       => $customer->get_billing_city(), 'state' => $customer->get_billing_state(),
        'postcode'   => $customer->get_billing_postcode(), 'country' => $customer->get_billing_country() ?: 'US',
    ];

    $out['invoices'] = [];
    foreach ( wc_get_orders( [ 'customer_id' => $user_id, 'limit' => 24, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ] ) as $o ) {
        $names = [];
        foreach ( $o->get_items() as $item ) $names[] = $item->get_name();
        $total  = (float) $o->get_total();
        $status = $o->get_status();
        $label  = in_array( $status, [ 'completed', 'processing' ], true ) ? ( $total > 0 ? 'Paid' : 'Trial' )
                : ( [ 'refunded' => 'Refunded', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'pending' => 'Pending', 'on-hold' => 'On hold' ][ $status ] ?? ucfirst( $status ) );
        $out['invoices'][] = [
            'date' => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'M j, Y' ) : '',
            'desc' => implode( ', ', $names ) . ( $total > 0 ? '' : ' · free trial' ),
            'amt'  => html_entity_decode( wp_strip_all_tags( wc_price( $total, [ 'currency' => $o->get_currency() ] ) ) ),
            'status' => $label, 'url' => esc_url_raw( $o->get_view_order_url() ),
        ];
    }
    return $out;
}

/** Book chips for the Sportsbooks section: [ groups, on, total ]. */
function statsight_acct_books( int $user_id, string $state ): array {
    $labels = [];
    foreach ( statsight_get_book_labels() as $key => $label ) {
        if ( ! in_array( $label, $labels, true ) ) $labels[ $key ] = $label;   // one chip per book (aliases share a label)
    }
    $active = statsight_get_active_books( $user_id );
    $chip   = fn( $k ) => [ 'key' => $k, 'name' => $labels[ $k ], 'on' => $active === null || in_array( $k, $active, true ) ];
    $legal  = $state ? statsight_state_books( $state ) : null;
    $groups = [];
    if ( $legal !== null ) {
        $in  = array_values( array_filter( array_keys( $labels ), fn( $k ) => in_array( $k, $legal, true ) ) );
        $out = array_values( array_diff( array_keys( $labels ), $in ) );
        $groups[] = [ 'key' => 'state', 'title' => 'AVAILABLE IN ' . strtoupper( $state ), 'sub' => 'From your billing address', 'books' => array_map( $chip, $in ) ];
        $groups[] = [ 'key' => 'other', 'title' => 'OTHER BOOKS', 'sub' => 'Offshore or not licensed in ' . strtoupper( $state ), 'books' => array_map( $chip, $out ) ];
    } else {
        $lic = array_values( array_filter( STATSIGHT_BOOK_GROUPS['licensed'], fn( $k ) => isset( $labels[ $k ] ) ) );
        $dfs = array_values( array_filter( STATSIGHT_BOOK_GROUPS['dfs'], fn( $k ) => isset( $labels[ $k ] ) ) );
        $rest = array_values( array_diff( array_keys( $labels ), $lic, $dfs ) );
        $sort = function ( array $keys ) use ( $labels ) { usort( $keys, fn( $a, $b ) => strcasecmp( $labels[ $a ], $labels[ $b ] ) ); return $keys; };
        $groups[] = [ 'key' => 'licensed', 'title' => 'US-LICENSED SPORTSBOOKS', 'sub' => 'Regulated in one or more states — check which operate where you are', 'books' => array_map( $chip, $sort( $lic ) ) ];
        $groups[] = [ 'key' => 'dfs', 'title' => "DFS PICK'EM", 'sub' => 'Fantasy apps, licensed state by state', 'books' => array_map( $chip, $sort( $dfs ) ) ];
        $groups[] = [ 'key' => 'other', 'title' => 'OFFSHORE & OTHER', 'sub' => 'Not licensed by US state regulators', 'books' => array_map( $chip, $sort( $rest ) ) ];
    }
    return $groups;
}

/** Save the billing address (also the state used for sportsbook availability). */
function statsight_ajax_acct_address(): void {
    check_ajax_referer( 'statsight_account', 'nonce' );
    $user_id = get_current_user_id();
    if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ], 401 );
    $customer = new WC_Customer( $user_id );
    foreach ( [ 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ] as $f ) {
        $v = sanitize_text_field( wp_unslash( $_POST[ $f ] ?? '' ) );
        if ( $f === 'state' || $f === 'country' ) $v = strtoupper( $v );
        $customer->{"set_billing_$f"}( $v );
    }
    $customer->save();
    wp_send_json_success( [ 'billing' => statsight_acct_billing( $user_id ), 'books' => statsight_acct_books( $user_id, $customer->get_billing_state() ) ] );
}
add_action( 'wp_ajax_statsight_acct_address', 'statsight_ajax_acct_address' );

/** Save name fields; an email change is held until confirmed from a link sent to the new address. */
function statsight_ajax_acct_profile(): void {
    check_ajax_referer( 'statsight_account', 'nonce' );
    $user_id = get_current_user_id();
    if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ], 401 );
    $user    = get_userdata( $user_id );
    $first   = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
    $last    = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
    $display = trim( sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) ) );
    $email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
    if ( $display === '' || mb_strlen( $display ) > 60 ) wp_send_json_error( [ 'message' => 'Display name must be 1–60 characters.' ], 400 );
    if ( function_exists( 'statsight_text_is_clean' ) && ! statsight_text_is_clean( $display ) ) wp_send_json_error( [ 'message' => 'That display name isn\'t allowed.' ], 422 );
    $r = wp_update_user( [ 'ID' => $user_id, 'first_name' => $first, 'last_name' => $last, 'display_name' => $display ] );
    if ( is_wp_error( $r ) ) wp_send_json_error( [ 'message' => $r->get_error_message() ], 400 );

    $pending = '';
    if ( $email && strcasecmp( $email, $user->user_email ) !== 0 ) {
        if ( ! is_email( $email ) ) wp_send_json_error( [ 'message' => 'Enter a valid email address.' ], 400 );
        if ( email_exists( $email ) ) wp_send_json_error( [ 'message' => 'That email is already used by another account.' ], 400 );
        $key = wp_generate_password( 32, false );
        update_user_meta( $user_id, 'statsight_pending_email', [ 'email' => $email, 'hash' => wp_hash( $key ), 'time' => time() ] );
        $url = add_query_arg( [ 'statsight_confirm_email' => $key ], wc_get_page_permalink( 'myaccount' ) );
        wp_mail( $email, 'Confirm your new xstatiq email',
            "Confirm this address for your xstatiq account by opening this link within 24 hours:\n\n" . $url . "\n\nIf you didn't ask for this, ignore this email." );
        $pending = $email;
    }
    wp_send_json_success( [ 'pending_email' => $pending ] );
}
add_action( 'wp_ajax_statsight_acct_profile', 'statsight_ajax_acct_profile' );

/** Apply a confirmed email change (link from statsight_ajax_acct_profile). */
add_action( 'template_redirect', function (): void {
    if ( empty( $_GET['statsight_confirm_email'] ) || ! is_user_logged_in() ) return;
    $user_id = get_current_user_id();
    $p       = get_user_meta( $user_id, 'statsight_pending_email', true );
    $ok      = is_array( $p ) && time() - (int) $p['time'] < DAY_IN_SECONDS
        && hash_equals( (string) $p['hash'], wp_hash( sanitize_text_field( wp_unslash( $_GET['statsight_confirm_email'] ) ) ) )
        && ! email_exists( $p['email'] );
    if ( $ok ) {
        wp_update_user( [ 'ID' => $user_id, 'user_email' => $p['email'] ] );
        delete_user_meta( $user_id, 'statsight_pending_email' );
    }
    wp_safe_redirect( add_query_arg( [ 'section' => 'profile', 'email' => $ok ? 'confirmed' : 'invalid' ], wc_get_page_permalink( 'myaccount' ) ) );
    exit;
} );

/** Change password: current, new (8+ characters). Keeps the user signed in. */
function statsight_ajax_acct_password(): void {
    check_ajax_referer( 'statsight_account', 'nonce' );
    $user = wp_get_current_user();
    if ( ! $user->ID ) wp_send_json_error( [ 'message' => 'Not logged in.' ], 401 );
    $current = (string) wp_unslash( $_POST['current'] ?? '' );
    $new     = (string) wp_unslash( $_POST['new'] ?? '' );
    if ( ! wp_check_password( $current, $user->user_pass, $user->ID ) ) wp_send_json_error( [ 'message' => 'Your current password is incorrect.' ], 400 );
    if ( strlen( $new ) < 8 ) wp_send_json_error( [ 'message' => 'Use at least 8 characters.' ], 400 );
    wp_set_password( $new, $user->ID );
    update_user_meta( $user->ID, 'statsight_password_changed', time() );
    wp_set_auth_cookie( $user->ID, true );
    wp_send_json_success();
}
add_action( 'wp_ajax_statsight_acct_password', 'statsight_ajax_acct_password' );

/** The user's active prop alerts with the best price now. */
function statsight_ajax_acct_alerts(): void {
    check_ajax_referer( 'statsight_account', 'nonce' );
    $user_id = get_current_user_id();
    if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ], 401 );
    global $wpdb;
    $rows  = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}statsight_prop_alerts WHERE user_id = %d AND triggered = 0 ORDER BY created_at DESC LIMIT 100", $user_id
    ), ARRAY_A ) ?: [];
    $cache = [];
    $out   = [];
    foreach ( $rows as $r ) {
        $now   = function_exists( 'statsight_wl_prices' ) ? statsight_wl_prices( $r, $cache ) : [ 'best' => null ];
        $out[] = [ 'id' => (int) $r['id'], 'player' => $r['player'], 'label' => $r['market_label'], 'line' => $r['line'],
                   'side' => $r['direction'] === 'under' ? 'under' : 'over', 'yesno' => function_exists( 'statsight_wl_is_yes_no' ) && statsight_wl_is_yes_no( (string) $r['market_key'] ),
                   'target' => (int) $r['target_odds'], 'line_move' => (bool) $r['line_move'], 'now' => $now['best'] ];
    }
    wp_send_json_success( $out );
}
add_action( 'wp_ajax_statsight_acct_alerts', 'statsight_ajax_acct_alerts' );

/**
 * The separate store pages are now sections of the Account page: send their URLs there. Order and subscription
 * detail pages (receipts), the billing address form and adding a payment method keep working.
 */
add_action( 'template_redirect', function (): void {
    if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! is_user_logged_in() ) return;
    $map = [ 'orders' => 'billing', 'subscriptions' => 'billing', 'payment-methods' => 'billing', 'edit-account' => 'profile', 'downloads' => 'billing' ];
    $ep  = WC()->query->get_current_endpoint();
    if ( $ep === 'edit-address' && get_query_var( 'edit-address' ) === '' ) {
        $map['edit-address'] = 'billing';
    }
    if ( isset( $map[ $ep ] ) ) {
        wp_safe_redirect( add_query_arg( 'section', $map[ $ep ], wc_get_page_permalink( 'myaccount' ) ) );
        exit;
    }
}, 5 );

/** Cancel at period end, or resume a pending cancellation, for the user's plan subscription. */
function statsight_ajax_acct_plan(): void {
    check_ajax_referer( 'statsight_account', 'nonce' );
    $user_id = get_current_user_id();
    $sub     = $user_id ? statsight_acct_subscription( $user_id ) : null;
    if ( ! $sub || (int) $sub->get_user_id() !== $user_id ) wp_send_json_error( [ 'message' => 'No subscription found.' ], 404 );
    $op = sanitize_key( $_POST['op'] ?? '' );
    if ( $op === 'cancel' && $sub->has_status( 'active' ) && $sub->can_be_updated_to( 'pending-cancel' ) ) {
        $sub->update_status( 'pending-cancel', 'Cancelled by the customer from the Account page.' );
    } elseif ( $op === 'resume' && $sub->has_status( 'pending-cancel' ) && $sub->can_be_updated_to( 'active' ) ) {
        $sub->update_status( 'active', 'Resumed by the customer from the Account page.' );
    } else {
        wp_send_json_error( [ 'message' => 'That change isn\'t available for this plan right now.' ], 400 );
    }
    wp_send_json_success( [ 'billing' => statsight_acct_billing( $user_id ) ] );
}
add_action( 'wp_ajax_statsight_acct_plan', 'statsight_ajax_acct_plan' );

/** Six-line summary of what a plan includes. */
function statsight_acct_plan_summary( string $plan ): array {
    return [
        'sharp' => [ 'All props & sports we cover', 'EV, Best Value & arbitrage', 'Live Tracker', 'AI analysis & Ask AI', 'Target-odds & line-move alerts', statsight_community_on() ? 'Watchlist, CLV & community' : 'Watchlist & CLV' ],
        'pro'   => [ 'All tracked sportsbooks & alt lines', 'Player intel & hit rates', 'Odds history charts', 'Best Value & Market view', 'Live Tracker', 'AI analysis, Ask AI & target-odds alerts' ],
        'free'  => [ 'Props in every sport we cover', 'Odds from 3 sportsbooks', 'Main lines', 'EV% on each prop', 'Rosters & injury reports' ],
    ][ $plan ] ?? [];
}
