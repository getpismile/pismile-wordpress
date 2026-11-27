=== pismile Connexion ===
Contributors: venach
Tags: connexion, login, pi-spi, uemoa, oidc
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Vos visiteurs se connectent à votre site WordPress avec leur alias PI-SPI.

== Description ==

Ajoute un bouton « Se connecter avec pismile » sur la page de connexion WordPress et sur « Mon compte » de WooCommerce.

* Le visiteur se connecte avec son alias PI-SPI et valide dans l'application de sa banque ou de son mobile money.
* À sa première connexion, il indique son e-mail : son compte est créé.
* Un utilisateur qui a déjà un compte peut lier son alias depuis son profil.

Ce plugin utilise le service pismile (https://pismile.com) : il envoie le visiteur sur pismile.com pour vérifier son alias, puis reçoit son identifiant pismile et son nom. Conditions : https://pismile.com/conditions

== Installation ==

1. Extensions › Ajouter › Téléverser une extension : choisissez pismile-login.zip, puis Activer.
2. Réglages › pismile Connexion : copiez l'adresse de redirection affichée dans la console pismile.
3. Collez votre Client ID et votre secret.

Le guide pas à pas : https://pismile.com/docs/sdk/wordpress

== Frequently Asked Questions ==

= Faut-il un compte pismile ? =

Oui, avec une application dans la console pismile. Le mode test est gratuit.

= Mes visiteurs doivent-ils installer quelque chose ? =

Non. Ils valident la connexion dans l'application de leur banque ou de leur mobile money.

== Changelog ==

= 1.0.0 =
* Première version.
