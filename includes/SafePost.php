<?php
/**
 * Admin requests that server firewalls do not block.
 *
 * @package SmokyPost
 */

namespace SmokyPost;

defined( 'ABSPATH' ) || exit;

/**
 * The script assets/js/safe-post.js sends the texts of SmokyPost's own forms, editor box and "Share now" requests packed as hex.
 * Here they go back into $_POST before the handler runs. The handlers check the nonce and the permission and clean every field
 * as for a form sent without the script.
 */
final class SafePost {

	const FIELD  = 'smokypost_packed';
	const SCRIPT = 'smokypost-safe-post';

	public static function init() {
		add_action( 'admin_init', array( self::class, 'unpack' ), 0 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ), 5 );
	}

	/**
	 * On every screen of SmokyPost (add-ons included) and in the post editor. Elsewhere the scripts that need it load it.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		wp_register_script( self::SCRIPT, SMOKYPOST_URL . 'assets/js/safe-post.js', array(), SMOKYPOST_VERSION, true );
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether a script loads.
		if ( 0 === strpos( $page, 'smokypost' ) || in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_script( self::SCRIPT );
		}
	}

	/**
	 * Puts packed fields back into the request.
	 */
	public static function unpack() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- Nothing is saved here; the handler that runs next checks the nonce.
		if ( empty( $_POST[ self::FIELD ] ) || ! is_string( $_POST[ self::FIELD ] ) || ! ( current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) ) ) {
			return;
		}
		$action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$own    = 0 === strpos( $action, 'smokypost_' );
		$hex    = sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) );
		$list   = 0 === strlen( $hex ) % 2 && ctype_xdigit( $hex ) ? json_decode( hex2bin( $hex ), true ) : null;
		unset( $_POST[ self::FIELD ], $_REQUEST[ self::FIELD ] );

		// Cut off on the way: stop, or the handler would save empty fields.
		if ( ! is_array( $list ) ) {
			$message = __( 'Something went wrong. Please try again.', 'smokypost' );
			if ( wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => $message ), 400 );
			}
			wp_die(
				esc_html( $message ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		foreach ( $list as $pair ) {
			if ( ! is_array( $pair ) || 2 !== count( $pair ) || ! isset( $pair[0], $pair[1] ) || ! is_string( $pair[0] ) || ! is_string( $pair[1] ) ) {
				continue;
			}
			// In the post editor only the fields of the SmokyPost box.
			if ( in_array( $pair[0], array( 'action', 'nonce', '_wpnonce', '_wp_http_referer' ), true ) || ( ! $own && 0 !== strpos( $pair[0], 'smokypost_' ) ) ) {
				continue;
			}
			// "messages[facebook]" becomes a nested array, as in a normal form.
			parse_str( rawurlencode( $pair[0] ) . '=' . rawurlencode( $pair[1] ), $field );
			$field    = wp_slash( $field );
			$_POST    = array_replace_recursive( $_POST, $field );
			$_REQUEST = array_replace_recursive( $_REQUEST, $field );
		}
		// phpcs:enable
	}
}
