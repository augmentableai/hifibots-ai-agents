<?php
/**
 * Two-column knowledge base template: navigation tree left, article right.
 *
 * Used for hierarchical knowledge-base post types when the active theme does
 * not supply its own single-{post_type}.php. A shortcode cannot produce this
 * layout — it renders inside the content column wherever it is placed — so the
 * docs layout has to come from a template.
 *
 * Theme authors override this by adding single-{post_type}.php to their theme;
 * hifibots_kb_template_include() defers to the theme automatically.
 *
 * @package HiFiBots_AI_Agents
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$hifibots_kb_post_id   = get_the_ID();
$hifibots_kb_post_type = get_post_type();
$hifibots_kb_children  = get_posts(
	array(
		'post_type'        => $hifibots_kb_post_type,
		'post_parent'      => $hifibots_kb_post_id,
		'post_status'      => 'publish',
		'orderby'          => array(
			'menu_order' => 'ASC',
			'title'      => 'ASC',
		),
		'posts_per_page'   => 200,
		'suppress_filters' => false,
	)
);
?>
<div class="hifibots-kb-layout">

	<aside class="hifibots-kb-sidebar">
		<?php
		// <details> gives a mobile-collapsible nav with zero JavaScript, and is
		// keyboard accessible for free. `open` on desktop is handled in CSS.
		?>
		<details class="hifibots-kb-nav-toggle" open>
			<summary class="hifibots-kb-nav-summary"><?php esc_html_e( 'Contents', 'hifibots-ai-agents' ); ?></summary>
			<?php
			// Shortcode output is already fully escaped inside the callback.
			echo do_shortcode( '[hifibots_kb_tree]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</details>
	</aside>

	<main class="hifibots-kb-main">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article <?php post_class( 'hifibots-kb-article' ); ?>>

				<?php
				echo do_shortcode( '[hifibots_kb_breadcrumbs]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>

				<h1 class="hifibots-kb-article-title"><?php the_title(); ?></h1>

				<?php
				// Rendered above the body in source order; CSS lifts it into a right
				// rail on wide screens and leaves it inline on narrow ones. Returns
				// nothing when the article has fewer than two headings.
				echo do_shortcode( '[hifibots_kb_toc]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>

				<div class="hifibots-kb-article-body">
					<?php the_content(); ?>
				</div>

				<?php
				if ( ! empty( $hifibots_kb_children ) ) :
					// The tree root is the report itself; deeper pages are sections.
					$hifibots_kb_index_label = wp_get_post_parent_id( $hifibots_kb_post_id )
						? __( 'In this section', 'hifibots-ai-agents' )
						: __( 'In this report', 'hifibots-ai-agents' );
					?>
					<nav class="hifibots-kb-section-index" aria-label="<?php echo esc_attr( $hifibots_kb_index_label ); ?>">
						<h2 class="hifibots-kb-section-index-title"><?php echo esc_html( $hifibots_kb_index_label ); ?></h2>
						<?php
						echo do_shortcode( '[hifibots_kb_children]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</nav>
				<?php endif; ?>

				<?php
				// Sibling paging keeps a reader moving through a section without
				// returning to the tree. Computed from siblings of the same
				// parent in menu order — get_previous_post()/get_next_post()
				// walk by date within a shared category term, which is wrong
				// for a docs tree and finds nothing when no terms are set.
				$hifibots_kb_siblings = get_posts(
					array(
						'post_type'        => $hifibots_kb_post_type,
						'post_parent'      => wp_get_post_parent_id( $hifibots_kb_post_id ),
						'post_status'      => 'publish',
						'orderby'          => array(
							'menu_order' => 'ASC',
							'title'      => 'ASC',
						),
						'posts_per_page'   => 200,
						'suppress_filters' => false,
					)
				);
				$hifibots_kb_prev = null;
				$hifibots_kb_next = null;
				foreach ( $hifibots_kb_siblings as $hifibots_kb_i => $hifibots_kb_sib ) {
					if ( (int) $hifibots_kb_sib->ID === (int) $hifibots_kb_post_id ) {
						$hifibots_kb_prev = $hifibots_kb_i > 0 ? $hifibots_kb_siblings[ $hifibots_kb_i - 1 ] : null;
						$hifibots_kb_next = isset( $hifibots_kb_siblings[ $hifibots_kb_i + 1 ] ) ? $hifibots_kb_siblings[ $hifibots_kb_i + 1 ] : null;
						break;
					}
				}
				if ( $hifibots_kb_prev || $hifibots_kb_next ) :
					?>
					<nav class="hifibots-kb-pager" aria-label="<?php esc_attr_e( 'Article navigation', 'hifibots-ai-agents' ); ?>">
						<?php if ( $hifibots_kb_prev ) : ?>
							<a class="hifibots-kb-pager-link is-prev" href="<?php echo esc_url( get_permalink( $hifibots_kb_prev ) ); ?>">
								<span class="hifibots-kb-pager-label"><?php esc_html_e( 'Previous', 'hifibots-ai-agents' ); ?></span>
								<span class="hifibots-kb-pager-title"><?php echo esc_html( get_the_title( $hifibots_kb_prev ) ); ?></span>
							</a>
						<?php endif; ?>
						<?php if ( $hifibots_kb_next ) : ?>
							<a class="hifibots-kb-pager-link is-next" href="<?php echo esc_url( get_permalink( $hifibots_kb_next ) ); ?>">
								<span class="hifibots-kb-pager-label"><?php esc_html_e( 'Next', 'hifibots-ai-agents' ); ?></span>
								<span class="hifibots-kb-pager-title"><?php echo esc_html( get_the_title( $hifibots_kb_next ) ); ?></span>
							</a>
						<?php endif; ?>
					</nav>
				<?php endif; ?>

			</article>
			<?php
		endwhile;
		?>
	</main>

</div>
<?php
get_footer();
