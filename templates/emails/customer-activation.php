<?php
/**
 * Double opt-in customer activation email template.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/emails/customer-activation.php
 *
 * @package GermanLocalizations\Templates
 * @var string $user_login     The username of the new account.
 * @var string $activation_url The activation link URL.
 * @var string $blogname       The site/blog name.
 */

defined( 'ABSPATH' ) || exit;

/*
 * @hooked WC_Emails::email_header() Output the email header.
 */
do_action( 'woocommerce_email_header', 'Activate your account', null );
?>

<div class="grloc-activation-email">

	<p>
		<?php
		printf(
			'Hello %s,',
			esc_html( $user_login )
		);
		?>
	</p>

	<p>
		<?php
		printf(
			'Thank you for creating an account on %s.',
			esc_html( $blogname )
		);
		?>
	</p>

	<p><?php echo esc_html( 'Please click the link below to activate your account and complete your registration.' ); ?></p>

	<p style="text-align: center; margin: 30px 0;">
		<a href="<?php echo esc_url( $activation_url ); ?>"
		   class="grloc-activation-button"
		   style="background-color: #7f54b3; color: #ffffff; padding: 12px 30px; text-decoration: none; border-radius: 4px; display: inline-block; font-weight: bold;">
			<?php echo esc_html( 'Activate Account' ); ?>
		</a>
	</p>

	<p>
		<?php echo esc_html( 'Or copy and paste the following URL into your browser:' ); ?><br />
		<a href="<?php echo esc_url( $activation_url ); ?>"><?php echo esc_url( $activation_url ); ?></a>
	</p>

	<p>
		<small>
			<?php echo esc_html( 'This activation link will expire in 48 hours. If the link has expired, please register again.' ); ?>
		</small>
	</p>

	<p>
		<?php echo esc_html( 'If you did not create this account, you can safely ignore this email.' ); ?>
	</p>

</div>

<?php
/*
 * @hooked WC_Emails::email_footer() Output the email footer.
 */
do_action( 'woocommerce_email_footer', null );
?>
