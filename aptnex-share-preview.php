<?php
/**
 * Plugin Name: Aptnex Share Preview
 * Description: Share unpublished content through expiring, revocable preview links.
 * Version: 0.2.2
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright: (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * @package Aptnex\SharePreview
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Domain Path: /languages
 * Text Domain: aptnex-share-preview
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'APTNEX_SP_VERSION', '0.2.2' );

foreach ( array( 'Clock', 'Token', 'LinkRepository', 'PreviewPolicy', 'LinkService', 'Lifecycle', 'RestController', 'PreviewTransport', 'PreviewRenderer' ) as $aptnex_sp_component ) {
	require_once __DIR__ . '/includes/' . $aptnex_sp_component . '.php';
}
require_once __DIR__ . '/includes/Admin/Screens.php';
$aptnex_sp_repository = new \Aptnex\SharePreview\LinkRepository();
$aptnex_sp_clock      = new \Aptnex\SharePreview\Clock();
$aptnex_sp_policy     = new \Aptnex\SharePreview\PreviewPolicy( $aptnex_sp_repository );
$aptnex_sp_service    = new \Aptnex\SharePreview\LinkService( $aptnex_sp_repository, $aptnex_sp_policy, $aptnex_sp_clock );
$aptnex_sp_lifecycle  = new \Aptnex\SharePreview\Lifecycle( $aptnex_sp_repository, $aptnex_sp_policy, $aptnex_sp_clock );
register_activation_hook( __FILE__, array( $aptnex_sp_lifecycle, 'activate' ) );
register_deactivation_hook( __FILE__, array( $aptnex_sp_lifecycle, 'deactivate' ) );
if ( ! is_multisite() ) {
	add_action( 'plugins_loaded', array( $aptnex_sp_lifecycle, 'upgrade' ) );
	add_action( 'init', array( $aptnex_sp_lifecycle, 'settings' ) );
	add_action( 'transition_post_status', array( $aptnex_sp_lifecycle, 'status' ), 10, 3 );
	add_filter( 'wp_insert_post_data', array( $aptnex_sp_lifecycle, 'guard_restoration' ), 10, 2 );
	add_action( 'before_delete_post', array( $aptnex_sp_repository, 'delete' ) );
	add_filter( 'pre_update_option_aptnex_sp_allowed_types', array( $aptnex_sp_lifecycle, 'before_types_change' ), 10, 2 );
	add_action( 'updated_option', array( $aptnex_sp_lifecycle, 'option_changed' ) );
	add_action( 'added_option', array( $aptnex_sp_lifecycle, 'option_changed' ) );
	add_action( 'rest_api_init', array( new \Aptnex\SharePreview\RestController( $aptnex_sp_service, $aptnex_sp_policy ), 'register' ) );
	( new \Aptnex\SharePreview\PreviewTransport( $aptnex_sp_repository, $aptnex_sp_service ) )->register();
	( new \Aptnex\SharePreview\PreviewRenderer( $aptnex_sp_service ) )->register();
	( new \Aptnex\SharePreview\Admin\Screens( $aptnex_sp_repository, $aptnex_sp_policy, $aptnex_sp_service ) )->register();
}
unset( $aptnex_sp_repository, $aptnex_sp_clock, $aptnex_sp_policy, $aptnex_sp_service, $aptnex_sp_lifecycle );
