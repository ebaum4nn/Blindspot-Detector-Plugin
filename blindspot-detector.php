<?php
/**
 * Plugin Name: Blindspot Detector
 * Description: Finds outdated years, event dates and names across your site, to review and edit on one screen. Tools > Blindspot Detector.
 * Version: 3.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Eric Baumann
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/editor.php';
require_once __DIR__ . '/suggest.php';
require_once __DIR__ . '/dates.php';

add_action( 'admin_menu', function () {
	add_management_page( 'Blindspot Detector', 'Blindspot Detector', 'manage_options', 'blindspot-detector', 'bsd_page' );
} );

function bsd_page() {
	$compare  = bsd_compare_source();
	$pages  = $compare ? bsd_pages_with_block( $compare['block'] ) : array();
	$front    = (int) get_option( 'page_on_front' );
	$defaults = bsd_defaults();
	$events   = bsd_event_dates();
	?>
	<div class="wrap">
		<h1>Blindspot Detector</h1>
		<p>Searching changes nothing. Content changes only when you press <strong>Save change</strong>.</p>
		<div id="bsd-about">
			<div id="bsd-features">
				<strong>What this does</strong>
				<ul>
					<li>Finds old years, event dates and your other changes in published and unpublished content, including block and custom fields.</li>
					<li>Flags old years and terms in links and file names as lower priority.</li>
					<?php if ( $compare ) : ?>
						<li>Compares the lists on two pages, such as a homepage and a directory page.</li>
					<?php endif; ?>
					<li>Suggests new values, mapping each event day to the same day of the new event.</li>
					<li>Lets you review each item with changes highlighted, then edit and save titles, text and most custom fields.</li>
					<li>Keeps a record of every saved change, and can undo it.</li>
				</ul>
			</div>
			<div id="bsd-limits">
				<strong>What this doesn't do</strong>
				<ul>
					<li>Search trashed content, the media library, comments or user profiles.</li>
					<li>Search theme or plugin files, form builder forms or other plugin database tables.</li>
					<li>Read text inside images or PDFs, or check images chosen from the media library.</li>
					<li>Edit widgets, site settings, categories or web addresses on this screen.</li>
					<li>Judge whether a match is really outdated. You make that call.</li>
				</ul>
			</div>
		</div>
		<form id="bsd-form">
			<?php wp_nonce_field( 'bsd_review' ); ?>
			<details id="bsd-settings">
				<summary>Settings</summary>

			<h2>Event dates</h2>
			<?php if ( $events ) : ?>
				<p>
					<label>Fill new dates from
						<select id="bsd-event">
							<option value="">Choose an event</option>
							<?php foreach ( $events as $event ) : ?>
								<option value="<?php echo esc_attr( $event['start'] . '|' . $event['end'] ); ?>"><?php echo esc_html( "{$event['label']}: {$event['start']} to {$event['end']}" ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</p>
			<?php endif; ?>
			<p>
				<label>Old day 1 <input type="date" name="old_start" value="<?php echo esc_attr( $defaults['old_start'] ); ?>"></label>
				<label>New day 1 <input type="date" name="new_start" value="<?php echo esc_attr( $events[0]['start'] ?? '' ); ?>"></label>
				<label>New last day <input type="date" name="new_end" value="<?php echo esc_attr( $events[0]['end'] ?? '' ); ?>"></label>
			</p>
			<p>For recurring events. Each old date becomes the same day of the new event, assumed to be the same length. Leave blank to skip.</p>

			<h2>Year</h2>
			<p>
				Old <input type="number" name="old_year" value="<?php echo (int) $defaults['old_year']; ?>">
				New <input type="number" name="new_year" value="<?php echo (int) $defaults['new_year']; ?>">
			</p>

			<h2>Other changes</h2>
			<p>One per line, as <code>old =&gt; new</code>. Use <code>?</code> if you don't know the new value.</p>
			<textarea name="terms" rows="10" cols="60" placeholder="Old Venue Name => New Venue Name&#10;Old Sponsor => ?"></textarea>
			<h3>Suggestions from another site (optional)</h3>
			<p>Lists values, such as anniversary numbers, that appear on both sites. Click one to add it.</p>
			<p><label>Previous site <input type="url" name="old_url" class="regular-text" value="<?php echo esc_attr( $defaults['old_url'] ); ?>"></label></p>
			<p><label>Current site <input type="url" name="new_url" class="regular-text" value="<?php echo esc_attr( $defaults['new_url'] ); ?>"></label></p>
			<p><button type="button" class="button" id="bsd-suggest">Find suggestions</button></p>
			<p id="bsd-suggest-status" role="status"></p>
			<div id="bsd-suggestions"></div>

			<?php if ( $compare ) : ?>
				<h2>Compare lists</h2>
				<p>Any entry that is on one of these pages but not the other is flagged.</p>
				<?php
				foreach ( array( 'first_page' => 'First page', 'second_page' => 'Second page' ) as $name => $label ) :
					?>
					<p>
						<label><?php echo esc_html( $label ); ?>
							<select name="<?php echo esc_attr( $name ); ?>">
								<option value="0">Choose a page</option>
								<?php foreach ( $pages as $page ) : ?>
									<option value="<?php echo (int) $page->ID; ?>" <?php selected( 'first_page' === $name && (int) $page->ID === $front ); ?>>
										<?php echo esc_html( "{$page->post_title} ({$page->post_type}, ID {$page->ID})" ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
					</p>
				<?php endforeach; ?>
			<?php endif; ?>
			</details>
			<p><button type="button" class="button button-primary" id="bsd-review">Review blindspots</button></p>
		</form>
		<details id="bsd-recent">
			<summary>Recent changes</summary>
			<p role="status"></p>
			<ul></ul>
		</details>
		<p id="bsd-status" role="status"></p>
		<div id="bsd-app" hidden>
			<p id="bsd-warning"><strong>Read each item in context before saving.</strong> Suggestions come from simple pattern matching, and the original may already be correct. You make the final call.</p>
			<ul id="bsd-list"></ul>
			<div id="bsd-panel"><p>Select an item on the left.</p></div>
		</div>
	</div>
	<?php
}

/** Runs the search described by the submitted form. */
function bsd_run() {
	set_time_limit( 300 );

	$config = array(
		'terms' => array(), // Each: label, regex, url_regex, replacement.
	);

	$dates = bsd_date_term(
		sanitize_text_field( wp_unslash( $_POST['old_start'] ?? '' ) ),
		sanitize_text_field( wp_unslash( $_POST['new_start'] ?? '' ) ),
		sanitize_text_field( wp_unslash( $_POST['new_end'] ?? '' ) )
	);
	if ( $dates ) {
		$config['terms'][] = $dates;
	}

	$old = absint( $_POST['old_year'] ?? 0 );
	$new = absint( $_POST['new_year'] ?? 0 );
	if ( $old && $new ) {
		$yy    = substr( (string) $old, -2 );
		$regex = "/(?<!\d){$old}(?!\d)|['’‘]{$yy}(?!\d)";
		foreach ( bsd_year_prefixes() as $prefix ) {
			$regex .= '|' . preg_quote( $prefix, '/' ) . "[\s_-]?{$yy}(?!\d)";
		}
		$regex .= '/iu';
		$config['terms'][] = array(
			'label'       => (string) $old,
			'regex'       => $regex,
			'year'        => array( (string) $old, (string) $new ),
			// In links and file names a bare "27" counts too.
			'url_regex'   => "/(?<!\d)(?:20)?{$yy}(?!\d)/",
			'replacement' => (string) $new,
		);
	}

	foreach ( preg_split( '/\R/', sanitize_textarea_field( wp_unslash( $_POST['terms'] ?? '' ) ) ) as $line ) {
		$parts = array_map( 'trim', explode( '=>', $line, 2 ) );
		if ( '' === $parts[0] ) {
			continue;
		}
		$regex             = '/' . preg_quote( $parts[0], '/' ) . '/iu';
		$config['terms'][] = array(
			'label'       => $parts[0],
			'regex'       => $regex,
			'url_regex'   => '/' . str_replace( ' ', '(?:[ _-]|%20)?', preg_quote( $parts[0], '/' ) ) . '/iu',
			'replacement' => ( isset( $parts[1] ) && '' !== $parts[1] ) ? $parts[1] : '?',
		);
	}

	$first   = absint( $_POST['first_page'] ?? 0 );
	$second = absint( $_POST['second_page'] ?? 0 );
	$rows   = array_merge( bsd_scan( $config ), bsd_compare_lists( $first, $second ) );
	usort( $rows, function ( $a, $b ) {
		return array( $a[0], $a[4], $a[1] ) <=> array( $b[0], $b[4], $b[1] );
	} );

	return $rows;
}

/** Published content that contains the given block. */
function bsd_pages_with_block( $block ) {
	global $wpdb;

	// Block comments leave out the "core/" prefix.
	$name = preg_replace( '~^core/~', '', $block );
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_title, post_type FROM {$wpdb->posts}
			 WHERE post_type <> 'revision' AND post_status = 'publish'
			 AND post_content LIKE %s ORDER BY post_title",
			'%' . $wpdb->esc_like( 'wp:' . $name . ' ' ) . '%'
		)
	);
}

/** IDs listed in every matching block on a page. */
function bsd_list_ids( $post_id, $source ) {
	$ids  = array();
	$walk = function ( $blocks ) use ( &$walk, &$ids, $source ) {
		foreach ( $blocks as $block ) {
			if ( $source['block'] === $block['blockName'] ) {
				$ids = array_merge( $ids, array_map( 'absint', (array) ( $block['attrs']['data'][ $source['field'] ] ?? array() ) ) );
			}
			if ( 'core/block' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) ) {
				$walk( parse_blocks( (string) get_post_field( 'post_content', $block['attrs']['ref'] ) ) );
			}
			$walk( $block['innerBlocks'] );
		}
	};
	$walk( parse_blocks( (string) get_post_field( 'post_content', $post_id ) ) );
	return array_values( array_unique( array_filter( $ids ) ) );
}

/** Rows for entries that are on one page's list but not the other's. */
function bsd_compare_lists( $first, $second ) {
	$source = bsd_compare_source();
	if ( ! $source || ! $first || ! $second ) {
		return array();
	}

	$names = array();
	foreach ( array( $first, $second ) as $side => $page_id ) {
		$names[ $side ] = array();
		foreach ( bsd_list_ids( $page_id, $source ) as $id ) {
			// Compare by name, in case an entry has more than one post.
			$name = trim( bsd_decode( get_post_field( 'post_title', $id ) ) );
			if ( '' !== $name ) {
				$names[ $side ][ mb_strtolower( $name ) ] = $name;
			}
		}
	}

	$rows = array();
	if ( ! $names[0] || ! $names[1] ) {
		$note   = 'Choose two pages that each have a list, under Settings.';
		$rows[] = array( 1, 'Lists', 'List mismatch', 'Note', 'Lists were not compared', '', '', 'List block', $note, '', '', '', null );
		return $rows;
	}
	// The row points at the page that is missing the entry.
	$checks = array(
		array( $names[1], $names[0], $first, 'On the second page but not the first' ),
		array( $names[0], $names[1], $second, 'On the first page but not the second' ),
	);
	foreach ( $checks as list( $has, $lacks, $page_id, $note ) ) {
		$post = get_post( $page_id );
		foreach ( array_diff_key( $has, $lacks ) as $name ) {
			$rows[] = array( 1, $name, 'List mismatch', $post->post_type, $post->post_title, (string) get_permalink( $post ), admin_url( 'post.php?action=edit&post=' . $post->ID ), 'List block', $note, '', 'Which list is correct?', '', null );
		}
	}
	return $rows;
}

function bsd_scan( $config ) {
	global $wpdb;

	$rows = array();

	// Media library entries are "inherit", not "publish", so they are left out.
	// Unpublished content is included too; the review screen filters it out unless asked for.
	$posts     = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','pending','private','future') AND post_type NOT IN ('revision','customize_changeset')" );
	$published = array_filter( $posts, function ( $id ) {
		return 'publish' === get_post_status( $id );
	} );
	$accordion_pages = bsd_accordion_pages( $published );
	foreach ( $posts as $post_id ) {
		$post      = get_post( $post_id );
		$permalink = (string) get_permalink( $post );
		$title     = $post->post_title;
		// An accordion has no page of its own, so link to the pages that show it.
		$is_accordion = 'sp_easy_accordion' === $post->post_type;
		$view         = $permalink;
		if ( $is_accordion ) {
			$view = implode( "\n", $accordion_pages[ $post->ID ] ?? array() );
			if ( '' === $view ) {
				$title .= ' (not found on any page)';
			}
		}
		$info = array( $post->post_type, $title, $view, admin_url( 'post.php?action=edit&post=' . $post->ID ) );
		bsd_check( $rows, $config, $info, 'Title', $post->post_title, 1, array( 'id' => $post->ID, 'source' => 'post_title' ) );
		bsd_check( $rows, $config, $info, 'Body', $post->post_content, 1, array( 'id' => $post->ID, 'source' => 'post_content' ) );
		bsd_check( $rows, $config, $info, 'Excerpt', $post->post_excerpt, 1, array( 'id' => $post->ID, 'source' => 'post_excerpt' ) );
		if ( ! $is_accordion && 'publish' === $post->post_status ) {
			bsd_check( $rows, $config, $info, 'Permalink', $permalink, 2 );
		}

		// Custom fields, including ACF.
		foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
			if ( in_array( $key, array( '_edit_lock', '_edit_last' ), true ) ) {
				continue;
			}
			foreach ( $values as $index => $value ) {
				bsd_check( $rows, $config, $info, 'Custom field: ' . $key, maybe_unserialize( $value ), 1, array( 'id' => $post->ID, 'source' => 'meta', 'key' => $key, 'index' => $index ) );
			}
		}
		clean_post_cache( $post );
	}

	// Category and tag names and descriptions.
	$terms = get_terms( array( 'hide_empty' => false ) );
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$link = get_term_link( $term );
		$info = array( 'Taxonomy: ' . $term->taxonomy, $term->name, is_wp_error( $link ) ? '' : $link, (string) get_edit_term_link( $term->term_id, $term->taxonomy ) );
		bsd_check( $rows, $config, $info, 'Name', $term->name, 1 );
		bsd_check( $rows, $config, $info, 'Description', $term->description, 1 );
	}

	// Widgets, theme settings and ACF option pages.
	$options = $wpdb->get_results(
		"SELECT option_name, option_value FROM {$wpdb->options}
		 WHERE option_name IN ('blogname','blogdescription')
		 OR option_name LIKE 'widget\_%' OR option_name LIKE 'theme\_mods\_%' OR option_name LIKE 'options\_%'"
	);
	foreach ( $options as $option ) {
		$info = array( 'Site setting / widget', $option->option_name, '', '' );
		bsd_check( $rows, $config, $info, $option->option_name, maybe_unserialize( $option->option_value ), 1 );
	}

	return $rows;
}

/** Accordion ID => permalinks of the published content that embeds it. */
function bsd_accordion_pages( $post_ids ) {
	$pages = array();
	foreach ( $post_ids as $post_id ) {
		$values = array( get_post_field( 'post_content', $post_id ) );
		foreach ( (array) get_post_meta( $post_id ) as $meta ) {
			$values = array_merge( $values, array_map( 'maybe_unserialize', $meta ) );
		}
		foreach ( $values as $value ) {
			$leaves = array();
			bsd_leaves( $value, array(), $leaves );
			foreach ( $leaves as list( , $string ) ) {
				preg_match_all( '/\[sp_easyaccordion\s[^\]]*?\bid\s*=\s*["\']?(\d+)/', $string, $found );
				foreach ( $found[1] as $id ) {
					$pages[ (int) $id ][ $post_id ] = (string) get_permalink( $post_id );
				}
			}
		}
	}
	return array_map( 'array_values', $pages );
}

function bsd_decode( $value ) {
	return html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/** Lists every editable string inside a stored value, with the path that leads to it. */
function bsd_leaves( $value, $path, &$leaves ) {
	if ( is_array( $value ) || is_object( $value ) ) {
		foreach ( (array) $value as $key => $item ) {
			// ACF stores internal field keys under names starting with "_".
			if ( '_' !== substr( (string) $key, 0, 1 ) ) {
				bsd_leaves( $item, array_merge( $path, array( $key ) ), $leaves );
			}
		}
		return;
	}

	$value = (string) $value;
	if ( '' === $value || 0 === strpos( $value, 'field_' ) ) {
		return;
	}

	if ( ! $path && has_blocks( $value ) ) {
		bsd_block_leaves( parse_blocks( $value ), array(), $leaves );
		return;
	}
	$leaves[] = array( $path, $value );
}

function bsd_block_leaves( $blocks, $path, &$leaves ) {
	foreach ( $blocks as $i => $block ) {
		$here = array_merge( $path, array( $i ) );
		bsd_leaves( $block['attrs'], array_merge( $here, array( 'attrs' ) ), $leaves ); // ACF block fields live here.
		foreach ( $block['innerContent'] as $j => $html ) {
			if ( is_string( $html ) ) {
				bsd_leaves( $html, array_merge( $here, array( 'innerContent', $j ) ), $leaves );
			}
		}
		bsd_block_leaves( $block['innerBlocks'], array_merge( $here, array( 'innerBlocks' ) ), $leaves );
	}
}

/** Splits a string of text or HTML into readable text and links/file names. */
function bsd_extract( $value, &$texts, &$urls ) {
	$decoded = bsd_decode( $value );
	$pattern = '~(?:https?://|mailto:|/wp-content/)[^\s"\'<>()]+|[\w%.-]+\.(?:jpe?g|png|gif|webp|svg|pdf|mp4|docx?|xlsx?)\b~i';

	preg_match_all( $pattern, $decoded, $found );
	preg_match_all( '~\shref=["\']([^"\']+)~i', $decoded, $links );
	$urls = array_merge( $urls, $found[0], $links[1] );

	// Alt and title text is read by visitors, so keep it with the readable text.
	preg_match_all( '~\s(?:alt|title|placeholder)="([^"]+)"~i', $decoded, $attributes );
	$plain = wp_strip_all_tags( $decoded ) . ' ' . implode( ' ', $attributes[1] );
	$plain = trim( preg_replace( '/\s+/u', ' ', preg_replace( $pattern, ' ', $plain ) ) );
	if ( '' !== $plain ) {
		$texts[] = $plain;
	}
}

/** Adds a row for each mention. The last element of a row says where it can be edited. */
function bsd_check( &$rows, $config, $info, $field, $value, $priority, $ref = null ) {
	$leaves = array();
	bsd_leaves( $value, array(), $leaves );

	foreach ( $leaves as list( $path, $string ) ) {
		$texts = $urls = array();
		bsd_extract( $string, $texts, $urls );
		// A file name that is part of a longer link is the same mention.
		$urls = array_filter( array_unique( $urls ), function ( $url ) use ( $urls ) {
			foreach ( $urls as $other ) {
				if ( $other !== $url && false !== strpos( $other, $url ) ) {
					return false;
				}
			}
			return true;
		} );
		$where = $ref ? array_merge( $ref, array( 'path' => $path ) ) : null;

		$taken = array(); // Stretches of text already reported, so one mention isn't listed twice.
		foreach ( $config['terms'] as $term ) {
			foreach ( $texts as $t => $text ) {
				preg_match_all( $term['regex'], $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
				foreach ( $matches as $groups ) {
					$match = $groups[0];
					$end   = $match[1] + strlen( $match[0] );
					foreach ( $taken[ $t ] ?? array() as list( $from, $to ) ) {
						if ( $match[1] < $to && $end > $from ) {
							continue 2;
						}
					}
					if ( isset( $term['dates'] ) ) {
						$result = bsd_date_suggestion( $term['dates'], array_map( function ( $group ) {
							return $group[0];
						}, $groups ) );
						if ( ! $result ) {
							continue;
						}
						list( $suggestion, $question ) = $result;
					} else {
						$suggestion = bsd_suggest( $term, $match[0] );
						$question   = '?' === $term['replacement'] ? 'What should this be now?' : '';
					}
					$taken[ $t ][] = array( $match[1], $end );
					$rows[]        = array_merge( array( $priority, $match[0], $suggestion ), $info, array( $field, bsd_snippet( $text, $match ), '', $question, '', $where ) );
				}
			}
			foreach ( null === $term['url_regex'] ? array() : $urls as $url ) {
				// The upload folder date (/uploads/2027/03/) says nothing about the content.
				$check = preg_replace( '~uploads/\d{4}/\d{2}/~', 'uploads/', $url );
				if ( preg_match( $term['url_regex'], $check, $match ) ) {
					$rows[] = array_merge( array( 2, $match[0], 'Review link or file' ), $info, array( $field, $url, '', '', '', $where ) );
				}
			}
		}
	}
}

/** Keeps the form of a year, so '27 becomes '28 rather than 2028. */
function bsd_suggest( $term, $found ) {
	if ( empty( $term['year'] ) ) {
		return $term['replacement'];
	}
	list( $old, $new ) = $term['year'];
	return false !== strpos( $found, $old )
		? str_replace( $old, $new, $found )
		: str_replace( substr( $old, -2 ), substr( $new, -2 ), $found );
}

/** About 100 characters either side of a match. preg offsets are in bytes. */
function bsd_snippet( $text, $match ) {
	$position = mb_strlen( substr( $text, 0, $match[1] ) );
	return mb_substr( $text, max( 0, $position - 100 ), mb_strlen( $match[0] ) + 200 );
}
