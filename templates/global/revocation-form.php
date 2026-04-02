<?php
/**
 * Revocation/Withdrawal form template.
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/global/revocation-form.php
 *
 * @package GermanLocalizations\Templates
 * @var array $args Template arguments from the shortcode.
 */

defined( 'ABSPATH' ) || exit;

$success_message = $args['success_message'] ?? '';
$error_message   = $args['error_message'] ?? '';
$form_action     = $args['form_action'] ?? '';
$user            = $args['user'] ?? null;
?>

<div class="grloc-revocation-form-wrap">

    <?php if ( $success_message ) : ?>
        <div class="woocommerce-message" role="alert">
            <?php echo esc_html( $success_message ); ?>
        </div>
    <?php endif; ?>

    <?php if ( $error_message ) : ?>
        <div class="woocommerce-error" role="alert">
            <?php echo esc_html( $error_message ); ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( $form_action ); ?>" class="grloc-revocation-form">

        <?php wp_nonce_field( 'grloc_revocation_form', 'grloc_revocation_nonce' ); ?>

        <h3>Revocation / Withdrawal Form</h3>

        <p>If you wish to withdraw from this contract, please fill out and submit this form.</p>

        <p class="form-row form-row-wide">
            <label for="grloc_revocation_name">Full Name <abbr class="required" title="required">*</abbr></label>
            <input type="text" class="input-text" name="grloc_revocation_name" id="grloc_revocation_name"
                   value="<?php echo esc_attr( $user ? $user->display_name : '' ); ?>" required />
        </p>

        <p class="form-row form-row-wide">
            <label for="grloc_revocation_address">Address <abbr class="required" title="required">*</abbr></label>
            <textarea class="input-text" name="grloc_revocation_address" id="grloc_revocation_address" rows="3" required><?php
                if ( $user ) {
                    $addr = get_user_meta( $user->ID, 'billing_address_1', true );
                    $city = get_user_meta( $user->ID, 'billing_city', true );
                    $zip  = get_user_meta( $user->ID, 'billing_postcode', true );
                    echo esc_textarea( trim( "{$addr}\n{$zip} {$city}" ) );
                }
            ?></textarea>
        </p>

        <p class="form-row form-row-first">
            <label for="grloc_revocation_order_number">Order Number</label>
            <input type="text" class="input-text" name="grloc_revocation_order_number" id="grloc_revocation_order_number" />
        </p>

        <p class="form-row form-row-last">
            <label for="grloc_revocation_order_date">Order Date</label>
            <input type="date" class="input-text" name="grloc_revocation_order_date" id="grloc_revocation_order_date" />
        </p>

        <p class="form-row form-row-wide">
            <label for="grloc_revocation_items">Items / Services Affected</label>
            <textarea class="input-text" name="grloc_revocation_items" id="grloc_revocation_items" rows="3"></textarea>
        </p>

        <p class="form-row form-row-first">
            <label for="grloc_revocation_date">Date of Withdrawal <abbr class="required" title="required">*</abbr></label>
            <input type="date" class="input-text" name="grloc_revocation_date" id="grloc_revocation_date"
                   value="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" required />
        </p>

        <p class="form-row form-row-last">
            <label for="grloc_revocation_signature">Digital Signature (type your name) <abbr class="required" title="required">*</abbr></label>
            <input type="text" class="input-text" name="grloc_revocation_signature" id="grloc_revocation_signature" required />
        </p>

        <div class="clear"></div>

        <p class="form-row">
            <button type="submit" class="button wp-element-button" name="grloc_submit_revocation" value="1">
                Submit Revocation
            </button>
        </p>

    </form>

</div>
