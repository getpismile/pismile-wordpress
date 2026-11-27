<?php
/**
 * Réglages › pismile Connexion.
 *
 * Le secret client est lu en priorité dans la variable d'environnement PISMILE_CLIENT_SECRET.
 * Sinon, il peut être saisi dans la page de réglages : il est alors enregistré en base
 * et n'est jamais réaffiché.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Login_Settings
{
    const OPTION = 'pismile_login';
    const PAGE = 'pismile-login';
    const ENV_SECRET = 'PISMILE_CLIENT_SECRET';

    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'register']);
        add_filter('plugin_action_links_' . plugin_basename(PISMILE_LOGIN_FILE), [self::class, 'action_links']);
    }

    public static function defaults(): array
    {
        return [
            'client_id'     => '',
            'issuer'        => 'https://pismile.com',
            'secret'        => '',
            'creer_comptes' => 1,
            'bouton_login'  => 1,
            'bouton_woo'    => 1,
        ];
    }

    public static function get(string $key)
    {
        $options = wp_parse_args((array) get_option(self::OPTION, []), self::defaults());
        return $options[$key] ?? null;
    }

    public static function issuer(): string
    {
        $issuer = (string) self::get('issuer');
        return rtrim($issuer !== '' ? $issuer : 'https://pismile.com', '/');
    }

    /** Secret depuis l'environnement si présent, sinon depuis les réglages. */
    public static function secret(): string
    {
        $env = self::env_secret();
        return $env !== '' ? $env : (string) self::get('secret');
    }

    public static function env_secret(): string
    {
        $value = getenv(self::ENV_SECRET);
        if ($value === false && isset($_SERVER[self::ENV_SECRET])) {
            $value = $_SERVER[self::ENV_SECRET];
        }
        return is_string($value) ? trim($value) : '';
    }

    public static function is_configured(): bool
    {
        return self::get('client_id') !== '' && self::secret() !== '';
    }

    /** Adresse de retour à déclarer à l'identique dans la console pismile. */
    public static function redirect_uri(): string
    {
        return site_url('wp-login.php?action=pismile', 'login');
    }

    public static function action_links(array $links): array
    {
        $url = admin_url('options-general.php?page=' . self::PAGE);
        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Réglages', 'pismile-login') . '</a>');
        return $links;
    }

    public static function menu(): void
    {
        add_options_page('pismile Connexion', 'pismile Connexion', 'manage_options', self::PAGE, [self::class, 'render']);
    }

    public static function register(): void
    {
        register_setting(self::PAGE, self::OPTION, [
            'type'              => 'array',
            'sanitize_callback' => [self::class, 'sanitize'],
            'default'           => self::defaults(),
        ]);
    }

    public static function sanitize($input): array
    {
        $old = wp_parse_args((array) get_option(self::OPTION, []), self::defaults());
        $input = is_array($input) ? $input : [];

        $issuer = esc_url_raw(trim((string) ($input['issuer'] ?? '')));
        $out = [
            'client_id'     => sanitize_text_field((string) ($input['client_id'] ?? '')),
            'issuer'        => $issuer !== '' ? untrailingslashit($issuer) : 'https://pismile.com',
            'secret'        => $old['secret'],
            'creer_comptes' => empty($input['creer_comptes']) ? 0 : 1,
            'bouton_login'  => empty($input['bouton_login']) ? 0 : 1,
            'bouton_woo'    => empty($input['bouton_woo']) ? 0 : 1,
        ];

        // Champ vide : on garde le secret déjà enregistré. Case « effacer » : on le retire.
        $new_secret = trim((string) ($input['secret'] ?? ''));
        if (!empty($input['effacer_secret'])) {
            $out['secret'] = '';
        } elseif ($new_secret !== '') {
            $out['secret'] = $new_secret;
        }

        if ($out['issuer'] !== $old['issuer']) {
            Pismile_Login_Oidc::forget_discovery();
        }
        return $out;
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $o = wp_parse_args((array) get_option(self::OPTION, []), self::defaults());
        $env = self::env_secret() !== '';
        $name = self::OPTION;
        ?>
        <div class="wrap">
            <h1>pismile Connexion</h1>
            <p><?php esc_html_e('Vos visiteurs se connectent avec leur alias PI-SPI.', 'pismile-login'); ?></p>

            <h2><?php esc_html_e('1. Adresse à déclarer dans la console pismile', 'pismile-login'); ?></h2>
            <p><?php esc_html_e('Console pismile › Applications › votre application › Modifier › Adresses de redirection :', 'pismile-login'); ?></p>
            <p><code style="font-size:14px;padding:6px 8px;"><?php echo esc_html(self::redirect_uri()); ?></code></p>

            <h2><?php esc_html_e('2. Vos identifiants', 'pismile-login'); ?></h2>
            <form method="post" action="options.php">
                <?php settings_fields(self::PAGE); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="pismile-client-id">Client ID</label></th>
                        <td><input id="pismile-client-id" class="regular-text" type="text" autocomplete="off"
                                   name="<?php echo esc_attr($name); ?>[client_id]" value="<?php echo esc_attr($o['client_id']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="pismile-secret"><?php esc_html_e('Secret client', 'pismile-login'); ?></label></th>
                        <td>
                            <?php if ($env) : ?>
                                <p>✓ <?php echo esc_html(sprintf(__('Lu depuis la variable d\'environnement %s.', 'pismile-login'), self::ENV_SECRET)); ?></p>
                            <?php else : ?>
                                <input id="pismile-secret" class="regular-text" type="password" autocomplete="new-password"
                                       name="<?php echo esc_attr($name); ?>[secret]" value=""
                                       placeholder="<?php echo $o['secret'] !== '' ? esc_attr__('Enregistré (laissez vide pour le garder)', 'pismile-login') : ''; ?>">
                                <p class="description">
                                    <?php echo esc_html(sprintf(__('Conseillé : définissez plutôt la variable d\'environnement %s sur votre serveur.', 'pismile-login'), self::ENV_SECRET)); ?>
                                </p>
                                <?php if ($o['secret'] !== '') : ?>
                                    <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[effacer_secret]" value="1">
                                        <?php esc_html_e('Effacer le secret enregistré', 'pismile-login'); ?></label>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Comptes', 'pismile-login'); ?></th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[creer_comptes]" value="1" <?php checked($o['creer_comptes']); ?>>
                                <?php esc_html_e('Créer un compte aux nouveaux visiteurs', 'pismile-login'); ?></label>
                            <p class="description"><?php esc_html_e('Décoché : seuls les comptes déjà liés à un alias peuvent se connecter.', 'pismile-login'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Bouton', 'pismile-login'); ?></th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[bouton_login]" value="1" <?php checked($o['bouton_login']); ?>>
                                <?php esc_html_e('Sur la page de connexion WordPress', 'pismile-login'); ?></label><br>
                            <label><input type="checkbox" name="<?php echo esc_attr($name); ?>[bouton_woo]" value="1" <?php checked($o['bouton_woo']); ?>>
                                <?php esc_html_e('Sur « Mon compte » de WooCommerce (si installé)', 'pismile-login'); ?></label>
                            <p class="description"><?php esc_html_e('Ailleurs : utilisez le code court [pismile_connexion].', 'pismile-login'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="pismile-issuer"><?php esc_html_e('Adresse pismile', 'pismile-login'); ?></label></th>
                        <td><input id="pismile-issuer" class="regular-text" type="url"
                                   name="<?php echo esc_attr($name); ?>[issuer]" value="<?php echo esc_attr($o['issuer']); ?>">
                            <p class="description"><?php esc_html_e('Ne changez pas, sauf indication de pismile.', 'pismile-login'); ?></p></td>
                    </tr>
                </table>
                <?php submit_button(__('Enregistrer', 'pismile-login')); ?>
            </form>

            <h2><?php esc_html_e('3. Tester', 'pismile-login'); ?></h2>
            <p><?php esc_html_e('Ouvrez la page de connexion dans une fenêtre privée et cliquez sur « Se connecter avec pismile ».', 'pismile-login'); ?></p>
        </div>
        <?php
    }
}
