<?php
/**
 * Uninstall handler for German Localizations.
 *
 * Removes all plugin data from the database when the plugin is deleted
 * via the WordPress admin.
 *
 * @package GermanLocalizations
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// 1. Delete all grloc_* options.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'grloc\_%'" );

// 2. Delete all _grloc_* post meta.
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_grloc\_%'" );

// 3. Delete all _grloc_* user meta.
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '\_grloc\_%'" );

// 4. Delete all _grloc_* order meta (HPOS table if it exists).
$orders_meta_table = $wpdb->prefix . 'wc_orders_meta';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_meta_table ) ) === $orders_meta_table ) {
    $wpdb->query( "DELETE FROM {$orders_meta_table} WHERE meta_key LIKE '\_grloc\_%'" );
}

// 5. Delete custom taxonomy terms.
$taxonomies = [
    'grloc_delivery_time',
    'grloc_unit',
    'grloc_price_label',
    'grloc_manufacturer',
    'grloc_deposit_type',
    'grloc_nutrient',
    'grloc_allergen',
];

foreach ( $taxonomies as $taxonomy ) {
    $terms = get_terms( [
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'fields'     => 'ids',
    ] );

    if ( ! is_wp_error( $terms ) ) {
        foreach ( $terms as $term_id ) {
            wp_delete_term( (int) $term_id, $taxonomy );
        }
    }

    // Clean up taxonomy registration residue.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE tt, t FROM {$wpdb->term_taxonomy} tt
             LEFT JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
             WHERE tt.taxonomy = %s",
            $taxonomy
        )
    );
}

// 6. Clean up scheduled cron events with grloc_ prefix.
$crons = _get_cron_array();
if ( is_array( $crons ) ) {
    $modified = false;
    foreach ( $crons as $timestamp => $hooks ) {
        foreach ( $hooks as $hook => $events ) {
            if ( str_starts_with( $hook, 'grloc_' ) ) {
                unset( $crons[ $timestamp ][ $hook ] );
                $modified = true;
            }
        }
        if ( empty( $crons[ $timestamp ] ) ) {
            unset( $crons[ $timestamp ] );
        }
    }
    if ( $modified ) {
        _set_cron_array( $crons );
    }
}

// 7. Clean up transients.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_grloc\_%'" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_timeout\_grloc\_%'" );

// 8. Clear object cache.
wp_cache_flush();
