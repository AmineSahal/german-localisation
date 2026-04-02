<?php
/**
 * PSR-4 Autoloader for the GermanLocalizations namespace.
 *
 * @package GermanLocalizations
 */

namespace GermanLocalizations;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

    private const NAMESPACE_PREFIX = 'GermanLocalizations\\';

    private static bool $registered = false;

    /**
     * Register the autoloader with spl_autoload_register.
     */
    public static function register(): void {
        if ( self::$registered ) {
            return;
        }

        spl_autoload_register( [ self::class, 'load' ] );
        self::$registered = true;
    }

    /**
     * Autoload callback.
     *
     * Maps GermanLocalizations\Foo\Bar to GRLOC_PATH/src/Foo/Bar.php.
     */
    public static function load( string $class ): void {
        if ( ! str_starts_with( $class, self::NAMESPACE_PREFIX ) ) {
            return;
        }

        $relative = substr( $class, strlen( self::NAMESPACE_PREFIX ) );
        $file     = GRLOC_PATH . 'src' . DIRECTORY_SEPARATOR
                    . str_replace( '\\', DIRECTORY_SEPARATOR, $relative )
                    . '.php';

        if ( is_file( $file ) ) {
            require_once $file;
        }
    }
}
