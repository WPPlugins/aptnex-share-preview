<?php
/**
 * Aptnex Share Preview — uninstall.php
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
/** Remove only Aptnex Share Preview data on single-site uninstall. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( is_multisite() ) {
	return;
}
global $wpdb;
$aptnex_sp_table = $wpdb->prefix . 'aptnex_sp_links';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Intentional removal of this plugin's identifier-prepared table during guarded uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $aptnex_sp_table ) );
foreach ( array( 'aptnex_sp_schema_version', 'aptnex_sp_transport_version', 'aptnex_sp_epoch', 'aptnex_sp_default_duration', 'aptnex_sp_allowed_types', 'aptnex_sp_prototype_links' ) as $aptnex_sp_option ) {
	delete_option( $aptnex_sp_option );
}
