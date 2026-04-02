<?php
/**
 * Legal page content attachment for WooCommerce emails.
 *
 * Appends legal page content (e.g., Terms & Conditions, Revocation Policy)
 * to WooCommerce order emails as required by German law.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/emails/legal-page-attachment.php
 *
 * @package GermanLocalizations\Templates
 * @var string $page_title   The title of the legal page.
 * @var string $page_content The HTML content of the legal page.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $page_content ) ) {
	return;
}
?>

<div class="grloc-legal-attachment">

	<hr style="border: none; border-top: 1px solid #e0e0e0; margin: 30px 0;" />

	<?php if ( ! empty( $page_title ) ) : ?>
		<h2 style="font-size: 18px; margin-bottom: 15px;"><?php echo esc_html( $page_title ); ?></h2>
	<?php endif; ?>

	<div class="grloc-legal-attachment-content" style="font-size: 13px; line-height: 1.6;">
		<?php echo wp_kses_post( $page_content ); ?>
	</div>

</div>
