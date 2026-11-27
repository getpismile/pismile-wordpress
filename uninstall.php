<?php
/**
 * Suppression du plugin : on efface les réglages.
 * Les liaisons des comptes (métadonnées pismile_sub) sont gardées : si le plugin est
 * réinstallé, les utilisateurs retrouvent leur compte.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('pismile_login');
delete_transient('pismile_login_discovery');
