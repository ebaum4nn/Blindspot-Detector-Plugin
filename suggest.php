<?php
/**
 * Suggests "other changes": values that appear on both the old site and the new one.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Values matching the suggestion patterns in a text, as value => type. */
function bsd_candidates( $text ) {
	$found = array();
	foreach ( bsd_suggest_patterns() as $type => $pattern ) {
		preg_match_all( $pattern, $text, $matches );
		foreach ( $matches[0] as $value ) {
			$found[ trim( $value ) ] = $type;
		}
	}
	return $found;
}

/** Text of a site's published pages and posts, read through its public REST API. */
function bsd_site_text( $url ) {
	$text = '';
	foreach ( array( 'pages', 'posts' ) as $type ) {
		for ( $page = 1; $page <= 3; $page++ ) {
			$response = wp_safe_remote_get( trailingslashit( $url ) . "?rest_route=/wp/v2/$type&per_page=100&page=$page&_fields=title,content", array( 'timeout' => 30 ) );
			$items    = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $items ) ) {
				return new WP_Error( 'bsd', "Couldn't read $url. Check the address, and that the site isn't password protected or blocking its REST API." );
			}
			foreach ( $items as $item ) {
				$text .= ' ' . ( $item['title']['rendered'] ?? '' ) . ' ' . ( $item['content']['rendered'] ?? '' );
			}
			if ( count( $items ) < 100 ) {
				break;
			}
		}
	}
	// Add a space at each tag so words in neighbouring elements don't run together.
	return preg_replace( '/[\s\x{00A0}]+/u', ' ', bsd_decode( wp_strip_all_tags( str_replace( '<', ' <', $text ) ) ) );
}

add_action( 'wp_ajax_bsd_suggest', function () {
	bsd_ajax_guard();
	set_time_limit( 300 );

	$found = array();
	foreach ( array( 'old_url', 'new_url' ) as $field ) {
		$url = esc_url_raw( wp_unslash( $_POST[ $field ] ?? '' ) );
		if ( ! $url ) {
			wp_send_json_error( 'Enter both site addresses.' );
		}
		$text = bsd_site_text( $url );
		if ( is_wp_error( $text ) ) {
			wp_send_json_error( $text->get_error_message() );
		}
		$found[] = bsd_candidates( $text );
	}

	$suggestions = array();
	foreach ( array_intersect_key( $found[0], $found[1] ) as $value => $type ) {
		$suggestions[] = array( 'value' => (string) $value, 'type' => $type );
	}
	wp_send_json_success( $suggestions );
} );
