# Notifications Push et paiements

## État livré

Le shell PWA, son manifeste, le cache statique, la page hors ligne, les notifications internes MySQL et leurs préférences sont présents. Le Push Web est relié au service worker via VAPID et `minishlink/web-push` 10.1.0. Les abonnements multi-appareils sont stockés dans `abonnements_push`; les endpoints et clés d’appareil sont chiffrés avec AES-256-GCM, et l’empreinte SHA-256 sert à l’index unique. Le service retire les abonnements expirés.

Les messages, réponses, réactions et révélations qui créent déjà une notification interne déclenchent aussi un Push pour les appareils abonnés, selon les préférences de catégorie. Quand l’app est ouverte, le navigateur interroge les nouvelles notifications toutes les 12 secondes et peut jouer une sonnerie à deux notes après une interaction qui déverrouille l’audio. Quand elle est fermée, le service worker affiche une notification système. Son, vibration et présentation en arrière-plan restent soumis aux réglages et capacités du téléphone.

Les clés VAPID et la clé de chiffrement locale se trouvent dans `config/push.local.php`, exclu du dépôt et protégé des accès HTTP. Pour la production, configure `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` et `PUSH_ENCRYPTION_KEY` dans l’environnement du serveur. Garde `PUSH_ENCRYPTION_KEY` stable : la changer rend les abonnements déjà enregistrés illisibles. Ne copie jamais ces clés dans `public/` ni dans le dépôt. Les paiements ne sont pas déclenchés : aucun prestataire ni clé serveur n’a été choisi/configuré. Les tarifs SecretMe Plus restent `NULL` dans le script SQL.

## Conditions et comportement du Push

- L’appareil doit autoriser les notifications et disposer du service worker actif. Web Push exige HTTPS ; `localhost` est l’exception de développement. Une adresse LAN en HTTP, comme `http://192.168.x.x`, ne suffit pas sur le téléphone.
- Sur iPhone/iPad, l’app Web doit être ajoutée à l’écran d’accueil avant de demander l’autorisation Web Push.
- Le bouton d’activation demande le consentement du navigateur et enregistre l’abonnement associé au compte. « Désactiver sur cet appareil » révoque cet appareil sans toucher aux autres.
- « M’envoyer une notification test » permet de vérifier la livraison pour les appareils inscrits.
- La sonnerie personnalisée est émise dans la page ouverte seulement, après interaction utilisateur et si la préférence sonore est active. Les notifications en arrière-plan utilisent le son système du téléphone : les navigateurs ne permettent pas à l’application de forcer un fichier audio personnalisé depuis une notification système.
- Le Push dépend du fournisseur de Push du navigateur et de la connexion de l’appareil. Le polling de 12 secondes ne sert qu’au retour visuel/sonore quand la page reste visible.

## Activer les paiements

1. Choisir un fournisseur adapté aux pays ciblés (Mobile Money et/ou carte), vérifier pays, devises XOF, frais, remboursements et exigences légales actuelles.
2. Définir les prix dans `formules_abonnement` après décision commerciale ; ne jamais déduire un paiement depuis une page de retour navigateur.
3. Garder les clés en variables serveur hors du webroot ; vérifier les signatures webhook et l’idempotence des références de transaction.
4. Créer l’abonnement actif seulement après confirmation authentifiée du fournisseur. Enregistrer confirmation, statut, montant et facture.
5. Tester paiement réussi, refus, doublon webhook, expiration, annulation et remboursement en environnement de test du fournisseur.

Une formule payante ne déverrouille jamais l’identité d’un expéditeur sans demande et consentement explicite enregistré dans `demandes_revelation` et `consentements_revelation`.
