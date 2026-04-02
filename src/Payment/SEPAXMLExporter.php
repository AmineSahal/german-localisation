<?php
/**
 * SEPA PAIN.008.001.02 XML exporter for direct debit collections.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations\Payment;

defined( 'ABSPATH' ) || exit;

final class SEPAXMLExporter {

    private const PAIN_NAMESPACE = 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02';
    private const XSI_NAMESPACE  = 'http://www.w3.org/2001/XMLSchema-instance';

    private MandateManager $mandate_manager;

    public function __construct() {
        $this->mandate_manager = new MandateManager();

        // Register AJAX handler for batch export.
        add_action( 'wp_ajax_grloc_sepa_export', [ $this, 'ajax_export_handler' ] );
    }

    /**
     * Generate PAIN.008.001.02 XML from an array of WC_Order objects.
     *
     * @param \WC_Order[] $orders
     */
    public function generate( array $orders ): string {
        $settings    = $this->get_gateway_settings();
        $creditor_id = $settings['creditor_id'] ?? '';

        $dom = new \DOMDocument( '1.0', 'UTF-8' );
        $dom->formatOutput = true;

        // Root element.
        $root = $dom->createElementNS( self::PAIN_NAMESPACE, 'Document' );
        $root->setAttributeNS(
            'http://www.w3.org/2000/xmlns/',
            'xmlns:xsi',
            self::XSI_NAMESPACE
        );
        $dom->appendChild( $root );

        // CstmrDrctDbtInitn.
        $initiation = $dom->createElement( 'CstmrDrctDbtInitn' );
        $root->appendChild( $initiation );

        // Group Header.
        $grp_hdr   = $this->create_group_header( $dom, $orders );
        $initiation->appendChild( $grp_hdr );

        // Separate orders by sequence type (FRST vs RCUR).
        $grouped = $this->group_by_sequence_type( $orders );

        foreach ( $grouped as $seq_type => $seq_orders ) {
            $pmt_inf = $this->create_payment_information( $dom, $seq_orders, $seq_type, $settings );
            $initiation->appendChild( $pmt_inf );
        }

        return $dom->saveXML();
    }

    /**
     * Export a batch of orders as a downloadable XML file.
     *
     * @param int[] $order_ids
     */
    public function export_batch( array $order_ids ): void {
        $orders = [];

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );

            if ( $order && $order->get_payment_method() === 'grloc_sepa' ) {
                $orders[] = $order;
            }
        }

        if ( empty( $orders ) ) {
            wp_die( 'No valid SEPA orders found for export.' );
        }

        $xml      = $this->generate( $orders );
        $filename = 'sepa-direct-debit-' . gmdate( 'Y-m-d-His' ) . '.xml';

        // Send as download.
        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $xml ) );
        header( 'Cache-Control: no-cache, no-store, must-revalidate' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML document output.
        exit;
    }

    /**
     * AJAX handler for batch export from admin.
     */
    public function ajax_export_handler(): void {
        // Verify nonce.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'grloc_sepa_export_nonce' ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }

        // Verify capability.
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Insufficient permissions.' ], 403 );
        }

        $order_ids = isset( $_POST['order_ids'] ) && is_array( $_POST['order_ids'] )
            ? array_map( 'absint', $_POST['order_ids'] )
            : [];

        if ( empty( $order_ids ) ) {
            wp_send_json_error( [ 'message' => 'No order IDs provided.' ] );
        }

        $this->export_batch( $order_ids );
    }

    /**
     * Create the GrpHdr element.
     *
     * @param \WC_Order[] $orders
     */
    private function create_group_header( \DOMDocument $dom, array $orders ): \DOMElement {
        $grp_hdr = $dom->createElement( 'GrpHdr' );

        // Message ID: unique identifier (max 35 chars).
        $msg_id = 'GRLOC-' . gmdate( 'YmdHis' ) . '-' . wp_rand( 1000, 9999 );
        $grp_hdr->appendChild( $dom->createElement( 'MsgId', $msg_id ) );

        // Creation date time (ISO 8601).
        $grp_hdr->appendChild( $dom->createElement( 'CreDtTm', gmdate( 'Y-m-d\TH:i:s' ) ) );

        // Number of transactions.
        $grp_hdr->appendChild( $dom->createElement( 'NbOfTxs', (string) count( $orders ) ) );

        // Control sum.
        $control_sum = 0.0;

        foreach ( $orders as $order ) {
            $control_sum += (float) $order->get_total();
        }

        $grp_hdr->appendChild( $dom->createElement( 'CtrlSum', number_format( $control_sum, 2, '.', '' ) ) );

        // Initiating party.
        $initg_pty = $dom->createElement( 'InitgPty' );
        $initg_pty->appendChild( $dom->createElement( 'Nm', $this->xml_safe( get_bloginfo( 'name' ) ) ) );
        $grp_hdr->appendChild( $initg_pty );

        return $grp_hdr;
    }

    /**
     * Create a PmtInf element for a group of orders with the same sequence type.
     *
     * @param \WC_Order[] $orders
     * @param array<string, string> $settings
     */
    private function create_payment_information(
        \DOMDocument $dom,
        array $orders,
        string $seq_type,
        array $settings
    ): \DOMElement {
        $pmt_inf = $dom->createElement( 'PmtInf' );

        // Payment Information ID.
        $pmt_inf_id = 'PMT-' . $seq_type . '-' . gmdate( 'YmdHis' ) . '-' . wp_rand( 100, 999 );
        $pmt_inf->appendChild( $dom->createElement( 'PmtInfId', $pmt_inf_id ) );

        // Payment method (DD = Direct Debit).
        $pmt_inf->appendChild( $dom->createElement( 'PmtMtd', 'DD' ) );

        // Batch booking.
        $pmt_inf->appendChild( $dom->createElement( 'BtchBookg', 'true' ) );

        // Number of transactions in this block.
        $pmt_inf->appendChild( $dom->createElement( 'NbOfTxs', (string) count( $orders ) ) );

        // Control sum for this block.
        $block_sum = 0.0;

        foreach ( $orders as $order ) {
            $block_sum += (float) $order->get_total();
        }

        $pmt_inf->appendChild( $dom->createElement( 'CtrlSum', number_format( $block_sum, 2, '.', '' ) ) );

        // Payment Type Information.
        $pmt_tp_inf = $dom->createElement( 'PmtTpInf' );
        $svc_lvl    = $dom->createElement( 'SvcLvl' );
        $svc_lvl->appendChild( $dom->createElement( 'Cd', 'SEPA' ) );
        $pmt_tp_inf->appendChild( $svc_lvl );

        $lcl_instrm = $dom->createElement( 'LclInstrm' );
        $lcl_instrm->appendChild( $dom->createElement( 'Cd', 'CORE' ) );
        $pmt_tp_inf->appendChild( $lcl_instrm );

        $seq_tp = $dom->createElement( 'SeqTp', $seq_type );
        $pmt_tp_inf->appendChild( $seq_tp );

        $pmt_inf->appendChild( $pmt_tp_inf );

        // Requested Collection Date.
        $due_days = (int) ( $settings['due_days'] ?? 5 );
        $collection_date = gmdate( 'Y-m-d', strtotime( "+{$due_days} weekdays" ) );
        $pmt_inf->appendChild( $dom->createElement( 'ReqdColltnDt', $collection_date ) );

        // Creditor.
        $cdtr = $dom->createElement( 'Cdtr' );
        $cdtr->appendChild( $dom->createElement( 'Nm', $this->xml_safe( get_bloginfo( 'name' ) ) ) );
        $pmt_inf->appendChild( $cdtr );

        // Creditor Account (creditor IBAN from WC settings).
        $cdtr_acct = $dom->createElement( 'CdtrAcct' );
        $cdtr_id   = $dom->createElement( 'Id' );

        $creditor_iban = get_option( 'grloc_sepa_creditor_iban', '' );
        $cdtr_id->appendChild( $dom->createElement( 'IBAN', $this->xml_safe( $creditor_iban ) ) );
        $cdtr_acct->appendChild( $cdtr_id );
        $pmt_inf->appendChild( $cdtr_acct );

        // Creditor Agent (BIC).
        $cdtr_agt     = $dom->createElement( 'CdtrAgt' );
        $fin_instn_id = $dom->createElement( 'FinInstnId' );
        $creditor_bic = get_option( 'grloc_sepa_creditor_bic', '' );

        if ( $creditor_bic ) {
            $fin_instn_id->appendChild( $dom->createElement( 'BIC', $this->xml_safe( $creditor_bic ) ) );
        } else {
            $othr = $dom->createElement( 'Othr' );
            $othr->appendChild( $dom->createElement( 'Id', 'NOTPROVIDED' ) );
            $fin_instn_id->appendChild( $othr );
        }

        $cdtr_agt->appendChild( $fin_instn_id );
        $pmt_inf->appendChild( $cdtr_agt );

        // Charge Bearer.
        $pmt_inf->appendChild( $dom->createElement( 'ChrgBr', 'SLEV' ) );

        // Creditor Scheme Identification.
        $cdtr_schme_id = $dom->createElement( 'CdtrSchmeId' );
        $cdtr_schme_id_inner = $dom->createElement( 'Id' );
        $prvt_id = $dom->createElement( 'PrvtId' );
        $othr    = $dom->createElement( 'Othr' );
        $othr->appendChild( $dom->createElement( 'Id', $this->xml_safe( $settings['creditor_id'] ?? '' ) ) );

        $schme_nm = $dom->createElement( 'SchmeNm' );
        $schme_nm->appendChild( $dom->createElement( 'Prtry', 'SEPA' ) );
        $othr->appendChild( $schme_nm );
        $prvt_id->appendChild( $othr );
        $cdtr_schme_id_inner->appendChild( $prvt_id );
        $cdtr_schme_id->appendChild( $cdtr_schme_id_inner );
        $pmt_inf->appendChild( $cdtr_schme_id );

        // Individual transactions.
        foreach ( $orders as $order ) {
            $tx = $this->create_transaction( $dom, $order );
            $pmt_inf->appendChild( $tx );
        }

        return $pmt_inf;
    }

    /**
     * Create a DrctDbtTxInf element for a single order.
     */
    private function create_transaction( \DOMDocument $dom, \WC_Order $order ): \DOMElement {
        $tx = $dom->createElement( 'DrctDbtTxInf' );

        // Payment ID.
        $pmt_id = $dom->createElement( 'PmtId' );
        $pmt_id->appendChild( $dom->createElement( 'EndToEndId', 'ORDER-' . $order->get_id() ) );
        $tx->appendChild( $pmt_id );

        // Amount.
        $amt     = $dom->createElement( 'InstdAmt', number_format( (float) $order->get_total(), 2, '.', '' ) );
        $amt->setAttribute( 'Ccy', $order->get_currency() );
        $tx->appendChild( $amt );

        // Direct Debit Transaction (mandate info).
        $dd_tx      = $dom->createElement( 'DrctDbtTx' );
        $mndt_rltd  = $dom->createElement( 'MndtRltdInf' );
        $mandate_ref  = $order->get_meta( '_grloc_sepa_mandate_ref' );
        $mandate_date = $order->get_meta( '_grloc_sepa_mandate_date' );

        $mndt_rltd->appendChild( $dom->createElement( 'MndtId', $this->xml_safe( $mandate_ref ) ) );
        $mndt_rltd->appendChild( $dom->createElement( 'DtOfSgntr', $mandate_date ?: gmdate( 'Y-m-d' ) ) );

        $dd_tx->appendChild( $mndt_rltd );
        $tx->appendChild( $dd_tx );

        // Debtor Agent (BIC).
        $dbtr_agt     = $dom->createElement( 'DbtrAgt' );
        $fin_instn_id = $dom->createElement( 'FinInstnId' );
        $debtor_bic   = $order->get_meta( '_grloc_sepa_bic' );

        if ( $debtor_bic ) {
            $fin_instn_id->appendChild( $dom->createElement( 'BIC', $this->xml_safe( $debtor_bic ) ) );
        } else {
            $othr = $dom->createElement( 'Othr' );
            $othr->appendChild( $dom->createElement( 'Id', 'NOTPROVIDED' ) );
            $fin_instn_id->appendChild( $othr );
        }

        $dbtr_agt->appendChild( $fin_instn_id );
        $tx->appendChild( $dbtr_agt );

        // Debtor.
        $dbtr = $dom->createElement( 'Dbtr' );
        $dbtr->appendChild( $dom->createElement( 'Nm', $this->xml_safe( $order->get_meta( '_grloc_sepa_account_holder' ) ) ) );
        $tx->appendChild( $dbtr );

        // Debtor Account (IBAN - decrypted).
        $encrypted_iban = $order->get_meta( '_grloc_sepa_iban' );
        $debtor_iban    = SEPADirectDebit::decrypt( $encrypted_iban );

        $dbtr_acct = $dom->createElement( 'DbtrAcct' );
        $dbtr_id   = $dom->createElement( 'Id' );
        $dbtr_id->appendChild( $dom->createElement( 'IBAN', $debtor_iban ?: '' ) );
        $dbtr_acct->appendChild( $dbtr_id );
        $tx->appendChild( $dbtr_acct );

        // Remittance Information.
        $rmt_inf = $dom->createElement( 'RmtInf' );
        $rmt_inf->appendChild( $dom->createElement(
            'Ustrd',
            $this->xml_safe( 'Order ' . $order->get_order_number() )
        ) );
        $tx->appendChild( $rmt_inf );

        return $tx;
    }

    /**
     * Group orders by SEPA sequence type (FRST / RCUR).
     *
     * @param \WC_Order[] $orders
     * @return array<string, \WC_Order[]>
     */
    private function group_by_sequence_type( array $orders ): array {
        $grouped = [];

        foreach ( $orders as $order ) {
            $type = $this->mandate_manager->get_sequence_type( $order->get_id() );
            $grouped[ $type ][] = $order;
        }

        return $grouped;
    }

    /**
     * Get SEPA gateway settings.
     *
     * @return array<string, string>
     */
    private function get_gateway_settings(): array {
        return get_option( 'woocommerce_grloc_sepa_settings', [] );
    }

    /**
     * Sanitize string for XML content (max 70 chars for most SEPA fields).
     */
    private function xml_safe( string $value, int $max_length = 70 ): string {
        // Remove characters not allowed in SEPA XML.
        $value = preg_replace( '/[^a-zA-Z0-9 \/\-?:().,\'+]/', '', $value ) ?? '';

        return mb_substr( $value, 0, $max_length );
    }
}
