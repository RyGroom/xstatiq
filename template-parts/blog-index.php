<?php
/**
 * Blog index: header with category chips, featured first post (page 1), grid, pagination. Used by home.php
 * (the blog page) and archive.php (category and other archives). Helpers: inc/blog.php.
 */

$blog_url = get_permalink( (int) get_option( 'page_for_posts' ) ) ?: home_url( '/blog/' );
$current  = is_category() ? get_queried_object_id() : 0;
$cats     = get_categories( [ 'hide_empty' => true ] );
$total    = (int) wp_count_posts( 'post' )->publish;
$paged    = max( 1, (int) get_query_var( 'paged' ) );
$title    = is_home() || is_category() ? 'Blog' : wp_strip_all_tags( get_the_archive_title() );
?>
<div class="xqb">
    <header class="xqb-head">
        <div class="xqb-head__text">
            <h1 class="xqb-title"><?php echo esc_html( $title ); ?></h1>
            <p class="xqb-sub"><?php echo is_category() && category_description() ? esc_html( wp_strip_all_tags( category_description() ) ) : 'Guides on EV, line movement and finding value in player props.'; ?></p>
        </div>
        <?php if ( $cats ) : ?>
        <nav class="xqb-chips" aria-label="Categories">
            <a class="xqb-chip<?php echo $current ? '' : ' is-on'; ?>" href="<?php echo esc_url( $blog_url ); ?>"<?php echo $current ? '' : ' aria-current="page"'; ?>>All<span><?php echo (int) $total; ?></span></a>
            <?php foreach ( $cats as $c ) : $on = $current === $c->term_id; ?>
            <a class="xqb-chip<?php echo $on ? ' is-on' : ''; ?>" href="<?php echo esc_url( get_category_link( $c ) ); ?>"<?php echo $on ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $c->name ); ?><span><?php echo (int) $c->count; ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
    </header>

    <?php if ( have_posts() ) :
        $posts    = $GLOBALS['wp_query']->posts;
        $featured = $paged === 1 ? array_shift( $posts ) : null;
        if ( $featured ) : ?>
        <a class="xqb-feature" href="<?php echo esc_url( get_permalink( $featured ) ); ?>">
            <span class="xqb-feature__img"><?php echo xq_image( $featured, 'large', 'xqb-img' ); ?></span>
            <span class="xqb-feature__text">
                <span class="xqb-meta"><?php echo xq_meta( $featured ); ?></span>
                <span class="xqb-feature__title"><?php echo esc_html( get_the_title( $featured ) ); ?></span>
                <span class="xqb-feature__dek"><?php echo esc_html( xq_dek( $featured ) ); ?></span>
                <span class="xqb-more">Read article →</span>
            </span>
        </a>
        <?php endif; ?>
        <?php if ( $posts ) : ?>
        <div class="xqb-grid">
            <?php foreach ( $posts as $p ) : ?>
            <a class="xqb-card" href="<?php echo esc_url( get_permalink( $p ) ); ?>">
                <span class="xqb-card__img"><?php echo xq_image( $p, 'medium_large', 'xqb-img' ); ?></span>
                <span class="xqb-meta"><?php echo xq_meta( $p ); ?></span>
                <span class="xqb-card__title"><?php echo esc_html( get_the_title( $p ) ); ?></span>
                <span class="xqb-card__dek"><?php echo esc_html( xq_dek( $p ) ); ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php
        $links = paginate_links( [ 'type' => 'array', 'prev_text' => '← Newer articles', 'next_text' => 'Older articles →' ] );
        if ( $links ) : ?>
        <nav class="xqb-pages" aria-label="More articles"><?php echo implode( '', $links ); ?></nav>
        <?php endif; ?>
    <?php else : ?>
        <div class="xqb-empty">No articles in this category yet.</div>
    <?php endif; ?>
</div>
