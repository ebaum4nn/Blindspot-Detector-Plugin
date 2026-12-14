# Blindspot Detector

A WordPress plugin that finds outdated content, such as last year's dates, and lets you review and fix it on one screen. Built for sites that get rolled over for each new season or edition of an event.

Find it under **Tools > Blindspot Detector**.

## What it does

- Searches titles, content, excerpts, custom fields (including ACF), taxonomy terms, widgets and theme settings.
- Finds old years, old event dates and any `old => new` terms you list.
- Moves each event date to the same day of the new event: day 1 becomes day 1, keeping the way it was written.
- Flags links and file names that mention an old year or term, without rewriting them.
- Shows each change highlighted before you save it, keeps a history, and can undo.
- Optionally suggests terms by reading a previous copy of the site through its REST API.

## What it doesn't do

- Search trash, the media library, comments, user profiles, theme or plugin files, or other plugins' database tables.
- Read text inside images or PDFs.
- Edit widgets, site settings or taxonomy terms. It reports them; change them in the usual screens.

## Install

1. Download this repository into `wp-content/plugins/blindspot-detector`.
2. Activate **Blindspot Detector**.

Requires WordPress 6.0+ and PHP 7.4+. Using it needs an administrator; saving also needs the `unfiltered_html` capability.

**Back up your database before making bulk edits.** Suggestions come from pattern matching, so read each one before saving. Dates are recognised in English only.

The change history is stored in the `bsd_change_log` option, holds the old and new text of every save, and is removed when the plugin is deleted.

## Configuration

All optional. Put these in a small plugin of your own, or in `wp-content/mu-plugins/`.

```php
// Starting values for the form.
add_filter( 'blindspot_defaults', function ( $defaults ) {
	$defaults['old_start'] = '2026-03-10';
	$defaults['old_url']   = 'https://last-year.example.com/';
	return $defaults;
} );

// Upcoming events to fill the new dates from.
add_filter( 'blindspot_event_dates', function () {
	return array(
		array( 'label' => 'Spring Expo', 'start' => '2027-03-09', 'end' => '2027-03-12' ),
	);
} );

// Also catch short forms such as "EXPO 26".
add_filter( 'blindspot_year_prefixes', function () {
	return array( 'EXPO' );
} );

// More things to suggest from the previous site (label => regex).
add_filter( 'blindspot_suggest_patterns', function ( $patterns ) {
	$patterns['Hall'] = '/\\bHall [A-Z]\\b/';
	return $patterns;
} );

// Compare the lists on two pages (an ACF block with a field of post IDs).
add_filter( 'blindspot_compare_block', function () {
	return array( 'block' => 'acf/speaker-list', 'field' => 'speakers' );
} );
```

Shortcodes from [Easy Accordion](https://wordpress.org/plugins/easy-accordion-free/) are followed, so accordion matches link to the pages that show them.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
