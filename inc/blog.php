<?php
/**
 * Blog: index (home.php, archive.php → template-parts/blog-index.php) and articles (single.php). Existing posts
 * render in the new design through the .xq-content stylesheet and the the_content filter below (heading ids for
 * the table of contents, bold quoted lines as pull quotes, a product call-to-action before the last section).
 */

defined( 'ABSPATH' ) || exit;

/** Reading time at ~230 words a minute. */
function xq_read_time( $post = null ): string {
    $words = str_word_count( wp_strip_all_tags( (string) get_post_field( 'post_content', $post ) ) );
    return max( 1, (int) round( $words / 230 ) ) . ' min read';
}

/** Dek: the manual excerpt, else the first ~28 words. */
function xq_dek( $post = null ): string {
    $p = get_post( $post );
    if ( ! $p ) return '';
    if ( has_excerpt( $p ) ) return wp_strip_all_tags( get_the_excerpt( $p ) );
    return wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 28, '…' );
}

/** Primary (first) category, or null. */
function xq_cat( $post = null ): ?WP_Term {
    $c = get_the_category( get_post( $post )->ID ?? 0 );
    return $c ? $c[0] : null;
}

/** "BETTING FUNDAMENTALS · Apr 24, 2026 · 6 min read" meta line. */
function xq_meta( $post = null ): string {
    $cat = xq_cat( $post );
    $out = $cat ? '<span class="xqb-cat">' . esc_html( $cat->name ) . '</span><span aria-hidden="true">·</span>' : '';
    return $out . '<time datetime="' . esc_attr( get_the_date( 'c', $post ) ) . '">' . esc_html( get_the_date( 'M j, Y', $post ) ) . '</time>'
        . '<span aria-hidden="true">·</span><span>' . esc_html( xq_read_time( $post ) ) . '</span>';
}

/** The post's featured image, or a neutral placeholder block. */
function xq_image( $post, string $size, string $class ): string {
    if ( has_post_thumbnail( $post ) ) {
        return get_the_post_thumbnail( $post, $size, [ 'class' => $class, 'alt' => '', 'loading' => $size === 'full' ? 'eager' : 'lazy' ] );
    }
    return '<span class="' . esc_attr( $class ) . ' xqb-noimg" aria-hidden="true"></span>';
}

/** Blog index: 9 posts a page. */
add_action( 'pre_get_posts', function ( WP_Query $q ): void {
    if ( ! is_admin() && $q->is_main_query() && ( $q->is_home() || $q->is_category() ) ) {
        $q->set( 'posts_per_page', 9 );
    }
} );

/** Call-to-action shown before an article's last section, by category (posts can opt out with meta xq_no_cta). */
function xq_cta_for( WP_Post $post ): string {
    if ( get_post_meta( $post->ID, 'xq_no_cta', true ) ) return '';
    $cat   = xq_cat( $post );
    $slug  = $cat ? $cat->slug : '';
    $ctas  = [
        'market-analysis' => [ 'Compare every book’s price', 'See every prop across every major sportsbook, with odds history and line moves.', home_url( '/props/' ), 'Open Props ›' ],
        'default'         => [ 'See +EV props right now', 'Best Value ranks every prop beating the no-vig fair price, across every major book.', home_url( '/best-value/' ), 'Open Best Value ›' ],
    ];
    [ $title, $sub, $url, $btn ] = $ctas[ $slug ] ?? $ctas['default'];
    return '<div class="xq-cta"><div><strong>' . esc_html( $title ) . '</strong><span>' . esc_html( $sub ) . '</span></div><a href="' . esc_url( $url ) . '">' . esc_html( $btn ) . '</a></div>';
}

/**
 * Article content: ids on H2s (collected for the table of contents), a paragraph that's only a bold quoted line
 * becomes a pull quote, and the call-to-action goes before the last H2 of posts with 3+ sections.
 */
add_filter( 'the_content', function ( string $html ): string {
    if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) return $html;
    $GLOBALS['xq_toc'] = [];
    $used = [];
    $html = preg_replace_callback( '/<h2([^>]*)>(.*?)<\/h2>/is', function ( $m ) use ( &$used ) {
        $text = trim( wp_strip_all_tags( $m[2] ) );
        if ( preg_match( '/\sid=["\']([^"\']+)/', $m[1], $idm ) ) {
            $id = $idm[1];
            $attrs = $m[1];
        } else {
            $id = sanitize_title( $text ) ?: 'section';
            for ( $n = 2, $base = $id; isset( $used[ $id ] ); $n++ ) $id = $base . '-' . $n;
            $attrs = $m[1] . ' id="' . esc_attr( $id ) . '"';
        }
        $used[ $id ] = true;
        $GLOBALS['xq_toc'][] = [ 'id' => $id, 'label' => $text ];
        return '<h2' . $attrs . '>' . $m[2] . '</h2>';
    }, $html );
    $html = preg_replace( '/<p>\s*<(?:strong|b)>\s*([“"][^<]{5,160}[”"])\s*<\/(?:strong|b)>\s*<\/p>/u', '<blockquote><p>$1</p></blockquote>', $html );
    $pos = strripos( $html, '<h2' );
    if ( $pos !== false && count( $GLOBALS['xq_toc'] ) >= 3 ) {
        $html = substr_replace( $html, xq_cta_for( get_post() ), $pos, 0 );
    }
    return $html;
}, 20 );

/** 2–3 related posts: same category first, topped up with the latest. */
function xq_related( int $post_id, int $n = 3 ): array {
    $cats = wp_get_post_categories( $post_id );
    $ids  = $cats ? get_posts( [ 'post__not_in' => [ $post_id ], 'category__in' => $cats, 'numberposts' => $n, 'fields' => 'ids', 'ignore_sticky_posts' => 1 ] ) : [];
    if ( count( $ids ) < $n ) {
        $ids = array_merge( $ids, get_posts( [ 'post__not_in' => array_merge( [ $post_id ], $ids ), 'numberposts' => $n - count( $ids ), 'fields' => 'ids', 'ignore_sticky_posts' => 1 ] ) );
    }
    return array_map( 'get_post', $ids );
}
