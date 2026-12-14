<?php
/**
 * Maps each old event date to the matching new one (day 1 to day 1), keeping how it was written.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Days before and after the event that are still shifted, for setup and travel days. */
const BSD_DATE_MARGIN = 3;

/** A search term covering the old dates, or null if the dates weren't filled in. */
function bsd_date_term( $old_start, $new_start, $new_end ) {
	$utc = new DateTimeZone( 'UTC' );
	$old = DateTime::createFromFormat( '!Y-m-d', $old_start, $utc );
	$new = DateTime::createFromFormat( '!Y-m-d', $new_start, $utc );
	$end = DateTime::createFromFormat( '!Y-m-d', $new_end, $utc );
	if ( ! $old || ! $new || ! $end || $end < $new ) {
		return null;
	}

	$month = '(?:January|February|March|April|May|June|July|August|September|October|November|December|(?:Jan|Feb|Mar|Apr|Aug|Sept|Sep|Oct|Nov|Dec)\b)';
	$day   = '\d{1,2}(?!\d)(?:st|nd|rd|th)?';
	$regex = '/'
		// January 17, 2027 / Sunday, Jan. 17th / January 17-24, 2027.
		. "\b(?:(?<wd>(?:Sun|Mon|Tues|Wednes|Thurs|Fri|Satur)day)(?<wdsep>,?\s+))?(?<m>$month)(?<msep>\.?\s*)(?<d>$day)"
		. "(?:(?<dash>\s*[-–—]\s*)(?:(?<m2>$month)(?<m2sep>\.?\s*))?(?<d2>$day))?"
		. "(?:(?<ysep>,?\s+)(?<y>20\d\d|['’]\d\d)(?!\d))?"
		// 1.17.27 / 01/17/2027 / 1/17.
		. '|(?<![\d.\/-])(?<nm>\d{1,2})(?<sep>[.\/-])(?<nd>\d{1,2})(?:\k<sep>(?<ny>\d{4}|\d{2}))?(?![\d\/-]|\.\d)'
		// 2027-01-17 and 20270117, as stored by date fields.
		. '|(?<![\d-])(?<iy>20\d\d)(?<isep>-?)(?<im>\d\d)\k<isep>(?<id>\d\d)(?![\d-])'
		. '/iu';

	return array(
		'label'       => 'Event dates',
		'regex'       => $regex,
		'url_regex'   => null,
		'replacement' => '',
		'dates'       => array(
			'old'    => $old,
			'offset' => (int) round( ( $new->getTimestamp() - $old->getTimestamp() ) / 86400 ),
			'days'   => (int) round( ( $end->getTimestamp() - $new->getTimestamp() ) / 86400 ),
		),
	);
}

/**
 * @param array $m One match from the date term's regex.
 * @return array|null Replacement and a question for the reviewer, or null if this isn't an old date.
 */
function bsd_date_suggestion( $dates, $m ) {
	$old_year = (int) $dates['old']->format( 'Y' );
	$notes    = array();

	// Returns the new date, or null if the written one isn't near the old event.
	$shift = function ( $month, $day, $year ) use ( $dates, $old_year, &$notes ) {
		$years = null === $year ? array( $old_year, $old_year + 1 ) : array( $year );
		foreach ( $years as $try ) {
			if ( ! checkdate( $month, $day, $try ) ) {
				continue;
			}
			$date  = ( clone $dates['old'] )->setDate( $try, $month, $day );
			$index = (int) round( ( $date->getTimestamp() - $dates['old']->getTimestamp() ) / 86400 );
			if ( $index >= -BSD_DATE_MARGIN && $index <= $dates['days'] + BSD_DATE_MARGIN ) {
				if ( $index < 0 || $index > $dates['days'] ) {
					$notes['outside'] = 'Outside the event dates: confirm the new date.';
				}
				return ( clone $date )->modify( sprintf( '%+d days', $dates['offset'] ) );
			}
		}
		return null;
	};
	$full_year = function ( $text ) {
		if ( '' === $text ) {
			return null;
		}
		$digits = preg_replace( '/\D/', '', $text );
		return 2 === strlen( $digits ) ? 2000 + (int) $digits : (int) $digits;
	};
	$g = function ( $name ) use ( $m ) {
		return (string) ( $m[ $name ] ?? '' );
	};

	if ( '' !== $g( 'iy' ) ) {
		$new = $shift( (int) $g( 'im' ), (int) $g( 'id' ), (int) $g( 'iy' ) );
		if ( ! $new ) {
			return null;
		}
		$text = $new->format( '' === $g( 'isep' ) ? 'Ymd' : 'Y-m-d' );
	} elseif ( '' !== $g( 'nm' ) ) {
		// Without a year, only "1/17" is treated as a date: "1.17" is usually something else.
		if ( '' === $g( 'ny' ) && '/' !== $g( 'sep' ) ) {
			return null;
		}
		$new = $shift( (int) $g( 'nm' ), (int) $g( 'nd' ), $full_year( $g( 'ny' ) ) );
		if ( ! $new ) {
			return null;
		}
		$zero = '0' === $g( 'nm' )[0] || '0' === $g( 'nd' )[0];
		$text = sprintf( $zero ? '%02d' : '%d', $new->format( 'n' ) ) . $g( 'sep' ) . sprintf( $zero ? '%02d' : '%d', $new->format( 'j' ) );
		if ( '' !== $g( 'ny' ) ) {
			$text .= $g( 'sep' ) . $new->format( 2 === strlen( $g( 'ny' ) ) ? 'y' : 'Y' );
		}
	} else {
		$number = function ( $name ) {
			return 1 + (int) array_search( strtolower( substr( $name, 0, 3 ) ), array( 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec' ), true );
		};
		$year  = $full_year( $g( 'y' ) );
		$start = $shift( $number( $g( 'm' ) ), (int) $g( 'd' ), $year );
		if ( ! $start ) {
			return null;
		}
		$end = null;
		if ( '' !== $g( 'd2' ) ) {
			$end = $shift( $number( '' !== $g( 'm2' ) ? $g( 'm2' ) : $g( 'm' ) ), (int) $g( 'd2' ), $year );
			if ( ! $end ) {
				return null;
			}
		}

		$name    = function ( $date, $like ) {
			// "May" is both the short and long form, so it follows the long one.
			$new = $date->format( strlen( $like ) <= 4 && ! in_array( strtolower( $like ), array( 'may', 'june', 'july' ), true ) ? 'M' : 'F' );
			return strtoupper( $like ) === $like ? strtoupper( $new ) : $new;
		};
		$number_of = function ( $date, $like ) {
			return $date->format( preg_match( '/\D/', $like ) ? 'jS' : 'j' );
		};

		$text = '';
		if ( '' !== $g( 'wd' ) ) {
			$text .= $start->format( 'l' ) . $g( 'wdsep' );
		}
		$text .= $name( $start, $g( 'm' ) ) . $g( 'msep' ) . $number_of( $start, $g( 'd' ) );
		if ( $end ) {
			$text .= $g( 'dash' );
			if ( '' !== $g( 'm2' ) || $end->format( 'n' ) !== $start->format( 'n' ) ) {
				$text .= $name( $end, '' !== $g( 'm2' ) ? $g( 'm2' ) : $g( 'm' ) ) . ( '' !== $g( 'm2' ) ? $g( 'm2sep' ) : $g( 'msep' ) );
			}
			$text .= $number_of( $end, $g( 'd2' ) );
		}
		if ( '' !== $g( 'y' ) ) {
			$y     = $g( 'y' );
			$text .= $g( 'ysep' ) . ( preg_match( '/^20/', $y ) ? $start->format( 'Y' ) : mb_substr( $y, 0, 1 ) . $start->format( 'y' ) );
		}
	}

	$has_year = '' !== $g( 'y' ) . $g( 'ny' ) . $g( 'iy' );
	if ( ! $has_year ) {
		$notes['year'] = 'No year written: check this is not already a new date.';
	}
	return array( $text, implode( ' ', $notes ) );
}
