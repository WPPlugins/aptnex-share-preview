<?php
/**
 * Aptnex Share Preview — includes/Lifecycle.php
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
final class Lifecycle {
	public function __construct( private LinkRepository $repository, private PreviewPolicy $policy, private Clock $clock ) {}
	public function upgrade(): void {
		$schema = $this->repository->option( 'aptnex_sp_schema_version' );
		if ( is_wp_error( $schema ) || ( null !== $schema && '1' !== (string) $schema ) ) {
			return;
		}
		if ( null === $schema && $this->repository->install() ) {
			update_option( 'aptnex_sp_schema_version', '1', false );
		}
		$transport = $this->repository->option( 'aptnex_sp_transport_version' );
		if ( null !== $transport ) {
			return;
		}
		// Do not enable the transport until a fresh epoch is durably verified.
		$epoch = wp_generate_uuid4();
		update_option( 'aptnex_sp_epoch', $epoch, false );
		if ( $epoch === $this->repository->option( 'aptnex_sp_epoch' ) ) {
			update_option( 'aptnex_sp_transport_version', '2', false );
		}
	}
	public function activate(): void {
		if ( is_multisite() ) {
			wp_die( esc_html__( 'Aptnex Share Preview currently supports single-site installations only.', 'aptnex-share-preview' ) );
		}
		if ( false !== get_option( 'aptnex_sp_schema_version', false ) && '1' !== (string) get_option( 'aptnex_sp_schema_version' ) ) {
			wp_die( esc_html__( 'The stored schema is unsupported. Restore a compatible plugin version.', 'aptnex-share-preview' ) );
		}
		$transport = $this->repository->option( 'aptnex_sp_transport_version' );
		if ( is_wp_error( $transport ) || ( null !== $transport && '2' !== $transport ) ) {
			wp_die( esc_html__( 'The stored preview transport is unsupported.', 'aptnex-share-preview' ) );
		}
		if ( ! $this->repository->install() ) {
			wp_die( esc_html__( 'Preview storage could not be created.', 'aptnex-share-preview' ) );
		}
		update_option( 'aptnex_sp_schema_version', '1', false );
		$epoch = wp_generate_uuid4();
		update_option( 'aptnex_sp_epoch', $epoch, false );
		if ( $epoch === $this->repository->option( 'aptnex_sp_epoch' ) ) {
			update_option( 'aptnex_sp_transport_version', '2', false );
		}
		$schema = $this->repository->option( 'aptnex_sp_schema_version' );
		if ( $epoch !== $this->repository->epoch() || is_wp_error( $schema ) || '1' !== (string) $schema ) {
			wp_die( esc_html__( 'Activation could not securely initialize preview storage. Try again after resolving the database error.', 'aptnex-share-preview' ) );
		}
		delete_option( 'aptnex_sp_prototype_links' );
	}
	public function deactivate(): void {
		delete_option( 'aptnex_sp_epoch' );
		delete_option( 'aptnex_sp_prototype_links' );
	}
	public function status( string $new_value, string $old, \WP_Post $post ): void {
		if ( ! in_array( $old, array( 'draft', 'pending', 'future' ), true ) || ! $this->policy->eligible( $this->policy->post( $post->ID ) ) ) {
			$this->repository->revoke( $post->ID, $this->clock->now(), 'status' );
		}
	}
	/** Abort the entire update if an old token cannot be invalidated before restoration. */
	public function guard_restoration( array $data, array $postarr ): array {
		$id  = (int) ( $postarr['ID'] ?? 0 );
		$old = $id ? $this->policy->post( $id ) : null;
		if ( $id && ! $old ) {
			wp_die( esc_html__( 'This update was not saved because preview security state could not be checked.', 'aptnex-share-preview' ), '', array( 'response' => 503 ) ); }
		if ( ! $old ) {
			return $data;
		}
		$restoring = ! in_array( $old->post_status, array( 'draft', 'pending', 'future' ), true ) && in_array( $data['post_status'], array( 'draft', 'pending', 'future' ), true );
		if ( $restoring || $old->post_type !== $data['post_type'] ) {
			$row   = $this->repository->get( $id );
			$epoch = $this->repository->option( 'aptnex_sp_epoch' );
			if ( is_wp_error( $epoch ) ) {
				wp_die( esc_html__( 'This update was not saved because preview security state could not be checked.', 'aptnex-share-preview' ), '', array( 'response' => 503 ) ); }
			$can_revive = is_array( $row ) && $row['token_hash'] && $row['activation_epoch'] === $epoch && (int) $row['expires_at'] > $this->clock->now();
			if ( is_wp_error( $row ) || ( $can_revive && is_wp_error( $this->repository->revoke( $id, $this->clock->now(), 'status' ) ) ) ) {
				wp_die( esc_html__( 'This update was not saved because its old preview link could not be invalidated. Resolve the database error and try again.', 'aptnex-share-preview' ), '', array( 'response' => 503 ) );
			}
		}
		return $data;
	}
	public function option_changed( string $name ): void {
		if ( 'aptnex_sp_allowed_types' !== $name ) {
			return;
		}
		$ids = $this->repository->ids();
		if ( is_wp_error( $ids ) ) {
			return;
		}
		foreach ( $ids as $id ) {
			if ( ! $this->policy->eligible( $this->policy->post( $id ) ) ) {
				$this->repository->revoke( $id, $this->clock->now(), 'post_type' );
			}
		}
	}
	/** Revoke removed and previously disabled types before allowing configuration changes. */
	public function before_types_change( mixed $new_value, mixed $old ): mixed {
		$previous = $this->repository->option( 'aptnex_sp_allowed_types' );
		$ids      = $this->repository->ids();
		if ( is_wp_error( $previous ) || is_wp_error( $ids ) ) {
			return $old;
		}
		foreach ( $ids as $id ) {
			$post        = $this->policy->post( $id );
			$was_allowed = null === $previous || ( is_array( $previous ) && $post && in_array( $post->post_type, $previous, true ) );
			$will_allow  = is_array( $new_value ) && $post && in_array( $post->post_type, $new_value, true );
			if ( ! $was_allowed || ! $will_allow ) {
				if ( is_wp_error( $this->repository->revoke( $id, $this->clock->now(), 'post_type' ) ) ) {
					return $old;
				}
			}
		}
		return $new_value;
	}
	public function settings(): void {
		register_setting(
			'aptnex_sp',
			'aptnex_sp_default_duration',
			array(
				'type'              => 'integer',
				'show_in_rest'      => false,
				'sanitize_callback' => function ( $value ) {
					if ( is_scalar( $value ) && preg_match( '/^[0-9]+$/D', (string) $value ) && (int) $value >= 60 && (int) $value <= 7776000 ) {
						return (int) $value;
					}
					add_settings_error( 'aptnex_sp_default_duration', 'invalid_duration', __( 'Expiry must be between one minute and 90 days.', 'aptnex-share-preview' ) );
					return get_option( 'aptnex_sp_default_duration', 172800 );
				},
			)
		);
		register_setting(
			'aptnex_sp',
			'aptnex_sp_allowed_types',
			array(
				'type'              => 'array',
				'show_in_rest'      => false,
				'sanitize_callback' => static function ( $value ) {
					if ( ! is_array( $value ) ) {
						add_settings_error( 'aptnex_sp_allowed_types', 'invalid_types', __( 'Choose valid public post types.', 'aptnex-share-preview' ) );
						return get_option( 'aptnex_sp_allowed_types', array() );
					}
					$result = array();
					foreach ( $value as $name ) {
						$type = is_string( $name ) ? get_post_type_object( $name ) : null;
						if ( ! $type || ! $type->public || ! is_post_type_viewable( $type ) || in_array( $name, array( 'attachment', 'revision' ), true ) ) {
							add_settings_error( 'aptnex_sp_allowed_types', 'invalid_types', __( 'Choose valid public post types.', 'aptnex-share-preview' ) );
							return get_option( 'aptnex_sp_allowed_types', array() );
						}
						$result[] = $name;
					}
					return array_values( array_unique( $result ) );
				},
			)
		);
	}
}
