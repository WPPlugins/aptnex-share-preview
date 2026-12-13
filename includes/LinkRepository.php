<?php
/**
 * Aptnex Share Preview — includes/LinkRepository.php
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
final class LinkRepository {
	private string $table;
	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'aptnex_sp_links';
	}
	public function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$this->table} (
post_id bigint(20) unsigned NOT NULL,
token_hash char(64) DEFAULT NULL,
version bigint(20) unsigned NOT NULL,
activation_epoch char(36) NOT NULL,
created_at bigint(20) unsigned NOT NULL,
expires_at bigint(20) unsigned NOT NULL,
created_by bigint(20) unsigned NOT NULL,
revoked_at bigint(20) unsigned DEFAULT NULL,
revoke_reason varchar(32) NOT NULL DEFAULT '',
PRIMARY KEY  (post_id),
KEY expires_at (expires_at),
KEY created_by (created_by)
) {$charset};"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative security/schema read; caching could delay revocation or hide write failures.
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table ) ) ) === $this->table;
	}
	public function option( string $name ): mixed {
		global $wpdb;
		$old = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative security/schema read; caching could delay revocation or hide write failures.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $old );
		if ( $error ) {
			return self::failure();
		}
		return null === $value ? null : maybe_unserialize( $value );
	}
	private function schema_current(): bool {
		$value = $this->option( 'aptnex_sp_schema_version' );
		return ! is_wp_error( $value ) && '1' === (string) $value;
	}
	public function epoch(): string {
		if ( '2' !== $this->option( 'aptnex_sp_transport_version' ) ) {
			return '';
		}
		$value = $this->option( 'aptnex_sp_epoch' );
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9-]{36}$/D', $value ) ? $value : '';
	}
	public function get( int $id ): array|\WP_Error|null {
		if ( ! $this->schema_current() ) {
			return self::failure();
		}
		global $wpdb;
		$old = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative security/schema read; caching could delay revocation or hide write failures.
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $this->table, $id ), ARRAY_A );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $old );
		return $error ? self::failure() : $row;
	}
	public static function failure(): \WP_Error {
		return new \WP_Error( 'aptnex_storage', __( 'Preview storage is unavailable.', 'aptnex-share-preview' ), array( 'status' => 500 ) );
	}
	public static function conflict(): \WP_Error {
		return new \WP_Error( 'aptnex_conflict', __( 'The link changed. Reload its status before trying again.', 'aptnex-share-preview' ), array( 'status' => 409 ) );
	}
	public function save( int $id, int $expected, string $hash, int $expires, int $creator, int $now, string $epoch ): true|\WP_Error {
		if ( ! $this->schema_current() || '' === $epoch || $epoch !== $this->epoch() ) {
			return self::failure();
		}
		global $wpdb;
		$old = $wpdb->suppress_errors( true );
		if ( 0 === $expected ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic or lifecycle write to the plugin-owned table; all authorization reads bypass caches.
			$result = $wpdb->insert(
				$this->table,
				array(
					'post_id'          => $id,
					'token_hash'       => $hash,
					'version'          => 1,
					'activation_epoch' => $epoch,
					'created_at'       => $now,
					'expires_at'       => $expires,
					'created_by'       => $creator,
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic or lifecycle write to the plugin-owned table; all authorization reads bypass caches.
			$result = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET token_hash=%s, version=version+1, activation_epoch=%s, created_at=%d, expires_at=%d, created_by=%d, revoked_at=NULL, revoke_reason=\'\' WHERE post_id=%d AND version=%d', $this->table, $hash, $epoch, $now, $expires, $creator, $id, $expected ) );
		}
		$wpdb->suppress_errors( $old );
		if ( 1 === $result ) {
			return true;
		}
		$row = $this->get( $id );
		if ( is_wp_error( $row ) || ( false === $result && ! ( 0 === $expected && is_array( $row ) ) ) ) {
			return self::failure();
		}
		return self::conflict();
	}
	public function revoke( int $id, int $now, string $reason, ?int $version = null ): true|\WP_Error {
		if ( ! $this->schema_current() ) {
			return self::failure(); }
		global $wpdb;
		if ( ! in_array( $reason, array( 'manual', 'status', 'post_type', 'race' ), true ) ) {
			return self::failure();
		}
		$old = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic or lifecycle write to the plugin-owned table; all authorization reads bypass caches.
		$result = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET token_hash=NULL, version=version+1, revoked_at=%d, revoke_reason=%s WHERE post_id=%d AND (%d=0 OR version=%d)', $this->table, $now, $reason, $id, null === $version ? 0 : 1, $version ?? 0 ) );
		$wpdb->suppress_errors( $old );
		if ( false === $result ) {
			return self::failure();
		}
		return null === $version || 1 === $result ? true : self::conflict();
	}
	public function delete( int $id ): void {
		if ( ! $this->schema_current() ) {
			return; }
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic or lifecycle write to the plugin-owned table; all authorization reads bypass caches.
		$wpdb->delete( $this->table, array( 'post_id' => $id ), array( '%d' ) );
	}
	public function candidates( int $before, int $limit ): array|\WP_Error {
		if ( ! $this->schema_current() ) {
			return self::failure(); }
		global $wpdb;
		$old = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative security/schema read; caching could delay revocation or hide write failures.
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE post_id < %d ORDER BY post_id DESC LIMIT %d', $this->table, $before, min( 100, max( 1, $limit ) ) ) );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $old );
		return $error ? self::failure() : array_map( 'intval', $ids );
	}
	public function ids(): array|\WP_Error {
		if ( ! $this->schema_current() ) {
			return self::failure(); }
		global $wpdb;
		$old = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative security/schema read; caching could delay revocation or hide write failures.
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE token_hash IS NOT NULL', $this->table ) );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $old );
		return $error ? self::failure() : array_map( 'intval', $ids );
	}
}
