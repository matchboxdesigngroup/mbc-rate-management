<?php
/**
 * Print what visitors see in every rates block, as plain text.
 *
 * Run from the site root, before and after moving a site's rates to this
 * plugin, and diff the two files:
 *
 *     wp eval-file wp-content/plugins/mbc-rate-management/bin/rates-snapshot.php > rates-before.txt
 *     # ... migrate and swap blocks ...
 *     wp eval-file wp-content/plugins/mbc-rate-management/bin/rates-snapshot.php > rates-after.txt
 *     diff -u rates-before.txt rates-after.txt
 *
 * The markup changes completely in that move, so the output keeps only what
 * matters to a visitor: values and their order, row and column labels,
 * footnotes, and link text and targets. With no arguments it finds every post
 * and synced pattern with a rates block (the site's old blocks listed in
 * RATE_BLOCKS, or this plugin's), plus posts that embed such a pattern. Pass
 * post IDs to snapshot only those:
 *
 *     wp eval-file wp-content/plugins/mbc-rate-management/bin/rates-snapshot.php 60 43
 *
 * It only reads. See docs/rising-bank-release.md.
 *
 * @package MBC_Rate_Management
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) ) {
	exit;
}

/**
 * Snapshot the rates pages as text.
 */
class MBC_Rates_Snapshot {

	/**
	 * Blocks that show rates: Rising Bank's old theme blocks and this plugin's.
	 */
	const RATE_BLOCKS = array(
		'kindling/rates-table',
		'kindling/rate-accordion',
		'matchbox/product-table',
		'matchbox/product-card',
		'matchbox/rates-slider',
	);

	/**
	 * Classes whose content is not compared: screen-reader-only text and the
	 * product table's card list, which repeats the table for narrow screens.
	 */
	const SKIP_CLASSES = array(
		'mbc-pt__cards',
		'mbc-pt__sr-only',
		'screen-reader-text',
		'sr-only',
		'visually-hidden',
	);

	/**
	 * Elements that start a new line of output.
	 */
	const BLOCK_TAGS = array(
		'address', 'article', 'aside', 'blockquote', 'caption', 'dd', 'details', 'div', 'dl', 'dt',
		'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
		'header', 'hr', 'li', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'summary', 'table',
		'tbody', 'tfoot', 'thead', 'ul',
	);

	/**
	 * Elements never shown.
	 */
	const SKIP_TAGS = array( 'script', 'style', 'noscript', 'template', 'input', 'select', 'textarea', 'svg' );

	/**
	 * Lines of the post being rendered.
	 *
	 * @var string[]
	 */
	private $lines = array();

	/**
	 * Text of the line being built.
	 *
	 * @var string
	 */
	private $buffer = '';

	/**
	 * Print the rendered rates content of each page, pattern or post as text.
	 *
	 * With no IDs, finds every post (any type except revisions, any status but
	 * trash) whose content has a rates block, and every post that embeds one
	 * of those as a synced pattern. Run it before and after the migration and
	 * diff the two files.
	 *
	 * @param array $args       Post IDs.
	 * @param array $assoc_args Unused.
	 */
	public function __invoke( $args, $assoc_args ) {
		$ids = $args ? array_map( 'absint', $args ) : $this->find_posts();

		if ( ! $ids ) {
			WP_CLI::warning( 'No posts with rates blocks found.' );
			return;
		}

		WP_CLI::line( '# Rates snapshot of ' . home_url( '/' ) );

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				WP_CLI::line( '' );
				WP_CLI::line( '== ' . $id . ' (not found)' );
				continue;
			}
			WP_CLI::line( '' );
			foreach ( $this->snapshot_post( $post ) as $line ) {
				WP_CLI::line( $line );
			}
		}
	}

	/**
	 * Posts with a rates block, directly or through a synced pattern.
	 *
	 * @return int[] Post IDs, ascending.
	 */
	private function find_posts() {
		global $wpdb;

		$like = array();
		foreach ( self::RATE_BLOCKS as $name ) {
			$like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( '<!-- wp:' . $name . ' ' ) . '%' );
			$like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( '<!-- wp:' . $name . '/-->' ) . '%' );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Each clause is prepared above.
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( " . implode( ' OR ', $like ) . ' )' ) );

		// Posts that embed a synced pattern holding a rates block. One level is enough here.
		$patterns = array_filter(
			$ids,
			function ( $id ) {
				return 'wp_block' === get_post_type( $id );
			}
		);
		foreach ( $patterns as $pattern_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off CLI report.
			$embedding = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_content REGEXP %s",
					'<!-- wp:block \\{[^}]*"ref":' . (int) $pattern_id . '[,}]'
				)
			);
			$ids = array_merge( $ids, array_map( 'intval', $embedding ) );
		}

		$ids = array_unique( $ids );
		sort( $ids );
		return $ids;
	}

	/**
	 * Header and text lines for one post.
	 *
	 * @param WP_Post $post Post.
	 * @return string[]
	 */
	private function snapshot_post( $post ) {
		$out   = array();
		$out[] = sprintf( '== %d "%s" (%s, %s) %s', $post->ID, $post->post_title, $post->post_type, $post->post_status, wp_make_link_relative( get_permalink( $post ) ) );

		$counts = $this->count_blocks( parse_blocks( $post->post_content ) );
		$found  = array();
		foreach ( $counts as $name => $count ) {
			$found[] = $name . ' x' . $count;
		}
		$out[] = 'blocks: ' . ( $found ? implode( ', ', $found ) : 'none' );

		return array_merge( $out, $this->text_lines( $this->render( $post ) ) );
	}

	/**
	 * Count rates blocks and synced patterns, nested ones included.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $counts Running counts.
	 * @return array Name => count, sorted by name.
	 */
	private function count_blocks( $blocks, $counts = array() ) {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'];
			if ( in_array( $name, self::RATE_BLOCKS, true ) ) {
				$counts[ $name ] = isset( $counts[ $name ] ) ? $counts[ $name ] + 1 : 1;
			} elseif ( 'core/block' === $name && ! empty( $block['attrs']['ref'] ) ) {
				$key            = 'pattern ' . (int) $block['attrs']['ref'];
				$counts[ $key ] = isset( $counts[ $key ] ) ? $counts[ $key ] + 1 : 1;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$counts = $this->count_blocks( $block['innerBlocks'], $counts );
			}
		}
		ksort( $counts );
		return $counts;
	}

	/**
	 * Render a post's content as on the front end.
	 *
	 * @param WP_Post $post Post.
	 * @return string HTML.
	 */
	private function render( $post ) {
		global $wp_query;

		$previous_post       = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$previous_query_post = $wp_query->post;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rendering as the post's own page.
		$GLOBALS['post'] = $post;
		setup_postdata( $post );
		$wp_query->post              = $post;
		$wp_query->queried_object    = $post;
		$wp_query->queried_object_id = $post->ID;

		$html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		// Blocks that run their own loop call wp_reset_postdata(), which resets to $wp_query->post.
		$wp_query->post = $post;
		wp_reset_postdata();
		$wp_query->post = $previous_query_post;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring.
		$GLOBALS['post'] = $previous_post;

		return $html;
	}

	/**
	 * Visible text of rendered HTML, one line per block-level element.
	 *
	 * Table rows print as one line with cells joined by " | ". Links print
	 * their text followed by <href> (in-page #links excepted), and [new tab] when they open one.
	 * Rows hidden as incomplete by the plugin are prefixed with "(hidden)".
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public function text_lines( $html ) {
		$this->lines  = array();
		$this->buffer = '';

		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><div id="rb-snapshot-root">' . $html . '</div>', LIBXML_HTML_NODEFDTD | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$root = $dom->getElementById( 'rb-snapshot-root' );
		if ( $root ) {
			$this->walk( $root );
		}
		$this->flush();

		return $this->lines;
	}

	/**
	 * Add a node's text to the output.
	 *
	 * @param DOMNode $node Node.
	 */
	private function walk( DOMNode $node ) {
		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType ) {
				$this->buffer .= $child->nodeValue;
				continue;
			}
			if ( XML_ELEMENT_NODE !== $child->nodeType || $this->is_hidden( $child ) ) {
				continue;
			}

			$tag = strtolower( $child->nodeName );

			if ( 'tr' === $tag ) {
				$this->flush();
				$cells = array();
				foreach ( $child->childNodes as $cell ) {
					if ( XML_ELEMENT_NODE === $cell->nodeType && in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) && ! $this->is_hidden( $cell ) ) {
						$cells[] = $this->inline_text( $cell );
					}
				}
				$this->add_line( ( $this->has_class( $child, 'mbc-pt__hidden-row' ) ? '(hidden) ' : '' ) . implode( ' | ', $cells ) );
				continue;
			}

			if ( 'a' === $tag ) {
				$this->buffer .= ' ' . $this->inline_text( $child ) . ' ';
				continue;
			}

			if ( 'br' === $tag ) {
				$this->buffer .= ' ';
				continue;
			}

			$is_block = in_array( $tag, self::BLOCK_TAGS, true );
			if ( $is_block ) {
				$this->flush();
			}
			if ( $is_block && $this->has_class( $child, 'mbc-pt__hidden-row' ) ) {
				$this->buffer .= '(hidden) ';
			}
			$this->walk( $child );
			if ( $is_block ) {
				$this->flush();
			}
		}
	}

	/**
	 * Visible text of an element on one line, links included.
	 *
	 * @param DOMNode $node Element.
	 * @return string
	 */
	private function inline_text( DOMNode $node ) {
		$text = '';
		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType ) {
				$text .= $child->nodeValue;
			} elseif ( XML_ELEMENT_NODE === $child->nodeType && ! $this->is_hidden( $child ) ) {
				$text .= in_array( strtolower( $child->nodeName ), array( 'br', 'td', 'th', 'dd', 'dt', 'li', 'p', 'div' ), true ) ? ' ' : '';
				$text .= $this->inline_text( $child );
			}
		}

		$text = $this->normalize( $text );

		if ( 'a' === strtolower( $node->nodeName ) ) {
			$href   = trim( (string) $node->getAttribute( 'href' ) );
			$target = trim( (string) $node->getAttribute( 'target' ) );
			// In-page links (footnote markers) say nothing about the content.
			if ( '' !== $href && '#' !== $href[0] ) {
				$text .= ' <' . $href . '>';
			}
			if ( '' !== $target && '_self' !== $target ) {
				$text .= ' [new tab]';
			}
		}

		return trim( $text );
	}

	/**
	 * Whether an element is hidden from everyone, or not compared.
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function is_hidden( DOMElement $el ) {
		if ( in_array( strtolower( $el->nodeName ), self::SKIP_TAGS, true ) ) {
			return true;
		}
		if ( $el->hasAttribute( 'hidden' ) || 'true' === $el->getAttribute( 'aria-hidden' ) ) {
			return true;
		}
		if ( preg_match( '/display\s*:\s*none/i', (string) $el->getAttribute( 'style' ) ) ) {
			return true;
		}
		foreach ( self::SKIP_CLASSES as $class ) {
			if ( $this->has_class( $el, $class ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an element has a class.
	 *
	 * @param DOMElement $el    Element.
	 * @param string     $class Class name.
	 * @return bool
	 */
	private function has_class( DOMElement $el, $class ) {
		$classes = preg_split( '/\s+/', trim( (string) $el->getAttribute( 'class' ) ) );
		return in_array( $class, $classes, true );
	}

	/**
	 * Collapse whitespace, including non-breaking spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function normalize( $text ) {
		$text = str_replace( "\xC2\xA0", ' ', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * End the current line.
	 */
	private function flush() {
		$this->add_line( $this->buffer );
		$this->buffer = '';
	}

	/**
	 * Add a line unless it is empty. A trailing colon is dropped, so
	 * "Rate:" and "Rate" compare equal.
	 *
	 * @param string $line Line.
	 */
	private function add_line( $line ) {
		$line = rtrim( $this->normalize( $line ), ':' );
		$line = rtrim( $line );
		if ( '' !== $line && '(hidden)' !== $line ) {
			$this->lines[] = $line;
		}
	}
}

// `wp eval-file` passes positional arguments as $args.
( new MBC_Rates_Snapshot() )( isset( $args ) ? (array) $args : array(), array() );
