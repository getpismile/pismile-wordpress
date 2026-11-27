<?php
/**
 * Lier ou délier son alias PI-SPI : profil WordPress et « Détails du compte » WooCommerce.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Login_Profile
{
    public static function init(): void
    {
        add_action('show_user_profile', [self::class, 'render_admin']);
        add_action('edit_user_profile', [self::class, 'render_admin']);
        add_action('woocommerce_edit_account_form_end', [self::class, 'render_woo']);
        add_action('admin_post_pismile_delier', [self::class, 'unlink']);
        add_action('admin_notices', [self::class, 'notice']);
        add_action('woocommerce_before_edit_account_form', [self::class, 'woo_notice']);
    }

    public static function link_url(string $redirect_to): string
    {
        return add_query_arg([
            'action'      => 'pismile',
            'lier'        => '1',
            '_wpnonce'    => wp_create_nonce('pismile_lier'),
            'redirect_to' => rawurlencode($redirect_to),
        ], site_url('wp-login.php', 'login'));
    }

    private static function unlink_url(int $user_id, string $redirect_to): string
    {
        return add_query_arg([
            'action'      => 'pismile_delier',
            'user_id'     => $user_id,
            '_wpnonce'    => wp_create_nonce('pismile_delier_' . $user_id),
            'redirect_to' => rawurlencode($redirect_to),
        ], admin_url('admin-post.php'));
    }

    /** Contenu commun : état de la liaison et bouton. */
    private static function block(WP_User $user, string $back, bool $own): string
    {
        $sub = (string) get_user_meta($user->ID, Pismile_Login::META_SUB, true);
        $name = (string) get_user_meta($user->ID, Pismile_Login::META_NAME, true);

        if ($sub !== '') {
            $text = $name !== ''
                ? sprintf(__('Lié à l\'alias PI-SPI de %s.', 'pismile-login'), $name)
                : __('Lié à un alias PI-SPI.', 'pismile-login');
            return '<p>' . esc_html($text) . '</p><p><a class="button" href="' . esc_url(self::unlink_url($user->ID, $back)) . '">'
                . esc_html__('Délier', 'pismile-login') . '</a></p>';
        }
        if (!$own) {
            return '<p>' . esc_html__('Aucun alias lié.', 'pismile-login') . '</p>';
        }
        if (!Pismile_Login_Settings::is_configured()) {
            return '';
        }
        return '<p>' . esc_html__('Liez votre alias pour vous connecter sans mot de passe.', 'pismile-login') . '</p>'
            . '<p><a class="button" href="' . esc_url(self::link_url($back)) . '">' . esc_html__('Lier mon alias PI-SPI', 'pismile-login') . '</a></p>';
    }

    public static function render_admin(WP_User $user): void
    {
        $own = get_current_user_id() === $user->ID;
        $back = $own ? admin_url('profile.php') : add_query_arg('user_id', $user->ID, admin_url('user-edit.php'));
        $html = self::block($user, $back, $own);
        if ($html === '') {
            return;
        }
        echo '<h2>pismile</h2><table class="form-table" role="presentation"><tr><th>'
            . esc_html__('Connexion avec alias', 'pismile-login') . '</th><td>' . $html . '</td></tr></table>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }

    public static function render_woo(): void
    {
        $user = wp_get_current_user();
        if (!$user->exists()) {
            return;
        }
        $back = function_exists('wc_get_account_endpoint_url') ? (string) wc_get_account_endpoint_url('edit-account') : home_url('/');
        $html = self::block($user, $back, true);
        if ($html !== '') {
            echo '<fieldset class="pismile-login__profil"><legend>' . esc_html__('Connexion avec alias PI-SPI', 'pismile-login') . '</legend>'
                . $html . '</fieldset>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    public static function unlink(): void
    {
        $user_id = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if ($user_id <= 0 || !wp_verify_nonce($nonce, 'pismile_delier_' . $user_id)
            || (get_current_user_id() !== $user_id && !current_user_can('edit_user', $user_id))) {
            wp_die(esc_html__('Action non autorisée.', 'pismile-login'), '', ['response' => 403]);
        }
        delete_user_meta($user_id, Pismile_Login::META_SUB);
        delete_user_meta($user_id, Pismile_Login::META_NAME);
        do_action('pismile_login_unlinked', $user_id);

        $back = isset($_GET['redirect_to']) ? wp_validate_redirect(wp_unslash((string) $_GET['redirect_to']), admin_url('profile.php')) : admin_url('profile.php');
        wp_safe_redirect(add_query_arg('pismile_message', 'delie', $back));
        exit;
    }

    private static function message(): string
    {
        $code = isset($_GET['pismile_message']) ? sanitize_key(wp_unslash($_GET['pismile_message'])) : '';
        if ($code === 'lie') {
            return __('Votre alias PI-SPI est lié. Vous pouvez maintenant vous connecter avec pismile.', 'pismile-login');
        }
        if ($code === 'delie') {
            return __('Alias PI-SPI délié.', 'pismile-login');
        }
        return '';
    }

    public static function notice(): void
    {
        $text = self::message();
        if ($text !== '') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($text) . '</p></div>';
        }
    }

    public static function woo_notice(): void
    {
        $text = self::message();
        if ($text !== '' && function_exists('wc_print_notice')) {
            wc_print_notice(esc_html($text), 'success');
        }
    }
}
