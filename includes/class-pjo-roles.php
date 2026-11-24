<?php
/**
 * Role i capabilities FotoZlecenia
 *
 * Capabilities:
 *  - fotozlecenia_view_finance       — widzi kwoty, raporty księgowe
 *  - fotozlecenia_export_accounting  — pobiera Excel księgowy
 *  - fotozlecenia_manage_settings    — Settings page
 *  - fotozlecenia_manage_orders      — edycja zamówień (status, ilość, adres)
 *  - fotozlecenia_reception_check    — moduł przyjęcia odbitek
 *  - fotozlecenia_print_labels       — moduł etykiet
 *
 * Role:
 *  - fotozlecenia_worker — TYLKO reception_check + print_labels (bez kwot, maili, adresów w widoku reception)
 *  - administrator + shop_manager dostają wszystkie fotozlecenia_* capabilities
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Roles {

    const WORKER_ROLE = 'fotozlecenia_worker';

    const ADMIN_CAPS = array(
        'fotozlecenia_view_finance',
        'fotozlecenia_export_accounting',
        'fotozlecenia_manage_settings',
        'fotozlecenia_manage_orders',
        'fotozlecenia_reception_check',
        'fotozlecenia_print_labels',
    );

    const WORKER_CAPS = array(
        'read'                 => true,
        'fotozlecenia_reception_check'  => true,
        'fotozlecenia_print_labels'     => true,
    );

    public static function install() {
        if ( ! get_role( self::WORKER_ROLE ) ) {
            add_role(
                self::WORKER_ROLE,
                __( 'Pracownik Foto', 'fotozlecenia' ),
                self::WORKER_CAPS
            );
        } else {
            $role = get_role( self::WORKER_ROLE );
            foreach ( self::WORKER_CAPS as $cap => $grant ) {
                if ( $grant ) {
                    $role->add_cap( $cap );
                }
            }
        }

        foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
            $role = get_role( $role_name );
            if ( ! $role ) {
                continue;
            }
            foreach ( self::ADMIN_CAPS as $cap ) {
                $role->add_cap( $cap );
            }
        }
    }

    public static function uninstall() {
        remove_role( self::WORKER_ROLE );
        foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
            $role = get_role( $role_name );
            if ( ! $role ) {
                continue;
            }
            foreach ( self::ADMIN_CAPS as $cap ) {
                $role->remove_cap( $cap );
            }
        }
    }

    public static function current_user_is_worker_only() {
        $user = wp_get_current_user();
        if ( ! $user || empty( $user->roles ) ) {
            return false;
        }
        if ( in_array( 'administrator', $user->roles, true ) ) {
            return false;
        }
        if ( in_array( 'shop_manager', $user->roles, true ) ) {
            return false;
        }
        return in_array( self::WORKER_ROLE, $user->roles, true );
    }
}
