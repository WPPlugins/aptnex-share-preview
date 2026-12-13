<?php
/**
 * Aptnex Share Preview — includes/Admin/Screens.php
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
namespace Aptnex\SharePreview\Admin;

use Aptnex\SharePreview\{LinkRepository, PreviewPolicy, LinkService};
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Screens {
	public function __construct( private LinkRepository $repository, private PreviewPolicy $policy, private LinkService $service ) {}
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menus' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_boxes' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_aptnex_sp_settings', array( $this, 'save_settings' ) );
	}
	public function types(): array {
		return array_filter( get_post_types( array( 'public' => true ), 'objects' ), static fn( $type ) => ! in_array( $type->name, array( 'attachment', 'revision' ), true ) && is_post_type_viewable( $type ) );
	}
	private function can_share(): bool {
		foreach ( $this->types() as $type ) {
			if ( current_user_can( $type->cap->publish_posts ) ) {
				return true;
			}
		}
		return false;
	}
	public function menus(): void {
		if ( $this->can_share() ) {
			add_management_page( __( 'Preview Links', 'aptnex-share-preview' ), __( 'Preview Links', 'aptnex-share-preview' ), 'read', 'aptnex-share-preview', array( $this, 'dashboard' ) );
		}
		add_options_page( __( 'Share Preview', 'aptnex-share-preview' ), __( 'Share Preview', 'aptnex-share-preview' ), 'manage_options', 'aptnex-share-preview-settings', array( $this, 'settings' ) );
	}
	public function meta_boxes( string $type, \WP_Post $post ): void {
		if ( ! isset( $this->types()[ $type ] ) || is_wp_error( $this->policy->permission( $post->ID ) ) || use_block_editor_for_post( $post ) ) {
			return;
		}
		add_meta_box(
			'aptnex-sp-preview',
			__( 'Share Preview', 'aptnex-share-preview' ),
			static function ( $post ) {
				echo '<div class="aptnex-sp-editor" data-post-id="' . esc_attr( (string) ( $post->ID ) ) . '" data-post-status="' . esc_attr( $post->post_status ) . '" data-post-type="' . esc_attr( $post->post_type ) . '"></div><noscript>' . esc_html__( 'Enable JavaScript to manage preview links.', 'aptnex-share-preview' ) . '</noscript>';
			},
			$type,
			'side',
			'default'
		);
	}
	public function assets( string $hook ): void {
		$screen    = get_current_screen();
		$editor    = $screen && 'post' === $screen->base && isset( $this->types()[ $screen->post_type ] );
		$dashboard = 'tools_page_aptnex-share-preview' === $hook;
		if ( ! $editor && ! $dashboard ) {
			return;
		}
		$post = $editor ? get_post() : null;
		if ( $editor && ( ! $post || is_wp_error( $this->policy->permission( $post->ID ) ) ) ) {
			return;
		}
		$url = plugins_url( 'assets/', dirname( __DIR__, 2 ) . '/aptnex-share-preview.php' );
		wp_enqueue_style( 'aptnex-sp-admin', $url . 'admin.css', array( 'wp-components' ), APTNEX_SP_VERSION );
		wp_enqueue_script( 'aptnex-sp-time', $url . 'time.js', array(), APTNEX_SP_VERSION, true );
		$deps = array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-a11y', 'aptnex-sp-time' );
		if ( $editor && $screen->is_block_editor() ) {
			$deps = array_merge( $deps, array( 'wp-plugins', 'wp-editor', 'wp-data' ) );
		}
		wp_enqueue_script( 'aptnex-sp-admin', $url . 'admin.js', $deps, APTNEX_SP_VERSION, true );
		$allowed = $this->repository->option( 'aptnex_sp_allowed_types' );
		wp_localize_script(
			'aptnex-sp-admin',
			'aptnexSP',
			array(
				'root'            => rest_url( 'aptnex-share-preview/v1/posts/' ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'postId'          => $post ? $post->ID : 0,
				'blockEditor'     => $editor && $screen->is_block_editor(),
				'allowedTypes'    => is_wp_error( $allowed ) ? array() : ( is_array( $allowed ) ? array_values( array_intersect( array_keys( $this->types() ), $allowed ) ) : array_keys( $this->types() ) ),
				'timezone'        => wp_timezone()->getName(),
				'defaultDuration' => (int) get_option( 'aptnex_sp_default_duration', 172800 ),
			)
		);
		wp_set_script_translations( 'aptnex-sp-admin', 'aptnex-share-preview' );
	}
	public function dashboard_rows( int $before, string $filter ): array {
		$rows = array();
		do {
			$ids = $this->repository->candidates( $before, 100 );
			if ( is_wp_error( $ids ) ) {
				return array(
					'rows'  => array(),
					'error' => true,
					'next'  => 0,
				);
			}
			foreach ( $ids as $id ) {
				$before = $id;
				$meta   = $this->service->metadata( $id );
				if ( is_wp_error( $meta ) && 500 <= (int) ( $meta->get_error_data()['status'] ?? 0 ) ) {
					return array(
						'rows'  => array(),
						'next'  => 0,
						'error' => true,
					);
				}
				if ( is_wp_error( $meta ) || ( 'all' !== $filter && $filter !== $meta['status'] ) ) {
					continue;
				}
				$rows[] = $meta;
				if ( count( $rows ) > 20 ) {
					return array(
						'rows'  => array_slice( $rows, 0, 20 ),
						'next'  => $rows[19]['post_id'],
						'error' => false,
					);
				}
			}
			$batch_size = count( $ids );
		} while ( 100 === $batch_size );
		return array(
			'rows'  => $rows,
			'next'  => 0,
			'error' => false,
		);
	}
	private function status_label( string $status ): string {
		return match ( $status ) {
			'active' => __( 'Active', 'aptnex-share-preview' ), 'expired' => __( 'Expired', 'aptnex-share-preview' ), 'revoked' => __( 'Revoked', 'aptnex-share-preview' ), default => __( 'No link', 'aptnex-share-preview' ) };
	}
	public function dashboard(): void {
		if ( ! $this->can_share() ) {
			wp_die( esc_html__( 'You cannot manage preview links.', 'aptnex-share-preview' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, validated dashboard filter.
		$filter = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		if ( ! in_array( $filter, array( 'all', 'active', 'expired', 'revoked' ), true ) ) {
			$filter = 'all';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, bounded pagination cursor.
		$before = isset( $_GET['before'] ) && is_scalar( $_GET['before'] ) ? absint( $_GET['before'] ) : PHP_INT_MAX;
		$before = $before > 0 ? $before : PHP_INT_MAX;
		$page   = $this->dashboard_rows( $before, $filter );
		echo '<div class="wrap"><h1>' . esc_html__( 'Preview Links', 'aptnex-share-preview' ) . '</h1><p>' . esc_html__( 'Manage links for content you can edit and publish. Previously generated URLs are not stored; regenerate in the editor when you need a new copy.', 'aptnex-share-preview' ) . '</p>';
		echo '<form method="get"><input type="hidden" name="page" value="aptnex-share-preview"><label for="aptnex-status">' . esc_html__( 'Link status', 'aptnex-share-preview' ) . '</label> <select id="aptnex-status" name="status">';
		foreach ( array( 'all', 'active', 'expired', 'revoked' ) as $status ) {
			echo '<option value="' . esc_attr( $status ) . '" ' . selected( $status, $filter, false ) . '>' . esc_html( 'all' === $status ? __( 'All', 'aptnex-share-preview' ) : $this->status_label( $status ) ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'aptnex-share-preview' ), 'secondary', '', false );
		echo '</form><br>';
		if ( $page['error'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Preview storage is unavailable. Try again later.', 'aptnex-share-preview' ) . '</p></div>';
		}
		echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Preview links you can manage', 'aptnex-share-preview' ) . '</caption><thead><tr>';
		foreach ( array( __( 'Content', 'aptnex-share-preview' ), __( 'Type', 'aptnex-share-preview' ), __( 'Status', 'aptnex-share-preview' ), __( 'Expires (site timezone)', 'aptnex-share-preview' ), __( 'Actions', 'aptnex-share-preview' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $page['rows'] as $meta ) {
			$post = $this->policy->post( $meta['post_id'] );
			if ( ! $post ) {
				continue;
			}
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( $post->post_title ? $post->post_title : __( '(no title)', 'aptnex-share-preview' ) ) . '</a></td><td>' . esc_html( get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type ) . '</td><td id="aptnex-status-' . esc_attr( (string) ( $post->ID ) ) . '">' . esc_html( $this->status_label( $meta['status'] ) ) . '</td><td>' . esc_html( $meta['expires_local'] ) . '</td><td><div class="aptnex-sp-row" data-post-id="' . esc_attr( (string) ( $post->ID ) ) . '" data-version="' . esc_attr( (string) ( $meta['version'] ) ) . '" data-status="' . esc_attr( $meta['status'] ) . '"></div></td></tr>';
		}
		if ( ! $page['rows'] ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No matching preview links.', 'aptnex-share-preview' ) . '</td></tr>';
		}
		echo '</tbody></table><p>';
		if ( PHP_INT_MAX !== $before ) {
			echo '<a class="button" href="' . esc_url(
				add_query_arg(
					array(
						'page'   => 'aptnex-share-preview',
						'status' => $filter,
					),
					admin_url( 'tools.php' )
				)
			) . '">' . esc_html__( 'Newest links', 'aptnex-share-preview' ) . '</a> ';
		}
		if ( $page['next'] ) {
			echo '<a class="button" href="' . esc_url(
				add_query_arg(
					array(
						'page'   => 'aptnex-share-preview',
						'status' => $filter,
						'before' => $page['next'],
					),
					admin_url( 'tools.php' )
				)
			) . '">' . esc_html__( 'Older links', 'aptnex-share-preview' ) . '</a>';
		}
		echo '</p><noscript>' . esc_html__( 'Enable JavaScript to revoke links here.', 'aptnex-share-preview' ) . '</noscript></div>';
	}
	public function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change these settings.', 'aptnex-share-preview' ), '', array( 'response' => 403 ) );
		}
		$seconds = (int) get_option( 'aptnex_sp_default_duration', 172800 );
		$unit    = 0 === $seconds % 86400 ? 86400 : ( 0 === $seconds % 3600 ? 3600 : ( 0 === $seconds % 60 ? 60 : 1 ) );
		$allowed = $this->repository->option( 'aptnex_sp_allowed_types' );
		echo '<div class="wrap"><h1>' . esc_html__( 'Aptnex Share Preview Settings', 'aptnex-share-preview' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only enum controlling a notice; no state change.
		$notice = isset( $_GET['saved'] ) && is_string( $_GET['saved'] ) ? sanitize_key( $_GET['saved'] ) : '';
		if ( in_array( $notice, array( 'yes', 'invalid' ), true ) ) {
			echo '<div class="notice ' . ( 'yes' === $notice ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( 'yes' === $notice ? __( 'Settings saved. Existing link deadlines are unchanged.', 'aptnex-share-preview' ) : __( 'Settings could not be fully saved. Check the values and reload before trying again.', 'aptnex-share-preview' ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aptnex_sp_settings">';
		wp_nonce_field( 'aptnex_sp_settings' );
		echo '<table class="form-table" role="presentation"><tr><th><label for="aptnex-duration">' . esc_html__( 'Default expiry', 'aptnex-share-preview' ) . '</label></th><td><input id="aptnex-duration" name="duration_value" type="number" min="1" max="7776000" step="1" required value="' . esc_attr( (string) ( $seconds / $unit ) ) . '"> <label class="screen-reader-text" for="aptnex-unit">' . esc_html__( 'Duration unit', 'aptnex-share-preview' ) . '</label><select id="aptnex-unit" name="duration_unit">';
		foreach ( array(
			60    => __( 'Minutes', 'aptnex-share-preview' ),
			3600  => __( 'Hours', 'aptnex-share-preview' ),
			86400 => __( 'Days', 'aptnex-share-preview' ),
			1     => __( 'Seconds', 'aptnex-share-preview' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( (string) ( $value ) ) . '" ' . selected( $value, $unit, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'One minute to 90 days. This default applies only to newly generated links.', 'aptnex-share-preview' ) . '</p></td></tr><tr><th>' . esc_html__( 'Allowed content types', 'aptnex-share-preview' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Allowed content types', 'aptnex-share-preview' ) . '</legend>';
		foreach ( $this->types() as $type ) {
			echo '<label><input type="checkbox" name="allowed_types[]" value="' . esc_attr( $type->name ) . '" ' . checked( null === $allowed || ( is_array( $allowed ) && in_array( $type->name, $allowed, true ) ), true, false ) . '> ' . esc_html( $type->labels->name ) . '</label><br>';
		}
		echo '<p class="description">' . esc_html__( 'Removing a content type revokes its links permanently. Re-enabling the type does not restore them. With no types selected, sharing is disabled.', 'aptnex-share-preview' ) . '</p></fieldset></td></tr></table>';
		submit_button( __( 'Save Settings', 'aptnex-share-preview' ) );
		echo '</form></div>';
	}
	public function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change these settings.', 'aptnex-share-preview' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aptnex_sp_settings' );
		$input = wp_unslash( $_POST );
		$value = $input['duration_value'] ?? null;
		$unit  = $input['duration_unit'] ?? null;
		$types = $input['allowed_types'] ?? array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Raw transport input is strictly compared/parsed below, never output or interpolated into SQL.
		$valid   = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && is_string( $value ) && preg_match( '/^[1-9][0-9]{0,6}$/D', $value ) && in_array( $unit, array( '1', '60', '3600', '86400' ), true ) && is_array( $types );
		$seconds = $valid ? (int) $value * (int) $unit : 0;
		$valid   = $valid && $seconds >= 60 && $seconds <= 7776000;
		foreach ( is_array( $types ) ? $types : array() as $type ) {
			if ( ! is_string( $type ) || ! isset( $this->types()[ $type ] ) ) {
				$valid = false;
			}
		}
		if ( $valid ) {
			$types = array_values( array_unique( $types ) );
			update_option( 'aptnex_sp_default_duration', $seconds, false );
			update_option( 'aptnex_sp_allowed_types', $types, false );
			$stored_duration = $this->repository->option( 'aptnex_sp_default_duration' );
			$stored_types    = $this->repository->option( 'aptnex_sp_allowed_types' );
			$valid           = ! is_wp_error( $stored_duration ) && ! is_wp_error( $stored_types ) && (int) $stored_duration === $seconds && $stored_types === $types;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'aptnex-share-preview-settings',
					'saved' => $valid ? 'yes' : 'invalid',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
