# Service temps réel

Le backend PHP garde la gestion des comptes, les règles métier et l’écriture dans MySQL. Le processus Node.js ne fait que transmettre les événements autorisés entre les sessions connectées. Les messages sont toujours enregistrés par PHP avant leur diffusion.

## Démarrage local avec WAMP

1. Démarre Apache et MySQL dans WAMP, puis ouvre une page SecretMe une fois pour appliquer les migrations PHP réexécutables.
2. Dans une autre fenêtre PowerShell :

   ```powershell
   cd C:\wamp64\www\secretme\realtime
   npm ci
   npm start
   ```

3. Laisse le processus actif pendant les essais. `http://127.0.0.1:3001/health` doit renvoyer `{"ok":true,"service":"secretme-realtime"}`.
4. Les valeurs locales par défaut utilisent MySQL `127.0.0.1:3306`, la base `secretme`, le compte `root` sans mot de passe, et l’URL Socket.IO `http://localhost:3001`. Change les variables Node `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` et `DB_PASSWORD` si `config/database.php` utilise d’autres valeurs.

Node peut démarrer avant que MySQL soit prêt, mais le contrôle `/health` renverra une erreur tant que la base ne répond pas. Le schéma doit contenir les migrations PHP : le processus Node lit notamment les membres de conversations et les réglages de présence.

## Variables d’environnement

| Variable | Processus | Usage |
|---|---|---|
| `REALTIME_SECRET` | Apache/PHP et Node | Même secret aléatoire dans les deux processus pour signer les jetons et les publications internes. En production, au moins 32 caractères. |
| `REALTIME_PUBLIC_URL` | Apache/PHP | URL publique chargée par les navigateurs, par exemple `http://localhost:3001` en local. |
| `REALTIME_PUBLISH_URL` | Apache/PHP | URL privée du relais PHP vers Node ; par défaut `http://127.0.0.1:3001/internal/publish`. |
| `REALTIME_HOST`, `REALTIME_PORT` | Node | Adresse et port d’écoute ; garde l’adresse `127.0.0.1` derrière un proxy inverse. |
| `REALTIME_ALLOWED_ORIGINS` | Node | Origines exactes des pages web autorisées, séparées par des virgules, par exemple `https://secretme.example`. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Node | Accès en lecture aux comptes, profils, conversations et participants. |

Sous WAMP, les variables définies dans une fenêtre PowerShell ne sont héritées que par le processus Node lancé depuis cette fenêtre. Apache doit recevoir les mêmes valeurs PHP par sa configuration d’environnement ou par `config/app.php`. En local, les deux côtés utilisent la même clé de développement par défaut ; définis explicitement `REALTIME_SECRET` avant toute mise en ligne.

Exemple de configuration PowerShell locale :

```powershell
$env:REALTIME_PUBLIC_URL = 'http://localhost:3001'
$env:REALTIME_ALLOWED_ORIGINS = 'http://localhost,http://127.0.0.1'
npm start
```

## Mise en production

- Utilise HTTPS pour SecretMe et WSS pour Socket.IO. Place Node derrière un proxy inverse Apache/Nginx, idéalement sur un sous-domaine comme `https://realtime.secretme.example` ; configure `REALTIME_PUBLIC_URL` sur cette origine et conserve `REALTIME_PUBLISH_URL` sur l’adresse loopback.
- Le proxy doit transmettre `/socket.io/` en HTTP et WebSocket, et `REALTIME_ALLOWED_ORIGINS` doit contenir l’origine exacte de l’application. Ne publie pas `/internal/publish` sur Internet.
- Lance Node avec un superviseur de processus, redémarrage automatique et journaux limités. Ne lance qu’une instance sans adaptateur partagé ; plusieurs instances Socket.IO demandent un adaptateur compatible, tel que Redis.
- Utilise un compte MySQL dédié en lecture seule pour Node. PHP reste responsable des insertions et mises à jour.
- Fournis le même `REALTIME_SECRET` au processus PHP et au processus Node. Ne réutilise pas le secret local par défaut.

Les jetons WebSocket expirent au bout de cinq minutes ; le navigateur en redemande un à chaque reconnexion. Le serveur vérifie l’état actif du compte et l’appartenance à chaque conversation avant d’autoriser l’entrée dans une salle. Les notifications persistantes sont synchronisées depuis MySQL lors d’une reconnexion. Si Socket.IO s’arrête, le chat et les notifications gardent une synchronisation de secours moins fréquente.

## Couverture actuelle

Socket.IO relaie les nouveaux secrets anonymes (compteur et boîte ouverte), les messages de chat, les modifications, suppressions, réactions, accusés de réception, indicateurs de saisie et de préparation d’un fichier, ainsi que la présence configurable. Les notifications arrivent immédiatement. Les nouvelles stories, publications, sondages, vérités publiques, événements, calendriers, jeux et albums invalident aussi les vues concernées ; le navigateur recharge alors la liste ou le détail ouvert. Ces contenus restent enregistrés et autorisés par PHP/MySQL. Si Socket.IO est indisponible, le chat et les notifications reviennent à leur synchronisation périodique de secours.
