<?php
/**
 * Aptnex Share Preview — includes/Clock.php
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
final class Clock {
	public function __construct( private ?\Closure $source = null ) {}
	public function now(): int {
		return $this->source ? ( $this->source )() : time();
	}
}
