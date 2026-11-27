<?php
/**
 * Connexion avec pismile : bouton, départ vers pismile, retour, e-mail à la première connexion.
 *
 * Tout passe par wp-login.php?action=pismile :
 *   - sans paramètre      → départ vers pismile ;
 *   - avec code ou error  → retour de pismile ;
 *   - etape=email         → formulaire « Entrez votre e-mail » (nouveau visiteur).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Login
{
    const META_SUB = 'pismile_sub';
    const META_NAME = 'pismile_name';
    const COOKIE_STATE = 'pismile_login_state';
    const COOKIE_PENDING = 'pismile_login_pending';
    const PENDING_PREFIX = 'pismile_login_pending_';

    public static function init(): void
    {
        add_action('login_form_pismile', [self::class, 'route']);
        add_filter('wp_login_errors', [self::class, 'login_errors']);
        add_shortcode('pismile_connexion', [self::class, 'shortcode']);

        if (Pismile_Login_Settings::get('bouton_login')) {
            add_action('login_form', [self::class, 'render_login_button']);
        }
        if (Pismile_Login_Settings::get('bouton_woo')) {
            add_action('woocommerce_login_form_end', [self::class, 'render_woo_button']);
        }
        add_action('login_enqueue_scripts', [self::class, 'styles']);
        add_action('wp_enqueue_scripts', [self::class, 'styles']);
    }

    // ------------------------------------------------------------------ bouton

    public static function start_url(string $redirect_to = ''): string
    {
        $args = ['action' => 'pismile'];
        if ($redirect_to !== '') {
            $args['redirect_to'] = rawurlencode($redirect_to);
        }
        return add_query_arg($args, site_url('wp-login.php', 'login'));
    }

    public static function button(string $redirect_to = '', string $label = ''): string
    {
        if (!Pismile_Login_Settings::is_configured()) {
            return '';
        }
        $label = $label !== '' ? $label : __('Se connecter avec pismile', 'pismile-login');
        return '<p class="pismile-login"><a class="pismile-login__bouton" href="' . esc_url(self::start_url($redirect_to)) . '">'
            . esc_html($label) . '</a></p>';
    }

    public static function render_login_button(): void
    {
        $redirect = isset($_REQUEST['redirect_to']) ? wp_unslash((string) $_REQUEST['redirect_to']) : '';
        $html = self::button($redirect);
        if ($html !== '') {
            echo '<p class="pismile-login__ou">' . esc_html__('ou', 'pismile-login') . '</p>' . $html; // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    public static function render_woo_button(): void
    {
        $redirect = function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('myaccount') : '';
        echo self::button($redirect); // phpcs:ignore WordPress.Security.EscapeOutput
    }

    public static function shortcode($atts): string
    {
        if (is_user_logged_in()) {
            return '';
        }
        $atts = shortcode_atts(['texte' => '', 'retour' => ''], (array) $atts, 'pismile_connexion');
        $redirect = $atts['retour'] !== '' ? (string) $atts['retour'] : (string) (get_permalink() ?: '');
        return self::button($redirect, (string) $atts['texte']);
    }

    public static function styles(): void
    {
        wp_enqueue_style('pismile-login', PISMILE_LOGIN_URL . 'assets/pismile-login.css', [], PISMILE_LOGIN_VERSION);
    }

    // ------------------------------------------------------------------ routage

    public static function route(): void
    {
        nocache_headers();
        try {
            if (isset($_GET['code']) || isset($_GET['error'])) {
                self::callback();
            } elseif (isset($_REQUEST['etape']) && $_REQUEST['etape'] === 'email') {
                self::email_step();
            } else {
                self::start();
            }
        } catch (RuntimeException $e) {
            self::fail($e->getMessage());
        }
        exit;
    }

    private static function start(): void
    {
        if (!Pismile_Login_Settings::is_configured()) {
            self::fail('configuration');
        }

        $context = ['mode' => 'login', 'user_id' => 0, 'redirect_to' => ''];
        if (!empty($_GET['lier'])) {
            // Lier son alias depuis son profil : il faut être connecté.
            if (!is_user_logged_in() || !isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'pismile_lier')) {
                self::fail('lien_invalide');
            }
            $context['mode'] = 'link';
            $context['user_id'] = get_current_user_id();
        }
        if (isset($_GET['redirect_to'])) {
            $context['redirect_to'] = wp_validate_redirect(wp_unslash((string) $_GET['redirect_to']), '');
        }

        $auth = Pismile_Login_Oidc::authorization_url($context);
        // L'état est aussi rattaché à ce navigateur : un retour arrivé dans un autre navigateur est refusé.
        self::set_cookie(self::COOKIE_STATE, hash('sha256', $auth['state']), Pismile_Login_Oidc::STATE_TTL);

        wp_redirect($auth['url']); // Adresse pismile (externe) : wp_safe_redirect la refuserait.
        exit;
    }

    private static function callback(): void
    {
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $cookie = isset($_COOKIE[self::COOKIE_STATE]) ? sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE_STATE])) : '';
        self::clear_cookie(self::COOKIE_STATE);

        $saved = Pismile_Login_Oidc::consume_state($state);
        if ($saved === null || $cookie === '' || !hash_equals($cookie, hash('sha256', $state))) {
            self::fail('expire');
        }
        $context = $saved['context'];

        if (isset($_GET['error'])) {
            $error = sanitize_key(wp_unslash($_GET['error']));
            self::fail($error === 'access_denied' ? 'annule' : 'refuse');
        }

        $code = sanitize_text_field(wp_unslash($_GET['code']));
        $claims = Pismile_Login_Oidc::fetch_user($code, (string) $saved['verifier']);
        $sub = (string) $claims['sub'];

        if ($context['mode'] === 'link') {
            self::link((int) $context['user_id'], $claims, (string) $context['redirect_to']);
        }

        $user = self::find_user($sub);
        if ($user) {
            self::sign_in($user, (string) $context['redirect_to']);
        }

        if (!Pismile_Login_Settings::get('creer_comptes')) {
            self::fail('aucun_compte');
        }

        // Nouveau visiteur : on lui demande son e-mail avant de créer le compte.
        $token = wp_generate_password(32, false);
        set_transient(self::PENDING_PREFIX . hash('sha256', $token), [
            'claims'      => self::keep_claims($claims),
            'redirect_to' => (string) $context['redirect_to'],
        ], 15 * MINUTE_IN_SECONDS);
        self::set_cookie(self::COOKIE_PENDING, $token, 15 * MINUTE_IN_SECONDS);

        wp_safe_redirect(add_query_arg(['action' => 'pismile', 'etape' => 'email'], site_url('wp-login.php', 'login')));
        exit;
    }

    // ------------------------------------------------------------------ e-mail (première connexion)

    private static function pending(): ?array
    {
        $token = isset($_COOKIE[self::COOKIE_PENDING]) ? sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE_PENDING])) : '';
        if ($token === '') {
            return null;
        }
        $data = get_transient(self::PENDING_PREFIX . hash('sha256', $token));
        return is_array($data) ? $data + ['token' => $token] : null;
    }

    private static function email_step(): void
    {
        $pending = self::pending();
        if ($pending === null) {
            self::fail('expire');
        }

        $error = '';
        $email = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'pismile_email')) {
                self::fail('expire');
            }
            $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
            if (!is_email($email)) {
                $error = __('Adresse e-mail invalide.', 'pismile-login');
            } elseif (email_exists($email)) {
                // Jamais de liaison automatique par e-mail : cela permettrait de prendre le compte de quelqu'un d'autre.
                $error = __('Un compte existe déjà avec cette adresse. Connectez-vous avec votre mot de passe, puis liez votre alias depuis votre profil.', 'pismile-login');
            } elseif (self::find_user((string) $pending['claims']['sub'])) {
                $error = __('Cet alias est déjà lié à un compte. Reconnectez-vous avec pismile.', 'pismile-login');
            } else {
                $user = self::create_user($pending['claims'], $email);
                delete_transient(self::PENDING_PREFIX . hash('sha256', $pending['token']));
                self::clear_cookie(self::COOKIE_PENDING);
                self::sign_in($user, (string) $pending['redirect_to']);
            }
        }

        $name = (string) ($pending['claims']['name'] ?? '');
        login_header(__('Votre e-mail', 'pismile-login'), '', null);
        if ($error !== '') {
            echo '<div id="login_error" class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        }
        ?>
        <form name="pismile-email" method="post" action="<?php echo esc_url(add_query_arg(['action' => 'pismile', 'etape' => 'email'], site_url('wp-login.php', 'login_post'))); ?>">
            <p>
                <?php if ($name !== '') : ?>
                    <?php echo esc_html(sprintf(__('Bienvenue %s.', 'pismile-login'), $name)); ?><br>
                <?php endif; ?>
                <?php esc_html_e('Indiquez votre e-mail pour terminer votre inscription.', 'pismile-login'); ?>
            </p>
            <p>
                <label for="pismile-email"><?php esc_html_e('E-mail', 'pismile-login'); ?></label>
                <input type="email" name="email" id="pismile-email" class="input" value="<?php echo esc_attr($email); ?>" autocomplete="email" required>
            </p>
            <?php wp_nonce_field('pismile_email'); ?>
            <p class="submit">
                <input type="submit" class="button button-primary button-large" value="<?php esc_attr_e('Continuer', 'pismile-login'); ?>">
            </p>
        </form>
        <?php
        login_footer('pismile-email');
    }

    // ------------------------------------------------------------------ comptes

    public static function find_user(string $sub): ?WP_User
    {
        if ($sub === '') {
            return null;
        }
        $users = get_users([
            'meta_key'   => self::META_SUB,
            'meta_value' => $sub,
            'number'     => 1,
            'fields'     => 'all',
        ]);
        return $users ? $users[0] : null;
    }

    private static function keep_claims(array $claims): array
    {
        return [
            'sub'              => (string) $claims['sub'],
            'name'             => isset($claims['name']) ? sanitize_text_field((string) $claims['name']) : '',
            'pismile_country'  => isset($claims['pismile_country']) ? sanitize_text_field((string) $claims['pismile_country']) : '',
            'pismile_category' => isset($claims['pismile_category']) ? sanitize_text_field((string) $claims['pismile_category']) : '',
        ];
    }

    private static function create_user(array $claims, string $email): WP_User
    {
        $name = (string) ($claims['name'] ?? '');
        $base = sanitize_user(remove_accents(strtolower(str_replace(' ', '.', $name))), true);
        if ($base === '' || strlen($base) < 3) {
            $base = sanitize_user(current(explode('@', $email)), true);
        }
        $base = $base !== '' ? substr($base, 0, 50) : 'client';
        $login = $base;
        for ($i = 2; username_exists($login); $i++) {
            $login = $base . $i;
        }

        $data = apply_filters('pismile_login_new_user_data', [
            'user_login'   => $login,
            'user_email'   => $email,
            'user_pass'    => wp_generate_password(32, true, true),
            'display_name' => $name !== '' ? $name : $login,
            'nickname'     => $name !== '' ? $name : $login,
            'role'         => get_option('default_role', 'subscriber'),
        ], $claims);

        $user_id = wp_insert_user($data);
        if (is_wp_error($user_id)) {
            Pismile_Login_Oidc::log('création du compte impossible : ' . $user_id->get_error_message());
            throw new RuntimeException('creation');
        }
        self::save_link((int) $user_id, $claims);
        do_action('pismile_login_user_created', (int) $user_id, $claims);
        return get_user_by('id', $user_id);
    }

    private static function save_link(int $user_id, array $claims): void
    {
        update_user_meta($user_id, self::META_SUB, (string) $claims['sub']);
        update_user_meta($user_id, self::META_NAME, (string) ($claims['name'] ?? ''));
    }

    private static function link(int $user_id, array $claims, string $redirect_to): void
    {
        if ($user_id <= 0 || get_current_user_id() !== $user_id) {
            self::fail('lien_invalide');
        }
        $other = self::find_user((string) $claims['sub']);
        if ($other && $other->ID !== $user_id) {
            self::fail('deja_lie');
        }
        self::save_link($user_id, self::keep_claims($claims));
        do_action('pismile_login_linked', $user_id, $claims);

        $target = $redirect_to !== '' ? $redirect_to : admin_url('profile.php');
        wp_safe_redirect(add_query_arg('pismile_message', 'lie', $target));
        exit;
    }

    private static function sign_in(WP_User $user, string $redirect_to): void
    {
        wp_clear_auth_cookie();
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, true);
        do_action('wp_login', $user->user_login, $user);

        $default = $redirect_to !== '' ? $redirect_to : (user_can($user, 'edit_posts') ? admin_url() : home_url('/'));
        $target = apply_filters('pismile_login_redirect', $default, $user);
        wp_safe_redirect(wp_validate_redirect($target, home_url('/')));
        exit;
    }

    // ------------------------------------------------------------------ erreurs

    /** Messages affichés sur la page de connexion. */
    private static function messages(): array
    {
        return [
            'configuration' => __('La connexion avec pismile n\'est pas encore configurée sur ce site.', 'pismile-login'),
            'expire'        => __('La demande a expiré. Recommencez.', 'pismile-login'),
            'annule'        => __('Connexion annulée.', 'pismile-login'),
            'refuse'        => __('pismile a refusé la connexion. Recommencez.', 'pismile-login'),
            'aucun_compte'  => __('Aucun compte n\'est lié à cet alias sur ce site.', 'pismile-login'),
            'lien_invalide' => __('Lien invalide. Reconnectez-vous puis recommencez depuis votre profil.', 'pismile-login'),
            'deja_lie'      => __('Cet alias est déjà lié à un autre compte de ce site.', 'pismile-login'),
            'injoignable'   => __('pismile est injoignable pour le moment. Réessayez dans quelques minutes.', 'pismile-login'),
            'identifiants'  => __('Connexion impossible : le Client ID ou le secret du site est incorrect. Prévenez l\'administrateur du site.', 'pismile-login'),
            'creation'      => __('Impossible de créer votre compte. Contactez le site.', 'pismile-login'),
            'erreur'        => __('Connexion impossible. Réessayez.', 'pismile-login'),
        ];
    }

    private static function fail(string $code): void
    {
        wp_safe_redirect(add_query_arg('pismile_erreur', $code, wp_login_url()));
        exit;
    }

    public static function login_errors($errors)
    {
        if (empty($_GET['pismile_erreur']) || !($errors instanceof WP_Error)) {
            return $errors;
        }
        $code = sanitize_key(wp_unslash($_GET['pismile_erreur']));
        $messages = self::messages();
        $text = $messages[$code] ?? $messages['erreur'];
        $errors->add('pismile', esc_html($text));
        return $errors;
    }

    // ------------------------------------------------------------------ cookies

    private static function set_cookie(string $name, string $value, int $ttl): void
    {
        setcookie($name, $value, [
            'expires'  => time() + $ttl,
            'path'     => SITECOOKIEPATH ?: '/',
            'domain'   => COOKIE_DOMAIN ?: '',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[$name] = $value;
    }

    private static function clear_cookie(string $name): void
    {
        setcookie($name, '', [
            'expires'  => time() - YEAR_IN_SECONDS,
            'path'     => SITECOOKIEPATH ?: '/',
            'domain'   => COOKIE_DOMAIN ?: '',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[$name]);
    }
}
