<?php
/**
 * Email delivery check — Tools → GP House Email.
 *
 * Account e-mails (confirm email, reset password) and form messages go out through wp_mail(), which
 * the SMTP plugin (FluentSMTP) takes over. This screen shows whether one is active and lets an
 * administrator send a test message to see the real result.
 *
 * @package GP_House_Core
 */

defined( 'ABSPATH' ) || exit;

/** Name of the active SMTP plugin, or ''. */
function gp_core_smtp_plugin() {
	$known = array(
		'fluent-smtp/fluent-smtp.php' => 'FluentSMTP',
		'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP',
		'post-smtp/postman-smtp.php' => 'Post SMTP',
	);
	foreach ( $known as $file => $name ) {
		if ( in_array( $file, (array) get_option( 'active_plugins', array() ), true ) ) {
			return $name;
		}
	}
	return '';
}

add_action( 'admin_menu', function () {
	add_management_page( __( 'GP House Email', 'gp-house-core' ), __( 'GP House Email', 'gp-house-core' ), 'manage_options', 'gp-house-email', 'gp_core_mail_page' );
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || gp_core_smtp_plugin() ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'GP House: no SMTP plugin is active, so sign-up confirmation and password-reset emails may not be delivered. Install and configure FluentSMTP, then use Tools → GP House Email to send a test.', 'gp-house-core' ) . '</p></div>';
} );

function gp_core_mail_page() {
	$result = null;
	$error  = '';
	if ( isset( $_POST['gp_core_mail_test'] ) && check_admin_referer( 'gp_core_mail_test' ) && current_user_can( 'manage_options' ) ) {
		$to = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		if ( ! is_email( $to ) ) {
			$error = __( 'Enter a valid email address.', 'gp-house-core' );
		} else {
			$failure = static function ( $err ) use ( &$error ) {
				$error = $err->get_error_message();
			};
			add_action( 'wp_mail_failed', $failure );
			$result = gp_core_send_mail(
				$to,
				__( 'GP House test email', 'gp-house-core' ),
				__( 'Email delivery works', 'gp-house-core' ),
				array( __( 'This is a test message from your GP House website. If you can read this, account confirmation and password-reset emails will reach your guests.', 'gp-house-core' ) ),
				__( 'Open The Website', 'gp-house-core' ),
				home_url( '/' )
			);
			remove_action( 'wp_mail_failed', $failure );
		}
	}
	$plugin = gp_core_smtp_plugin();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'GP House Email', 'gp-house-core' ); ?></h1>
		<p>
			<strong><?php esc_html_e( 'SMTP plugin:', 'gp-house-core' ); ?></strong>
			<?php echo $plugin ? esc_html( $plugin . ' — ' . __( 'active', 'gp-house-core' ) ) : esc_html__( 'none active (mail uses the server default and may be blocked)', 'gp-house-core' ); ?>
		</p>
		<p><?php esc_html_e( 'From name / address and the SMTP login are set in the SMTP plugin (Settings → FluentSMTP).', 'gp-house-core' ); ?></p>
		<?php if ( true === $result ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'The server accepted the message. Check the inbox (and spam folder).', 'gp-house-core' ); ?></p></div>
		<?php elseif ( null !== $result || $error ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $error ?: __( 'Sending failed.', 'gp-house-core' ) ); ?></p></div>
		<?php endif; ?>
		<form method="post">
			<?php wp_nonce_field( 'gp_core_mail_test' ); ?>
			<p><label for="gp-mail-to"><?php esc_html_e( 'Send a test email to', 'gp-house-core' ); ?></label><br>
			<input type="email" id="gp-mail-to" name="to" class="regular-text" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"></p>
			<p><button class="button button-primary" type="submit" name="gp_core_mail_test" value="1"><?php esc_html_e( 'Send test email', 'gp-house-core' ); ?></button></p>
		</form>
		<?php do_action( 'gp_core_mail_page_after' ); ?>
	</div>
	<?php
}

/**
 * Where team notifications go (new inquiries, reviews, bookings): the booking plugin's "Notification email"
 * when set, otherwise the site administration email.
 */
function gp_core_team_email() {
	$to = function_exists( 'gp_booking_option' ) ? (string) gp_booking_option( 'notify_email', '' ) : '';
	return is_email( $to ) ? $to : get_option( 'admin_email' );
}

/* Mail log: the last 50 messages with their result (shown on Tools → GP House Email). ----------- */

function gp_core_mail_log_add( $to, $subject, $ok, $error = '' ) {
	$log = get_option( 'gp_core_mail_log', array() );
	$log = is_array( $log ) ? $log : array();
	array_unshift( $log, array( 't' => time(), 'to' => is_array( $to ) ? implode( ', ', $to ) : (string) $to, 's' => mb_substr( (string) $subject, 0, 140 ), 'ok' => (bool) $ok, 'e' => mb_substr( (string) $error, 0, 300 ) ) );
	update_option( 'gp_core_mail_log', array_slice( $log, 0, 50 ), false );
}
add_action( 'wp_mail_succeeded', function ( $mail ) {
	gp_core_mail_log_add( $mail['to'] ?? '', $mail['subject'] ?? '', true );
} );
add_action( 'wp_mail_failed', function ( $error ) {
	$data = (array) $error->get_error_data();
	gp_core_mail_log_add( $data['to'] ?? '', $data['subject'] ?? '', false, $error->get_error_message() );
} );

add_action( 'gp_core_mail_page_after', function () {
	$log = get_option( 'gp_core_mail_log', array() );
	?>
	<h2><?php esc_html_e( 'Recent emails', 'gp-house-core' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Every email the website sends (account, booking, review, inquiry, reward) — the last 50.', 'gp-house-core' ); ?></p>
	<table class="widefat striped" style="max-width:1100px"><thead><tr><th><?php esc_html_e( 'Time', 'gp-house-core' ); ?></th><th><?php esc_html_e( 'To', 'gp-house-core' ); ?></th><th><?php esc_html_e( 'Subject', 'gp-house-core' ); ?></th><th><?php esc_html_e( 'Result', 'gp-house-core' ); ?></th></tr></thead><tbody>
	<?php if ( ! $log ) : ?>
		<tr><td colspan="4"><?php esc_html_e( 'No emails sent yet.', 'gp-house-core' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( (array) $log as $row ) : ?>
		<tr>
			<td><?php echo esc_html( wp_date( 'j M Y H:i', (int) $row['t'] ) ); ?></td>
			<td><?php echo esc_html( $row['to'] ); ?></td>
			<td><?php echo esc_html( $row['s'] ); ?></td>
			<td><?php echo $row['ok'] ? '<span style="color:#1f7a38">' . esc_html__( 'Sent', 'gp-house-core' ) . '</span>' : '<span style="color:#b32d2e">' . esc_html__( 'Failed', 'gp-house-core' ) . '</span> <small>' . esc_html( $row['e'] ) . '</small>'; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody></table>
	<?php
} );

// Friendly sender name on every message (the address itself comes from the SMTP plugin).
add_filter( 'wp_mail_from_name', function ( $name ) {
	return 'WordPress' === $name ? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) : $name;
} );
