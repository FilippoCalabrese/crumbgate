<?php
/**
 * WordPress privacy tools: personal data exporter/eraser and suggested privacy policy text.
 *
 * Anonymous visitors are identified by their consent ID (shown in the preferences panel); requests
 * for those are handled from Crumbgate → Consent log (export / delete by consent ID).
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy integration.
 */
class Crumbgate_Privacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['crumbgate'] = array(
			'exporter_friendly_name' => __( 'Cookie consent log (Crumbgate)', 'crumbgate' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['crumbgate'] = array(
			'eraser_friendly_name' => __( 'Cookie consent log (Crumbgate)', 'crumbgate' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Records of the user registered with an email address.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	private static function rows_for_email( $email ) {
		$user = get_user_by( 'email', $email );
		return $user ? Crumbgate_Log::by_user( $user->ID ) : array();
	}

	/**
	 * Export rows as WordPress export items.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	public static function export_items( $rows ) {
		$items = array();
		foreach ( $rows as $r ) {
			$items[] = array(
				'group_id'    => 'crumbgate-consents',
				'group_label' => __( 'Cookie consents', 'crumbgate' ),
				'item_id'     => 'crumbgate-' . $r['id'],
				'data'        => array(
					array(
						'name'  => __( 'Consent ID', 'crumbgate' ),
						'value' => $r['consent_id'],
					),
					array(
						'name'  => __( 'Date (UTC)', 'crumbgate' ),
						'value' => $r['created_at'],
					),
					array(
						'name'  => __( 'Action', 'crumbgate' ),
						'value' => $r['action'],
					),
					array(
						'name'  => __( 'Choices', 'crumbgate' ),
						'value' => $r['choices'],
					),
					array(
						'name'  => __( 'Policy version', 'crumbgate' ),
						'value' => $r['policy_version'],
					),
					array(
						'name'  => __( 'Page', 'crumbgate' ),
						'value' => $r['page_url'],
					),
					array(
						'name'  => __( 'IP address (as stored)', 'crumbgate' ),
						'value' => $r['ip'],
					),
					array(
						'name'  => __( 'User agent', 'crumbgate' ),
						'value' => $r['user_agent'],
					),
				),
			);
		}
		return $items;
	}

	/**
	 * Exporter callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		return array(
			'data' => self::export_items( self::rows_for_email( $email ) ),
			'done' => true,
		);
	}

	/**
	 * Eraser callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$user = get_user_by( 'email', $email );
		$n    = $user ? Crumbgate_Log::delete_user( $user->ID ) : 0;
		return array(
			'items_removed'  => $n > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested text for the privacy policy guide (Settings → Privacy).
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$s    = Crumbgate_Settings::get();
		$text = '<p>' . sprintf(
			/* translators: 1: renewal months, 2: log retention months. */
			esc_html__( 'When you make a choice in our cookie banner we store a technical cookie (crumbgate_consent) with a random consent ID, your choices per category and service, the date and the version of our cookie policy. It lasts %1$d months, after which we ask again. To be able to prove your consent (art. 7(1) GDPR) we also keep a record of each choice with the consent ID, the choices, date and time, the policy version, the text you were shown, the page, your IP address in anonymised form and your browser user agent. The legal basis is our legal obligation to demonstrate consent (art. 6(1)(c) GDPR). Records are deleted after %2$d months.', 'crumbgate' ),
			(int) $s['renew_months'],
			(int) $s['log']['retention']
		) . '</p>';
		wp_add_privacy_policy_content( 'Crumbgate', wp_kses_post( $text ) );
	}
}
