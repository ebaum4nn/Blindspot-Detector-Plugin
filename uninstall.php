<?php
/** Removes the saved change history when the plugin is deleted. */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bsd_change_log' );
