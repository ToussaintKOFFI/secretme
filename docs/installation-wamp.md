# Installation sous WAMP

## Prérequis

- WAMP avec PHP 8.2 ou supérieur, Apache et MySQL/MariaDB.
- Extension PHP `pdo_mysql` activée (elle est présente dans l’environnement utilisé pour préparer le projet).
- Extensions PHP `curl`, `mbstring` et `openssl`, requises par la bibliothèque Web Push.
- Composer 2 pour installer les dépendances PHP.
- Node.js 20 ou supérieur et npm pour le chat temps réel.
- `mod_rewrite` Apache et `AllowOverride All` pour les fichiers `.htaccess`.

## Étapes

1. Démarre Apache **et MySQL** depuis Wampserver. Vérifie que phpMyAdmin s’ouvre.
2. Dans phpMyAdmin, importe `database/schema.sql`. Ce script crée la base `secretme`, les tables, trois catégories de vérité, les formules, les rôles, une question et un défi de départ. Il ne supprime pas les tables existantes ; importe-le sur une base neuve.
   Pour une base SecretMe déjà installée, la première connexion applique les migrations réexécutables des modules Moments, Stories/Chat, Action ou Vérité et Identifications/Épinglages. La migration `004_identifications_epinglages.sql` configure notamment les quotas par formule. Fais une sauvegarde avant une mise à jour de production.
3. Vérifie les identifiants dans `config/database.php`. Les valeurs initiales sont `127.0.0.1:3306`, `secretme`, `root`, mot de passe vide, comme installation WAMP locale courante. Remplace-les si ton WAMP utilise un autre compte.
4. À la racine du projet, installe la bibliothèque Web Push :

   ```powershell
   composer install --no-interaction
   ```

5. Sur ce poste, la paire VAPID locale est déjà générée et conservée dans `config/push.local.php`. Pour une nouvelle installation, crée-la une seule fois avec `php scripts/generate-vapid.php`. Si OpenSSL n’est pas au chemin WAMP par défaut, définis `OPENSSL_BINARY` vers `openssl.exe`. Ce fichier privé n’est pas versionné.
6. Ouvre `http://localhost/secretme/public/`. Le fichier racine `index.php` sert aussi de point d’entrée pratique si tu ouvres `http://localhost/secretme/`.
7. Crée le premier administrateur depuis PowerShell ou l’invite de commande, à la racine du projet :

   ```powershell
   php scripts/creer-admin.php admin@exemple.com monadmin
   ```

   Le script demande un mot de passe et une date de naissance. Ne publie pas les identifiants admin.

8. Dans une seconde fenêtre PowerShell, démarre le service Socket.IO (voir [le guide temps réel](temps-reel.md)) :

   ```powershell
   cd C:\wamp64\www\secretme\realtime
   npm ci
   npm start
   ```

   Garde cette fenêtre ouverte pendant l’utilisation du chat. Le service PHP reste utilisable si Node s’arrête ; les pages synchronisent alors les messages et notifications moins souvent.

## Variables de configuration

Les tableaux PHP dans `config/` lisent les variables d’environnement suivantes, puis utilisent les valeurs locales prévues pour WAMP :

| Variable | Usage |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Connexion MySQL. |
| `DATABASE_URL` | URL `mysql://...` du fournisseur ; lorsqu’elle est définie, elle prend priorité sur les variables de connexion séparées. |
| `DB_SSL`, `DB_SSL_CA` | Active TLS et indique le chemin vers le certificat CA si le fournisseur l’exige ; `ssl-mode=REQUIRED` dans `DATABASE_URL` active aussi TLS. |
| `APP_BASE_URL` | Déduit du chemin de `public/index.php` : `/secretme/public` sous WAMP ou vide si `public/` est le document root. À définir uniquement pour remplacer ce chemin. |
| `APP_PUBLIC_ORIGIN` | Origine complète pour les liens de confirmation envoyés par e-mail, par exemple `http://localhost` en local et `https://secretme.com` en production. |
| `APP_TIMEZONE` | Par défaut `Africa/Abidjan`. |
| `APP_KEY` | Secret aléatoire long pour le HMAC des empreintes anti-abus. Obligatoire en production ; remplace aussi la valeur locale dans la configuration si Apache ne reçoit pas l’environnement. |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | Clés et sujet Web Push ; la paire locale est conservée dans `config/push.local.php`. |
| `PUSH_ENCRYPTION_KEY` | Secret stable d’au moins 32 caractères qui chiffre les abonnements Push en production. |
| `MAIL_FROM` | Adresse d’expédition de la confirmation et de la récupération de compte. |
| `MAIL_TRANSPORT`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Paramètres SMTP facultatifs ; ils peuvent aussi être configurés dans `config/mail.local.php`. |

Les variables d’environnement de PowerShell ne sont pas automatiquement héritées par Apache. Dans WAMP, modifie le tableau local ou configure les variables dans Apache/PHP, puis redémarre les services.

## E-mail

La confirmation et la récupération utilisent le transport défini dans `config/mail.php`. Sous WAMP, configure un relais SMTP réel : copie `config/mail.example.php` vers `config/mail.local.php`, puis remplace l’hôte, le port, le chiffrement, l’adresse et le mot de passe par les paramètres SMTP de ton fournisseur. En général, un port 587 utilise `tls` (STARTTLS) et un port 465 utilise `ssl` ; suis les paramètres donnés par ton fournisseur et utilise son mot de passe d’application si nécessaire. Le fichier `mail.local.php` est ignoré par Git pour protéger le secret.

Le mode `mail` appelle encore le transport natif de PHP et dépend du relais configuré dans le `php.ini` **d’Apache**. Si aucun relais local n’est installé, choisis `smtp`. Redémarre Apache après une modification de configuration, vérifie `APP_PUBLIC_ORIGIN` pour que le lien pointe vers l’adresse réellement utilisée par le compte, puis demande un nouvel envoi depuis Connexion. Les erreurs de connexion SMTP détaillées sont écrites dans le journal PHP, jamais dans la page ni dans le message envoyé.

## Apache et dossier public

Pour une mise en ligne, pointe le document root exclusivement vers `public/`. Sous WAMP en sous-dossier, conserve les règles `.htaccess` racine : elles bloquent l’accès HTTP direct à `app/`, `config/`, `database/` et `docs/`. Vérifie que les règles de réécriture sont activées.

## HTTPS et PWA

Active un certificat HTTPS valide dans Apache. L’installation PWA, le service worker et les Push sur téléphone nécessitent HTTPS en production (`localhost` est une exception de navigateur, mais pas une adresse IP LAN). Sur iPhone/iPad, ajoute d’abord l’app Web à l’écran d’accueil. Le cache contient les ressources statiques et une page hors ligne ; les formulaires sensibles ne sont pas considérés comme réussis hors ligne.

## Dépannage

- **Écran « base de données pas prête »** : démarre MySQL, importe le schéma et vérifie nom/base/utilisateur/mot de passe.
- **404 sur une route** : active `mod_rewrite` et `AllowOverride All`, ou utilise l’URL explicite `public/index.php?r=...`.
- **Confirmation d’e-mail absente** : vérifie les champs de `config/mail.local.php`, l’accès réseau au serveur SMTP, `APP_PUBLIC_ORIGIN` et le journal PHP ; demande ensuite un nouvel envoi depuis Connexion.
- **PWA non installable** : contrôle le certificat HTTPS, le manifeste et l’enregistrement du service worker.
