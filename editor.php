<?php
/**
 * On-screen review: search, load one value, save one value.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'tools_page_blindspot-detector' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'bsd-visual', plugins_url( 'visual.js', __FILE__ ), array(), filemtime( __DIR__ . '/visual.js' ), true );
	wp_enqueue_script( 'bsd-editor', plugins_url( 'editor.js', __FILE__ ), array( 'bsd-visual' ), filemtime( __DIR__ . '/editor.js' ), true );
	wp_localize_script( 'bsd-editor', 'bsdData', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );
	wp_enqueue_style( 'bsd-editor', plugins_url( 'editor.css', __FILE__ ), array(), filemtime( __DIR__ . '/editor.css' ) );
} );

function bsd_ajax_guard() {
	check_ajax_referer( 'bsd_review' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Not allowed.', 403 );
	}
}

add_action( 'wp_ajax_bsd_review', function () {
	bsd_ajax_guard();

	// One list item per stored value, however many mentions it holds.
	$items = array();
	foreach ( bsd_run() as $row ) {
		list( $priority, $found, $suggestion, $type, $title, $permalink, $edit, $field, $context ) = $row;
		$ref = $row[12];
		$key = $ref ? md5( wp_json_encode( $ref ) ) : md5( $edit . $field . $context . $title );
		if ( ! isset( $items[ $key ] ) ) {
			// Settings and categories have no status, so they count as published.
			$status        = preg_match( '/[?&]post=(\d+)/', $edit, $post_id ) ? get_post_status( (int) $post_id[1] ) : 'publish';
			$items[ $key ] = compact( 'priority', 'type', 'title', 'permalink', 'edit', 'field', 'context', 'ref', 'status' );
			$items[ $key ]['matches'] = array();
		}
		$items[ $key ]['priority'] = min( $items[ $key ]['priority'], $priority );
		// Only text mentions with a known new value can be applied automatically.
		$apply = $ref && ! in_array( $suggestion, array( '?', 'Review link or file', 'List mismatch' ), true );
		$items[ $key ]['matches'][ $found ] = array( 'found' => $found, 'suggestion' => $apply ? $suggestion : null );
	}
	foreach ( $items as &$item ) {
		$item['matches'] = array_values( $item['matches'] );
	}
	wp_send_json_success( array_values( $items ) );
} );

/**
 * Reads the string a reference points to.
 *
 * @return array|WP_Error whole (stored value), tree (parsed value), path, text.
 */
function bsd_read_ref( $ref ) {
	$id     = absint( $ref['id'] ?? 0 );
	$source = (string) ( $ref['source'] ?? '' );
	$path   = (array) ( $ref['path'] ?? array() );
	$post   = get_post( $id );

	if ( ! $post || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
		return new WP_Error( 'bsd', 'This content is no longer available to edit.' );
	}

	if ( in_array( $source, array( 'post_title', 'post_content', 'post_excerpt' ), true ) ) {
		$whole = $post->$source;
	} elseif ( 'meta' === $source ) {
		$values = get_post_meta( $id, (string) ( $ref['key'] ?? '' ) );
		$whole  = $values[ (int) ( $ref['index'] ?? 0 ) ] ?? null;
	} else {
		return new WP_Error( 'bsd', 'Unknown location.' );
	}

	$tree = is_string( $whole ) && has_blocks( $whole ) ? parse_blocks( $whole ) : $whole;
	$text = $tree;
	foreach ( $path as $step ) {
		if ( ! is_array( $text ) || ! array_key_exists( $step, $text ) ) {
			return new WP_Error( 'bsd', 'The content has moved. Run the search again.' );
		}
		$text = $text[ $step ];
	}
	if ( ! is_string( $text ) ) {
		return new WP_Error( 'bsd', 'This value can only be changed in the WordPress editor.' );
	}
	// Hand-editing stored JSON (page builder data, for example) can break a page.
	if ( is_array( json_decode( $text, true ) ) ) {
		return new WP_Error( 'bsd', 'This is structured data. Change it in the WordPress editor.' );
	}

	return compact( 'id', 'source', 'whole', 'tree', 'path', 'text' );
}

function bsd_posted_ref() {
	$ref = json_decode( wp_unslash( $_POST['ref'] ?? '' ), true );
	return is_array( $ref ) ? $ref : array();
}

add_action( 'wp_ajax_bsd_load', function () {
	bsd_ajax_guard();
	$found = bsd_read_ref( bsd_posted_ref() );
	if ( is_wp_error( $found ) ) {
		wp_send_json_error( $found->get_error_message() );
	}
	wp_send_json_success( array( 'text' => $found['text'], 'hash' => md5( $found['text'] ) ) );
} );

add_action( 'wp_ajax_bsd_save', function () {
	bsd_ajax_guard();
	// Without this, WordPress would strip some HTML from the saved value.
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		wp_send_json_error( 'Your account cannot save HTML. Use the WordPress editor.' );
	}

	$ref   = bsd_posted_ref();
	$found = bsd_read_ref( $ref );
	if ( is_wp_error( $found ) ) {
		wp_send_json_error( $found->get_error_message() );
	}
	if ( md5( $found['text'] ) !== ( $_POST['hash'] ?? '' ) ) {
		wp_send_json_error( 'Someone changed this since you opened it. Select the item again.' );
	}

	$text = (string) wp_unslash( $_POST['value'] ?? '' );
	// Browsers send plain line breaks; keep the stored style.
	$text = str_replace( "\r\n", "\n", $text );
	if ( false !== strpos( $found['text'], "\r\n" ) ) {
		$text = str_replace( "\n", "\r\n", $text );
	}

	$saved = bsd_write_text( $found, $ref, $text );
	if ( is_wp_error( $saved ) ) {
		wp_send_json_error( $saved->get_error_message() );
	}

	// Keep the old value so a change can be undone.
	$log   = (array) get_option( 'bsd_change_log', array() );
	$log[] = array(
		'time' => current_time( 'mysql' ),
		'user' => wp_get_current_user()->user_login,
		'ref'  => $ref,
		'old'  => $found['text'],
		'new'  => $saved,
	);
	update_option( 'bsd_change_log', $log, false );

	wp_send_json_success( array( 'text' => $saved, 'hash' => md5( $saved ), 'change' => array_key_last( $log ) ) );
} );

/**
 * Writes one string back to where it was read from.
 *
 * @param array $found From bsd_read_ref().
 * @return string|WP_Error The value as it is now stored.
 */
function bsd_write_text( $found, $ref, $text ) {
	$tree = $found['tree'];
	$spot = &$tree;
	foreach ( $found['path'] as $step ) {
		$spot = &$spot[ $step ];
	}
	$spot = $text;
	unset( $spot );

	$whole = is_string( $found['whole'] ) && has_blocks( $found['whole'] ) ? serialize_blocks( $tree ) : $tree;

	if ( 'meta' === $found['source'] ) {
		$saved = update_post_meta( $found['id'], $ref['key'], wp_slash( $whole ), $found['whole'] );
	} else {
		// Keep the original in the page's revisions, in case it has none yet. Unchanged pages are skipped.
		wp_save_post_revision( $found['id'] );
		$saved = wp_update_post( wp_slash( array( 'ID' => $found['id'], $found['source'] => $whole ) ), true );
	}
	if ( ! $saved || is_wp_error( $saved ) ) {
		return new WP_Error( 'bsd', 'Nothing was saved.' );
	}

	// WordPress can adjust a value while saving it, so read back what was stored.
	$now = bsd_read_ref( $ref );
	return is_wp_error( $now ) ? $text : $now['text'];
}

add_action( 'wp_ajax_bsd_undo', function () {
	bsd_ajax_guard();
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		wp_send_json_error( 'Your account cannot save HTML. Use the WordPress editor.' );
	}

	$id    = absint( $_POST['change'] ?? -1 );
	$log   = (array) get_option( 'bsd_change_log', array() );
	$entry = $log[ $id ] ?? null;
	if ( ! isset( $_POST['change'] ) || ! $entry || ! empty( $entry['undone'] ) ) {
		wp_send_json_error( 'That change is no longer available to undo.' );
	}

	$found = bsd_read_ref( $entry['ref'] );
	if ( is_wp_error( $found ) ) {
		wp_send_json_error( $found->get_error_message() );
	}
	if ( $found['text'] !== $entry['new'] ) {
		wp_send_json_error( 'This text has changed since that save, so it was not undone. Undo newer changes first, or use the page revisions.' );
	}

	$saved = bsd_write_text( $found, $entry['ref'], $entry['old'] );
	if ( is_wp_error( $saved ) ) {
		wp_send_json_error( $saved->get_error_message() );
	}
	$log[ $id ]['undone'] = current_time( 'mysql' ) . ' by ' . wp_get_current_user()->user_login;
	update_option( 'bsd_change_log', $log, false );

	wp_send_json_success( array( 'text' => $saved, 'hash' => md5( $saved ) ) );
} );

add_action( 'wp_ajax_bsd_recent', function () {
	bsd_ajax_guard();
	$changes = array();
	foreach ( array_reverse( (array) get_option( 'bsd_change_log', array() ), true ) as $id => $entry ) {
		if ( ! empty( $entry['undone'] ) ) {
			continue;
		}
		$ref       = $entry['ref'];
		$changes[] = array(
			'change' => $id,
			'time'   => $entry['time'],
			'user'   => $entry['user'],
			'title'  => get_the_title( $ref['id'] ),
			'field'  => 'meta' === $ref['source'] ? $ref['key'] : str_replace( 'post_', '', $ref['source'] ),
			'old'    => $entry['old'],
			'new'    => $entry['new'],
		);
		if ( count( $changes ) >= 20 ) {
			break;
		}
	}
	wp_send_json_success( $changes );
} );
