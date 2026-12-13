<?php
/**
 * Aptnex Share Preview — includes/RestController.php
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
final class RestController {
	public function __construct( private LinkService $service, private PreviewPolicy $policy ) {}
	public function register(): void {
		$id      = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => PHP_INT_MAX,
		);
		$version = array(
			'type'     => 'integer',
			'minimum'  => 0,
			'maximum'  => PHP_INT_MAX - 1,
			'required' => true,
		);
		register_rest_route(
			'aptnex-share-preview/v1',
			'/posts/(?P<id>\d+)/link',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array( 'id' => $id ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'id'               => $id,
						'expected_version' => $version,
						'duration_seconds' => array(
							'type'    => 'integer',
							'minimum' => 60,
							'maximum' => 7776000,
						),
						'expires_at'       => array( 'type' => 'string' ),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'revoke' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'id'               => $id,
						'expected_version' => array_merge( $version, array( 'minimum' => 1 ) ),
					),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'headers' ), 10, 3 );
	}
	public function permission( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'aptnex_login', __( 'Authentication is required.', 'aptnex-share-preview' ), array( 'status' => 401 ) );
		}
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new \WP_Error( 'aptnex_nonce', __( 'The security check failed. Reload and try again.', 'aptnex-share-preview' ), array( 'status' => 403 ) );
		}
		return $this->policy->permission( (int) $request->get_url_params()['id'] );
	}
	private function validate_input( \WP_REST_Request $request, array $allowed ): true|\WP_Error {
		// Mutations take JSON only; reject query/body ambiguity and unknown fields.
		$query = $request->get_query_params();
		if ( isset( $query['rest_route'] ) && $query['rest_route'] === $request->get_route() ) {
			unset( $query['rest_route'] );
		}
		if ( isset( $query['_locale'] ) && in_array( $query['_locale'], array( 'user', 'site' ), true ) ) {
			unset( $query['_locale'] );
		}
		if ( $query || $request->get_body_params() || ! $request->is_json_content_type() ) {
			return new \WP_Error( 'aptnex_input', __( 'Send a JSON body without query parameters.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
		}
		$input = json_decode( $request->get_body(), true );
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), $allowed ) ) {
			return new \WP_Error( 'aptnex_input', __( 'Unexpected request fields.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
		}
		foreach ( array( 'expected_version', 'duration_seconds' ) as $key ) {
			if ( array_key_exists( $key, $input ) && ! is_int( $input[ $key ] ) ) {
				return new \WP_Error( 'aptnex_input', __( 'Expected whole-number values.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
			}
		}
		if ( array_key_exists( 'expires_at', $input ) && ! is_string( $input['expires_at'] ) ) {
			return new \WP_Error( 'aptnex_input', __( 'Expected a date with timezone offset.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
		}
		return true;
	}
	public function get( \WP_REST_Request $request ): mixed {
		return rest_ensure_response( $this->service->metadata( (int) $request->get_url_params()['id'] ) );
	}
	public function create( \WP_REST_Request $request ): mixed {
		$valid = $this->validate_input( $request, array( 'expected_version', 'duration_seconds', 'expires_at' ) );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		return rest_ensure_response( $this->service->create( (int) $request->get_url_params()['id'], (int) $request['expected_version'], $request->get_json_params() ) );
	}
	public function revoke( \WP_REST_Request $request ): mixed {
		$valid = $this->validate_input( $request, array( 'expected_version' ) );
		return is_wp_error( $valid ) ? $valid : rest_ensure_response( $this->service->revoke( (int) $request->get_url_params()['id'], (int) $request['expected_version'] ) );
	}
	public function headers( mixed $response, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		if ( str_starts_with( $request->get_route(), '/aptnex-share-preview/v1/' ) ) {
			$response = rest_ensure_response( $response );
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
		}
		return $response;
	}
}
