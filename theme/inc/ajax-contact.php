<?php
/**
 * Nezer Motors — inc/ajax-contact.php
 *
 * ─────────────────────────────────────────────────────────────
 *  WHAT THIS FILE DOES
 * ─────────────────────────────────────────────────────────────
 *  • Registers wp_ajax_nm_contact (logged-in + guests)
 *  • Full spam pipeline:
 *      1. Nonce check
 *      2. Field sanitisation & validation (with length limits)
 *      3. Honeypot (field name read from admin settings)
 *      4. Rate limiting via transients (per IP)
 *      5. Blocked IP list check
 *      6. Blocked email / domain list check
 *      7. Spam keyword scoring
 *  • Logs every submission to the DB (nm_contact_log)
 *  • Sends emails only for clean / borderline submissions
 *  • Silently accepts honeypot hits so bots learn nothing
 *
 *  Front-end data (window.NM: ajaxUrl, nonce, strings, waNum) is
 *  localised in functions.php, so it is available on every page.
 *
 *  The honeypot field name is stored in Settings → Spam & Security
 *  (default: "website"). page-contact.php reads it, so changing the
 *  name there needs no code change.
 *
 * @package nezer-motors
 */

defined( 'ABSPATH' ) || exit;

/* ============================================================
   LIMITS
============================================================ */

/** Maximum accepted lengths for each submitted field. */
const NM_CONTACT_MAX_LENGTH = array(
	'name'    => 100,
	'email'   => 150,
	'phone'   => 30,
	'branch'  => 100,
	'vehicle' => 150,
	'message' => 5000,
);

/* ============================================================
   AJAX HANDLER — nm_contact
   Handles form submissions from both logged-in users and guests.
============================================================ */

add_action( 'wp_ajax_nm_contact', 'nezer_motors_handle_contact' );
add_action( 'wp_ajax_nopriv_nm_contact', 'nezer_motors_handle_contact' );

function nezer_motors_handle_contact(): void {

	/* ── 1. Nonce ───────────────────────────────────────────── */
	if (
		! isset( $_POST['nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'nm_contact_nonce' )
	) {
		wp_send_json_error(
			array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'nezer-motors' ) ),
			403
		);
	}

	$s = nm_cs(); // all admin settings

	/* ── 2. Sanitise inputs ─────────────────────────────────── */
	$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$phone   = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
	$branch  = sanitize_text_field( wp_unslash( $_POST['branch'] ?? '' ) );
	$vehicle = sanitize_text_field( wp_unslash( $_POST['vehicle'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );

	// Honeypot — field name is configurable in admin settings (default: "website")
	$hp_field = $s['honeypot_field'] ?? 'website';
	$hp_value = sanitize_text_field( wp_unslash( $_POST[ $hp_field ] ?? '' ) );

	/* ── 3. Required-field validation ───────────────────────── */
	if ( empty( $name ) || empty( $email ) || empty( $branch ) || empty( $message ) ) {
		wp_send_json_error(
			array( 'message' => __( 'Please fill in all required fields.', 'nezer-motors' ) ),
			400
		);
	}

	if ( ! is_email( $email ) ) {
		wp_send_json_error(
			array( 'message' => __( 'Please enter a valid email address.', 'nezer-motors' ) ),
			400
		);
	}

	// Length limits stop oversized payloads from filling the database.
	$fields = compact( 'name', 'email', 'phone', 'branch', 'vehicle', 'message' );
	foreach ( NM_CONTACT_MAX_LENGTH as $field => $max ) {
		if ( isset( $fields[ $field ] ) && mb_strlen( $fields[ $field ] ) > $max ) {
			wp_send_json_error(
				array( 'message' => __( 'One of the fields is too long. Please shorten it and try again.', 'nezer-motors' ) ),
				400
			);
		}
	}

	/* ── 4. Client IP ───────────────────────────────────────── */
	$client_ip = nm_client_ip();

	/* ── 5. Rate limiting (per IP, via transients) ──────────── */
	$rate_limit  = max( 1, (int) ( $s['rate_limit'] ?? 5 ) );
	$rate_window = max( 1, (int) ( $s['rate_window'] ?? 60 ) ); // minutes
	$rate_key    = 'nm_rl_' . md5( $client_ip );
	$rate_count  = (int) get_transient( $rate_key );

	if ( $rate_count >= $rate_limit ) {
		wp_send_json_error(
			array( 'message' => __( 'Too many submissions. Please wait a few minutes before trying again.', 'nezer-motors' ) ),
			429
		);
	}

	set_transient( $rate_key, $rate_count + 1, $rate_window * MINUTE_IN_SECONDS );

	/* ── 6. Spam scoring ────────────────────────────────────── */
	$spam_score    = 0;
	$honeypot_flag = 0;

	// 6a. Honeypot triggered
	if ( ! empty( $hp_value ) ) {
		$honeypot_flag = 1;
		$spam_score   += 5;
	}

	// 6b. Blocked IP
	$blocked_ips = array_filter( array_map( 'trim', explode( "\n", $s['blocked_ips'] ?? '' ) ) );
	if ( $client_ip && in_array( $client_ip, $blocked_ips, true ) ) {
		$spam_score += 5;
	}

	// 6c. Blocked email / domain
	$blocked_emails = array_filter( array_map( 'trim', explode( "\n", $s['blocked_emails'] ?? '' ) ) );
	foreach ( $blocked_emails as $blocked ) {
		$blocked = strtolower( $blocked );
		if (
			$blocked === strtolower( $email ) ||
			( str_starts_with( $blocked, '@' ) && str_ends_with( strtolower( $email ), $blocked ) )
		) {
			$spam_score += 5;
			break;
		}
	}

	// 6d. Spam keywords in name + message (case-insensitive)
	$spam_words = array_filter( array_map( 'trim', explode( "\n", $s['spam_words'] ?? '' ) ) );
	$haystack   = strtolower( $name . ' ' . $message );
	foreach ( $spam_words as $word ) {
		if ( $word && stripos( $haystack, $word ) !== false ) {
			$spam_score += 2;
		}
	}

	$is_spam = $spam_score >= 4 || $honeypot_flag === 1;
	$status  = $is_spam ? 'spam' : 'new';

	/* ── 7. Log to database ─────────────────────────────────── */
	$submission_id = nm_contact_log( $fields, $honeypot_flag, min( $spam_score, 10 ), $status );

	/* ── 8. Honeypot hit — silent success, no email ─────────── */
	// Never tell bots they were blocked; always return a success-looking response.
	if ( $honeypot_flag ) {
		wp_send_json_success(
			array( 'message' => __( 'Thank you! Your message has been sent. We will get back to you shortly.', 'nezer-motors' ) )
		);
	}

	/* ── 9. Send emails ─────────────────────────────────────── */
	$send_notif = ! $is_spam || ( $s['notify_on_spam'] ?? '0' ) === '1';

	if ( $send_notif ) {
		nezer_motors_send_contact_email( $fields, $submission_id );
	}

	if ( ! $is_spam ) {
		nezer_motors_send_auto_reply( $name, $email, $branch, $submission_id );
	}

	/* ── 10. Response ───────────────────────────────────────── */
	// Spam submissions still get a success response — no info leak.
	wp_send_json_success(
		array( 'message' => __( 'Thank you! Your message has been sent. We will get back to you shortly.', 'nezer-motors' ) )
	);
}
