<?php
/**
 * Site-specific settings. Everything here is optional and changed with filters; see README.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Starting values for the settings form. */
function bsd_defaults() {
	$year = (int) current_time( 'Y' );
	return (array) apply_filters(
		'blindspot_defaults',
		array(
			'old_year'  => $year,
			'new_year'  => $year + 1,
			'old_start' => '',
			'old_url'   => '',
			'new_url'   => home_url( '/' ),
		)
	);
}

/** Upcoming events offered in the "Fill new dates from" list. Dates are Y-m-d or Ymd. */
function bsd_event_dates() {
	$events = array();
	foreach ( (array) apply_filters( 'blindspot_event_dates', array() ) as $event ) {
		$start = DateTime::createFromFormat( '!Ymd', str_replace( '-', '', (string) ( $event['start'] ?? '' ) ) );
		$end   = DateTime::createFromFormat( '!Ymd', str_replace( '-', '', (string) ( $event['end'] ?? '' ) ) );
		if ( $start && $end ) {
			$events[] = array( 'label' => (string) ( $event['label'] ?? '' ), 'start' => $start->format( 'Y-m-d' ), 'end' => $end->format( 'Y-m-d' ) );
		}
	}
	return $events;
}

/** Text that can come before a two-digit year, such as "EXPO" in "EXPO 27". */
function bsd_year_prefixes() {
	return array_filter( array_map( 'strval', (array) apply_filters( 'blindspot_year_prefixes', array() ) ) );
}

/** Label => regex. Matches found on both sites are offered as "other changes". */
function bsd_suggest_patterns() {
	return (array) apply_filters(
		'blindspot_suggest_patterns',
		array( 'Anniversary' => '/\b\d{1,2}(?:st|nd|rd|th)\s(?:Anniversary|Annual|Edition)/iu' )
	);
}

/**
 * The ACF block whose lists are compared between two pages, or null to turn comparing off.
 *
 * @return array|null 'block' is the block name, 'field' the ACF field holding post IDs.
 */
function bsd_compare_source() {
	$source = apply_filters( 'blindspot_compare_block', null );
	return ! empty( $source['block'] ) && ! empty( $source['field'] ) ? $source : null;
}
