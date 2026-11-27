# pismile Connexion : guide pour votre site WordPress

Avec ce plugin, vos visiteurs se connectent à votre site avec leur alias PI-SPI, au lieu d'un mot de passe.

Comptez 10 minutes. Vous n'avez pas besoin de savoir coder.

---

## Ce qu'il vous faut

- Un site WordPress dont vous êtes administrateur.
- Un compte sur [pismile.com](https://pismile.com), avec une application. Le mode test est gratuit.

---

## Étape 1 : installer le plugin

1. Téléchargez le fichier **pismile-login.zip**.
2. Dans WordPress, ouvrez **Extensions › Ajouter**.
3. Cliquez sur **Téléverser une extension**, choisissez le fichier, puis cliquez sur **Installer maintenant**.
4. Cliquez sur **Activer**.

---

## Étape 2 : copier l'adresse de votre site dans pismile

1. Dans WordPress, ouvrez **Réglages › pismile Connexion**.
2. En haut de la page, une adresse s'affiche. Elle ressemble à :
   `https://votre-site.com/wp-login.php?action=pismile`
   Copiez-la.
3. Dans la console pismile, ouvrez **Applications**, puis votre application, puis **Modifier**.
4. Collez l'adresse dans **Adresses de redirection**, puis enregistrez.

L'adresse doit être copiée **exactement**, sans rien ajouter ni enlever.

---

## Étape 3 : coller vos identifiants dans WordPress

1. Dans la console pismile, sur la page de votre application, copiez le **Client ID**, puis le **secret**, avec les boutons « Copier ».
2. Dans WordPress (**Réglages › pismile Connexion**), collez-les dans les champs **Client ID** et **Secret client**.
3. Cliquez sur **Enregistrer**.

Votre hébergeur peut aussi enregistrer le secret pour vous sur le serveur. C'est plus sûr. Dans ce cas, la page affiche « Lu depuis la variable d'environnement » et vous n'avez rien à coller.

---

## Étape 4 : tester

1. Ouvrez une **fenêtre privée** dans votre navigateur.
2. Allez sur la page de connexion de votre site.
3. Cliquez sur **Se connecter avec pismile**.
4. Entrez un alias de test, puis validez.
5. À la première connexion, entrez une adresse e-mail. Votre compte est créé.

Ça marche ? Votre site est prêt pour le mode test.

---

## Passer aux vrais utilisateurs

Le mode test n'accepte que des alias de test. Pour accepter vos vrais clients :

1. Dans la console pismile, faites vérifier votre compte (**Vérification**).
2. Créez une application de **production**.
3. Recommencez les étapes 2 et 3 avec les identifiants de production.

---

## Les réglages

| Réglage | À quoi il sert |
|---|---|
| Créer un compte aux nouveaux visiteurs | Décoché : seuls les comptes déjà liés à un alias peuvent se connecter. |
| Sur la page de connexion WordPress | Affiche le bouton sur la page de connexion. |
| Sur « Mon compte » de WooCommerce | Affiche le bouton sur la page de connexion de votre boutique. |

Pour afficher le bouton sur une autre page, ajoutez ce code dans la page : `[pismile_connexion]`

---

## Vos utilisateurs qui ont déjà un compte

Ils peuvent lier leur alias à leur compte :

- dans **Profil** (tableau de bord WordPress), section **pismile** ;
- ou, dans votre boutique, dans **Mon compte › Détails du compte**.

Ils cliquent sur **Lier mon alias PI-SPI**. Ensuite, ils se connectent avec pismile.

Un visiteur dont l'e-mail correspond déjà à un compte n'est pas connecté automatiquement à ce compte. Il doit se connecter avec son mot de passe, puis lier son alias. Cela protège les comptes de vos utilisateurs.

---

## En cas de problème

| Message | Que faire |
|---|---|
| « La connexion avec pismile n'est pas encore configurée » | Collez le Client ID et le secret (étape 3). |
| pismile affiche « redirect_uri refusée » | L'adresse de l'étape 2 n'est pas exactement la même. Recopiez-la. |
| « le Client ID ou le secret du site est incorrect » | Recopiez les deux. Si vous avez régénéré le secret, collez le nouveau. |
| « La demande a expiré » | Le visiteur a mis plus de 10 minutes. Il recommence. |
| « Aucun compte n'est lié à cet alias » | « Créer un compte aux nouveaux visiteurs » est décoché. |

Besoin d'aide : WhatsApp +228 78 90 15 79, ou service@venach.com.
