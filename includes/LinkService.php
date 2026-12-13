<?php
/**
 * Aptnex Share Preview — includes/LinkService.php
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
final class LinkService {
	public function __construct( private LinkRepository $repository, private PreviewPolicy $policy, private Clock $clock ) {}
	public function authorized( int $id, string $token ): bool {
		if ( ! $this->policy->eligible( $this->policy->post( $id ) ) ) {
			return false;
		}
		$row   = $this->repository->get( $id );
		$epoch = $this->repository->epoch();
		return is_array( $row ) && '' !== $epoch && $epoch === $row['activation_epoch'] && null === $row['revoked_at'] && (int) $row['expires_at'] > $this->clock->now() && Token::matches( $row['token_hash'], $token );
	}
	public function metadata( int $id ): array|\WP_Error {
		$permission = $this->policy->permission( $id );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$row = $this->repository->get( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row ) {
			return array(
				'post_id' => $id,
				'version' => 0,
				'status'  => 'none',
			);
		}
		$status = 'active';
		if ( ! $row['token_hash'] || null !== $row['revoked_at'] || '' === $this->repository->epoch() || $row['activation_epoch'] !== $this->repository->epoch() || ! $this->policy->eligible( $this->policy->post( $id ) ) ) {
			$status = 'revoked';
		} elseif ( (int) $row['expires_at'] <= $this->clock->now() ) {
			$status = 'expired';
		}
			return array(
				'post_id'       => $id,
				'version'       => (int) $row['version'],
				'status'        => $status,
				'created_at'    => (int) $row['created_at'],
				'expires_at'    => (int) $row['expires_at'],
				'expires_local' => wp_date( 'c', (int) $row['expires_at'], wp_timezone() ),
				'revoked_at'    => null === $row['revoked_at'] ? null : (int) $row['revoked_at'],
			);
	}
	public function create( int $id, int $expected, array $input ): array|\WP_Error {
		$permission = $this->policy->permission( $id );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$post = $this->policy->post( $id );
		if ( ! $this->policy->eligible( $post ) ) {
			return new \WP_Error( 'aptnex_unavailable', __( 'This post is not available for sharing.', 'aptnex-share-preview' ), array( 'status' => 404 ) );
		}
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return new \WP_Error( 'aptnex_https', __( 'HTTPS is required to share previews.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
		}
		$epoch = $this->repository->epoch();
		if ( '' === $epoch ) {
			return LinkRepository::failure();
		}
		$now     = $this->clock->now();
		$expires = $this->policy->expiry( $input, $now );
		if ( is_wp_error( $expires ) ) {
			return $expires;
		}
		try {
			$token = Token::generate();
		} catch ( \Throwable $error ) {
			return LinkRepository::failure();
		}
		$result = $this->repository->save( $id, $expected, Token::digest( $token ), $expires, get_current_user_id(), $now, $epoch );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $this->policy->eligible( $this->policy->post( $id ) ) || $epoch !== $this->repository->epoch() ) {
			$this->repository->revoke( $id, $now, 'race', $expected + 1 );
			return LinkRepository::conflict();
		}
		$meta = $this->metadata( $id );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}
		if ( $expected + 1 !== $meta['version'] || ! $this->authorized( $id, $token ) ) {
			return LinkRepository::conflict();
		}
		$meta['url'] = add_query_arg( 'aptnex_share', $id, home_url( '/' ) ) . '#aptnex_token=' . $token;
		return $meta;
	}
	public function revoke( int $id, int $expected ): array|\WP_Error {
		$permission = $this->policy->permission( $id );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$result = $this->repository->revoke( $id, $this->clock->now(), 'manual', $expected );
		return is_wp_error( $result ) ? $result : $this->metadata( $id );
	}
}
