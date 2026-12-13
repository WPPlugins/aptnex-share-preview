<?php
/**
 * Aptnex Share Preview — includes/PreviewTransport.php
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
/** Fragment-to-POST preview exchange. Only cookies authorize rendered content. */
namespace Aptnex\SharePreview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PreviewTransport {
	public function __construct( private LinkRepository $repository, private LinkService $service ) {}

	public static function origin( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$port = isset( $parts['port'] ) && 443 !== $parts['port'] ? ':' . $parts['port'] : '';
		return 'https://' . strtolower( $parts['host'] ) . $port;
	}

	public static function cookie_name( int $id ): string {
		return '__Host-aptnex_sp_' . substr( hash( 'sha256', home_url( '/' ) ), 0, 12 ) . '_' . $id;
	}

	public static function viewer_url( int $id, ?int $page = null ): string {
		$post = get_post( $id );
		$args = array(
			'preview'     => 1,
			'aptnex_view' => 1,
		);
		$args[ $post && 'page' === $post->post_type ? 'page_id' : 'p' ] = $id;
		if ( $post && ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			$args['post_type'] = $post->post_type;
		}
		if ( null !== $page ) {
			$args['page'] = $page;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	public function register(): void {
		add_action( 'parse_request', array( $this, 'bootstrap' ), -10 );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	private function headers(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache bypass marker.
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	public function bootstrap( \WP $wp ): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Strictly parsed transport input, never reflected.
		$raw       = $_SERVER['QUERY_STRING'] ?? '';
		$has_entry = false;
		foreach ( explode( '&', $raw ) as $part ) {
			$name = urldecode( explode( '=', $part, 2 )[0] );
			if ( 'aptnex_share' === $name || str_starts_with( $name, 'aptnex_share[' ) ) {
				$has_entry = true;
			}
		}
		if ( ! $has_entry ) {
			return;
		}
		$this->headers();
		// The entry document is always isolated, even if an old viewer cookie exists.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Strict transport comparisons; not output.
		$method = $_SERVER['REQUEST_METHOD'] ?? '';
		if ( ! is_ssl() || '' === self::origin( home_url() ) || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || $wp->request || ! preg_match( '/^aptnex_share=([1-9][0-9]{0,17})$/D', $raw, $match ) ) {
			status_header( 404 );
			echo esc_html__( 'Preview unavailable.', 'aptnex-share-preview' );
			exit;
		}
		$asset = add_query_arg( 'ver', APTNEX_SP_VERSION, plugins_url( 'assets/bootstrap.js', dirname( __DIR__ ) . '/aptnex-share-preview.php' ) );
		if ( self::origin( $asset ) !== self::origin( home_url() ) ) {
			status_header( 503 );
			echo esc_html__( 'Preview unavailable.', 'aptnex-share-preview' );
			exit;
		}
		$nonce = bin2hex( random_bytes( 18 ) );
		header( "Content-Security-Policy: default-src 'none'; script-src 'nonce-{$nonce}'; connect-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'" );
		header( 'Content-Type: text/html; charset=UTF-8' );
		status_header( 200 );
		if ( 'HEAD' === $method ) {
			exit;
		}
		$endpoint = rest_url( 'aptnex-share-preview/v1/previews/' . $match[1] . '/session' );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html__( 'Opening preview', 'aptnex-share-preview' ) . '</title></head><body data-endpoint="' . esc_url( $endpoint ) . '" data-failure="' . esc_attr__( 'Preview unavailable. Check the link and enable JavaScript and cookies.', 'aptnex-share-preview' ) . '"><h1>' . esc_html__( 'Opening preview', 'aptnex-share-preview' ) . '</h1><p id="aptnex-preview-status" role="status" aria-live="polite">' . esc_html__( 'Opening your preview…', 'aptnex-share-preview' ) . '</p><noscript>' . esc_html__( 'JavaScript and cookies are required to open this preview.', 'aptnex-share-preview' ) . '</noscript><script nonce="' . esc_attr( $nonce ) . '" src="' . esc_url( $asset ) . '" defer></script></body></html>';
		exit;
	}

	public function routes(): void {
		register_rest_route(
			'aptnex-share-preview/v1',
			'/previews/(?P<id>[1-9][0-9]{0,17})/session',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'permission' ),
				'callback'            => array( $this, 'exchange' ),
			)
		);
	}

	public function permission( \WP_REST_Request $request ): true|\WP_Error {
		$origin = self::origin( home_url() );
		$site   = $request->get_header( 'Sec-Fetch-Site' ) ?? '';
		if ( ! is_ssl() || '' === $origin || $origin !== $request->get_header( 'Origin' ) || ( '' !== $site && 'same-origin' !== $site ) ) {
			return new \WP_Error( 'aptnex_origin', __( 'The preview exchange requires a same-origin secure request.', 'aptnex-share-preview' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public function exchange( \WP_REST_Request $request ): mixed {
		$query = $request->get_query_params();
		if ( ( $query['rest_route'] ?? '' ) === $request->get_route() ) {
			unset( $query['rest_route'] );
		}
		$input = json_decode( $request->get_body(), true );
		if ( $query || $request->get_body_params() || ! $request->is_json_content_type() || strlen( $request->get_body() ) > 1024 || ! is_array( $input ) || array_keys( $input ) !== array( 'token' ) || ! Token::valid( $input['token'] ) ) {
			return new \WP_Error( 'aptnex_input', __( 'Invalid preview exchange.', 'aptnex-share-preview' ), array( 'status' => 400 ) );
		}
		$id  = (int) $request->get_url_params()['id'];
		$row = $this->repository->get( $id );
		if ( ! is_array( $row ) || ! Token::matches( $row['token_hash'], $input['token'] ) || ! $this->service->authorized( $id, $input['token'] ) ) {
			return new \WP_Error( 'aptnex_unavailable', __( 'Preview unavailable.', 'aptnex-share-preview' ), array( 'status' => 404 ) );
		}
		if ( headers_sent() || ! setcookie(
			self::cookie_name( $id ),
			$input['token'],
			array(
				'expires'  => (int) $row['expires_at'],
				'path'     => '/',
				'secure'   => true,
				'httponly' => true,
				'samesite' => 'Strict',
			)
		) ) {
			return new \WP_Error( 'aptnex_cookie', __( 'Preview unavailable.', 'aptnex-share-preview' ), array( 'status' => 503 ) );
		}
		return new \WP_REST_Response( array( 'url' => self::viewer_url( $id ) ), 200 );
	}
}
