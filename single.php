<?php
/**
 * Article. Content styling, heading ids, pull quotes and the call-to-action come from inc/blog.php; the table of
 * contents shows on wide screens for posts with 3+ sections.
 */
get_header();
$blog_url = get_permalink( (int) get_option( 'page_for_posts' ) ) ?: home_url( '/blog/' );
while ( have_posts() ) : the_post();
    $content = apply_filters( 'the_content', get_the_content() );
    $content = str_replace( ']]>', ']]&gt;', $content );
    $toc     = $GLOBALS['xq_toc'] ?? [];
    ?>
<div class="xqb xqb--single">
    <a class="xqb-back" href="<?php echo esc_url( $blog_url ); ?>">← All articles</a>
    <header class="xqb-art__head">
        <span class="xqb-meta"><?php echo xq_meta(); ?></span>
        <h1 class="xqb-art__title"><?php the_title(); ?></h1>
        <?php if ( has_excerpt() ) : ?><p class="xqb-art__dek"><?php echo esc_html( get_the_excerpt() ); ?></p><?php endif; ?>
        <span class="xqb-byline"><span class="xqb-byline__av" aria-hidden="true">x</span>By the xstatiq team</span>
    </header>
    <?php if ( has_post_thumbnail() ) : ?>
    <div class="xqb-hero"><?php echo xq_image( get_post(), 'full', 'xqb-img' ); ?></div>
    <?php endif; ?>
    <div class="xqb-body">
        <article <?php post_class( 'xq-content' ); ?>>
            <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered post content ?>
            <p class="xqb-disclaimer">For informational purposes only — not betting advice. 21+ · Bet responsibly · 1-800-GAMBLER.</p>
        </article>
        <?php if ( count( $toc ) >= 3 ) : ?>
        <aside class="xq-toc" aria-label="On this page"><span>On this page</span>
            <?php foreach ( $toc as $t ) : ?><a href="#<?php echo esc_attr( $t['id'] ); ?>"><?php echo esc_html( $t['label'] ); ?></a><?php endforeach; ?>
        </aside>
        <?php endif; ?>
    </div>
    <?php $related = xq_related( get_the_ID() ); if ( $related ) : ?>
    <section class="xqb-related">
        <h2 class="xqb-related__label">Keep reading</h2>
        <div class="xqb-related__grid">
            <?php foreach ( $related as $r ) : $rc = xq_cat( $r ); ?>
            <a class="xqb-rel" href="<?php echo esc_url( get_permalink( $r ) ); ?>">
                <span class="xqb-rel__img"><?php echo xq_image( $r, 'medium', 'xqb-img' ); ?></span>
                <span class="xqb-rel__text">
                    <?php if ( $rc ) : ?><span class="xqb-cat"><?php echo esc_html( $rc->name ); ?></span><?php endif; ?>
                    <span class="xqb-rel__title"><?php echo esc_html( get_the_title( $r ) ); ?></span>
                    <span class="xqb-rel__read"><?php echo esc_html( xq_read_time( $r ) ); ?></span>
                </span>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>
<script>
(function () {
    // Highlight the section being read in the table of contents.
    const links = [...document.querySelectorAll('.xq-toc a')];
    if (!links.length || !('IntersectionObserver' in window)) return;
    const byId = Object.fromEntries(links.map(a => [decodeURIComponent(a.hash.slice(1)), a]));
    const seen = new Map();
    const io = new IntersectionObserver(entries => {
        entries.forEach(e => seen.set(e.target.id, e.boundingClientRect.top));
        const heads = [...document.querySelectorAll('.xq-content h2[id]')];
        let cur = heads[0];
        heads.forEach(h => { if (h.getBoundingClientRect().top < 120) cur = h; });
        links.forEach(a => a.classList.toggle('is-active', cur && byId[cur.id] === a));
    }, { rootMargin: '0px 0px -60% 0px', threshold: [0, 1] });
    document.querySelectorAll('.xq-content h2[id]').forEach(h => io.observe(h));
}());
</script>
<?php endwhile;
get_footer();
