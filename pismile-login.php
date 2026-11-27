<?php
/**
 * Plugin Name:       pismile Connexion
 * Plugin URI:        https://pismile.com/docs/sdk/wordpress
 * Description:       Vos visiteurs se connectent à WordPress avec leur alias PI-SPI (« Se connecter avec pismile »).
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Venach
 * Author URI:        https://venach.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pismile-login
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PISMILE_LOGIN_VERSION', '1.0.0');
define('PISMILE_LOGIN_FILE', __FILE__);
define('PISMILE_LOGIN_DIR', plugin_dir_path(__FILE__));
define('PISMILE_LOGIN_URL', plugin_dir_url(__FILE__));

require_once PISMILE_LOGIN_DIR . 'includes/class-settings.php';
require_once PISMILE_LOGIN_DIR . 'includes/class-oidc.php';
require_once PISMILE_LOGIN_DIR . 'includes/class-login.php';
require_once PISMILE_LOGIN_DIR . 'includes/class-profile.php';

add_action('plugins_loaded', static function () {
    Pismile_Login_Settings::init();
    Pismile_Login::init();
    Pismile_Login_Profile::init();
});

register_activation_hook(__FILE__, static function () {
    if (get_option(Pismile_Login_Settings::OPTION) === false) {
        add_option(Pismile_Login_Settings::OPTION, Pismile_Login_Settings::defaults(), '', 'no');
    }
});
