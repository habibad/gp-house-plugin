<?php
/**
 * Newsletter sign-ups (the "Receive The GP House Gazette" band on the Journal page).
 *
 * The e-mail is saved once as a private "Newsletter" entry (wp-admin → Newsletter, with a CSV export) and the
 * visitor goes back to the form with a status message. No mailing service is connected yet: export the list,
 * or hook 'gp_house_newsletter_signup' ( $email, $entry_id ) to pass new sign-ups on.
 *
 * @package GP_House_Core
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	register_post_type( 'gp_subscriber', array(
		'labels'          => array(
			'name'          => __( 'Newsletter', 'gp-house-core' ),
			'singular_name' => __( 'Subscriber', 'gp-house-core' ),
			'all_items'     => __( 'Subscribers', 'gp-house-core' ),
			'search_items'  => __( 'Search subscribers', 'gp-house-core' ),
			'not_found'     => __( 'No subscribers yet.', 'gp-house-core' ),
		),
		'public'          => false,
		'show_ui'         => true,
		'menu_icon'       => 'dashicons-megaphone',
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'    => true,
	) );
} );

/** Saved subscriber entry for an e-mail address (0 = none). */
function gp_core_subscriber_id( $email ) {
	$ids = get_posts( array( 'post_type' => 'gp_subscriber', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'title' => strtolower( $email ) ) );
	return $ids ? (int) $ids[0] : 0;
}

function gp_core_handle_newsletter() {
	$back = remove_query_arg( 'newsletter', wp_get_referer() ?: home_url( '/journal/' ) );
	$go   = function ( $state ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'newsletter', $state, $back ) . '#newsletter' );
		exit;
	};
	if ( ! isset( $_POST['gp_newsletter_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gp_newsletter_nonce'] ) ), 'gp_newsletter' ) ) {
		$go( 'error' );
	}
	if ( ! empty( $_POST['website'] ) ) { // Honeypot: bots fill the hidden field.
		$go( 'ok' );
	}
	if ( function_exists( 'gp_core_rate_limit' ) && ! gp_core_rate_limit( 'newsletter|' . gp_core_client_ip(), 5, HOUR_IN_SECONDS ) ) {
		$go( 'error' );
	}
	$email = isset( $_POST['email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['email'] ) ) ) : '';
	if ( ! is_email( $email ) ) {
		$go( 'invalid' );
	}
	if ( ! gp_core_subscriber_id( $email ) ) {
		$id = wp_insert_post( array( 'post_type' => 'gp_subscriber', 'post_status' => 'publish', 'post_title' => $email ) );
		if ( $id && ! is_wp_error( $id ) ) {
			update_post_meta( $id, 'gp_sub_source', esc_url_raw( $back ) );
			update_post_meta( $id, 'gp_sub_user', get_current_user_id() );
			do_action( 'gp_house_newsletter_signup', $email, $id );
		}
	}
	$go( 'ok' ); // Same answer for a new and an existing address.
}
add_action( 'admin_post_nopriv_gp_newsletter', 'gp_core_handle_newsletter' );
add_action( 'admin_post_gp_newsletter', 'gp_core_handle_newsletter' );

/* wp-admin: list columns + CSV export -------------------------------------------------------------- */

add_filter( 'manage_gp_subscriber_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => __( 'Email', 'gp-house-core' ), 'gp_sub_source' => __( 'Signed up on', 'gp-house-core' ), 'date' => __( 'Date', 'gp-house-core' ) );
} );
add_action( 'manage_gp_subscriber_posts_custom_column', function ( $col, $id ) {
	if ( 'gp_sub_source' === $col ) {
		$url = (string) get_post_meta( $id, 'gp_sub_source', true );
		echo $url ? esc_html( wp_parse_url( $url, PHP_URL_PATH ) ?: $url ) : '—';
	}
}, 10, 2 );
add_filter( 'views_edit-gp_subscriber', function ( $views ) {
	$views['gp_export'] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gp_newsletter_export' ), 'gp_newsletter_export' ) ) . '">' . esc_html__( 'Export CSV', 'gp-house-core' ) . '</a>';
	return $views;
} );
add_action( 'admin_post_gp_newsletter_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'gp-house-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'gp_newsletter_export' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=gp-house-newsletter-' . gmdate( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'email', 'signed_up', 'page' ) );
	foreach ( get_posts( array( 'post_type' => 'gp_subscriber', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'ASC' ) ) as $p ) {
		fputcsv( $out, array( $p->post_title, get_post_time( 'Y-m-d H:i', false, $p ), (string) get_post_meta( $p->ID, 'gp_sub_source', true ) ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
} );
