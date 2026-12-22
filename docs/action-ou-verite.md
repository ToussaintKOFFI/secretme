# Action ou Vérité

## Banque de contenu

Le jeu ne contient aucune question prédéfinie. Un administrateur crée le contenu depuis **Administration → Action ou Vérité**, individuellement ou par import CSV/XLSX. La première ligne du fichier contient `categorie,type,contenu` ; `actif` est facultatif. Les valeurs attendues sont `couple`, `amitie` ou `mixte`, et `action` ou `verite`. Un doublon ou une ligne invalide annule l’import entier et affiche les numéros de lignes à corriger.

Le nombre de numéros jouables dans une catégorie correspond au plus petit nombre entre ses Actions actives et ses Vérités actives. Chaque numéro associe un défi et une vérité. La banque peut dépasser 200 contenus par catégorie.

## Parties et numérotation

Une partie à deux démarre à l’arrivée du deuxième joueur. Un groupe est lancé par son créateur quand au moins trois personnes sont inscrites. Le créateur choisit un numéro ; le joueur suivant choisit Action ou Vérité et répond. Après sa réponse, ce joueur choisit le numéro suivant. Une sélection est réservée dans une transaction et une contrainte unique interdit sa réutilisation dans la même partie.

Chaque réorganisation crée une nouvelle version de la grille pour chacune des catégories. Les questions, textes et numéros d’une partie déjà créée restent figés. Les anciennes versions sont conservées pour l’historique. Les grilles sont réorganisées après l’heure choisie dans le panel, au premier accès suivant ; les pages de jeu utilisent Socket.IO pour signaler les tours aux autres participants. Le script `scripts/renouveler-action-verite.php` permet aussi d’exécuter le contrôle depuis le Planificateur de tâches Windows ou cron.

Pour Windows, configure une tâche quotidienne qui exécute ce fichier avec le `php.exe` de WAMP, à l’heure indiquée dans le panel. Le traitement est également contrôlé lors de l’ouverture des jeux et de leur panneau administrateur.
