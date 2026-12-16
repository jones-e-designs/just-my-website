<?php
/**
 * Spam protection, built in.
 *
 * Spam bots send forms straight to the server without running the page's JavaScript. So a small script
 * (assets/antispam.js) adds two hidden fields to the site's forms: a proof field holding this site's key,
 * and an empty trap field that people never see. A submission without the right key, or with anything in
 * the trap, is turned away; so is one containing a word from the owner's Blocked words list.
 *
 * - The field names and the key are random for each site and the same for every visitor, so pages saved by
 *   LiteSpeed Cache keep working. Whenever protection switches on, or the keys change, LiteSpeed Cache is
 *   cleared once so no saved page lacks the fields.
 * - Checked: Fluent Forms, comments, WordPress sign-in / lost password / sign-up (including Blocksy's account
 *   pop-up), WooCommerce sign-in / sign-up / checkout, UsersWP. Add the class jmw-protect to any other form
 *   to give it the fields. Sign-in is checked even when the password is right, so a bot that knows a password
 *   still needs the fields a browser adds.
 * - Never checked: the REST API and application passwords, WP-CLI, XML-RPC, cron, sign-ins another plugin
 *   finishes in its own request (passkeys), WooCommerce express payment buttons (Apple Pay, Google Pay,
 *   PayPal), and moderators' comments. An Authorization header alone changes nothing: any bot can send one.
 * - LiteSpeed Cache is told never to combine, defer or delay the script, so the fields are in place before anyone
 *   can send a form.
 * - While WP Armour is active, it does this job and the theme's protection pauses itself.
 * Settings and counts: Appearance › Just My Website. Assistants: the 'antispam' summary in /v1/info, and
 * POST /v1/antispam/rotate (administrators) for new keys, e.g. after copying a site.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---- Settings -------------------------------------------------------------------------------------- */

/** Random lowercase hex characters from a secure source. */
function jmw_antispam_random_hex( $bytes ) {
	try {
		return bin2hex( random_bytes( (int) $bytes ) );
	} catch ( Exception $e ) {
		return strtolower( wp_generate_password( (int) $bytes * 2, false, false ) );
	}
}

/** New random field names and key: field_name "jmw_" + 10 characters, a 24-character token, a different trap name. */
function jmw_antispam_new_keys() {
	$letters = 'abcdefghijklmnopqrstuvwxyz';
	$field   = 'jmw_' . jmw_antispam_random_hex( 5 );
	do {
		$hex  = jmw_antispam_random_hex( 6 );
		$trap = $letters[ hexdec( substr( $hex, 0, 2 ) ) % 26 ] . substr( $hex, 2 );
	} while ( $trap === $field );
	return array(
		'field_name' => $field,
		'token'      => jmw_antispam_random_hex( 12 ),
		'trap_name'  => $trap,
	);
}

/** Blocked words: lowercase, trimmed, one per line (or a list), 2 to 100 characters, at most 500. */
function jmw_antispam_clean_words( $words ) {
	if ( is_string( $words ) ) {
		$words = preg_split( '/\r\n|\r|\n/', $words );
	}
	$out = array();
	foreach ( (array) $words as $word ) {
		if ( ! is_string( $word ) ) {
			continue;
		}
		$word = trim( jmw_antispam_lower( sanitize_text_field( $word ) ) );
		if ( mb_strlen( $word, 'UTF-8' ) < 2 ) {
			continue;
		}
		$out[] = mb_substr( $word, 0, 100, 'UTF-8' );
	}
	return array_slice( array_values( array_unique( $out ) ), 0, 500 );
}

function jmw_antispam_lower( $text ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
}

/** A complete, valid settings array. Missing or broken keys are replaced together with new random ones. */
function jmw_antispam_clean_config( $raw ) {
	$raw   = is_array( $raw ) ? $raw : array();
	$name  = '/^[a-z][a-z0-9_]{5,39}$/';
	$keys  = array(
		'field_name' => isset( $raw['field_name'] ) ? $raw['field_name'] : '',
		'token'      => isset( $raw['token'] ) ? $raw['token'] : '',
		'trap_name'  => isset( $raw['trap_name'] ) ? $raw['trap_name'] : '',
	);
	$valid = is_string( $keys['field_name'] ) && preg_match( $name, $keys['field_name'] )
		&& is_string( $keys['trap_name'] ) && preg_match( $name, $keys['trap_name'] )
		&& $keys['trap_name'] !== $keys['field_name']
		&& is_string( $keys['token'] ) && preg_match( '/^[a-z0-9]{16,64}$/', $keys['token'] );
	if ( ! $valid ) {
		$keys = jmw_antispam_new_keys();
	}
	return array(
		'field_name'    => $keys['field_name'],
		'token'         => $keys['token'],
		'trap_name'     => $keys['trap_name'],
		'enabled'       => array_key_exists( 'enabled', $raw ) ? (bool) $raw['enabled'] : true,
		'blocked_words' => jmw_antispam_clean_words( isset( $raw['blocked_words'] ) ? $raw['blocked_words'] : array() ),
	);
}

/**
 * This site's settings (option jmw_antispam_config), made on first use. Pass true after changing them.
 * The first save uses INSERT IGNORE: when several visitors arrive at once, all of them end up with the same
 * keys, so no cached page carries keys that were thrown away.
 */
function jmw_antispam_config( $fresh = false ) {
	static $config = null;
	if ( null !== $config && ! $fresh ) {
		return $config;
	}
	$saved = get_option( 'jmw_antispam_config' );
	if ( ! is_array( $saved ) ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", 'jmw_antispam_config', maybe_serialize( jmw_antispam_clean_config( array() ) ) ) );
		wp_cache_delete( 'jmw_antispam_config', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$saved = get_option( 'jmw_antispam_config' );
	}
	$config = jmw_antispam_clean_config( $saved );
	if ( $config !== $saved ) {
		update_option( 'jmw_antispam_config', $config, true );
	}
	return $config;
}

function jmw_antispam_save_config( $config ) {
	update_option( 'jmw_antispam_config', jmw_antispam_clean_config( $config ), true );
	return jmw_antispam_config( true );
}

/** WP Armour (honeypot/wp-armour.php) is running. */
function jmw_antispam_wp_armour_active() {
	if ( function_exists( 'wpa_check_is_spam' ) ) {
		return true;
	}
	if ( in_array( 'honeypot/wp-armour.php', (array) get_option( 'active_plugins', array() ), true ) ) {
		return true;
	}
	if ( is_multisite() ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		return isset( $network['honeypot/wp-armour.php'] );
	}
	return false;
}

/** Switched on, and not paused for WP Armour. */
function jmw_antispam_is_active() {
	$config = jmw_antispam_config();
	return (bool) apply_filters( 'jmw_antispam_active', $config['enabled'] && ! jmw_antispam_wp_armour_active() );
}

function jmw_antispam_message() {
	return (string) apply_filters( 'jmw_antispam_message', 'Sorry, this was blocked as possible spam. Please reload the page and try again (JavaScript needs to be on).' );
}

/** Clears LiteSpeed Cache (when it's active), so saved pages pick up the current fields. */
function jmw_antispam_purge_cache() {
	do_action( 'litespeed_purge_all', 'Just My Website spam protection' );
}

/* ---- Counts ----------------------------------------------------------------------------------------
 * One small option row per counter, never autoloaded: jmw_antispam_n_all (all time), jmw_antispam_n_day_YYYYMMDD
 * (today, in the site's time zone; earlier days are removed) and jmw_antispam_n_src_<source>. A block adds 1
 * to all three in a single INSERT ... ON DUPLICATE KEY UPDATE, so blocks that arrive at the same moment are all
 * counted. The same SQL runs on MySQL, MariaDB and the SQLite database of WordPress Playground.
 */

/** The counts: date (today, Y-m-d), today, all_time, and sources (source => count). */
function jmw_antispam_stats() {
	global $wpdb;
	$prefix = 'jmw_antispam_n_';
	$today  = 'day_' . current_time( 'Ymd' );
	$stats  = array(
		'date'     => current_time( 'Y-m-d' ),
		'today'    => 0,
		'all_time' => 0,
		'sources'  => array(),
	);
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A );
	foreach ( (array) $rows as $row ) {
		$name  = substr( (string) $row['option_name'], strlen( $prefix ) );
		$count = max( 0, (int) $row['option_value'] );
		if ( 'all' === $name ) {
			$stats['all_time'] = $count;
		} elseif ( $today === $name ) {
			$stats['today'] = $count;
		} elseif ( preg_match( '/^src_([a-z_]{1,40})$/', $name, $match ) ) {
			$stats['sources'][ $match[1] ] = $count;
		}
	}
	ksort( $stats['sources'] );
	return $stats;
}

/** Counts one blocked submission. $source: fluent_forms, comments, login, lostpassword, register, woocommerce, userswp. */
function jmw_antispam_record( $source ) {
	global $wpdb;
	$source   = substr( preg_replace( '/[^a-z_]/', '', sanitize_key( $source ) ), 0, 40 );
	$source   = '' === $source ? 'other' : $source;
	$today    = 'jmw_antispam_n_day_' . current_time( 'Ymd' );
	$autoload = function_exists( 'wp_determine_option_autoload_value' ) ? 'off' : 'no'; // 'off' since WordPress 6.6
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', %s), (%s, '1', %s), (%s, '1', %s) ON DUPLICATE KEY UPDATE option_value = CAST(option_value AS UNSIGNED) + 1",
			'jmw_antispam_n_all',
			$autoload,
			$today,
			$autoload,
			'jmw_antispam_n_src_' . $source,
			$autoload
		)
	);
	// Earlier days are done with. Only older rows go, so a block just after midnight never removes the new day's count.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $wpdb->esc_like( 'jmw_antispam_n_day_' ) . '%', $today ) );
	do_action( 'jmw_antispam_blocked', $source );
}

function jmw_antispam_reset_stats() {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'jmw_antispam_n_' ) . '%' ) );
}

/** New keys; the on/off switch and blocked words stay. */
function jmw_antispam_rotate_keys() {
	$config = jmw_antispam_save_config( array_merge( jmw_antispam_config(), jmw_antispam_new_keys() ) );
	jmw_antispam_purge_cache();
	return $config;
}

/** Safe to show to signed-in assistants: never the field names or the key. */
function jmw_antispam_summary() {
	$config = jmw_antispam_config();
	$stats  = jmw_antispam_stats();
	return array(
		'active'              => jmw_antispam_is_active(),
		'paused_by_wp_armour' => $config['enabled'] && jmw_antispam_wp_armour_active(),
		'enabled'             => $config['enabled'],
		'blocked_today'       => $stats['today'],
		'blocked_total'       => $stats['all_time'],
		'blocked_words_count' => count( $config['blocked_words'] ),
	);
}

/* ---- The check ------------------------------------------------------------------------------------- */

/**
 * A form sent by a person's browser, as opposed to an app or the server itself: a POST that isn't the REST API,
 * XML-RPC, WP-CLI or cron. An Authorization header doesn't count: any bot can add one, and application
 * passwords only work on the REST API and XML-RPC, which are left out by their addresses.
 */
function jmw_antispam_is_browser_request() {
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
		return false;
	}
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
		return false;
	}
	// REST requests aren't marked yet while WordPress is still signing the visitor in.
	if ( isset( $_GET['rest_route'] ) ) {
		return false;
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	return false === strpos( $path, '/' . rest_get_url_prefix() . '/' ) && 'xmlrpc.php' !== basename( $path );
}

/** A dashboard screen (not a front-end form sent through admin-ajax.php, such as Blocksy's account pop-up). */
function jmw_antispam_is_admin_screen() {
	return is_admin() && ! wp_doing_ajax();
}

/**
 * Text a person typed: every value except passwords, security codes and the hidden fields themselves. At most
 * $limit bytes (200,000): each value is cut to what's left before it's added, so a huge field is never copied whole.
 */
function jmw_antispam_text( $data, $config, $depth = 0, $limit = 200000 ) {
	$text = '';
	foreach ( (array) $data as $key => $value ) {
		$remaining = $limit - strlen( $text );
		if ( $remaining <= 0 ) {
			break;
		}
		$key = (string) $key;
		if ( $key === $config['field_name'] || $key === $config['trap_name'] || '_' === substr( $key, 0, 1 )
			|| preg_match( '/nonce|pass|pwd|token|captcha|turnstile|^(action|redirect_to|testcookie|rememberme)$/i', $key ) ) {
			continue;
		}
		if ( is_array( $value ) && $depth < 5 ) {
			$text .= jmw_antispam_text( $value, $config, $depth + 1, $remaining );
		} elseif ( is_scalar( $value ) ) {
			$text .= "\n" . substr( (string) $value, 0, $remaining - 1 ); // the line break counts too
		}
	}
	return $text;
}

/**
 * Why a submission is spam: 'proof' (key missing or wrong), 'trap' (trap missing or filled in), 'word' (a
 * blocked word), or '' when it's fine. $check_words: false for sign-in and lost password, so a word in
 * someone's username can never lock them out.
 */
function jmw_antispam_check( $data, $check_words = true ) {
	$config = jmw_antispam_config();
	$data   = is_array( $data ) ? $data : array();
	$proof  = isset( $data[ $config['field_name'] ] ) ? $data[ $config['field_name'] ] : null;
	if ( ! is_string( $proof ) || ! hash_equals( $config['token'], $proof ) ) {
		return 'proof';
	}
	$trap = isset( $data[ $config['trap_name'] ] ) ? $data[ $config['trap_name'] ] : null;
	if ( ! is_string( $trap ) || '' !== trim( $trap ) ) {
		return 'trap';
	}
	if ( $check_words && $config['blocked_words'] ) {
		$text = jmw_antispam_lower( jmw_antispam_text( $data, $config ) );
		foreach ( $config['blocked_words'] as $word ) {
			if ( false !== strpos( $text, $word ) ) {
				return 'word';
			}
		}
	}
	return '';
}

/** A copy of a submission with every password blanked out ('[redacted]'), for code outside this file. */
function jmw_antispam_redact( $data, $depth = 0 ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}
	foreach ( $data as $key => $value ) {
		if ( preg_match( '/pass|pwd/i', (string) $key ) ) { // pwd, pass, pass1, pass2, password, user_pass, account_password...
			$data[ $key ] = '' === $value ? '' : '[redacted]';
		} elseif ( is_array( $value ) ) {
			$data[ $key ] = $depth < 5 ? jmw_antispam_redact( $value, $depth + 1 ) : array();
		}
	}
	return $data;
}

/** Whether a submission is spam. The jmw_antispam_is_spam filter gets the submission without its passwords. */
function jmw_antispam_is_spam( $data, $check_words = true ) {
	$data = is_array( $data ) ? $data : array();
	$spam = '' !== jmw_antispam_check( $data, $check_words );
	return (bool) apply_filters( 'jmw_antispam_is_spam', $spam, jmw_antispam_redact( $data ), $check_words );
}

/** The submitted form, without WordPress's added slashes. */
function jmw_antispam_post() {
	return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by the form's own handler.
}

/* ---- The fields, in the browser ------------------------------------------------------------------- */

function jmw_antispam_register_assets() {
	if ( wp_script_is( 'jmw-antispam', 'registered' ) ) {
		return;
	}
	$config = jmw_antispam_config();
	wp_register_script( 'jmw-antispam', get_stylesheet_directory_uri() . '/assets/antispam.js', array(), JMW_VERSION, true );
	wp_add_inline_script(
		'jmw-antispam',
		'window.jmwAntispam = ' . wp_json_encode(
			array(
				'field' => $config['field_name'],
				'value' => $config['token'],
				'trap'  => $config['trap_name'],
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		) . ';',
		'before'
	);
	wp_register_style( 'jmw-antispam', false, array(), JMW_VERSION );
	wp_add_inline_style( 'jmw-antispam', '.jmw-as-trap{position:absolute!important;left:-9999px!important;width:1px!important;height:1px!important;overflow:hidden!important;opacity:0!important;pointer-events:none!important;}' );
}

function jmw_antispam_enqueue() {
	if ( ! jmw_antispam_is_active() ) {
		return;
	}
	jmw_antispam_register_assets();
	wp_enqueue_style( 'jmw-antispam' );
	wp_enqueue_script( 'jmw-antispam' );
}
add_action( 'wp_enqueue_scripts', 'jmw_antispam_enqueue' );
add_action( 'login_enqueue_scripts', 'jmw_antispam_enqueue' );

/*
 * Page optimizers (LiteSpeed Cache's JS Combine, Load JS Deferred / Delayed, Guest Mode) must leave the script and
 * its settings alone: a delayed script adds the fields only after the visitor moves the mouse, so a quick sign-in
 * or form would be turned away. data-no-optimize and data-no-defer are LiteSpeed's own switches; the exclude
 * lists cover the same two scripts by file and by the settings' variable name.
 */
function jmw_antispam_script_attributes() {
	return array(
		'data-no-optimize'        => '1',
		'data-no-defer'           => '1',
		'data-pagespeed-no-defer' => true,
	);
}

// The settings (window.jmwAntispam), printed just before the file.
add_filter( 'wp_inline_script_attributes', function ( $attributes ) {
	if ( is_array( $attributes ) && isset( $attributes['id'] ) && 'jmw-antispam-js-before' === $attributes['id'] ) {
		$attributes = array_merge( $attributes, jmw_antispam_script_attributes() );
	}
	return $attributes;
} );

// Every <script> printed for the jmw-antispam handle (the file, and the settings if they lack them).
add_filter( 'script_loader_tag', function ( $tag, $handle ) {
	if ( 'jmw-antispam' !== $handle || ! is_string( $tag ) ) {
		return $tag;
	}
	return preg_replace( '/<script\b(?![^>]*\bdata-no-optimize=)/i', '<script data-no-optimize="1" data-no-defer="1" data-pagespeed-no-defer', $tag );
}, 10, 2 );

/** Adds the script's file and settings to one of LiteSpeed Cache's JavaScript exclude lists. */
function jmw_antispam_litespeed_exclude( $list ) {
	if ( is_string( $list ) ) {
		$list = preg_split( '/[\r\n]+/', $list, -1, PREG_SPLIT_NO_EMPTY );
	}
	$list = is_array( $list ) ? $list : array();
	foreach ( array( 'assets/antispam.js', 'jmwAntispam' ) as $item ) {
		if ( ! in_array( $item, $list, true ) ) {
			$list[] = $item;
		}
	}
	return $list;
}
add_filter( 'litespeed_optimize_js_excludes', 'jmw_antispam_litespeed_exclude' ); // JS Minify and Combine
add_filter( 'litespeed_optm_js_defer_exc', 'jmw_antispam_litespeed_exclude' );    // Load JS Deferred / Delayed
add_filter( 'litespeed_optm_gm_js_exc', 'jmw_antispam_litespeed_exclude' );       // Guest Mode

// Fluent Forms' stand-alone conversational form page doesn't run wp_footer(), so print the script there too.
add_action( 'fluentform/conversational_frame_footer', function () {
	if ( ! jmw_antispam_is_active() || wp_script_is( 'jmw-antispam', 'done' ) ) {
		return;
	}
	jmw_antispam_register_assets();
	wp_print_styles( 'jmw-antispam' );
	wp_print_scripts( 'jmw-antispam' );
}, 20 );

// A marker inside sign-in, sign-up and checkout forms, so the script finds forms it has no selector for.
function jmw_antispam_print_marker() {
	if ( jmw_antispam_is_active() ) {
		echo '<input type="hidden" class="jmw-as-init" value="">';
	}
}
foreach ( array( 'login_form', 'lostpassword_form', 'register_form', 'woocommerce_login_form', 'woocommerce_lostpassword_form', 'woocommerce_register_form', 'woocommerce_checkout_billing', 'uwp_template_fields' ) as $jmw_antispam_hook ) {
	add_action( $jmw_antispam_hook, 'jmw_antispam_print_marker' );
}
unset( $jmw_antispam_hook );

/* ---- Checks on the server --------------------------------------------------------------------------- */

// Fluent Forms: answer in the form's own error format, so the message shows under the form.
add_action( 'fluentform/before_insert_submission', function ( $insert_data, $form_data, $form ) {
	if ( ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() ) {
		return;
	}
	if ( jmw_antispam_is_spam( is_array( $form_data ) ? $form_data : array() ) ) {
		jmw_antispam_record( 'fluent_forms' );
		wp_send_json_error( array( 'errors' => array( 'general' => array( jmw_antispam_message() ) ) ), 422 ); // ends the request
	}
}, 10, 3 );

// Comments sent from the comment form. Moderators, replies from the dashboard and apps are left alone.
add_filter( 'preprocess_comment', function ( $commentdata ) {
	if ( ! jmw_antispam_is_active() || current_user_can( 'moderate_comments' ) || ! jmw_antispam_is_browser_request() || ! isset( $_POST['comment_post_ID'] ) ) {
		return $commentdata;
	}
	if ( wp_doing_ajax() && isset( $_POST['action'] ) && 'replyto-comment' === $_POST['action'] ) {
		return $commentdata;
	}
	if ( jmw_antispam_is_spam( jmw_antispam_post() ) ) {
		jmw_antispam_record( 'comments' );
		wp_die( esc_html( jmw_antispam_message() ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	return $commentdata;
}, 0 );

/*
 * Sign-in forms (wp-login.php, Blocksy's account pop-up, WooCommerce). Priority 25 runs after WordPress has
 * checked the password, and the check applies whatever the outcome: with the right password but without the
 * browser's fields, the sign-in is still refused. Left alone: anything that isn't a browser form (the REST API
 * and application passwords, XML-RPC, WP-CLI, cron), a POST without sign-in fields (passkey plugins finish in
 * their own request), an empty username and password, and whatever jmw_antispam_skip_authenticate lets through.
 */
add_filter( 'authenticate', function ( $user, $username, $password ) {
	if ( ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() || empty( $_POST ) ) {
		return $user;
	}
	if ( ! isset( $_POST['log'] ) && ! isset( $_POST['login'] ) && ! isset( $_POST['wp-submit'] ) ) {
		return $user;
	}
	// Nothing to sign in with (e.g. Blocksy's lost-password pop-up passing through wp-login.php): not a sign-in attempt.
	if ( '' === trim( (string) $username ) && '' === (string) $password ) {
		return $user;
	}
	if ( apply_filters( 'jmw_antispam_skip_authenticate', false, $user, $username, $password ) ) {
		return $user;
	}
	if ( jmw_antispam_is_spam( jmw_antispam_post(), false ) ) {
		jmw_antispam_record( 'login' );
		return new WP_Error( 'jmw_antispam', jmw_antispam_message() );
	}
	return $user;
}, 25, 3 );

// Lost password (WordPress, WooCommerce and Blocksy's pop-up all run this). Not when an admin sends a reset.
add_action( 'lostpassword_post', function ( $errors ) {
	if ( ! is_wp_error( $errors ) || jmw_antispam_is_admin_screen() || ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() || ! isset( $_POST['user_login'] ) ) {
		return;
	}
	if ( jmw_antispam_is_spam( jmw_antispam_post(), false ) ) {
		jmw_antispam_record( 'lostpassword' );
		$errors->add( 'jmw_antispam', jmw_antispam_message() );
	}
} );

// Sign-up on wp-login.php (and Blocksy's pop-up).
add_filter( 'registration_errors', function ( $errors ) {
	if ( ! is_wp_error( $errors ) || jmw_antispam_is_admin_screen() || ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() ) {
		return $errors;
	}
	if ( ! isset( $_POST['user_login'] ) && ! isset( $_POST['user_email'] ) ) {
		return $errors;
	}
	if ( jmw_antispam_is_spam( jmw_antispam_post() ) ) {
		jmw_antispam_record( 'register' );
		$errors->add( 'jmw_antispam', jmw_antispam_message() );
	}
	return $errors;
} );

/**
 * An express payment button (Apple Pay, Google Pay, PayPal): it sends the order from its own script, not from the
 * checkout form, so it never has this theme's fields. A bot can post any field it likes, so only two things count:
 * - the payment method is a wallet (filter jmw_antispam_express_payment_methods), or
 * - the order came without the checkout form's own nonce field (woocommerce-process-checkout-nonce; WooCommerce
 *   uses the same test to tell whether the form was shown), as Square's wallet buttons send it, and it pays
 *   online. A wallet never pays by cash on delivery, bank transfer or cheque, nor with no payment method
 *   (filter jmw_antispam_offline_payment_methods).
 * Wallet-type fields (payment_request_type and the like) are ignored: on a checkout form they prove nothing.
 */
function jmw_antispam_is_express_checkout( $data ) {
	$method  = isset( $data['payment_method'] ) && is_string( $data['payment_method'] ) ? $data['payment_method']
		: ( isset( $_POST['payment_method'] ) && is_string( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '' );
	$express = (array) apply_filters( 'jmw_antispam_express_payment_methods', array( 'ppec_paypal', 'ppcp-gateway', 'ppcp-applepay', 'ppcp-googlepay', 'google_pay', 'apple_pay' ) );
	if ( '' !== $method && in_array( $method, $express, true ) ) {
		return true;
	}
	if ( isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
		return false; // the checkout form itself
	}
	$offline = (array) apply_filters( 'jmw_antispam_offline_payment_methods', array( 'cod', 'bacs', 'cheque' ) );
	return '' !== $method && ! in_array( $method, $offline, true );
}

// WooCommerce checkout (the classic checkout form; the block checkout uses the REST API and is never checked).
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	if ( ! is_wp_error( $errors ) || ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() || jmw_antispam_is_express_checkout( is_array( $data ) ? $data : array() ) ) {
		return;
	}
	if ( jmw_antispam_is_spam( jmw_antispam_post() ) ) {
		jmw_antispam_record( 'woocommerce' );
		$errors->add( 'jmw_antispam', jmw_antispam_message() );
	}
}, 10, 2 );

// WooCommerce account sign-up. Accounts made during checkout were checked with the order.
add_filter( 'woocommerce_registration_errors', function ( $errors ) {
	if ( ! is_wp_error( $errors ) || jmw_antispam_is_admin_screen() || ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() ) {
		return $errors;
	}
	if ( did_action( 'woocommerce_before_checkout_process' ) || did_action( 'woocommerce_checkout_process' ) || ( ! isset( $_POST['woocommerce-register-nonce'] ) && ! isset( $_POST['register'] ) ) ) {
		return $errors;
	}
	if ( jmw_antispam_is_spam( jmw_antispam_post() ) ) {
		jmw_antispam_record( 'woocommerce' );
		$errors->add( 'jmw_antispam', jmw_antispam_message() );
	}
	return $errors;
} );

// UsersWP sign-in, forgot password and sign-up.
add_filter( 'uwp_validate_result', function ( $result, $type = '', $data = array() ) {
	if ( is_wp_error( $result ) || ! in_array( $type, array( 'login', 'forgot', 'register' ), true ) || ! jmw_antispam_is_active() || ! jmw_antispam_is_browser_request() ) {
		return $result;
	}
	if ( jmw_antispam_is_spam( wp_unslash( is_array( $data ) && $data ? $data : $_POST ), 'register' === $type ) ) {
		jmw_antispam_record( 'userswp' );
		return new WP_Error( 'jmw_antispam', jmw_antispam_message() );
	}
	return $result;
}, 10, 3 );

/* ---- Keeping cached pages right ----------------------------------------------------------------- */

// Pages cached while protection was off (or before this theme version) have no fields: clear them once when it turns on.
add_action( 'wp_loaded', function () {
	$config = jmw_antispam_config();
	$state  = $config['enabled'] && ! jmw_antispam_wp_armour_active() ? 'on' : 'off';
	if ( get_option( 'jmw_antispam_state' ) !== $state ) {
		update_option( 'jmw_antispam_state', $state, true );
		if ( 'on' === $state ) {
			jmw_antispam_purge_cache();
		}
	}
} );

add_action( 'after_switch_theme', function () {
	jmw_antispam_config();
	delete_option( 'jmw_antispam_state' );
} );

/* ---- For assistants --------------------------------------------------------------------------------- */
add_action( 'rest_api_init', function () {
	register_rest_route( 'just-my-website/v1', '/antispam/rotate', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return current_user_can( 'manage_options' );
		},
		'args'                => array(
			'reset_stats' => array(
				'type'    => 'boolean',
				'default' => true,
			),
		),
		'callback'            => function ( WP_REST_Request $request ) {
			jmw_antispam_rotate_keys();
			$reset = (bool) $request->get_param( 'reset_stats' );
			if ( $reset ) {
				jmw_antispam_reset_stats();
			}
			return rest_ensure_response( array(
				'rotated'     => true,
				'stats_reset' => $reset,
				'antispam'    => jmw_antispam_summary(),
			) );
		},
	) );
} );

/* ---- For people: Appearance › Just My Website ---------------------------------------------------------- */

function jmw_antispam_admin_check( $action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

function jmw_antispam_back( $done ) {
	wp_safe_redirect( add_query_arg( 'jmw_as', $done, admin_url( 'themes.php?page=jmw-setup' ) ) . '#jmw-antispam' );
	exit;
}

add_action( 'admin_post_jmw_antispam_save', function () {
	jmw_antispam_admin_check( 'jmw_antispam_save' );
	$config                  = jmw_antispam_config();
	$config['enabled']       = isset( $_POST['jmw_as_enabled'] ) && '1' === $_POST['jmw_as_enabled'];
	$config['blocked_words'] = jmw_antispam_clean_words( isset( $_POST['jmw_as_words'] ) && is_string( $_POST['jmw_as_words'] ) ? wp_unslash( $_POST['jmw_as_words'] ) : '' );
	jmw_antispam_save_config( $config );
	jmw_antispam_back( 'saved' );
} );

add_action( 'admin_post_jmw_antispam_rotate', function () {
	jmw_antispam_admin_check( 'jmw_antispam_rotate' );
	jmw_antispam_rotate_keys();
	jmw_antispam_back( 'rotated' );
} );

add_action( 'admin_post_jmw_antispam_reset', function () {
	jmw_antispam_admin_check( 'jmw_antispam_reset' );
	jmw_antispam_reset_stats();
	jmw_antispam_back( 'reset' );
} );

function jmw_antispam_form_open( $action ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0">';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

function jmw_render_antispam_box() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$config  = jmw_antispam_config();
	$summary = jmw_antispam_summary();
	$stats   = jmw_antispam_stats();
	if ( ! $config['enabled'] ) {
		$badge = array( 'Disabled', '#646970', '#f0f0f1' );
	} elseif ( $summary['paused_by_wp_armour'] ) {
		$badge = array( 'Paused (WP Armour is active)', '#8a4b00', '#fcf0e1' );
	} else {
		$badge = array( 'Active', '#007017', '#e6f4ea' );
	}
	$labels = array( 'fluent_forms' => 'Forms', 'comments' => 'Comments', 'login' => 'Sign-in', 'lostpassword' => 'Lost password', 'register' => 'Sign-up', 'woocommerce' => 'WooCommerce', 'userswp' => 'UsersWP' );
	$parts  = array();
	foreach ( $stats['sources'] as $source => $count ) {
		if ( $count ) {
			$parts[] = ( isset( $labels[ $source ] ) ? $labels[ $source ] : $source ) . ' ' . number_format_i18n( $count );
		}
	}
	$done     = isset( $_GET['jmw_as'] ) ? sanitize_key( wp_unslash( $_GET['jmw_as'] ) ) : '';
	$messages = array(
		'saved'   => 'Settings saved.',
		'rotated' => defined( 'LSCWP_V' ) ? 'New keys made. LiteSpeed Cache was cleared, so saved pages use them.' : 'New keys made. If the site uses a page cache, clear it now so saved pages use them.',
		'reset'   => 'Counts reset.',
	);
	?>
	<div id="jmw-antispam" style="max-width:980px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px 24px;margin:16px 0 8px">
		<h2 style="margin:0 0 6px">Spam protection
			<span style="display:inline-block;margin-left:8px;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;vertical-align:middle;color:<?php echo esc_attr( $badge[1] ); ?>;background:<?php echo esc_attr( $badge[2] ); ?>"><?php echo esc_html( $badge[0] ); ?></span>
		</h2>
		<?php if ( isset( $messages[ $done ] ) ) : ?>
			<div class="notice notice-success inline" style="margin:10px 0"><p><?php echo esc_html( $messages[ $done ] ); ?></p></div>
		<?php endif; ?>
		<p style="margin-top:0">Stops spam bots on forms, comments, sign-in, sign-up and checkout. Real visitors never see a puzzle.
		<?php if ( $summary['paused_by_wp_armour'] ) : ?>
			While WP Armour is active, it does this job instead. Switch WP Armour off to use this.
		<?php endif; ?>
		</p>
		<p><strong>Blocked today:</strong> <?php echo esc_html( number_format_i18n( $stats['today'] ) ); ?> &nbsp;·&nbsp; <strong>All time:</strong> <?php echo esc_html( number_format_i18n( $stats['all_time'] ) ); ?>
			<?php if ( $parts ) : ?>
				<span style="color:#646970">(<?php echo esc_html( implode( ', ', $parts ) ); ?>)</span>
			<?php endif; ?>
		</p>
		<?php jmw_antispam_form_open( 'jmw_antispam_save' ); ?>
			<p><label><input type="checkbox" name="jmw_as_enabled" value="1" <?php checked( $config['enabled'] ); ?>> Turn on spam protection</label></p>
			<p><label for="jmw-as-words"><strong>Blocked words</strong></label><br>
				<textarea id="jmw-as-words" name="jmw_as_words" rows="4" class="large-text" style="max-width:620px"><?php echo esc_textarea( implode( "\n", $config['blocked_words'] ) ); ?></textarea><br>
				<span class="description">One word or phrase per line. A message, comment, sign-up or order containing one is blocked. Not used for signing in.</span></p>
			<p><button type="submit" class="button button-primary">Save settings</button></p>
		</form>
		<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;border-top:1px solid #f0f0f1;padding-top:12px">
			<?php jmw_antispam_form_open( 'jmw_antispam_rotate' ); ?><button type="submit" class="button">Rotate keys</button></form>
			<?php jmw_antispam_form_open( 'jmw_antispam_reset' ); ?><button type="submit" class="button">Reset stats</button></form>
		</div>
		<p class="description" style="margin-bottom:0">Rotate keys gives the hidden fields new names. Clear LiteSpeed Cache afterwards so saved pages use them (done for you when LiteSpeed Cache is active).</p>
	</div>
	<?php
}
