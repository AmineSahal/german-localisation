<?php
/**
 * 5-step setup wizard.
 *
 * Launches when `grloc_setup_complete` option is absent.
 * Renders a full-screen admin page and handles per-step AJAX saves.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Admin;

defined( 'ABSPATH' ) || exit;

final class SetupWizard {

    private const PAGE_SLUG = 'grloc-setup';

    /** @var array<int,array{slug:string,title:string}> */
    private const STEPS = [
        1 => [ 'slug' => 'store_type',    'title' => 'Store Type' ],
        2 => [ 'slug' => 'legal_pages',   'title' => 'Legal Pages' ],
        3 => [ 'slug' => 'business',      'title' => 'Business Details' ],
        4 => [ 'slug' => 'checkout',      'title' => 'Checkout Preferences' ],
        5 => [ 'slug' => 'tax_oss',       'title' => 'Tax & OSS' ],
    ];

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register_page' ] );
        add_action( 'admin_init', [ $this, 'maybe_redirect' ] );

        // AJAX handlers.
        add_action( 'wp_ajax_grloc_wizard_save', [ $this, 'ajax_save_step' ] );
        add_action( 'wp_ajax_grloc_wizard_create_pages', [ $this, 'ajax_create_pages' ] );
        add_action( 'wp_ajax_grloc_wizard_complete', [ $this, 'ajax_complete' ] );
    }

    /* ------------------------------------------------------------------
     * Admin page registration (hidden menu)
     * ----------------------------------------------------------------*/

    public function register_page(): void {
        add_dashboard_page(
            'German Localizations Setup',
            'German Localizations Setup',
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ $this, 'render' ]
        );

        // Remove from menu — we only access via redirect.
        remove_submenu_page( 'index.php', self::PAGE_SLUG );
    }

    /* ------------------------------------------------------------------
     * Redirect on first activation
     * ----------------------------------------------------------------*/

    public function maybe_redirect(): void {
        if ( get_option( 'grloc_setup_complete' ) ) {
            return;
        }

        // Only redirect once per session.
        if ( get_transient( 'grloc_setup_redirect' ) !== 'yes' ) {
            return;
        }

        delete_transient( 'grloc_setup_redirect' );

        // Don't redirect during AJAX, bulk activation, etc.
        if ( wp_doing_ajax() || isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification
        if ( isset( $_GET['page'] ) && $_GET['page'] === self::PAGE_SLUG ) {
            return;
        }

        wp_safe_redirect( admin_url( 'index.php?page=' . self::PAGE_SLUG ) );
        exit;
    }

    /* ------------------------------------------------------------------
     * Full-screen wizard render
     * ----------------------------------------------------------------*/

    public function render(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized.' );
        }
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo( 'charset' ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>German Localizations Setup</title>
            <?php wp_enqueue_style( 'grloc-admin', GRLOC_URL . 'src/Admin/assets/admin.css', [], GRLOC_VERSION ); ?>
            <?php wp_enqueue_script( 'grloc-admin', GRLOC_URL . 'src/Admin/assets/admin.js', [], GRLOC_VERSION, true ); ?>
            <?php wp_enqueue_style( 'dashicons' ); ?>
            <?php wp_print_styles(); ?>
        </head>
        <body class="grloc-setup-wizard">
            <div class="grloc-wizard-wrapper">
                <header class="grloc-wizard-header">
                    <h1>German Localizations Setup</h1>
                    <a href="<?php echo esc_url( admin_url() ); ?>" class="grloc-wizard-skip">Skip Setup</a>
                </header>

                <nav class="grloc-wizard-steps">
                    <?php foreach ( self::STEPS as $num => $step ) : ?>
                        <div class="grloc-wizard-step" data-step="<?php echo $num; ?>">
                            <span class="grloc-step-number"><?php echo $num; ?></span>
                            <span class="grloc-step-title"><?php echo esc_html( $step['title'] ); ?></span>
                        </div>
                    <?php endforeach; ?>
                </nav>

                <div class="grloc-wizard-content">
                    <?php $this->render_step_1(); ?>
                    <?php $this->render_step_2(); ?>
                    <?php $this->render_step_3(); ?>
                    <?php $this->render_step_4(); ?>
                    <?php $this->render_step_5(); ?>
                    <?php $this->render_completion(); ?>
                </div>
            </div>

            <script>
                var grlocAdmin = {
                    ajaxUrl: '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
                    nonce: '<?php echo esc_js( wp_create_nonce( 'grloc_admin_nonce' ) ); ?>',
                    dashboardUrl: '<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=german_localizations' ) ); ?>'
                };
            </script>
            <?php wp_print_scripts(); ?>
        </body>
        </html>
        <?php
    }

    /* ------------------------------------------------------------------
     * Step renderers
     * ----------------------------------------------------------------*/

    private function render_step_1(): void {
        $current = get_option( 'grloc_small_business', 'no' );
        ?>
        <div class="grloc-wizard-panel" data-step="1" style="display:block;">
            <h2>What type of business do you operate?</h2>
            <p>This determines how VAT is displayed throughout your store.</p>

            <div class="grloc-card-select">
                <label class="grloc-card-option <?php echo $current !== 'yes' ? 'selected' : ''; ?>">
                    <input type="radio" name="grloc_store_type" value="standard" <?php checked( $current, 'no' ); ?>>
                    <span class="dashicons dashicons-store"></span>
                    <strong>Standard Business</strong>
                    <p>You charge and remit VAT normally. Prices will show VAT information.</p>
                </label>

                <label class="grloc-card-option <?php echo $current === 'yes' ? 'selected' : ''; ?>">
                    <input type="radio" name="grloc_store_type" value="small_business" <?php checked( $current, 'yes' ); ?>>
                    <span class="dashicons dashicons-businessman"></span>
                    <strong>Small Business (&sect;19 UStG)</strong>
                    <p>You are exempt from charging VAT. A notice will be shown instead of tax info.</p>
                </label>
            </div>

            <div class="grloc-wizard-actions">
                <button type="button" class="button button-primary grloc-wizard-next" data-step="1">Continue</button>
            </div>
        </div>
        <?php
    }

    private function render_step_2(): void {
        $pages = [
            'grloc_terms_page_id'           => 'Terms & Conditions',
            'grloc_revocation_page_id'      => 'Revocation Policy',
            'grloc_privacy_page_id'         => 'Privacy Policy',
            'grloc_imprint_page_id'         => 'Imprint',
            'grloc_shipping_costs_page_id'  => 'Shipping Costs',
            'grloc_payment_methods_page_id' => 'Payment Methods',
        ];

        $all_pages = get_pages( [ 'post_status' => 'publish,draft,private' ] );
        ?>
        <div class="grloc-wizard-panel" data-step="2" style="display:none;">
            <h2>Legal Pages</h2>
            <p>German law requires several legal pages. We can create them as drafts, or you can link existing pages.</p>

            <button type="button" class="button grloc-create-all-pages" style="margin-bottom:15px;">Create All Missing Pages</button>

            <table class="widefat grloc-legal-pages-table">
                <thead>
                    <tr>
                        <th>Page</th>
                        <th>Status</th>
                        <th>Link Existing Page</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $pages as $option_key => $label ) :
                        $page_id = (int) get_option( $option_key, 0 );
                        $status  = 'missing';
                        if ( $page_id > 0 ) {
                            $post_status = get_post_status( $page_id );
                            $status = $post_status ?: 'missing';
                        }
                        $status_icon = match ( $status ) {
                            'publish' => '<span class="grloc-status-dot grloc-dot-ok"></span> Published',
                            'draft'   => '<span class="grloc-status-dot grloc-dot-warning"></span> Draft',
                            'private' => '<span class="grloc-status-dot grloc-dot-warning"></span> Private',
                            default   => '<span class="grloc-status-dot grloc-dot-error"></span> Missing',
                        };
                    ?>
                        <tr>
                            <td><strong><?php echo esc_html( $label ); ?></strong></td>
                            <td class="grloc-page-status" data-option="<?php echo esc_attr( $option_key ); ?>"><?php echo $status_icon; ?></td>
                            <td>
                                <select name="<?php echo esc_attr( $option_key ); ?>" class="grloc-page-select">
                                    <option value="">-- Select --</option>
                                    <?php foreach ( $all_pages as $p ) : ?>
                                        <option value="<?php echo $p->ID; ?>" <?php selected( $page_id, $p->ID ); ?>>
                                            <?php echo esc_html( $p->post_title ); ?> (<?php echo $p->post_status; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="grloc-wizard-actions">
                <button type="button" class="button grloc-wizard-prev" data-step="2">Back</button>
                <button type="button" class="button button-primary grloc-wizard-next" data-step="2">Continue</button>
            </div>
        </div>
        <?php
    }

    private function render_step_3(): void {
        ?>
        <div class="grloc-wizard-panel" data-step="3" style="display:none;">
            <h2>Business Details</h2>
            <p>Provide your business information for legal compliance.</p>

            <table class="form-table">
                <tr>
                    <th><label for="grloc_company_name">Company Name</label></th>
                    <td><input type="text" id="grloc_company_name" name="grloc_company_name" class="regular-text" value="<?php echo esc_attr( get_option( 'grloc_company_name', '' ) ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="grloc_company_address">Address</label></th>
                    <td><textarea id="grloc_company_address" name="grloc_company_address" class="large-text" rows="3"><?php echo esc_textarea( get_option( 'grloc_company_address', '' ) ); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="grloc_company_email">Email</label></th>
                    <td><input type="email" id="grloc_company_email" name="grloc_company_email" class="regular-text" value="<?php echo esc_attr( get_option( 'grloc_company_email', '' ) ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="grloc_company_phone">Phone</label></th>
                    <td><input type="text" id="grloc_company_phone" name="grloc_company_phone" class="regular-text" value="<?php echo esc_attr( get_option( 'grloc_company_phone', '' ) ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="grloc_lucid_number">LUCID Number</label></th>
                    <td>
                        <input type="text" id="grloc_lucid_number" name="grloc_lucid_number" class="regular-text" placeholder="DE1234567890123" value="<?php echo esc_attr( get_option( 'grloc_lucid_number', '' ) ); ?>">
                        <p class="description">Your LUCID packaging register number (VerpackG).</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="grloc_manufacturer_name">Manufacturer Name</label></th>
                    <td><input type="text" id="grloc_manufacturer_name" name="grloc_manufacturer_name" class="regular-text" value="<?php echo esc_attr( get_option( 'grloc_gpsr_manufacturer_default', '' ) ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="grloc_eu_responsible">EU Responsible Person</label></th>
                    <td><textarea id="grloc_eu_responsible" name="grloc_eu_responsible" class="large-text" rows="3" placeholder="Name and address"><?php echo esc_textarea( get_option( 'grloc_gpsr_eu_responsible', '' ) ); ?></textarea></td>
                </tr>
            </table>

            <div class="grloc-wizard-actions">
                <button type="button" class="button grloc-wizard-prev" data-step="3">Back</button>
                <button type="button" class="button button-primary grloc-wizard-next" data-step="3">Continue</button>
            </div>
        </div>
        <?php
    }

    private function render_step_4(): void {
        $button_text = get_option( 'grloc_checkout_button_text', 'Buy Now (binding order)' );
        $show_title  = get_option( 'grloc_show_title_field', 'yes' );
        $show_thumbs = get_option( 'grloc_show_product_thumbnails', 'yes' );
        $enabled_cbs = (array) get_option( 'grloc_checkboxes_enabled', [ 'terms', 'revocation', 'privacy' ] );
        ?>
        <div class="grloc-wizard-panel" data-step="4" style="display:none;">
            <h2>Checkout Preferences</h2>
            <p>Configure the checkout page for German legal compliance.</p>

            <table class="form-table">
                <tr>
                    <th><label for="grloc_checkout_button_text">Order Button Text</label></th>
                    <td>
                        <input type="text" id="grloc_checkout_button_text" name="grloc_checkout_button_text" class="regular-text" value="<?php echo esc_attr( $button_text ); ?>">
                        <p class="description">German law requires an unambiguous purchase indication (e.g., "Buy Now").</p>
                    </td>
                </tr>
                <tr>
                    <th>Title/Salutation Field</th>
                    <td>
                        <label><input type="checkbox" name="grloc_show_title_field" value="yes" <?php checked( $show_title, 'yes' ); ?>> Show title/salutation field in billing</label>
                    </td>
                </tr>
                <tr>
                    <th>Product Thumbnails</th>
                    <td>
                        <label><input type="checkbox" name="grloc_show_product_thumbnails" value="yes" <?php checked( $show_thumbs, 'yes' ); ?>> Show product thumbnails in order review</label>
                    </td>
                </tr>
                <tr>
                    <th>Legal Checkboxes</th>
                    <td>
                        <fieldset class="grloc-checkbox-list" id="grloc-checkbox-sort">
                            <?php
                            $all_checkboxes = [
                                'terms'      => 'Terms & Conditions',
                                'revocation' => 'Revocation Policy',
                                'privacy'    => 'Privacy Policy',
                            ];
                            foreach ( $all_checkboxes as $key => $label ) :
                            ?>
                                <label class="grloc-sortable-checkbox" draggable="true" data-value="<?php echo esc_attr( $key ); ?>">
                                    <span class="dashicons dashicons-menu grloc-drag-handle"></span>
                                    <input type="checkbox" name="grloc_checkboxes_enabled[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $enabled_cbs, true ) ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                        <p class="description">Drag to reorder. Checked items appear on checkout.</p>
                    </td>
                </tr>
            </table>

            <div class="grloc-wizard-actions">
                <button type="button" class="button grloc-wizard-prev" data-step="4">Back</button>
                <button type="button" class="button button-primary grloc-wizard-next" data-step="4">Continue</button>
            </div>
        </div>
        <?php
    }

    private function render_step_5(): void {
        $oss_enabled    = get_option( 'grloc_oss_enabled', 'no' );
        $auto_import    = get_option( 'grloc_auto_import_rates', 'no' );
        ?>
        <div class="grloc-wizard-panel" data-step="5" style="display:none;">
            <h2>Tax & OSS</h2>
            <p>Configure One-Stop-Shop (OSS) settings for EU cross-border sales.</p>

            <table class="form-table">
                <tr>
                    <th>OSS Participation</th>
                    <td>
                        <label><input type="checkbox" name="grloc_oss_enabled" value="yes" <?php checked( $oss_enabled, 'yes' ); ?>> Enable OSS (apply destination-country VAT for EU B2C sales)</label>
                        <p class="description">Required if your annual EU cross-border B2C sales exceed 10,000 EUR.</p>
                    </td>
                </tr>
                <tr>
                    <th>Import EU Tax Rates</th>
                    <td>
                        <label><input type="checkbox" name="grloc_auto_import_rates" value="yes" <?php checked( $auto_import, 'yes' ); ?>> Automatically create/update WooCommerce tax rates for all EU countries</label>
                        <p class="description">Tax rates will be created based on current EU standard and reduced rates.</p>
                    </td>
                </tr>
            </table>

            <div class="grloc-wizard-actions">
                <button type="button" class="button grloc-wizard-prev" data-step="5">Back</button>
                <button type="button" class="button button-primary grloc-wizard-finish">Finish Setup</button>
            </div>
        </div>
        <?php
    }

    private function render_completion(): void {
        ?>
        <div class="grloc-wizard-panel grloc-wizard-complete" data-step="done" style="display:none;">
            <div class="grloc-completion-icon">&#10003;</div>
            <h2>Setup Complete!</h2>

            <div class="grloc-compliance-score">
                <div class="grloc-score-circle">
                    <span class="grloc-score-value">--</span>
                    <span class="grloc-score-label">Compliance Score</span>
                </div>
            </div>

            <p>Your store is configured for German legal compliance. You can fine-tune all settings from the WooCommerce settings panel.</p>

            <div class="grloc-wizard-actions">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=german_localizations' ) ); ?>" class="button button-primary">Go to Settings</a>
                <a href="<?php echo esc_url( admin_url() ); ?>" class="button">Return to Dashboard</a>
            </div>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * AJAX: save individual step
     * ----------------------------------------------------------------*/

    public function ajax_save_step(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }

        $step = (int) ( $_POST['step'] ?? 0 );

        match ( $step ) {
            1 => $this->save_step_1(),
            2 => $this->save_step_2(),
            3 => $this->save_step_3(),
            4 => $this->save_step_4(),
            5 => $this->save_step_5(),
            default => null,
        };

        wp_send_json_success( [ 'step' => $step ] );
    }

    private function save_step_1(): void {
        $type = sanitize_text_field( $_POST['grloc_store_type'] ?? 'standard' );
        update_option( 'grloc_small_business', $type === 'small_business' ? 'yes' : 'no' );
    }

    private function save_step_2(): void {
        $page_keys = [
            'grloc_terms_page_id',
            'grloc_revocation_page_id',
            'grloc_privacy_page_id',
            'grloc_imprint_page_id',
            'grloc_shipping_costs_page_id',
            'grloc_payment_methods_page_id',
        ];
        foreach ( $page_keys as $key ) {
            if ( isset( $_POST[ $key ] ) ) {
                update_option( $key, absint( $_POST[ $key ] ) );
            }
        }
    }

    private function save_step_3(): void {
        $text_fields = [
            'grloc_company_name',
            'grloc_company_address',
            'grloc_company_email',
            'grloc_company_phone',
            'grloc_lucid_number',
        ];
        foreach ( $text_fields as $key ) {
            if ( isset( $_POST[ $key ] ) ) {
                update_option( $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
            }
        }
        if ( isset( $_POST['grloc_manufacturer_name'] ) ) {
            update_option( 'grloc_gpsr_manufacturer_default', sanitize_text_field( wp_unslash( $_POST['grloc_manufacturer_name'] ) ) );
        }
        if ( isset( $_POST['grloc_eu_responsible'] ) ) {
            update_option( 'grloc_gpsr_eu_responsible', sanitize_textarea_field( wp_unslash( $_POST['grloc_eu_responsible'] ) ) );
        }
    }

    private function save_step_4(): void {
        update_option( 'grloc_checkout_button_text', sanitize_text_field( wp_unslash( $_POST['grloc_checkout_button_text'] ?? '' ) ) );
        update_option( 'grloc_show_title_field', isset( $_POST['grloc_show_title_field'] ) ? 'yes' : 'no' );
        update_option( 'grloc_show_product_thumbnails', isset( $_POST['grloc_show_product_thumbnails'] ) ? 'yes' : 'no' );

        $checkboxes = [];
        if ( isset( $_POST['grloc_checkboxes_enabled'] ) && is_array( $_POST['grloc_checkboxes_enabled'] ) ) {
            $checkboxes = array_map( 'sanitize_key', $_POST['grloc_checkboxes_enabled'] );
        }
        update_option( 'grloc_checkboxes_enabled', $checkboxes );
    }

    private function save_step_5(): void {
        update_option( 'grloc_oss_enabled', isset( $_POST['grloc_oss_enabled'] ) ? 'yes' : 'no' );
        update_option( 'grloc_auto_import_rates', isset( $_POST['grloc_auto_import_rates'] ) ? 'yes' : 'no' );
    }

    /* ------------------------------------------------------------------
     * AJAX: create all missing legal pages
     * ----------------------------------------------------------------*/

    public function ajax_create_pages(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }

        // Re-run the installer's page creation.
        \GermanLocalizations\Installer::activate();

        // Build status response.
        $page_keys = [
            'grloc_terms_page_id',
            'grloc_revocation_page_id',
            'grloc_privacy_page_id',
            'grloc_imprint_page_id',
            'grloc_shipping_costs_page_id',
            'grloc_payment_methods_page_id',
        ];
        $statuses = [];
        foreach ( $page_keys as $key ) {
            $page_id = (int) get_option( $key, 0 );
            $statuses[ $key ] = [
                'id'     => $page_id,
                'status' => $page_id > 0 ? ( get_post_status( $page_id ) ?: 'missing' ) : 'missing',
            ];
        }

        wp_send_json_success( [ 'pages' => $statuses ] );
    }

    /* ------------------------------------------------------------------
     * AJAX: complete wizard
     * ----------------------------------------------------------------*/

    public function ajax_complete(): void {
        check_ajax_referer( 'grloc_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }

        update_option( 'grloc_setup_complete', 'yes' );

        // Compute a compliance score (0-100).
        $score = $this->compute_compliance_score();

        wp_send_json_success( [ 'score' => $score ] );
    }

    /**
     * Compute a rough compliance score from 0 to 100.
     */
    private function compute_compliance_score(): int {
        $score = 0;
        $max   = 0;

        // Legal pages published (6 pages, 10 points each = 60).
        $page_keys = [
            'grloc_terms_page_id',
            'grloc_revocation_page_id',
            'grloc_privacy_page_id',
            'grloc_imprint_page_id',
            'grloc_shipping_costs_page_id',
            'grloc_payment_methods_page_id',
        ];
        foreach ( $page_keys as $key ) {
            $max += 10;
            $page_id = (int) get_option( $key, 0 );
            if ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) {
                $score += 10;
            } elseif ( $page_id > 0 ) {
                $score += 5; // Draft counts partially.
            }
        }

        // Checkout button configured (10 points).
        $max += 10;
        if ( ! empty( get_option( 'grloc_checkout_button_text', '' ) ) ) {
            $score += 10;
        }

        // Price display settings (10 points).
        $max += 10;
        if ( get_option( 'grloc_show_tax_info', 'no' ) === 'yes' ) {
            $score += 5;
        }
        if ( get_option( 'grloc_show_shipping_info', 'no' ) === 'yes' ) {
            $score += 5;
        }

        // Tax mode configured (10 points).
        $max += 10;
        if ( get_option( 'grloc_small_business', 'no' ) === 'yes' || get_option( 'grloc_oss_enabled', 'no' ) === 'yes' ) {
            $score += 10;
        }

        // Business details (10 points).
        $max += 10;
        if ( ! empty( get_option( 'grloc_company_name', '' ) ) ) {
            $score += 5;
        }
        if ( ! empty( get_option( 'grloc_company_email', '' ) ) ) {
            $score += 5;
        }

        return $max > 0 ? (int) round( ( $score / $max ) * 100 ) : 0;
    }
}
