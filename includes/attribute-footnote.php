<?php
/**
 * Footnote text field for product attributes.
 *
 * The footnote marker is an ACF field on the attribute. The footnote text
 * lives in post meta (`mbc_footnote_text`) so it is defined in code rather
 * than in an ACF field group stored in the database.
 *
 * @package MBC_Rate_Management
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML allowed in footnote text.
 *
 * @return array Allowed tags for wp_kses().
 */
function mbc_footnote_allowed_html() {
	return array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'br'     => array(),
		'em'     => array(),
		'strong' => array(),
	);
}

/**
 * Prepare footnote text for output.
 *
 * Escapes to the allowed HTML, then runs shortcodes, so a theme's shortcodes
 * (e.g. a current date) work in footnotes. Shortcode output is the theme's
 * own markup and is not escaped again.
 *
 * @param string $text Footnote text.
 * @return string HTML.
 */
function mbc_footnote_html( $text ) {
	$html = wp_kses( (string) $text, mbc_footnote_allowed_html() );

	/**
	 * Filter footnote HTML before it is output by the blocks.
	 *
	 * @param string $html Escaped footnote HTML, shortcodes already run.
	 * @param string $text Footnote text as stored.
	 */
	return apply_filters( 'mbc_footnote_html', do_shortcode( $html ), $text );
}

/**
 * Get an attribute's footnote text.
 *
 * @param int $attr_id Product attribute post ID.
 * @return string Footnote text, may contain limited HTML.
 */
function mbc_get_attribute_footnote_text( $attr_id ) {
	return trim( (string) get_post_meta( absint( $attr_id ), 'mbc_footnote_text', true ) );
}

/**
 * Add the footnote text meta box to the product attribute edit screen.
 */
function mbc_add_footnote_meta_box() {
	add_meta_box(
		'mbc_footnote_text',
		__( 'Footnote text', 'mbc-rate-management' ),
		'mbc_render_footnote_meta_box',
		'product-attribute',
		'normal',
		'default'
	);
}
add_action( 'add_meta_boxes_product-attribute', 'mbc_add_footnote_meta_box' );

/**
 * Render the footnote text meta box.
 *
 * @param WP_Post $post Product attribute post.
 */
function mbc_render_footnote_meta_box( $post ) {
	wp_nonce_field( 'mbc_footnote_text', 'mbc_footnote_text_nonce' );
	?>
	<p>
		<label for="mbc-footnote-text" class="screen-reader-text"><?php esc_html_e( 'Footnote text', 'mbc-rate-management' ); ?></label>
		<textarea id="mbc-footnote-text" name="mbc_footnote_text" rows="3" class="widefat" aria-describedby="mbc-footnote-text-help"><?php echo esc_textarea( mbc_get_attribute_footnote_text( $post->ID ) ); ?></textarea>
	</p>
	<p id="mbc-footnote-text-help" class="description">
		<?php esc_html_e( 'Shown under product tables, next to this attribute\'s footnote marker. Needs a footnote marker to appear. Links, bold and italics are allowed.', 'mbc-rate-management' ); ?>
	</p>
	<?php
}

/**
 * Save the footnote text.
 *
 * @param int $post_id Product attribute post ID.
 */
function mbc_save_footnote_text( $post_id ) {
	if ( ! isset( $_POST['mbc_footnote_text_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['mbc_footnote_text_nonce'] ), 'mbc_footnote_text' ) ) {
		return;
	}

	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$text = isset( $_POST['mbc_footnote_text'] ) ? trim( wp_kses( wp_unslash( $_POST['mbc_footnote_text'] ), mbc_footnote_allowed_html() ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by wp_kses().

	if ( '' === $text ) {
		delete_post_meta( $post_id, 'mbc_footnote_text' );
	} else {
		update_post_meta( $post_id, 'mbc_footnote_text', $text );
	}

	mbc_clear_type_columns_cache();
}
add_action( 'save_post_product-attribute', 'mbc_save_footnote_text' );
