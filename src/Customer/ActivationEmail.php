<?php
/**
 * Customer account activation email.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Customer;

defined( 'ABSPATH' ) || exit;

class ActivationEmail extends \WC_Email {

    public function __construct() {
        $this->id             = 'grloc_customer_activation';
        $this->customer_email = true;
        $this->title          = 'Customer Activation';
        $this->description    = 'This email is sent to customers after registration, asking them to activate their account (Double Opt-In).';

        $this->template_base  = GRLOC_PATH . 'templates/';
        $this->template_html  = 'emails/customer-activation.php';
        $this->template_plain = 'emails/plain/customer-activation.php';

        $this->placeholders = [
            '{site_title}'      => '',
            '{customer_name}'   => '',
            '{activation_link}' => '',
        ];

        // Default subject and heading.
        $this->subject = $this->get_option( 'subject', 'Please activate your account' );
        $this->heading = $this->get_option( 'heading', 'Activate your account' );

        parent::__construct();

        // Set recipient to customer email (handled dynamically in trigger).
        $this->recipient = '';
    }

    /**
     * Register this email class with WooCommerce.
     *
     * @param array<string, \WC_Email> $email_classes
     * @return array<string, \WC_Email>
     */
    public static function register( array $email_classes ): array {
        $email_classes['grloc_customer_activation'] = new self();

        return $email_classes;
    }

    /**
     * Trigger the email.
     */
    public function trigger( int $user_id, string $activation_url = '' ): void {
        $this->setup_locale();

        $user = get_userdata( $user_id );

        if ( ! $user ) {
            $this->restore_locale();
            return;
        }

        $this->recipient = $user->user_email;
        $this->object    = $user;

        $this->placeholders['{site_title}']      = $this->get_blogname();
        $this->placeholders['{customer_name}']    = $user->display_name ?: $user->user_login;
        $this->placeholders['{activation_link}']  = $activation_url;

        if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
            $this->restore_locale();
            return;
        }

        $this->send(
            $this->get_recipient(),
            $this->get_subject(),
            $this->get_content(),
            $this->get_headers(),
            $this->get_attachments()
        );

        $this->restore_locale();
    }

    /**
     * Get the default subject.
     */
    public function get_default_subject(): string {
        return 'Please activate your account';
    }

    /**
     * Get the default heading.
     */
    public function get_default_heading(): string {
        return 'Activate your account';
    }

    /**
     * Get HTML content.
     */
    public function get_content_html(): string {
        return wc_get_template_html(
            $this->template_html,
            [
                'user'            => $this->object,
                'email_heading'   => $this->get_heading(),
                'activation_link' => $this->placeholders['{activation_link}'],
                'customer_name'   => $this->placeholders['{customer_name}'],
                'site_title'      => $this->placeholders['{site_title}'],
                'sent_to_admin'   => false,
                'plain_text'      => false,
                'email'           => $this,
            ],
            '',
            $this->template_base
        );
    }

    /**
     * Get plain text content.
     */
    public function get_content_plain(): string {
        return wc_get_template_html(
            $this->template_plain,
            [
                'user'            => $this->object,
                'email_heading'   => $this->get_heading(),
                'activation_link' => $this->placeholders['{activation_link}'],
                'customer_name'   => $this->placeholders['{customer_name}'],
                'site_title'      => $this->placeholders['{site_title}'],
                'sent_to_admin'   => false,
                'plain_text'      => true,
                'email'           => $this,
            ],
            '',
            $this->template_base
        );
    }

    /**
     * Admin settings form fields.
     */
    public function init_form_fields(): void {
        $placeholder_text = sprintf(
            'Available placeholders: %s',
            '<code>' . implode( '</code>, <code>', array_keys( $this->placeholders ) ) . '</code>'
        );

        $this->form_fields = [
            'enabled' => [
                'title'   => 'Enable/Disable',
                'type'    => 'checkbox',
                'label'   => 'Enable this email notification',
                'default' => 'yes',
            ],
            'subject' => [
                'title'       => 'Subject',
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => $placeholder_text,
                'default'     => $this->get_default_subject(),
            ],
            'heading' => [
                'title'       => 'Email Heading',
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => $placeholder_text,
                'default'     => $this->get_default_heading(),
            ],
            'email_type' => [
                'title'       => 'Email type',
                'type'        => 'select',
                'description' => 'Choose which format of email to send.',
                'default'     => 'html',
                'class'       => 'email_type wc-enhanced-select',
                'options'     => $this->get_email_type_options(),
                'desc_tip'    => true,
            ],
        ];
    }
}
