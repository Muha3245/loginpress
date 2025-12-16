<?php
/**
 * LoginPress Utilities
 *
 * @package loginpress
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generate UTM link for LoginPress Pro upgrade.
 */
function loginpress_utm_link( $link, $source = 'loginpress-lite', $medium = '', $campaign = 'pro-upgrade', $term = '', $content = '' ) {

	$params   = array();
	$params[] = 'utm_source=' . rawurlencode( $source );
	$params[] = 'utm_medium=' . rawurlencode( $medium );
	$params[] = 'utm_campaign=' . rawurlencode( $campaign );

	if ( ! empty( $content ) ) {
		$params[] = 'utm_content=' . rawurlencode( $content );
	}

	if ( ! empty( $term ) ) {
		$params[] = 'utm_term=' . rawurlencode( $term );
	}

	$separator = strpos( $link, '?' ) !== false ? '&' : '?';
	return $link . $separator . implode( '&', $params );
}

/**
 * Generate upgrade link for LoginPress Pro.
 */
function loginpress_admin_upgrade_link( $medium = 'link', $content = '' ) {

	$url = 'https://loginpress.pro/pricing/';
	$source   = 'loginpress-lite';
	$campaign = 'pro-upgrade';

	$medium = apply_filters( 'loginpress_upgrade_link_medium', $medium );

	return apply_filters(
		'loginpress_upgrade_link',
		loginpress_utm_link( $url, $source, $medium, $campaign, '', $content )
	);
}

/**
 * Check if LoginPress Pro is active.
 */
function loginpress_is_pro() {
	return class_exists( 'LoginPress_Pro' ) || defined( 'LOGINPRESS_PRO_VERSION' );
}

//  * TASK 1: DISALLOW REUSING OLD PASSWORD

add_action( 'validate_password_reset', 'loginpress_disallow_old_password', 10, 3 );
add_action( 'user_profile_update_errors', 'loginpress_profile_password_check', 10, 3 );
add_action( 'password_reset', 'loginpress_store_password_history', 10, 2 );
add_action( 'profile_update', 'loginpress_store_profile_password', 10, 2 );

/**
 * Block reused password during reset
 */
function loginpress_disallow_old_password( $errors, $user, $new_pass ) {

	$settings = get_option( 'loginpress_setting', array() );

	if (
		empty( $settings['enable_password_reset'] ) ||
		empty( $settings['disallow_last_password'] )
	) {
		return;
	}

	$history = (array) get_user_meta( $user->ID, '_loginpress_password_history', true );

	foreach ( $history as $hash ) {
		if ( wp_check_password( $new_pass, $hash, $user->ID ) ) {
			$errors->add(
				'password_reuse',
				__( 'You cannot reuse a recently used password.', 'loginpress' )
			);
			return;
		}
	}
}

/**
 * Block reused password from profile
 */
function loginpress_profile_password_check( $errors, $update, $user ) {

	if ( empty( $_POST['pass1'] ) ) {
		return;
	}

	$settings = get_option( 'loginpress_setting', array() );

	if (
		empty( $settings['enable_password_reset'] ) ||
		empty( $settings['disallow_last_password'] )
	) {
		return;
	}

	$history = (array) get_user_meta( $user->ID, '_loginpress_password_history', true );

	foreach ( $history as $hash ) {
		if ( wp_check_password( $_POST['pass1'], $hash, $user->ID ) ) {
			$errors->add(
				'password_reuse',
				__( 'You cannot reuse a recently used password.', 'loginpress' )
			);
			return;
		}
	}
}

/**
 * Store password history on reset
 */
function loginpress_store_password_history( $user, $new_pass ) {

	$settings = get_option( 'loginpress_setting', array() );

	if (
		empty( $settings['enable_password_reset'] ) ||
		empty( $settings['disallow_last_password'] )
	) {
		return;
	}

	$history   = (array) get_user_meta( $user->ID, '_loginpress_password_history', true );
	$history[] = wp_hash_password( $new_pass );

	// Keep last 3 passwords
	$history = array_slice( $history, -3 );

	update_user_meta( $user->ID, '_loginpress_password_history', $history );
	update_user_meta( $user->ID, '_loginpress_password_last_changed', time() );
}

/**
 * Store password history on profile update
 */
function loginpress_store_profile_password( $user_id ) {

	if ( empty( $_POST['pass1'] ) ) {
		return;
	}

	$settings = get_option( 'loginpress_setting', array() );

	if (
		empty( $settings['enable_password_reset'] ) ||
		empty( $settings['disallow_last_password'] )
	) {
		return;
	}

	$history   = (array) get_user_meta( $user_id, '_loginpress_password_history', true );
	$history[] = wp_hash_password( $_POST['pass1'] );
	$history   = array_slice( $history, -3 );

	update_user_meta( $user_id, '_loginpress_password_history', $history );
	update_user_meta( $user_id, '_loginpress_password_last_changed', time() );
}

//  TASK 2: EMAIL REMINDER BEFORE PASSWORD EXPIRY

/**
 * Register daily cron
 */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'loginpress_password_reminder_event' ) ) {
		wp_schedule_event( time(), 'daily', 'loginpress_password_reminder_event' );
	}
});

/**
 * Send reminder emails
 */
add_action( 'loginpress_password_reminder_event', 'loginpress_send_expiry_reminders' );

function loginpress_send_expiry_reminders() {

	$settings = get_option( 'loginpress_setting', array() );

	if (
		empty( $settings['enable_password_reset'] ) ||
		empty( $settings['enable_expiry_reminder'] )
	) {
		return;
	}

	$days  = absint( $settings['reminder_days'] ?? 3 );
	$users = get_users();

	foreach ( $users as $user ) {

		$last_changed = get_user_meta( $user->ID, '_loginpress_password_last_changed', true );
		if ( ! $last_changed ) {
			continue;
		}

		$notify_time = strtotime( "+{$days} days", $last_changed );

		if ( time() >= $notify_time ) {

			wp_mail(
				$user->user_email,
				__( 'Password Expiry Reminder', 'loginpress' ),
				__( 'Your password will expire soon. Please update it.', 'loginpress' )
			);
		}
	}
}



