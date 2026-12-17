<?php
/**
 * Plugin Name: Crumbgate e2e fixture (TEST ONLY)
 * Description: Prints real-world tracker snippets in the footer when ?crumbgate_fixture=1. Copied into
 * mu-plugins by tests/e2e/run.sh and removed right after the run. Never ship this file.
 *
 * @package Crumbgate
 */

add_action(
	'wp_footer',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['crumbgate_fixture'] ) ) {
			return;
		}
		readfile( __DIR__ . '/crumbgate-fixture.html' ); // phpcs:ignore
	},
	5
);
