<?php
/**
 * Échanges OpenID Connect avec pismile : découverte, autorisation (code + PKCE),
 * échange du code, infos utilisateur.
 *
 * Les jetons sont obtenus directement auprès de pismile, de serveur à serveur (HTTPS,
 * authentification par client ID et secret) : les informations de l'utilisateur sont
 * lues sur l'endpoint userinfo avec le jeton d'accès.
 *
 * En cas d'échec, une RuntimeException est levée avec un code court (injoignable,
 * identifiants, erreur), traduit en message par Pismile_Login.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Pismile_Login_Oidc
{
    const DISCOVERY_CACHE = 'pismile_login_discovery';
    const STATE_PREFIX = 'pismile_login_state_';
    const STATE_TTL = 600; // 10 minutes pour vérifier son alias

    /** Configuration publiée par pismile, gardée 12 h. */
    public static function discovery(): array
    {
        $cached = get_transient(self::DISCOVERY_CACHE);
        if (is_array($cached) && !empty($cached['authorization_endpoint'])) {
            return $cached;
        }
        $response = wp_remote_get(Pismile_Login_Settings::issuer() . '/.well-known/openid-configuration', ['timeout' => 10]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            throw new RuntimeException('injoignable');
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['authorization_endpoint']) || empty($data['token_endpoint']) || empty($data['userinfo_endpoint'])) {
            throw new RuntimeException('injoignable');
        }
        set_transient(self::DISCOVERY_CACHE, $data, 12 * HOUR_IN_SECONDS);
        return $data;
    }

    public static function forget_discovery(): void
    {
        delete_transient(self::DISCOVERY_CACHE);
    }

    /**
     * Prépare la redirection vers pismile.
     *
     * @param array $context mode ('login' ou 'link'), user_id, redirect_to
     * @return array{url: string, state: string}
     */
    public static function authorization_url(array $context): array
    {
        $config = self::discovery();
        $state = self::random();
        $verifier = self::random(48);

        set_transient(self::STATE_PREFIX . hash('sha256', $state), [
            'verifier' => $verifier,
            'context'  => $context,
        ], self::STATE_TTL);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $url = add_query_arg(array_map('rawurlencode', [
            'response_type'         => 'code',
            'client_id'             => (string) Pismile_Login_Settings::get('client_id'),
            'redirect_uri'          => Pismile_Login_Settings::redirect_uri(),
            'scope'                 => apply_filters('pismile_login_scope', 'openid profile'),
            'state'                 => $state,
            'nonce'                 => self::random(),
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
        ]), $config['authorization_endpoint']);

        return ['url' => $url, 'state' => $state];
    }

    /** Lit et supprime l'état enregistré : chaque retour ne sert qu'une fois. */
    public static function consume_state(string $state): ?array
    {
        if ($state === '' || strlen($state) > 200) {
            return null;
        }
        $key = self::STATE_PREFIX . hash('sha256', $state);
        $data = get_transient($key);
        delete_transient($key);
        return is_array($data) ? $data : null;
    }

    /**
     * Échange le code contre un jeton, puis lit l'utilisateur.
     *
     * @return array claims pismile : sub, name, pismile_country, pismile_category
     */
    public static function fetch_user(string $code, string $verifier): array
    {
        $config = self::discovery();
        $client_id = (string) Pismile_Login_Settings::get('client_id');

        $token = wp_remote_post($config['token_endpoint'], [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode(rawurlencode($client_id) . ':' . rawurlencode(Pismile_Login_Settings::secret())),
                'Accept'        => 'application/json',
            ],
            'body'    => [
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'redirect_uri'  => Pismile_Login_Settings::redirect_uri(),
                'code_verifier' => $verifier,
            ],
        ]);
        if (is_wp_error($token)) {
            throw new RuntimeException('injoignable');
        }
        $body = json_decode(wp_remote_retrieve_body($token), true);
        if (wp_remote_retrieve_response_code($token) !== 200 || empty($body['access_token'])) {
            $error = is_array($body) && isset($body['error']) ? (string) $body['error'] : 'http_' . wp_remote_retrieve_response_code($token);
            self::log('échange du code refusé : ' . $error);
            throw new RuntimeException($error === 'invalid_client' ? 'identifiants' : 'erreur');
        }

        $info = wp_remote_get($config['userinfo_endpoint'], [
            'timeout' => 10,
            'headers' => ['Authorization' => 'Bearer ' . $body['access_token'], 'Accept' => 'application/json'],
        ]);
        $claims = is_wp_error($info) ? null : json_decode(wp_remote_retrieve_body($info), true);
        if (!is_array($claims) || empty($claims['sub']) || !is_string($claims['sub'])) {
            self::log('userinfo illisible');
            throw new RuntimeException('erreur');
        }
        return $claims;
    }

    private static function random(int $bytes = 24): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function log(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[pismile Connexion] ' . $message);
        }
    }
}
