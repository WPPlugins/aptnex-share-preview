<?php
/**
 * Aptnex Share Preview — includes/PreviewPolicy.php
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
namespace Aptnex\SharePreview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class PreviewPolicy {
	public function __construct( private LinkRepository $repository ) {}
	public function post( int $id ): ?\WP_Post {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative security/schema read; caching could delay revocation or hide write failures.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d", $id ) );
		return $row ? new \WP_Post( $row ) : null;
	}
	public function eligible( ?\WP_Post $post ): bool {
		if ( ! $post || ! in_array( $post->post_status, array( 'draft', 'pending', 'future' ), true ) || in_array( $post->post_type, array( 'attachment', 'revision' ), true ) ) {
			return false;
		}
		$type    = get_post_type_object( $post->post_type );
		$allowed = $this->repository->option( 'aptnex_sp_allowed_types' );
		if ( is_wp_error( $allowed ) ) {
			return false;
		}
		return $type && $type->public && is_post_type_viewable( $type ) && ( null === $allowed || ( is_array( $allowed ) && in_array( $post->post_type, $allowed, true ) ) );
	}
	public function permission( int $id ): true|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'aptnex_login', __( 'Authentication is required.', 'aptnex-share-preview' ), array( 'status' => 401 ) );
		}
		$post = $this->post( $id );
		$type = $post ? get_post_type_object( $post->post_type ) : null;
		if ( ! $type || ! current_user_can( 'edit_post', $id ) || ! current_user_can( $type->cap->publish_posts ) ) {
			return new \WP_Error( 'aptnex_forbidden', __( 'You cannot manage this preview.', 'aptnex-share-preview' ), array( 'status' => 403 ) );
		}
		return true;
	}
	public function expiry( array $input, int $now ): int|\WP_Error {
		$error = new \WP_Error( 'aptnex_expiry', __( 'Choose a duration between one minute and 90 days, or a valid date with an explicit timezone offset within that range.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
		if ( isset( $input['duration_seconds'], $input['expires_at'] ) ) {
			return $error;
		}
		if ( array_key_exists( 'expires_at', $input ) ) {
			$value = $input['expires_at'];
			if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:0\d|1[0-4]):[0-5]\d)$/D', $value ) ) {
				return $error;
			}
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:sP', str_replace( 'Z', '+00:00', $value ) );
			if ( ! $date || $date->format( 'Y-m-d\TH:i:sP' ) !== str_replace( 'Z', '+00:00', $value ) ) {
				return $error;
			}
			$seconds = $date->getTimestamp() - $now;
		} else {
			$seconds = $input['duration_seconds'] ?? $this->repository->option( 'aptnex_sp_default_duration' ) ?? 172800;
			if ( is_wp_error( $seconds ) ) {
				return $seconds;
			}
			if ( ! array_key_exists( 'duration_seconds', $input ) && is_string( $seconds ) && ctype_digit( $seconds ) ) {
				$seconds = (int) $seconds;
			}
			if ( ! is_int( $seconds ) ) {
				return $error;
			}
		}
		return $seconds >= 60 && $seconds <= 7776000 ? $now + $seconds : $error;
	}
}
