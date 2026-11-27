# pismile Connexion : notes pour les développeurs

Ce document s'adresse aux développeurs qui installent le plugin chez un client ou qui veulent l'adapter. Le guide pour le propriétaire du site est dans [utilisateur.md](utilisateur.md).

## Fonctionnement

Le plugin suit le flux OpenID Connect « authorization code », avec PKCE (S256).

1. `wp-login.php?action=pismile` : le plugin lit la configuration (`/.well-known/openid-configuration`, gardée 12 h), crée un `state`, un `code_verifier` et un `nonce`, puis redirige vers `authorization_endpoint`.
2. pismile renvoie vers `wp-login.php?action=pismile&code=…&state=…`.
3. Le plugin échange le code sur `token_endpoint` (authentification `client_secret_basic`), puis lit `userinfo_endpoint` avec le jeton d'accès.
4. L'utilisateur WordPress est trouvé par la métadonnée `pismile_sub`. S'il n'existe pas, le visiteur saisit son e-mail et le compte est créé.

Scopes demandés : `openid profile`. Claims utilisées : `sub`, `name`, `pismile_country`, `pismile_category`. pismile ne transmet ni e-mail ni téléphone.

### Sécurité

- Le `state` est à usage unique (transient de 10 minutes). Son empreinte est aussi gardée dans un cookie `HttpOnly` et `SameSite=Lax` : un retour arrivé dans un autre navigateur est refusé, ce qui protège contre la connexion forcée (*login CSRF*).
- Les jetons sont obtenus de serveur à serveur, en HTTPS, avec le secret. Le plugin ne vérifie pas la signature de l'`id_token` : il lit les claims sur `userinfo` avec le jeton d'accès reçu directement de pismile.
- Aucune liaison automatique par e-mail. Si l'e-mail saisi existe déjà, l'utilisateur doit se connecter avec son mot de passe puis lier son alias depuis son profil.
- La liaison demande un nonce WordPress et un utilisateur connecté. Un même `sub` ne peut être lié qu'à un seul compte.

### Limite connue

L'e-mail saisi à la première connexion n'est pas confirmé par un lien. Une faute de frappe crée un compte avec une adresse qui n'est pas celle du visiteur. Pour ajouter une confirmation, utilisez l'action `pismile_login_user_created` (voir plus bas).

## Le secret

Ordre de lecture :

1. Variable d'environnement `PISMILE_CLIENT_SECRET` (`getenv()`, puis `$_SERVER`).
2. Sinon, le champ des réglages. Il est enregistré dans l'option `pismile_login` (non chargée automatiquement) et n'est jamais réaffiché.

Exemple avec PHP-FPM :

```ini
; /etc/php/8.3/fpm/pool.d/www.conf
env[PISMILE_CLIENT_SECRET] = "valeur fournie par la console"
```

Avec Apache : `SetEnv PISMILE_CLIENT_SECRET …` dans la configuration du site (pas dans un fichier versionné).

## Adresse de redirection

```
https://votre-site.com/wp-login.php?action=pismile
```

Elle est calculée avec `site_url('wp-login.php?action=pismile', 'login')`. Si votre site utilise un plugin qui renomme `wp-login.php`, utilisez l'adresse affichée dans **Réglages › pismile Connexion** : c'est celle-là qu'il faut déclarer dans la console.

En mode test, pismile accepte toute adresse `http://localhost` : pratique pour un WordPress local.

## Hooks

### Filtres

| Filtre | Paramètres | Usage |
|---|---|---|
| `pismile_login_scope` | `string $scope` | Scopes demandés (défaut `openid profile`). |
| `pismile_login_new_user_data` | `array $data, array $claims` | Données passées à `wp_insert_user()` (identifiant, rôle…). |
| `pismile_login_redirect` | `string $url, WP_User $user` | Adresse après connexion. |

### Actions

| Action | Paramètres | Quand |
|---|---|---|
| `pismile_login_user_created` | `int $user_id, array $claims` | Compte créé à la première connexion. |
| `pismile_login_linked` | `int $user_id, array $claims` | Alias lié depuis le profil. |
| `pismile_login_unlinked` | `int $user_id` | Alias délié. |

Le hook WordPress `wp_login` est aussi déclenché à chaque connexion.

### Exemples

Donner le rôle « client » de WooCommerce aux nouveaux comptes :

```php
add_filter('pismile_login_new_user_data', function (array $data) {
    $data['role'] = 'customer';
    return $data;
});
```

Réserver l'inscription aux entreprises (catégorie PI-SPI `B`) :

```php
add_filter('pismile_login_new_user_data', function (array $data, array $claims) {
    if (($claims['pismile_category'] ?? '') !== 'B') {
        wp_die('Inscription réservée aux entreprises.');
    }
    return $data;
}, 10, 2);
```

## Code court

```
[pismile_connexion texte="Continuer avec pismile" retour="https://votre-site.com/espace"]
```

Les deux attributs sont facultatifs. Rien n'est affiché si le visiteur est déjà connecté.

## Données enregistrées

| Où | Clé | Contenu |
|---|---|---|
| Option | `pismile_login` | Réglages (et le secret s'il n'est pas dans l'environnement) |
| Métadonnée utilisateur | `pismile_sub` | Identifiant pismile, propre à votre application |
| Métadonnée utilisateur | `pismile_name` | Nom transmis par pismile |
| Transients | `pismile_login_*` | Configuration (12 h), états (10 min), inscriptions en cours (15 min) |

La suppression du plugin efface les réglages mais garde `pismile_sub` : après une réinstallation, les utilisateurs retrouvent leur compte.

## Construire le zip

```bash
./build.sh   # → dist/pismile-login.zip
```

## Débogage

Avec `WP_DEBUG` activé, les refus de pismile sont écrits dans le journal PHP, préfixés par `[pismile Connexion]`. Le secret n'y apparaît jamais.

Référence de l'API : https://pismile.com/docs/reference/api-rest
