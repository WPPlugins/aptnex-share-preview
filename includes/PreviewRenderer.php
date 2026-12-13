<?php
/**
 * Aptnex Share Preview — includes/PreviewRenderer.php
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
/** Target-only anonymous preview rendering. */
namespace Aptnex\SharePreview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PreviewRenderer {
	private int $post_id  = 0;
	private string $token = '';
	private ?int $page    = null;

	public function __construct( private LinkService $service ) {}

	public function register(): void {
		add_action( 'parse_request', array( $this, 'parse' ), 0 );
	}

	private function headers(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Vary: Cookie', false );
	}

	private function deny(): never {
		$this->headers();
		status_header( 404 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Raw transport input is strictly compared/parsed below, never output or interpolated into SQL.
		if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			echo esc_html__( 'Preview unavailable.', 'aptnex-share-preview' );
		}
		exit;
	}

	public function parse( \WP $wp ): void {
		// Only a non-secret viewer marker is accepted in the query.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Raw transport input is strictly compared/parsed below, never output or interpolated into SQL.
		$raw       = $_SERVER['QUERY_STRING'] ?? '';
		$has_token = false;
		foreach ( explode( '&', $raw ) as $part ) {
			$name = urldecode( explode( '=', $part, 2 )[0] );
			if ( 'aptnex_sp' === $name || str_starts_with( $name, 'aptnex_sp[' ) ) {
				$this->deny();
			}
			if ( 'aptnex_view' === $name || str_starts_with( $name, 'aptnex_view[' ) ) {
				$has_token = true;
			}
		}
		if ( ! $has_token ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard third-party page-cache bypass marker.
			define( 'DONOTCACHEPAGE', true );
		}
		$this->headers();
		$args = array();
		foreach ( explode( '&', $raw ) as $pair ) {
			$parts = explode( '=', $pair, 2 );
			$key   = urldecode( $parts[0] );
			if ( isset( $args[ $key ] ) || ! in_array( $key, array( 'p', 'page_id', 'post_type', 'preview', 'aptnex_view', 'page' ), true ) ) {
				$this->deny();
			}
			$args[ $key ] = urldecode( $parts[1] ?? '' );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Raw transport input is strictly compared/parsed below, never output or interpolated into SQL.
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || ! empty( $wp->request ) || '1' !== ( $args['preview'] ?? '' ) || isset( $args['p'], $args['page_id'] ) ) {
			$this->deny();
		}
		$id = $args['p'] ?? $args['page_id'] ?? '';
		if ( ! preg_match( '/^[1-9][0-9]{0,17}$/D', $id ) || '1' !== ( $args['aptnex_view'] ?? '' ) || ( isset( $args['page'] ) && ! preg_match( '/^[1-9][0-9]{0,3}$/D', $args['page'] ) ) ) {
			$this->deny();
		}
		$this->post_id = (int) $id;
		$cookie_name   = PreviewTransport::cookie_name( $this->post_id );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Credential bytes are strictly validated before use.
		$cookie = $_COOKIE[ $cookie_name ] ?? '';
		if ( ! is_ssl() || ! Token::valid( $cookie ) ) {
			$this->deny();
		}
		$this->page  = isset( $args['page'] ) ? (int) $args['page'] : null;
		$this->token = $cookie;
		$post        = get_post( $this->post_id );
		if ( ! $post || ! $this->authorized() || ( 'page' === $post->post_type ) !== isset( $args['page_id'] ) ) {
			$this->deny();
		}
		$expected_type = in_array( $post->post_type, array( 'post', 'page' ), true ) ? null : $post->post_type;
		if ( ( $args['post_type'] ?? null ) !== $expected_type ) {
			$this->deny();
		}
		add_filter( 'posts_results', array( $this, 'render' ), 10, 2 );
		add_filter( 'redirect_canonical', '__return_false' );
		add_filter( 'map_meta_cap', array( $this, 'read_target' ), 10, 4 );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'comments_open', array( $this, 'close_comments' ), 10, 2 );
		add_filter( 'pings_open', array( $this, 'close_comments' ), 10, 2 );
		add_filter( 'the_password_form', array( $this, 'password_form' ), 10, 2 );
		add_filter( 'wp_link_pages_link', array( $this, 'pagination' ), 10, 2 );
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'rest_output_link_wp_head' );
		add_action( 'send_headers', array( $this, 'headers_again' ), PHP_INT_MAX );
	}

	public function read_target( array $caps, string $cap, int $user_id, array $args ): array {
		if ( 'read_post' === $cap && isset( $args[0] ) && $this->post_id === (int) $args[0] && $this->authorized() ) {
			return array( 'exist' );
		}
		return $caps;
	}

	public function headers_again(): void {
		$this->headers();
	}

	private function authorized(): bool {
		return $this->service->authorized( $this->post_id, $this->token );
	}

	public function render( array $posts, \WP_Query $query ): array {
		if ( ! $query->is_main_query() ) {
			return $posts;
		}
		if ( ! $query->is_singular() || ! $query->is_preview() || 1 !== count( $posts ) || $this->post_id !== (int) $posts[0]->ID || ! $this->authorized() ) {
			$this->deny();
		}
		remove_filter( 'posts_results', array( $this, 'render' ), 10 );
		$posts[0]              = clone $posts[0];
		$posts[0]->post_status = 'publish';
		return $posts;
	}

	public function close_comments( bool $open, int $post_id ): bool {
		return $this->post_id === $post_id ? false : $open;
	}

	/** Keep core's password handler and return only to this authorized target. */
	public function password_form( string $form, \WP_Post $post ): string {
		if ( $this->post_id !== (int) $post->ID || ! is_main_query() || ! in_the_loop() || ! $this->authorized() ) {
			return $form;
		}
		$url       = PreviewTransport::viewer_url( $this->post_id, $this->page );
		$processor = new \WP_HTML_Tag_Processor( $form );
		$fields    = array(
			'redirect_to'      => false,
			'_wp_http_referer' => false,
		);
		while ( $processor->next_tag( array( 'tag_name' => 'INPUT' ) ) ) {
			$name = $processor->get_attribute( 'name' );
			if ( is_string( $name ) && array_key_exists( $name, $fields ) ) {
				$processor->set_attribute( 'value', $url );
				$fields[ $name ] = true;
			}
		}
		$form = $processor->get_updated_html();
		foreach ( $fields as $name => $found ) {
			if ( ! $found ) {
				// Legacy handlers use wp_get_referer; newer core uses redirect_to.
				$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $url ) . '" />';
				$form  = preg_replace( '/<\/form>/i', $field . '</form>', $form, 1 );
			}
		}
		return $form;
	}

	public function pagination( string $link, int $number ): string {
		if ( (int) get_the_ID() !== $this->post_id ) {
			return $link;
		}
		return preg_replace( '/href=([\'"])[^\'"]*\1/', 'href="' . esc_url( PreviewTransport::viewer_url( $this->post_id, $number ) ) . '"', $link, 1 );
	}
}
