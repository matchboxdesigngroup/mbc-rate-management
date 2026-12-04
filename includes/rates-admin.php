<?php
/**
 * Rates page data, the `mbc/v1/rates` REST route and the rate change digest.
 *
 * The Rates page (admin.php?page=rates) is a React app. It reads and writes
 * managed rates only through this route, which needs `manage_rates`, so the
 * Rates Editor role (no `edit_posts`) can use it.
 *
 * @package MBC_Product_Table
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post meta key for who last changed a product's rates, and when.
 */
const MBC_RATES_LAST_CHANGED_META = '_mbc_rates_last_changed';

/**
 * Rate values must look like this, without the "%".
 */
const MBC_RATE_PATTERN = '/^\d{1,2}(\.\d{1,3})?$/';

/**
 * Post statuses shown on the Rates page.
 *
 * @return string[] Statuses.
 */
function mbc_rates_post_statuses() {
	return array( 'publish', 'future', 'draft', 'pending', 'private' );
}

/**
 * Get the rate change email settings.
 *
 * @return array { to: string, from: string, ready: bool, message: string }
 */
function mbc_get_rate_email_status() {
	$to   = trim( (string) get_option( 'mbc_to_emails', '' ) );
	$from = MBC_Product_Meta::get_instance()->get_from_email_address();

	$missing = array();
	if ( '' === $to ) {
		$missing[] = __( 'notification recipients', 'mbc-rate-management' );
	}
	if ( '' === trim( (string) $from ) ) {
		$missing[] = __( 'a From address', 'mbc-rate-management' );
	}

	$message = '';
	if ( $missing && current_user_can( 'manage_options' ) ) {
		$message = sprintf(
			/* translators: %s: missing settings, e.g. "notification recipients and a From address". */
			__( 'Rate change emails are off: add %s in Products › Settings › Email Notifications.', 'mbc-rate-management' ),
			implode( __( ' and ', 'mbc-rate-management' ), $missing )
		);
	} elseif ( $missing ) {
		$message = __( 'Rate change emails are off, so nobody is notified when rates change. Ask an administrator to set them up.', 'mbc-rate-management' );
	}

	return array(
		'to'      => $to,
		'from'    => (string) $from,
		'ready'   => ! $missing,
		'message' => $message,
	);
}

/**
 * Get the email settings URL, if the current user can change the settings.
 *
 * @return string URL, or empty.
 */
function mbc_get_rate_email_settings_url() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}

	return admin_url( 'edit.php?post_type=product&page=mbc-product-table-settings&tab=email' );
}

/**
 * Record that the current user changed a product's rates now.
 *
 * @param int $product_id Product post ID.
 */
function mbc_record_rate_change( $product_id ) {
	update_post_meta(
		$product_id,
		MBC_RATES_LAST_CHANGED_META,
		array(
			'user' => get_current_user_id(),
			'time' => time(),
		)
	);
}

/**
 * Get who last changed a product's rates, and when.
 *
 * Falls back to the post's last modified date and editor for products
 * changed before this was recorded.
 *
 * @param int $product_id Product post ID.
 * @return array { time: int, label: string } Label like "Oct 7, 2026 · username".
 */
function mbc_get_rate_last_changed( $product_id ) {
	$meta = get_post_meta( $product_id, MBC_RATES_LAST_CHANGED_META, true );

	if ( is_array( $meta ) && ! empty( $meta['time'] ) ) {
		$time    = absint( $meta['time'] );
		$user_id = isset( $meta['user'] ) ? absint( $meta['user'] ) : 0;
	} else {
		$time    = (int) get_post_modified_time( 'U', true, $product_id );
		$user_id = absint( get_post_meta( $product_id, '_edit_last', true ) );
	}

	if ( ! $time ) {
		return array(
			'time'  => 0,
			'label' => '',
		);
	}

	$dt = new DateTime( '@' . $time );
	$dt->setTimezone( new DateTimeZone( 'America/Chicago' ) );

	$user  = $user_id ? get_userdata( $user_id ) : false;
	$label = $dt->format( 'M j, Y' );
	if ( $user ) {
		$label .= ' · ' . $user->display_name;
	}

	return array(
		'time'  => $time,
		'label' => $label,
	);
}

/**
 * Get a product's rows as stored, normalized the same way as mbc_get_product_rows().
 *
 * @param int $product_id Product post ID.
 * @return array { meta: array, rows: array[] } Meta with normalized rows.
 */
function mbc_get_product_rate_meta( $product_id ) {
	$meta = get_post_meta( $product_id, 'product_attributes_data', true );
	if ( ! is_array( $meta ) ) {
		$meta = array();
	}

	$meta['rows'] = mbc_get_product_rows( $product_id );
	if ( ! $meta['rows'] ) {
		$meta['rows'] = array( array() );
	}

	return $meta;
}

/**
 * Get a scalar value from a row as a string.
 *
 * @param array $row     Row values keyed by attribute ID.
 * @param int   $attr_id Attribute ID.
 * @return string Value, empty if unset or not scalar.
 */
function mbc_get_row_text( $row, $attr_id ) {
	$value = isset( $row[ $attr_id ] ) ? $row[ $attr_id ] : '';

	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * Sort products by the number at the start of their title, then by title.
 *
 * @param WP_Post[] $products Products.
 * @return WP_Post[] Sorted products.
 */
function mbc_sort_products_by_title( $products ) {
	usort(
		$products,
		function ( $a, $b ) {
			preg_match( '/^\d+/', $a->post_title, $matches_a );
			preg_match( '/^\d+/', $b->post_title, $matches_b );

			if ( ! empty( $matches_a[0] ) && ! empty( $matches_b[0] ) && (int) $matches_a[0] !== (int) $matches_b[0] ) {
				return (int) $matches_a[0] - (int) $matches_b[0];
			}

			return strcmp( $a->post_title, $b->post_title );
		}
	);

	return $products;
}

/**
 * Get everything the Rates page shows.
 *
 * One entry per product type that has at least one managed column. Each
 * lists only that type's managed columns, its products and their rows.
 *
 * @return array[] Types.
 */
function mbc_get_rates_data() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'product-type',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}

	$statuses = get_post_statuses();
	$types    = array();

	foreach ( $terms as $term ) {
		$columns = mbc_get_type_columns( $term->term_id );
		$managed = array();
		$checked = array();

		foreach ( $columns as $column ) {
			if ( 'button' === $column['data_type'] ) {
				continue;
			}
			if ( $column['managed'] ) {
				$managed[] = array(
					'id'      => $column['id'],
					'title'   => $column['title'],
					'label'   => $column['label'],
					'format'  => $column['format'],
					'visible' => $column['visible'],
				);
			}
			// Columns whose first-row value decides whether the product shows on the site.
			if ( $column['visible'] ) {
				$checked[] = array(
					'id'    => $column['id'],
					'label' => $column['label'],
				);
			}
		}

		if ( ! $managed ) {
			continue;
		}

		// The column that tells balance tiers apart, e.g. "Minimum Balance to Earn APY".
		$tier_column = null;
		foreach ( array( '/\bbalance\b/i', '/\bminimum\b/i' ) as $pattern ) {
			foreach ( $columns as $column ) {
				if ( 'button' !== $column['data_type'] && ! $column['managed'] && preg_match( $pattern, $column['title'] ) ) {
					$tier_column = array(
						'id'    => $column['id'],
						'label' => $column['label'],
					);
					break 2;
				}
			}
		}

		$posts = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => mbc_rates_post_statuses(),
				'posts_per_page' => -1,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product-type',
						'field'    => 'term_id',
						'terms'    => $term->term_id,
					),
				),
			)
		);

		$products = array();
		foreach ( mbc_sort_products_by_title( $posts ) as $post ) {
			$meta         = mbc_get_product_rate_meta( $post->ID );
			$managed_ids  = array_keys( mbc_get_product_managed_columns( $post->ID ) );
			$rows         = array();
			$fingerprints = array();
			foreach ( $meta['rows'] as $row ) {
				$fingerprints[] = mbc_row_fingerprint( $row, $managed_ids );
				$values = array();
				foreach ( $columns as $column ) {
					if ( 'button' !== $column['data_type'] ) {
						$values[ $column['id'] ] = mbc_get_row_text( $row, $column['id'] );
					}
				}
				$rows[] = (object) $values;
			}

			$products[] = array(
				'id'           => $post->ID,
				'title'        => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5 ),
				'status'       => 'publish' === $post->post_status ? '' : ( isset( $statuses[ $post->post_status ] ) ? $statuses[ $post->post_status ] : $post->post_status ),
				'edit_url'     => current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID, 'raw' ) : '',
				'rows'         => $rows,
				'fingerprints' => $fingerprints,
				'last_changed' => mbc_get_rate_last_changed( $post->ID ),
			);
		}

		$types[] = array(
			'id'          => $term->term_id,
			'name'        => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5 ),
			'columns'     => $managed,
			'checked'     => $checked,
			'tier_column' => $tier_column,
			'products'    => $products,
		);
	}

	return $types;
}

/**
 * Validate and format a submitted rate value for storage.
 *
 * Percent values are entered without "%" and stored with it ("4.15" → "4.15%").
 * Currency values get a leading "$". An empty value clears the rate.
 *
 * @param string $value  Submitted value.
 * @param string $format Column format.
 * @return string|WP_Error Value to store, or an error.
 */
function mbc_format_rate_value( $value, $format ) {
	$value = trim( sanitize_text_field( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( 'percent' === $format ) {
		$number = trim( rtrim( $value, '%' ) );
		if ( ! preg_match( MBC_RATE_PATTERN, $number ) ) {
			return new WP_Error( 'mbc_invalid_rate', __( 'Use a number, e.g. 4.15', 'mbc-rate-management' ) );
		}
		return mbc_pad_decimals( $number ) . '%';
	}

	if ( 'currency' === $format ) {
		$number = trim( ltrim( $value, '$' ) );
		if ( ! preg_match( '/^\d{1,3}(,?\d{3})*(\.\d{1,2})?$/', $number ) ) {
			return new WP_Error( 'mbc_invalid_amount', __( 'Use an amount, e.g. 1,000', 'mbc-rate-management' ) );
		}
		return '$' . $number;
	}

	return $value;
}

/**
 * Give a rate at least two decimal places, so rates read alike ("3" → "3.00").
 *
 * @param string $number Number without its sign.
 * @return string Number.
 */
function mbc_pad_decimals( $number ) {
	$parts    = explode( '.', $number, 2 );
	$decimals = isset( $parts[1] ) ? $parts[1] : '';

	return $parts[0] . '.' . str_pad( $decimals, 2, '0' );
}

/**
 * Fingerprint of a tier's values other than its managed rates.
 *
 * Sent with each Rates page change, so a change to tier 2 isn't written to a
 * different tier that moved into its place.
 *
 * @param array $row         Row values keyed by attribute ID.
 * @param int[] $managed_ids Managed attribute IDs, left out.
 * @return string Fingerprint.
 */
function mbc_row_fingerprint( $row, $managed_ids ) {
	$values = array();
	foreach ( (array) $row as $attr_id => $value ) {
		if ( is_scalar( $value ) && ! in_array( (int) $attr_id, array_map( 'intval', $managed_ids ), true ) ) {
			$values[ (int) $attr_id ] = (string) $value;
		}
	}
	ksort( $values );

	return md5( wp_json_encode( $values ) );
}

/**
 * Get the managed columns a product's rates can be written to.
 *
 * @param int $product_id Product post ID.
 * @return array[] Columns keyed by attribute ID.
 */
function mbc_get_product_managed_columns( $product_id ) {
	$types = get_the_terms( $product_id, 'product-type' );
	if ( ! $types || is_wp_error( $types ) ) {
		return array();
	}

	$columns = array();
	foreach ( $types as $type ) {
		foreach ( mbc_get_type_columns( $type->term_id ) as $column ) {
			if ( $column['managed'] && 'button' !== $column['data_type'] ) {
				$columns[ $column['id'] ] = $column;
			}
		}
	}

	return $columns;
}

/**
 * Register the Rates REST route.
 */
function mbc_register_rates_route() {
	register_rest_route(
		'mbc/v1',
		'/rates',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'mbc_rest_get_rates',
				'permission_callback' => 'mbc_rest_rates_permission',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'mbc_rest_publish_rates',
				'permission_callback' => 'mbc_rest_rates_permission',
				'args'                => array(
					'changes' => array(
						'required' => true,
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 500,
						'items'    => array(
							'type'       => 'object',
							'properties' => array(
								'product' => array(
									'type'     => 'integer',
									'required' => true,
								),
								'row'     => array(
									'type'     => 'integer',
									'minimum'  => 0,
									'required' => true,
								),
								'attr'    => array(
									'type'     => 'integer',
									'required' => true,
								),
								'value'   => array(
									'type'     => 'string',
									'required' => true,
								),
								'was'     => array(
									'type' => 'string',
								),
								'tier'    => array(
									'type' => 'string',
								),
							),
						),
					),
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'mbc_register_rates_route' );

/**
 * Permission check for the Rates route.
 *
 * @return bool|WP_Error
 */
function mbc_rest_rates_permission() {
	if ( current_user_can( 'manage_rates' ) ) {
		return true;
	}

	return new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage rates.', 'mbc-rate-management' ), array( 'status' => rest_authorization_required_code() ) );
}

/**
 * Get the Rates page data.
 *
 * @return WP_REST_Response
 */
function mbc_rest_get_rates() {
	return rest_ensure_response(
		array(
			'types' => mbc_get_rates_data(),
			'email' => mbc_get_rate_email_status_for_client(),
		)
	);
}

/**
 * Email status without the addresses, for the browser.
 *
 * @return array { ready: bool, message: string, settings_url: string }
 */
function mbc_get_rate_email_status_for_client() {
	$status = mbc_get_rate_email_status();

	return array(
		'ready'        => $status['ready'],
		'message'      => $status['message'],
		'settings_url' => mbc_get_rate_email_settings_url(),
	);
}

/**
 * Publish rate changes and send one digest email.
 *
 * All changes are checked before any is saved. Only managed attributes of
 * the product's types can be written. A change whose `was` no longer matches
 * the stored value is refused, so two editors don't overwrite each other.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mbc_rest_publish_rates( $request ) {
	$errors   = array();
	$products = array();

	foreach ( (array) $request['changes'] as $change ) {
		$product_id = absint( $change['product'] );
		$row_index  = absint( $change['row'] );
		$attr_id    = absint( $change['attr'] );
		$fail       = function ( $message, $code = 'invalid' ) use ( &$errors, $product_id, $row_index, $attr_id ) {
			$errors[] = array(
				'product' => $product_id,
				'row'     => $row_index,
				'attr'    => $attr_id,
				'code'    => $code,
				'message' => $message,
			);
		};

		$post = get_post( $product_id );
		if ( ! $post || 'product' !== $post->post_type || ! in_array( $post->post_status, mbc_rates_post_statuses(), true ) ) {
			$fail( __( 'Product not found.', 'mbc-rate-management' ) );
			continue;
		}

		if ( ! isset( $products[ $product_id ] ) ) {
			$products[ $product_id ] = array(
				'post'    => $post,
				'columns' => mbc_get_product_managed_columns( $product_id ),
				'meta'    => mbc_get_product_rate_meta( $product_id ),
				'changes' => array(),
			);
		}
		$product = &$products[ $product_id ];

		if ( ! isset( $product['columns'][ $attr_id ] ) ) {
			$fail( __( 'This attribute is not a managed rate for this product.', 'mbc-rate-management' ) );
			unset( $product );
			continue;
		}

		if ( $row_index >= count( $product['meta']['rows'] ) ) {
			$fail( __( 'This balance tier no longer exists.', 'mbc-rate-management' ) );
			unset( $product );
			continue;
		}

		$column = $product['columns'][ $attr_id ];
		$old    = mbc_get_row_text( $product['meta']['rows'][ $row_index ], $attr_id );

		// The tier's other values tell whether it's still the same tier, e.g.
		// after a tier was removed on the product edit screen.
		if ( isset( $change['tier'] ) && mbc_row_fingerprint( $product['meta']['rows'][ $row_index ], array_keys( $product['columns'] ) ) !== (string) $change['tier'] ) {
			$fail( __( 'This product’s tiers changed since you loaded this page.', 'mbc-rate-management' ), 'stale' );
			unset( $product );
			continue;
		}

		if ( isset( $change['was'] ) && (string) $change['was'] !== $old ) {
			$fail(
				sprintf(
					/* translators: %s: current stored value. */
					__( 'Changed by someone else since you loaded this page (now %s).', 'mbc-rate-management' ),
					'' !== $old ? $old : __( 'empty', 'mbc-rate-management' )
				),
				'stale'
			);
			unset( $product );
			continue;
		}

		$new = mbc_format_rate_value( $change['value'], $column['format'] );
		if ( is_wp_error( $new ) ) {
			$fail( $new->get_error_message() );
			unset( $product );
			continue;
		}

		if ( $new !== $old ) {
			$product['meta']['rows'][ $row_index ][ $attr_id ] = $new;
			$product['changes'][]                              = array(
				'row'   => $row_index,
				'title' => $column['title'],
				'old'   => $old,
				'new'   => $new,
			);
		}
		unset( $product );
	}

	if ( $errors ) {
		return new WP_Error(
			'mbc_invalid_rates',
			__( 'Some rates could not be published. Nothing was saved.', 'mbc-rate-management' ),
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}

	$digest = array();
	foreach ( $products as $product_id => $product ) {
		if ( ! $product['changes'] ) {
			continue;
		}

		update_post_meta( $product_id, 'product_attributes_data', $product['meta'] );
		mbc_record_rate_change( $product_id );
		clean_post_cache( $product_id );

		$digest[] = array(
			'product' => $product['post'],
			'changes' => $product['changes'],
		);
	}

	$email = $digest ? mbc_send_rate_digest( $digest ) : array(
		'sent'    => false,
		'message' => '',
	);

	return rest_ensure_response(
		array(
			'changed' => array_sum(
				array_map(
					function ( $item ) {
						return count( $item['changes'] );
					},
					$digest
				)
			),
			'email'   => $email,
			'types'   => mbc_get_rates_data(),
		)
	);
}

/**
 * Send one email listing every rate changed in a publish.
 *
 * @param array[] $digest Items with `product` (WP_Post) and `changes`
 *                        (row, title, old, new).
 * @return array { sent: bool, message: string } Message explains why nothing was sent.
 */
function mbc_send_rate_digest( $digest ) {
	$status = mbc_get_rate_email_status();
	if ( ! $status['ready'] ) {
		return array(
			'sent'    => false,
			'message' => $status['message'],
		);
	}

	$user           = wp_get_current_user();
	$user_email     = $user && $user->exists() ? $user->user_email : 'Unknown';
	$dt             = new DateTime( 'now', new DateTimeZone( 'America/Chicago' ) );
	$date_formatted = $dt->format( 'F j, Y' );
	$time_formatted = $dt->format( 'g:i a' );

	$titles = array();
	$count  = 0;
	$lines  = array();
	foreach ( $digest as $item ) {
		$product_id = $item['product']->ID;
		$title      = html_entity_decode( get_the_title( $product_id ), ENT_QUOTES | ENT_HTML5 );
		$titles[]   = $title;

		$types     = get_the_terms( $product_id, 'product-type' );
		$type_name = $types && ! is_wp_error( $types ) ? html_entity_decode( implode( ', ', wp_list_pluck( $types, 'name' ) ), ENT_QUOTES | ENT_HTML5 ) : 'Unknown Type';

		$lines[] = "{$title} ({$type_name})";
		foreach ( $item['changes'] as $change ) {
			$name = $change['title'];
			if ( $change['row'] > 0 ) {
				$name .= ' (tier ' . ( $change['row'] + 1 ) . ')';
			}
			$old     = '' !== $change['old'] ? $change['old'] : 'empty';
			$new     = '' !== $change['new'] ? $change['new'] : 'empty';
			$lines[] = "- {$name}: Old: {$old} → New: {$new}";
			++$count;
		}
		$lines[] = '';
	}

	$message  = "Rate Change Notification\n\n";
	$message .= "Date Modified: {$date_formatted} at {$time_formatted} (Central Time)\n";
	$message .= "Updated by: {$user_email}\n\n";
	$message .= sprintf( "%d %s changed on %d %s:\n\n", $count, 1 === $count ? 'rate' : 'rates', count( $digest ), 1 === count( $digest ) ? 'product' : 'products' );
	$message .= implode( "\n", $lines );

	$subject = count( $titles ) <= 3
		? 'Product Rates Changed: ' . implode( ', ', $titles )
		: sprintf( 'Product Rates Changed: %d products', count( $titles ) );

	$sent = wp_mail( $status['to'], $subject, $message, array( 'From: ' . $status['from'] ) );

	return array(
		'sent'       => (bool) $sent,
		'recipients' => count( array_filter( array_map( 'trim', explode( ',', $status['to'] ) ) ) ),
		'message'    => $sent ? '' : __( 'The summary email could not be sent. Check the site\'s email settings.', 'mbc-rate-management' ),
	);
}
