<?php
/**
 * Product type column builder on the term add and edit screens.
 *
 * Replaces the ACF "Choose Attributes" UI with a React app
 * (src/admin/type-columns). On save, the attribute list is written back to
 * ACF "Choose Attributes", which decides which attributes the type has.
 * Display settings go to the `mbc_columns` and `mbc_title_label` term meta.
 * See includes/columns.php.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hide the ACF "Choose Attributes" field on product type screens. The column
 * builder shows and saves it instead.
 *
 * @param array|false $field ACF field.
 * @return array|false Field, or false to hide it.
 */
function mbc_hide_choose_attributes_field( $field ) {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
		return $field;
	}

	$screen = get_current_screen();
	if ( $screen && 'product-type' === $screen->taxonomy ) {
		return false;
	}

	return $field;
}
add_filter( 'acf/prepare_field/name=choose_attributes', 'mbc_hide_choose_attributes_field' );

/**
 * Drop the heading of ACF field groups on product type screens whose only
 * field is "Choose Attributes", which the column builder replaces.
 * Otherwise an empty "Product Options" heading is left behind.
 *
 * @param array[] $groups ACF field groups.
 * @return array[] Field groups.
 */
function mbc_hide_empty_attributes_group( $groups ) {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) || ! function_exists( 'acf_get_fields' ) ) {
		return $groups;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'product-type' !== $screen->taxonomy ) {
		return $groups;
	}

	foreach ( $groups as $i => $group ) {
		if ( empty( $group['key'] ) ) {
			continue;
		}
		$names = wp_list_pluck( (array) acf_get_fields( $group['key'] ), 'name' );
		if ( array( 'choose_attributes' ) === array_values( $names ) ) {
			$groups[ $i ]['style'] = 'seamless';
		}
	}

	return $groups;
}
add_filter( 'acf/load_field_groups', 'mbc_hide_empty_attributes_group', 30 );

/**
 * Get the boot data for the column builder.
 *
 * @param int $term_id Product type term ID, 0 on the add screen.
 * @return array Boot data.
 */
function mbc_get_type_columns_data( $term_id ) {
	$attributes = array();
	$posts      = get_posts(
		array(
			'post_type'      => 'product-attribute',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	foreach ( $posts as $post ) {
		$column       = mbc_build_column( array( 'id' => $post->ID ) );
		$attributes[] = array(
			'id'              => $post->ID,
			'title'           => html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5 ),
			'format'          => $column['format'],
			'data_type'       => $column['data_type'],
			'managed'         => $column['managed'],
			'footnote_marker' => $column['footnote_marker'],
		);
	}

	$columns = array();
	$saved   = $term_id ? get_term_meta( $term_id, 'mbc_columns', true ) : array();
	foreach ( $term_id ? mbc_get_type_columns( $term_id ) : array() as $column ) {
		$label     = '';
		$has_label = false;
		foreach ( (array) $saved as $setting ) {
			if ( isset( $setting['id'] ) && absint( $setting['id'] ) === $column['id'] ) {
				$label     = isset( $setting['label'] ) ? (string) $setting['label'] : '';
				$has_label = true;
				break;
			}
		}

		$columns[] = array(
			'id'      => $column['id'],
			// The override only; an empty heading falls back to the attribute name.
			'label'   => $has_label ? $label : '',
			'visible' => $column['visible'],
			'phone'   => $column['phone'],
		);
	}

	return array(
		'termId'           => $term_id,
		'attributes'       => $attributes,
		'columns'          => $columns,
		'titleLabel'       => $term_id ? (string) get_term_meta( $term_id, 'mbc_title_label', true ) : '',
		'newAttributeUrl'  => current_user_can( 'edit_posts' ) ? admin_url( 'post-new.php?post_type=product-attribute' ) : '',
		'typesUrl'         => admin_url( 'edit-tags.php?taxonomy=product-type&post_type=product' ),
		'defaultTitleText' => __( 'Term', 'mbc-product-table' ),
	);
}

/**
 * Output the column builder mount point on the add screen.
 */
function mbc_render_type_columns_add_field() {
	wp_nonce_field( 'mbc_type_columns', 'mbc_type_columns_nonce' );
	?>
	<div class="form-field mbc-type-columns-field">
		<div id="mbc-type-columns-app">
			<p><?php esc_html_e( 'Loading table columns…', 'mbc-product-table' ); ?></p>
		</div>
	</div>
	<?php
}
add_action( 'product-type_add_form_fields', 'mbc_render_type_columns_add_field', 5 );

/**
 * Output the column builder mount point on the edit screen.
 */
function mbc_render_type_columns_edit_field() {
	?>
	<tr class="form-field mbc-type-columns-field">
		<th scope="row"><?php esc_html_e( 'Table columns', 'mbc-product-table' ); ?></th>
		<td>
			<?php wp_nonce_field( 'mbc_type_columns', 'mbc_type_columns_nonce' ); ?>
			<div id="mbc-type-columns-app">
				<p><?php esc_html_e( 'Loading table columns…', 'mbc-product-table' ); ?></p>
			</div>
		</td>
	</tr>
	<?php
}
add_action( 'product-type_edit_form_fields', 'mbc_render_type_columns_edit_field', 5 );

/**
 * Save the column builder.
 *
 * @param int $term_id Product type term ID.
 */
function mbc_save_type_columns( $term_id ) {
	if ( ! isset( $_POST['mbc_type_columns_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['mbc_type_columns_nonce'] ), 'mbc_type_columns' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}

	// The app posts this marker once loaded, so a failed load doesn't clear the columns.
	if ( empty( $_POST['mbc_columns_loaded'] ) ) {
		return;
	}

	$posted  = isset( $_POST['mbc_columns'] ) && is_array( $_POST['mbc_columns'] ) ? wp_unslash( $_POST['mbc_columns'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by mbc_sanitize_column_settings().
	$columns = array();
	foreach ( mbc_sanitize_column_settings( array_values( $posted ) ) as $column ) {
		if ( 'product-attribute' === get_post_type( $column['id'] ) ) {
			$columns[] = $column;
		}
	}

	// Which attributes the type has: ACF "Choose Attributes".
	if ( function_exists( 'update_field' ) ) {
		$field = function_exists( 'acf_get_field' ) ? acf_get_field( 'choose_attributes' ) : null;
		update_field( $field ? $field['key'] : 'choose_attributes', wp_list_pluck( $columns, 'id' ), 'product-type_' . $term_id );
	}

	// How they display.
	update_term_meta( $term_id, 'mbc_columns', $columns );

	$title_label = isset( $_POST['mbc_title_label'] ) ? sanitize_text_field( wp_unslash( $_POST['mbc_title_label'] ) ) : '';
	if ( '' === $title_label ) {
		delete_term_meta( $term_id, 'mbc_title_label' );
	} else {
		update_term_meta( $term_id, 'mbc_title_label', $title_label );
	}

	mbc_clear_type_columns_cache();
}
add_action( 'created_product-type', 'mbc_save_type_columns' );
add_action( 'edited_product-type', 'mbc_save_type_columns' );
