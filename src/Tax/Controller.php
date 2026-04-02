<?php
/**
 * Tax display hook orchestrator.
 *
 * Initializes all tax sub-modules based on plugin options and coordinates
 * between SmallBusiness, SplitTax, DifferentialTax, PhotovoltaicZeroTax, and VatNotices.
 *
 * @package GermanLocalizations\Tax
 */

namespace GermanLocalizations\Tax;

defined( 'ABSPATH' ) || exit;

final class Controller {

    private static ?self $instance = null;

    private ?SmallBusiness $small_business = null;
    private ?SplitTax $split_tax = null;
    private ?DifferentialTax $differential_tax = null;
    private ?PhotovoltaicZeroTax $photovoltaic = null;
    private ?VatNotices $vat_notices = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_modules();
    }

    /**
     * Initialize tax sub-modules based on current option values.
     *
     * SmallBusiness mode is mutually exclusive with VatNotices and SplitTax
     * because no VAT is displayed or calculated under section 19 UStG.
     */
    private function init_modules(): void {
        $is_small_business = get_option( 'grloc_small_business_enabled', 'no' ) === 'yes'
                          || get_option( 'grloc_small_business', 'no' ) === 'yes';

        if ( $is_small_business ) {
            $this->small_business = new SmallBusiness();
            // Differential tax still applies independently for used goods.
            $this->differential_tax = new DifferentialTax();
            return;
        }

        // Standard tax display modules.
        if ( get_option( 'grloc_show_tax_info', 'yes' ) === 'yes' ) {
            $this->vat_notices = new VatNotices();
        }

        if ( get_option( 'grloc_split_tax_enabled', 'yes' ) === 'yes' ) {
            $this->split_tax = new SplitTax();
        }

        $this->differential_tax = new DifferentialTax();

        if ( get_option( 'grloc_photovoltaic_enabled', 'no' ) === 'yes' ) {
            $this->photovoltaic = new PhotovoltaicZeroTax();
        }
    }

    public function get_small_business(): ?SmallBusiness {
        return $this->small_business;
    }

    public function get_split_tax(): ?SplitTax {
        return $this->split_tax;
    }

    public function get_differential_tax(): ?DifferentialTax {
        return $this->differential_tax;
    }

    public function get_photovoltaic(): ?PhotovoltaicZeroTax {
        return $this->photovoltaic;
    }

    public function get_vat_notices(): ?VatNotices {
        return $this->vat_notices;
    }

    /**
     * Check whether small business mode is active.
     */
    public function is_small_business(): bool {
        return $this->small_business instanceof SmallBusiness;
    }
}
