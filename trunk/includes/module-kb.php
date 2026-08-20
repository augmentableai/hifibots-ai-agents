<?php
/**
 * Knowledge Base module — renders a navigable tree for hierarchical content.
 *
 * WHY THIS EXISTS
 * A knowledge base mirrored into WordPress arrives as hierarchical posts
 * (parent/child via post_parent). WordPress stores that relationship but no
 * default theme renders it, so a nested KB looks like a flat pile of posts.
 * This module supplies the missing view: a sidebar tree, breadcrumbs, and a
 * child index, driven entirely by core WordPress hierarchy — no custom tables,
 * no external service, and no dependency on how the content got here.
 *
 * Works with ANY hierarchical post type (a KB CPT, or built-in `page`).
 *
 * Shortcodes:
 *   [hifibots_kb_tree]        sidebar tree of the current branch
 *   [hifibots_kb_breadcrumbs] ancestor trail
 *   [hifibots_kb_children]    index of the current post's children
 *
 * REVIEW COMPLIANCE (WordPress.org plugin review, rounds 1-4):
 *  - Every function, option and shortcode carries the plugin-distinct
 *    `hifibots_` prefix (>=4 chars, not wp_/__/_). Reviewers flagged
 *    unprefixed names twice; the shortcode tags match the existing
 *    [hifibots_chat] convention.
 *  - Shortcode callbacks RETURN markup, so every interpolated value is escaped
 *    at the point of output (esc_html/esc_url/esc_attr) — round 1 flagged a
 *    callback returning an unescaped attribute.
 *  - All shortcode attributes are sanitized before use.
 *  - No option or transient is written by this module, and it makes no external
 *    HTTP requests, so it raises no "phoning home" or unprefixed-option concern.
 *
 * @package HiFiBots_AI_Agents
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve the post type a KB shortcode should operate on.
 *
 * Falls back to the current post's own type so the shortcodes work unconfigured
 * inside a KB entry, which is where they are almost always placed.
 *
 * @param string $requested Post type from the shortcode attribute, may be empty.
 * @return string Sanitized post type key, or '' when none can be resolved.
 */
function hifibots_kb_resolve_post_type( $requested = '' ) {
	$requested = sanitize_key( $requested );
	if ( $requested && post_type_exists( $requested ) ) {
		return $requested;
	}

	$current = get_post_type();
	return $current ? sanitize_key( $current ) : '';
}

/**
 * The root ancestor of a post, i.e. the top of its branch.
 *
 * @param int $post_id Post to walk up from.
 * @return int Root post id (the post itself when it has no ancestors).
 */
function hifibots_kb_root_ancestor( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return 0;
	}

	$ancestors = get_post_ancestors( $post_id );
	if ( empty( $ancestors ) ) {
		return $post_id;
	}

	// get_post_ancestors() returns nearest-first, so the last entry is the root.
	return absint( end( $ancestors ) );
}

/**
 * Render one level of the tree, recursing into children.
 *
 * Children are fetched per parent rather than by loading the whole branch and
 * grouping in PHP: get_children() is cached by WordPress, and a KB level is
 * small, so this keeps the code readable without a meaningful query cost.
 *
 * @param int    $parent_id  Parent post id whose children to render.
 * @param string $post_type  Post type to query.
 * @param int    $current_id The post being viewed, for highlighting.
 * @param array  $trail      Ancestor ids of the current post, for open branches.
 * @param int    $depth      Current recursion depth.
 * @param int    $max_depth  Depth limit; 0 means unlimited.
 * @return string Escaped HTML list, or '' when this branch has no children.
 */
function hifibots_kb_render_branch( $parent_id, $post_type, $current_id, $trail, $depth = 0, $max_depth = 0 ) {
	if ( $max_depth > 0 && $depth >= $max_depth ) {
		return '';
	}

	$children = get_posts(
		array(
			'post_type'        => $post_type,
			'post_parent'      => absint( $parent_id ),
			'post_status'      => 'publish',
			'orderby'          => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'posts_per_page'   => 200,
			'suppress_filters' => false,
		)
	);

	if ( empty( $children ) ) {
		return '';
	}

	$html = '<ul class="hifibots-kb-tree-list">';
	foreach ( $children as $child ) {
		$is_current  = ( (int) $child->ID === (int) $current_id );
		$in_trail    = in_array( (int) $child->ID, $trail, true );
		$item_class  = 'hifibots-kb-tree-item';
		$item_class .= $is_current ? ' is-current' : '';
		$item_class .= $in_trail ? ' is-open' : '';

		$html .= '<li class="' . esc_attr( $item_class ) . '">';
		$html .= '<a class="hifibots-kb-tree-link" href="' . esc_url( get_permalink( $child ) ) . '"';
		$html .= $is_current ? ' aria-current="page"' : '';
		$html .= '>' . esc_html( get_the_title( $child ) ) . '</a>';
		$html .= hifibots_kb_render_branch( $child->ID, $post_type, $current_id, $trail, $depth + 1, $max_depth );
		$html .= '</li>';
	}
	$html .= '</ul>';

	return $html;
}

/**
 * [hifibots_kb_tree] — sidebar navigation for the current branch.
 *
 * Attributes:
 *   post_type  Post type to render (default: the current post's type).
 *   root       Post id to treat as the branch root (default: current root).
 *   max_depth  Levels to render; 0 = unlimited (default 0).
 *   title      Optional heading rendered above the tree.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function hifibots_kb_tree_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'post_type' => '',
			'root'      => '',
			'max_depth' => 0,
			'title'     => '',
		),
		$atts,
		'hifibots_kb_tree'
	);

	$post_type = hifibots_kb_resolve_post_type( $atts['post_type'] );
	if ( ! $post_type || ! is_post_type_hierarchical( $post_type ) ) {
		// Rendering nothing is deliberate: a flat post type has no tree to show,
		// and an error message on a public page would be worse than silence.
		return '';
	}

	$current_id = absint( get_the_ID() );
	$root_id    = absint( $atts['root'] );
	if ( ! $root_id ) {
		$root_id = hifibots_kb_root_ancestor( $current_id );
	}
	if ( ! $root_id ) {
		return '';
	}

	$trail     = array_map( 'absint', get_post_ancestors( $current_id ) );
	$max_depth = absint( $atts['max_depth'] );

	$branch = hifibots_kb_render_branch( $root_id, $post_type, $current_id, $trail, 0, $max_depth );

	$html = '<nav class="hifibots-kb-tree" aria-label="' . esc_attr__( 'Knowledge base', 'hifibots-ai-agents' ) . '">';

	if ( '' !== trim( (string) $atts['title'] ) ) {
		$html .= '<h2 class="hifibots-kb-tree-title">' . esc_html( $atts['title'] ) . '</h2>';
	}

	// The root itself is a real entry, not just a container, so it is listed
	// above its children rather than being implied by the heading.
	$root_class = ( (int) $root_id === (int) $current_id ) ? ' is-current' : '';
	$html      .= '<ul class="hifibots-kb-tree-list hifibots-kb-tree-root">';
	$html      .= '<li class="hifibots-kb-tree-item' . esc_attr( $root_class ) . '">';
	$html      .= '<a class="hifibots-kb-tree-link" href="' . esc_url( get_permalink( $root_id ) ) . '">';
	$html      .= esc_html( get_the_title( $root_id ) ) . '</a>';
	$html      .= $branch;
	$html      .= '</li></ul>';
	$html      .= '</nav>';

	return $html;
}

/**
 * [hifibots_kb_breadcrumbs] — ancestor trail for the current post.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function hifibots_kb_breadcrumbs_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'separator' => '/',
		),
		$atts,
		'hifibots_kb_breadcrumbs'
	);

	$current_id = absint( get_the_ID() );
	if ( ! $current_id ) {
		return '';
	}

	$ancestors = get_post_ancestors( $current_id );
	if ( empty( $ancestors ) ) {
		return '';
	}

	$separator = ' ' . esc_html( $atts['separator'] ) . ' ';
	$crumbs    = array();

	// Ancestors come back nearest-first; a trail reads root-first.
	foreach ( array_reverse( $ancestors ) as $ancestor_id ) {
		$crumbs[] = '<a class="hifibots-kb-crumb" href="' . esc_url( get_permalink( $ancestor_id ) ) . '">'
			. esc_html( get_the_title( $ancestor_id ) ) . '</a>';
	}
	$crumbs[] = '<span class="hifibots-kb-crumb is-current">' . esc_html( get_the_title( $current_id ) ) . '</span>';

	return '<nav class="hifibots-kb-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'hifibots-ai-agents' ) . '">'
		. implode( $separator, $crumbs )
		. '</nav>';
}

/**
 * [hifibots_kb_children] — index of the current post's direct children.
 *
 * Useful on a section landing page, where the body text introduces the section
 * and this lists what is inside it.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function hifibots_kb_children_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'post_type' => '',
			'parent'    => '',
			'excerpt'   => 'yes',
		),
		$atts,
		'hifibots_kb_children'
	);

	$post_type = hifibots_kb_resolve_post_type( $atts['post_type'] );
	if ( ! $post_type ) {
		return '';
	}

	$parent_id = absint( $atts['parent'] );
	if ( ! $parent_id ) {
		$parent_id = absint( get_the_ID() );
	}
	if ( ! $parent_id ) {
		return '';
	}

	$children = get_posts(
		array(
			'post_type'        => $post_type,
			'post_parent'      => $parent_id,
			'post_status'      => 'publish',
			'orderby'          => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'posts_per_page'   => 200,
			'suppress_filters' => false,
		)
	);

	if ( empty( $children ) ) {
		return '';
	}

	$show_excerpt = ( 'no' !== strtolower( sanitize_text_field( $atts['excerpt'] ) ) );

	$html = '<ul class="hifibots-kb-children">';
	foreach ( $children as $child ) {
		$html .= '<li class="hifibots-kb-child">';
		$html .= '<a class="hifibots-kb-child-link" href="' . esc_url( get_permalink( $child ) ) . '">'
			. esc_html( get_the_title( $child ) ) . '</a>';

		if ( $show_excerpt ) {
			// Derived from raw content, NOT get_the_excerpt(): theme excerpt
			// filters append "read more" anchor HTML, which esc_html() would
			// then display as literal markup text.
			$excerpt = wp_trim_words(
				wp_strip_all_tags( strip_shortcodes( (string) $child->post_content ) ),
				24,
				'…'
			);
			if ( $excerpt ) {
				$html .= '<span class="hifibots-kb-child-excerpt">' . esc_html( $excerpt ) . '</span>';
			}
		}

		$html .= '</li>';
	}
	$html .= '</ul>';

	return $html;
}

/**
 * [hifibots_kb_index] — card grid of every report: all root-level KB articles.
 *
 * The single front door to the knowledge base. Each report is its own tree
 * rooted at a parentless article, so this lists those roots. Drop it on any
 * page or use post_type="..." to limit it to one KB post type; without the
 * attribute it discovers every post type the KB layout applies to (a regular
 * page cannot inherit a current KB post type the way the other shortcodes do).
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function hifibots_kb_index_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'post_type' => '',
			'excerpt'   => 'yes',
		),
		$atts,
		'hifibots_kb_index'
	);

	$requested = sanitize_key( $atts['post_type'] );
	if ( $requested && post_type_exists( $requested ) ) {
		$post_types = array( $requested );
	} else {
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'names' ) as $hifibots_kb_name ) {
			if ( hifibots_kb_is_kb_post_type( $hifibots_kb_name ) ) {
				$post_types[] = $hifibots_kb_name;
			}
		}
	}
	if ( empty( $post_types ) ) {
		return '';
	}

	$roots = get_posts(
		array(
			'post_type'        => $post_types,
			'post_parent'      => 0,
			'post_status'      => 'publish',
			'orderby'          => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'posts_per_page'   => 200,
			'suppress_filters' => false,
		)
	);
	if ( empty( $roots ) ) {
		return '';
	}

	$show_excerpt = ( 'no' !== strtolower( sanitize_text_field( $atts['excerpt'] ) ) );

	$html = '<div class="hifibots-kb-index">';
	foreach ( $roots as $root ) {
		$child_ids = get_posts(
			array(
				'post_type'        => $root->post_type,
				'post_parent'      => $root->ID,
				'post_status'      => 'publish',
				'posts_per_page'   => 200,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		$count = count( $child_ids );

		$html .= '<a class="hifibots-kb-index-card" href="' . esc_url( get_permalink( $root ) ) . '">';
		$html .= '<span class="hifibots-kb-index-title">' . esc_html( get_the_title( $root ) ) . '</span>';
		if ( $show_excerpt ) {
			$excerpt = wp_trim_words(
				wp_strip_all_tags( strip_shortcodes( (string) $root->post_content ) ),
				22,
				'…'
			);
			if ( $excerpt ) {
				$html .= '<span class="hifibots-kb-index-excerpt">' . esc_html( $excerpt ) . '</span>';
			}
		}
		$html .= '<span class="hifibots-kb-index-meta">' . esc_html(
			sprintf(
				/* translators: %s: number of top-level sections in the report. */
				_n( '%s section', '%s sections', $count, 'hifibots-ai-agents' ),
				number_format_i18n( $count )
			)
		) . '</span>';
		$html .= '</a>';
	}
	$html .= '</div>';

	return $html;
}

/**
 * [hifibots_kb_toc] — "On this page": links to the headings inside this article.
 *
 * Complements the tree, which navigates BETWEEN articles; this navigates WITHIN
 * one. Headings are read from the rendered content and given ids when they lack
 * them, so it works on any article without the author adding anchors by hand.
 *
 * Uses DOMDocument when available (ext-dom ships with almost every PHP build)
 * and degrades to rendering nothing rather than to regex parsing of HTML.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function hifibots_kb_toc_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'title'  => '',
			'levels' => 'h2,h3',
		),
		$atts,
		'hifibots_kb_toc'
	);

	if ( ! class_exists( 'DOMDocument' ) ) {
		return '';
	}

	$post = get_post();
	if ( ! $post instanceof WP_Post || '' === trim( (string) $post->post_content ) ) {
		return '';
	}

	$levels = array_filter(
		array_map(
			static function ( $level ) {
				$level = strtolower( trim( $level ) );
				return preg_match( '/^h[1-6]$/', $level ) ? $level : '';
			},
			explode( ',', (string) $atts['levels'] )
		)
	);
	if ( empty( $levels ) ) {
		$levels = array( 'h2', 'h3' );
	}

	// The TOC needs the rendered content to find headings, but running the
	// content filters re-runs shortcodes — including this one, if an author put
	// [hifibots_kb_toc] inside an article. Without this guard that recurses
	// until PHP dies. Re-entrant calls return empty, so the outermost TOC wins.
	static $rendering = false;
	if ( $rendering ) {
		return '';
	}
	$rendering = true;
	$content   = apply_filters( 'the_content', $post->post_content );
	$rendering = false;

	if ( '' === trim( (string) $content ) ) {
		return '';
	}

	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	// Content is a fragment, and mb_convert_encoding is deprecated in PHP 8.2 —
	// an XML encoding declaration is the supported way to force UTF-8 parsing.
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $content, LIBXML_NOERROR | LIBXML_NOWARNING );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	// An XPath union returns nodes in document order, which is exactly the
	// order a table of contents needs — getElementsByTagName groups by tag.
	$xpath = new DOMXPath( $dom );
	$query = '//' . implode( ' | //', $levels );
	$found = $xpath->query( $query );

	$items = array();
	if ( $found ) {
		foreach ( $found as $node ) {
			$text = trim( (string) $node->textContent );
			if ( '' === $text ) {
				continue;
			}
			$anchor = $node->getAttribute( 'id' );
			if ( '' === $anchor ) {
				$anchor = sanitize_title( $text );
			}
			$items[] = array(
				'text'   => $text,
				'anchor' => $anchor,
				'level'  => strtolower( $node->nodeName ),
			);
		}
	}

	if ( count( $items ) < 2 ) {
		// A single heading is not a table of contents.
		return '';
	}

	$html = '<nav class="hifibots-kb-toc" aria-label="' . esc_attr__( 'On this page', 'hifibots-ai-agents' ) . '">';
	$title = '' !== trim( (string) $atts['title'] ) ? $atts['title'] : __( 'On this page', 'hifibots-ai-agents' );
	$html .= '<h2 class="hifibots-kb-toc-title">' . esc_html( $title ) . '</h2>';
	$html .= '<ul class="hifibots-kb-toc-list">';
	foreach ( $items as $item ) {
		$html .= '<li class="hifibots-kb-toc-item is-' . esc_attr( $item['level'] ) . '">';
		$html .= '<a class="hifibots-kb-toc-link" href="#' . esc_attr( $item['anchor'] ) . '">'
			. esc_html( $item['text'] ) . '</a>';
		$html .= '</li>';
	}
	$html .= '</ul></nav>';

	return $html;
}

/**
 * Give content headings stable ids so the TOC can link to them.
 *
 * Runs on the_content for KB post types only, and only adds an id where the
 * author has not set one — it never rewrites existing anchors, so permalinks
 * to a heading keep working.
 *
 * @param string $content Post content.
 * @return string
 */
function hifibots_kb_add_heading_ids( $content ) {
	if ( is_admin() || ! is_singular() || ! class_exists( 'DOMDocument' ) ) {
		return $content;
	}
	if ( ! hifibots_kb_is_kb_post_type( get_post_type() ) ) {
		return $content;
	}
	if ( '' === trim( (string) $content ) || false === stripos( $content, '<h' ) ) {
		return $content;
	}

	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $content, LIBXML_NOERROR | LIBXML_NOWARNING );
	libxml_clear_errors();

	$changed = false;
	foreach ( array( 'h2', 'h3', 'h4' ) as $level ) {
		foreach ( $dom->getElementsByTagName( $level ) as $node ) {
			if ( '' !== $node->getAttribute( 'id' ) ) {
				continue;
			}
			$text = trim( (string) $node->textContent );
			if ( '' === $text ) {
				continue;
			}
			$node->setAttribute( 'id', sanitize_title( $text ) );
			$changed = true;
		}
	}

	if ( ! $changed ) {
		libxml_use_internal_errors( $previous );
		return $content;
	}

	$body = $dom->getElementsByTagName( 'body' )->item( 0 );
	$out  = '';
	if ( $body ) {
		foreach ( $body->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}
	}
	libxml_use_internal_errors( $previous );

	return '' !== trim( $out ) ? $out : $content;
}

/**
 * Whether a post type should use the plugin's knowledge-base layout.
 *
 * Deliberately narrow: a PUBLIC, HIERARCHICAL, NON-built-in post type. That
 * excludes `page` (built-in — taking over page rendering site-wide would be a
 * hostile thing for a plugin to do) and every flat type, which has no tree to
 * put in a sidebar.
 *
 * Filterable so a site can opt a type in or out without touching the plugin.
 *
 * @param string $post_type Post type key.
 * @return bool
 */
function hifibots_kb_is_kb_post_type( $post_type ) {
	$object = get_post_type_object( $post_type );
	$is_kb  = (
		$object instanceof WP_Post_Type
		&& ! empty( $object->public )
		&& ! empty( $object->hierarchical )
		&& empty( $object->_builtin )
	);

	/**
	 * Filters whether the KB layout applies to a post type.
	 *
	 * @param bool   $is_kb     Whether to use the KB template.
	 * @param string $post_type Post type key.
	 */
	return (bool) apply_filters( 'hifibots_kb_is_kb_post_type', $is_kb, $post_type );
}

/**
 * Serve the two-column KB template for eligible single views.
 *
 * The THEME WINS: if it provides single-{post_type}.php, WordPress will have
 * resolved that already and it is returned untouched. This only fills the gap
 * where a theme has no opinion, which is the normal case for a new CPT.
 *
 * @param string $template Template path resolved by WordPress.
 * @return string
 */
function hifibots_kb_template_include( $template ) {
	if ( ! is_singular() ) {
		return $template;
	}

	$post_type = get_post_type();
	if ( ! $post_type || ! hifibots_kb_is_kb_post_type( $post_type ) ) {
		return $template;
	}

	// Respect a theme-provided template for this exact post type.
	$theme_template = locate_template( array( "single-{$post_type}.php" ) );
	if ( $theme_template ) {
		return $template;
	}

	// Only fill a vacuum. The post-type test above matches on SHAPE (public +
	// hierarchical + custom), so it also matches CPTs owned by other plugins —
	// e.g. another docs plugin whose type has the same shape. If the template
	// that arrived here is anything more specific than a generic fallback, a
	// theme or an earlier plugin already claimed this page: leave it alone.
	$generic = array( 'single.php', 'singular.php', 'index.php' );
	if ( ! in_array( basename( (string) $template ), $generic, true ) ) {
		return $template;
	}

	$plugin_template = HIFIBOTS_V3_PLUGIN_DIR . 'templates/single-hifibots-kb.php';
	return file_exists( $plugin_template ) ? $plugin_template : $template;
}

/**
 * The KB stylesheet.
 *
 * Colours, fonts and link styling are INHERITED from the theme on purpose — a
 * knowledge base should look like the site it lives on, not like this plugin.
 * Only layout, spacing and structure are specified here.
 *
 * @return string
 */
function hifibots_kb_styles() {
	return '
	/* ---- tree ---- */
	.hifibots-kb-tree-list{list-style:none;margin:0;padding:0}
	.hifibots-kb-tree-list .hifibots-kb-tree-list{margin-left:.55em;padding-left:.85em;border-left:1px solid rgba(128,128,128,.22)}
	.hifibots-kb-tree-item{margin:.1em 0}
	.hifibots-kb-tree-link{display:block;text-decoration:none;padding:.32em .5em;border-radius:5px;line-height:1.35;font-size:.94em}
	.hifibots-kb-tree-link:hover{background:rgba(128,128,128,.1)}
	.hifibots-kb-tree-item.is-current>.hifibots-kb-tree-link{font-weight:600;background:rgba(128,128,128,.14)}
	.hifibots-kb-tree-root>.hifibots-kb-tree-item>.hifibots-kb-tree-link{font-weight:600}

	/* ---- hierarchical numbering ----
	   CSS counters derive 1 / 1.1 / 1.1.1 from tree position, so numbers always
	   match menu order with no content changes. Only lists BELOW the root carry
	   the counter, which keeps the report title itself unnumbered and makes
	   counters() start at the section level. */
	.hifibots-kb-tree-list .hifibots-kb-tree-list{counter-reset:hifibots-kb-sec}
	.hifibots-kb-tree-list .hifibots-kb-tree-list>.hifibots-kb-tree-item{counter-increment:hifibots-kb-sec}
	.hifibots-kb-tree-list .hifibots-kb-tree-list>.hifibots-kb-tree-item>.hifibots-kb-tree-link::before{
		content:counters(hifibots-kb-sec,".") "\2002";
		font-variant-numeric:tabular-nums;font-weight:600;font-size:.88em;opacity:.55}
	.hifibots-kb-tree-title{font-size:.75rem;text-transform:uppercase;letter-spacing:.06em;opacity:.6;margin:0 0 .6em}

	/* ---- breadcrumbs ---- */
	.hifibots-kb-breadcrumbs{font-size:.82em;opacity:.75;margin:0 0 .9em;line-height:1.6}
	.hifibots-kb-crumb.is-current{opacity:.7}

	/* ---- child index ---- */
	.hifibots-kb-children{list-style:none;margin:0;padding:0;display:grid;gap:.7em}
	.hifibots-kb-child{margin:0;padding:.75em .9em;border:1px solid rgba(128,128,128,.2);border-radius:8px}
	.hifibots-kb-child-link{font-weight:600;display:block;text-decoration:none}
	.hifibots-kb-children{counter-reset:hifibots-kb-child}
	.hifibots-kb-child{counter-increment:hifibots-kb-child}
	.hifibots-kb-child-link::before{content:counter(hifibots-kb-child) ".\2002";
		font-variant-numeric:tabular-nums;font-size:.9em;opacity:.55}
	.hifibots-kb-child-excerpt{display:block;font-size:.88em;opacity:.75;margin-top:.25em}

	/* ---- docs layout: nav | article | on-this-page ----
	   Boxed themes constrain the content column to ~700px, which cannot hold a
	   multi-column docs layout. Break out: give the layout an explicit width
	   keyed to the viewport and center it on the parent — the side margin goes
	   negative when the parent is narrower. Margin math, not transform,
	   because a transformed ancestor breaks position:sticky.
	   container-type lets the right rail key off the real layout width. */
	.hifibots-kb-layout{--hifibots-kb-w:min(78rem,100vw - 2rem);
		display:grid;grid-template-columns:minmax(0,17rem) minmax(0,1fr);gap:2.5rem;
		box-sizing:border-box;width:var(--hifibots-kb-w);
		margin:0 0 0 calc((100% - var(--hifibots-kb-w)) / 2);
		padding:2rem 1.25rem;align-items:start;container-type:inline-size}
	@media (min-width:1200px){.hifibots-kb-layout{--hifibots-kb-w:min(88rem,100vw - 2rem)}}
	.hifibots-kb-sidebar{position:sticky;top:2rem;max-height:calc(100vh - 4rem);overflow-y:auto;
		padding-right:.5rem}
	.hifibots-kb-main{min-width:0}
	.hifibots-kb-article-title{margin:0 0 1rem;line-height:1.2}
	.hifibots-kb-article-body{line-height:1.7}
	.hifibots-kb-article-body img{max-width:100%;height:auto}
	.hifibots-kb-article-body :is(h2,h3,h4){scroll-margin-top:2rem}

	/* ---- report index ---- */
	.hifibots-kb-index{display:grid;grid-template-columns:repeat(auto-fill,minmax(16rem,1fr));
		gap:1rem;margin:1rem 0}
	.hifibots-kb-index-card{display:flex;flex-direction:column;gap:.4em;padding:1.1rem 1.2rem;
		border:1px solid rgba(128,128,128,.25);border-radius:10px;text-decoration:none;
		transition:border-color .15s ease,box-shadow .15s ease}
	.hifibots-kb-index-card:hover,.hifibots-kb-index-card:focus{border-color:rgba(128,128,128,.5);
		box-shadow:0 2px 10px rgba(0,0,0,.06);text-decoration:none}
	.hifibots-kb-index-title{font-weight:700;font-size:1.05em}
	.hifibots-kb-index-excerpt{font-size:.9em;opacity:.75;line-height:1.5}
	.hifibots-kb-index-meta{margin-top:auto;font-size:.78em;font-weight:600;
		letter-spacing:.05em;text-transform:uppercase;opacity:.6}

	/* ---- on this page ---- */
	.hifibots-kb-toc{margin:0 0 1.75rem;padding:.9rem 1.1rem;font-size:.92em;
		border:1px solid rgba(128,128,128,.22);border-radius:10px}
	.hifibots-kb-toc-title{margin:0 0 .5rem;font-size:.78em;font-weight:700;
		letter-spacing:.06em;text-transform:uppercase;opacity:.65}
	.hifibots-kb-toc-list{list-style:none;margin:0;padding:0}
	.hifibots-kb-toc-item{margin:.3em 0}
	.hifibots-kb-toc-item.is-h3{padding-left:1rem}
	.hifibots-kb-toc-item.is-h4{padding-left:2rem;font-size:.94em}
	.hifibots-kb-toc-link{text-decoration:none;opacity:.85}
	.hifibots-kb-toc-link:hover,.hifibots-kb-toc-link:focus{text-decoration:underline;opacity:1}
	.hifibots-kb-article-body pre{overflow-x:auto}
	.hifibots-kb-article-body table{display:block;overflow-x:auto;max-width:100%}

	/* ---- section index + pager ---- */
	.hifibots-kb-section-index{margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid rgba(128,128,128,.2)}
	.hifibots-kb-section-index-title{font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;opacity:.6;margin:0 0 .8em}
	.hifibots-kb-pager{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:2.5rem;
		padding-top:1.5rem;border-top:1px solid rgba(128,128,128,.2)}
	.hifibots-kb-pager-link{display:block;padding:.85em 1em;border:1px solid rgba(128,128,128,.22);
		border-radius:8px;text-decoration:none}
	.hifibots-kb-pager-link:hover{border-color:rgba(128,128,128,.45)}
	.hifibots-kb-pager-link.is-next{grid-column:2;text-align:right}
	.hifibots-kb-pager-label{display:block;font-size:.72em;text-transform:uppercase;letter-spacing:.06em;opacity:.6}
	.hifibots-kb-pager-title{display:block;font-weight:600;margin-top:.15em;line-height:1.35}

	/* ---- nav disclosure: a plain container on desktop, a toggle on mobile ---- */
	.hifibots-kb-nav-summary{display:none}

	/* The right rail activates on the width of the LAYOUT, never the viewport —
	   inside a boxed theme the viewport can be wide while the layout is not,
	   and splitting a narrow column produced a one-character-per-line rail.
	   Browsers without container queries simply keep the TOC inline above the
	   body, which is the mobile presentation anyway. */
	@container (min-width:64rem){
		/* The grid must live on the ARTICLE — the element that actually contains
		   the TOC. Putting it on .hifibots-kb-main made the TOC sticky inside
		   the reading column with no column of its own, so it floated over the
		   text instead of beside it. */
		.hifibots-kb-article{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,13rem);
			column-gap:2.5rem;align-items:start}
		.hifibots-kb-article > *{grid-column:1;min-width:0}
		.hifibots-kb-article > .hifibots-kb-toc{grid-column:2;grid-row:1 / span 100;
			position:sticky;top:2rem;
			margin:0;border-width:0;border-left:1px solid rgba(128,128,128,.22);
			border-radius:0;padding:.1rem 0 .1rem 1.1rem;
			max-height:calc(100vh - 4rem);overflow-y:auto}
	}

	@media (max-width:860px){
		.hifibots-kb-layout{grid-template-columns:minmax(0,1fr);gap:1.5rem;padding:1.25rem 1rem}
		.hifibots-kb-sidebar{position:static;max-height:none;overflow:visible;padding-right:0}
		.hifibots-kb-nav-summary{display:block;cursor:pointer;font-weight:600;padding:.7em .9em;
			border:1px solid rgba(128,128,128,.25);border-radius:8px;list-style:none}
		.hifibots-kb-nav-summary::-webkit-details-marker{display:none}
		.hifibots-kb-nav-summary::after{content:"";float:right;border:solid currentColor;
			border-width:0 2px 2px 0;padding:3px;transform:rotate(45deg);margin-top:.35em;opacity:.6}
		.hifibots-kb-nav-toggle[open] .hifibots-kb-nav-summary::after{transform:rotate(-135deg);margin-top:.55em}
		.hifibots-kb-nav-toggle[open] .hifibots-kb-tree{margin-top:.75em}
		.hifibots-kb-pager{grid-template-columns:minmax(0,1fr)}
		.hifibots-kb-pager-link.is-next{grid-column:1;text-align:left}
	}
	';
}

/**
 * Enqueue KB styles only where they are actually used: on the KB template, or
 * on a page carrying one of the shortcodes. No site pays for CSS it never uses,
 * and no extra HTTP request is added (the CSS is inlined).
 */
function hifibots_kb_print_styles() {
	if ( ! is_singular() ) {
		return;
	}

	$post = get_post();
	if ( ! $post instanceof WP_Post ) {
		return;
	}

	$needed = hifibots_kb_is_kb_post_type( get_post_type( $post ) )
		|| has_shortcode( $post->post_content, 'hifibots_kb_tree' )
		|| has_shortcode( $post->post_content, 'hifibots_kb_breadcrumbs' )
		|| has_shortcode( $post->post_content, 'hifibots_kb_children' )
		|| has_shortcode( $post->post_content, 'hifibots_kb_toc' )
		|| has_shortcode( $post->post_content, 'hifibots_kb_index' );

	if ( ! $needed ) {
		return;
	}

	wp_register_style( 'hifibots-kb-inline', false, array(), HIFIBOTS_V3_VERSION );
	wp_enqueue_style( 'hifibots-kb-inline' );
	wp_add_inline_style( 'hifibots-kb-inline', hifibots_kb_styles() );
}

add_shortcode( 'hifibots_kb_tree', 'hifibots_kb_tree_shortcode' );
add_shortcode( 'hifibots_kb_breadcrumbs', 'hifibots_kb_breadcrumbs_shortcode' );
add_shortcode( 'hifibots_kb_children', 'hifibots_kb_children_shortcode' );
add_shortcode( 'hifibots_kb_toc', 'hifibots_kb_toc_shortcode' );
add_shortcode( 'hifibots_kb_index', 'hifibots_kb_index_shortcode' );
// Priority 20 runs after wpautop/shortcodes so headings exist in their final form.
add_filter( 'the_content', 'hifibots_kb_add_heading_ids', 20 );
add_action( 'wp_enqueue_scripts', 'hifibots_kb_print_styles' );
// Priority 99: let every other template_include filter answer first so the
// vacuum check above sees their choice and can defer to it.
add_filter( 'template_include', 'hifibots_kb_template_include', 99 );
