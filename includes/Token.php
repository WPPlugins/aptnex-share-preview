<?php
/**
 * Aptnex Share Preview — includes/Token.php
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
final class Token {
	public static function generate(): string {
		return bin2hex( random_bytes( 32 ) );
	}
	public static function valid( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
	public static function digest( string $value ): string {
		return hash( 'sha256', $value );
	}
	public static function matches( mixed $hash, mixed $token ): bool {
		return self::valid( $hash ) && self::valid( $token ) && hash_equals( $hash, self::digest( $token ) );
	}
}
