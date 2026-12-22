<?php
$routeName = (string) ($_GET['r'] ?? 'home');
$appBase = $app['base_url'];
$title = $pageTitle ?? 'SecretMe — Ose dire. Reste anonyme.';
$isPublic = in_array($routeName, ['home','login','register','public-profile','pricing','terms','privacy','about'], true) && !$user;
$bodyClass = ($user ? 'app-shell' : 'public-shell') . (!$user && $routeName === 'home' ? ' landing-shell' : '') . (!$user && in_array($routeName, ['login','register'], true) ? ' auth-shell' : '');
$mobileTitles = ['truths'=>'Les 3 vérités','inbox'=>'Secrets','message'=>'Mes secrets','chat'=>'Chat','story-view'=>'Story','notifications'=>'Notifications','notifications-settings'=>'Paramètres','settings'=>'Paramètres','profile'=>'Mon profil','security'=>'Paramètres','challenges'=>'Défis du jour','reveals'=>'Révélations','surprises'=>'Surprises du jour','surprise'=>'Ta surprise','moments'=>'Mes calendriers','calendar'=>'Calendrier','activities'=>'Sorties & activités','activity'=>'Détails de la sortie','games'=>'Jeux entre amis','game-questions'=>'Action ou Vérité','albums'=>'Souvenirs','album'=>'Album'];
$mobileTitle = $mobileTitles[$routeName] ?? 'SecretMe';
$mobileBackRoute = in_array($routeName, ['notifications-settings','security'], true) ? 'settings' : (['surprise'=>'surprises','calendar'=>'moments','activity'=>'activities','story-view'=>'stories','chat'=>'chat','game-questions'=>'admin'][$routeName] ?? 'home');
$bodyClass .= ($routeName === 'story-view' ? ' story-view-shell' : '') . ($routeName === 'chat' && !empty($_GET['c']) ? ' chat-thread-shell' : '');
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <script>(()=>{let theme='dark';try{theme=localStorage.getItem('secretme-theme')==='light'?'light':'dark'}catch{}document.documentElement.dataset.theme=theme})();</script>
    <meta name="theme-color" content="#090610">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="SecretMe">
    <meta name="description" content="<?= e($pageDescription ?? 'Ose dire. Reste anonyme. Découvre les secrets qui comptent sur SecretMe.') ?>">
    <?php if (!empty($pageUrl)): ?><link rel="canonical" href="<?= e($pageUrl) ?>"><meta property="og:url" content="<?= e($pageUrl) ?>"><?php endif ?>
    <?php if (!empty($pageDescription)): ?><meta property="og:title" content="<?= e($pageTitle ?? $title) ?>"><meta property="og:description" content="<?= e($pageDescription) ?>"><meta property="og:type" content="website"><?php endif ?>
    <?php if (!empty($pageImage)): ?><meta property="og:image" content="<?= e($pageImage) ?>"><?php endif ?>
    <link rel="manifest" href="<?= e($appBase) ?>/manifest.json">
    <link rel="icon" type="image/svg+xml" href="<?= e($appBase) ?>/assets/images/secretme-mark.svg">
    <link rel="stylesheet" href="<?= e($appBase) ?>/assets/css/app.css?v=29">
    <title><?= e($title) ?></title>
</head>
<body class="<?= e($bodyClass) ?>" data-route="<?= e($routeName) ?>" data-app-base="<?= e($appBase) ?>"<?php if($user): ?> data-user-id="<?= (int)$user['id'] ?>" data-chat-unread-count="<?= (int)$chatUnread ?>" data-secret-unread-count="<?= (int)$unread ?>" data-notification-cursor="<?= (int)$notificationCursor ?>" data-notification-unread-count="<?= (int)$notificationUnread ?>" data-realtime-url="<?= e($app['realtime_url']) ?>" data-csrf-token="<?= e($csrf) ?>" data-notification-sound="<?= $notificationSoundEnabled?'1':'0' ?>"<?php endif ?>>
<a class="skip-link" href="#main">Aller au contenu</a>
<?php if ($user): ?>
<aside class="sidebar" aria-label="Navigation principale">
    <a class="brand-lockup" href="<?= e(route('home')) ?>"><?= brand_mark() ?><span>Secret<span class="brand-accent">Me</span></span></a>
    <p class="side-caption">Ton espace</p>
    <nav class="side-nav">
        <?php foreach ([['home','Accueil','home'],['inbox','Messages','envelope'],['truths','Les 3 vérités','spark'],['challenges','Défis','star'],['reveals','Révélations','lock']] as [$r,$label,$ico]): ?>
        <a class="nav-link <?= $routeName===$r || ($r==='inbox' && $routeName==='message') ? 'is-active' : '' ?>" href="<?= e(route($r)) ?>"><?= icon($ico) ?><span><?= e($label) ?></span><?php if ($r==='inbox'): ?><span class="nav-count" data-secret-unread <?= !$unread?'hidden':'' ?>><?= (int)$unread ?></span><?php endif ?></a>
        <?php endforeach ?>
        <a class="nav-link <?= in_array($routeName,['chat'],true)?'is-active':'' ?>" href="<?= e(route('chat')) ?>"><?= icon('message') ?><span>Chat</span><span class="nav-count" data-chat-unread <?= !$chatUnread?'hidden':'' ?>><?= (int)$chatUnread ?></span></a>
        <a class="nav-link <?= $routeName==='posts'?'is-active':'' ?>" href="<?= e(route('posts')) ?>"><?= icon('spark') ?><span>Publications</span></a>
        <a class="nav-link <?= in_array($routeName,['stories','story-view'],true)?'is-active':'' ?>" href="<?= e(route('stories')) ?>"><?= icon('camera') ?><span>Stories</span></a>
        <a class="nav-link <?= $routeName==='polls'?'is-active':'' ?>" href="<?= e(route('polls')) ?>"><?= icon('message') ?><span>Sondages</span></a>
        <a class="nav-link <?= in_array($routeName,['moments','calendar'],true)?'is-active':'' ?>" href="<?= e(route('moments')) ?>"><?= icon('spark') ?><span>Moments</span></a>
        <a class="nav-link <?= in_array($routeName,['activities','activity'],true)?'is-active':'' ?>" href="<?= e(route('activities')) ?>"><?= icon('flame') ?><span>Sorties</span></a>
        <a class="nav-link <?= $routeName==='games'?'is-active':'' ?>" href="<?= e(route('games')) ?>"><?= icon('star') ?><span>Jeux</span></a>
        <a class="nav-link <?= in_array($routeName,['surprises','surprise'],true)?'is-active':'' ?>" href="<?= e(route('surprises')) ?>"><?= icon('diamond') ?><span>Surprises</span></a>
        <a class="nav-link <?= in_array($routeName,['albums','album'],true)?'is-active':'' ?>" href="<?= e(route('albums')) ?>"><?= icon('spark') ?><span>Souvenirs</span></a>
    </nav>
    <p class="side-caption side-caption-spaced">Compte</p>
    <nav class="side-nav">
        <a class="nav-link <?= $routeName==='profile'?'is-active':'' ?>" href="<?= e(route('profile')) ?>"><?= icon('user') ?><span>Mon profil</span></a>
        <a class="nav-link <?= str_contains($routeName,'notification')?'is-active':'' ?>" href="<?= e(route('notifications')) ?>"><?= icon('bell') ?><span>Notifications</span><span class="nav-count" data-notification-count <?= !$notificationUnread?'hidden':'' ?>><?= min(99,(int)$notificationUnread) ?></span></a>
        <a class="nav-link <?= $routeName==='settings'?'is-active':'' ?>" href="<?= e(route('settings')) ?>"><?= icon('settings') ?><span>Paramètres</span></a>
        <a class="nav-link <?= $routeName==='subscription'?'is-active':'' ?>" href="<?= e(route('subscription')) ?>"><?= icon('star') ?><span>SecretMe Plus</span></a>
        <?php if (($user['role']??'')==='administrateur'): ?><a class="nav-link <?= in_array($routeName,['admin','game-questions'],true)?'is-active':'' ?>" href="<?= e(route('admin')) ?>"><?= icon('settings') ?><span>Administration</span></a><?php endif ?>
    </nav>
    <div class="sidebar-spacer"></div>
    <div class="side-profile">
        <span class="avatar avatar-small"><?php $sideAvatar=profile_avatar_url($user); if($sideAvatar): ?><img src="<?= e($sideAvatar) ?>" alt=""><?php else: ?><?= avatar_initial($user) ?><?php endif ?></span>
        <div class="side-profile-copy"><strong><?= e($user['nom_affiche'] ?: $user['pseudonyme']) ?></strong><small>@<?= e($user['pseudonyme']) ?></small></div>
        <form method="post" action="<?= e(route('logout')) ?>" aria-label="Déconnexion"><?= csrf_field() ?><button class="icon-button" type="submit" title="Se déconnecter" aria-label="Se déconnecter">↗</button></form>
    </div>
</aside>
<header class="mobile-header <?= $routeName==='home'?'mobile-header-home':'mobile-header-inner' ?>">
    <?php if ($routeName==='home'): ?>
    <a class="avatar avatar-small header-avatar" href="<?= e(route('settings')) ?>" aria-label="Paramètres du profil"><?php $headerAvatar=profile_avatar_url($user); if($headerAvatar): ?><img src="<?= e($headerAvatar) ?>" alt=""><?php else: ?><?= avatar_initial($user) ?><?php endif ?></a>
    <a class="brand-lockup" href="<?= e(route('home')) ?>"><?= brand_mark() ?><span>Secret<span class="brand-accent">Me</span></span></a>
    <div class="mobile-header-actions"><details class="notification-menu" data-notification-menu data-dismiss-outside><summary class="icon-button notification-bell" aria-label="Ouvrir les notifications" aria-expanded="false"><?= icon('bell') ?><i data-notification-count <?= !$notificationUnread?'hidden':'' ?>><?= min(9,(int)$notificationUnread) ?></i></summary><div class="notification-popover"><header><strong>Notifications</strong><span data-notification-preview-count><?= (int)$notificationUnread ?> non lue<?= (int)$notificationUnread===1?'':'s' ?></span></header><div class="notification-preview-list" data-notification-preview aria-live="polite"><p>Ouvre le menu pour voir tes notifications.</p></div><a class="notification-popover-all" href="<?= e(route('notifications')) ?>">Voir toutes mes notifications <?= icon('arrow') ?></a></div></details></div>
    <?php else: ?>
    <a class="mobile-back" href="<?= e(route($mobileBackRoute)) ?>" aria-label="Retour"><?= icon('back') ?></a><strong><?= e($mobileTitle) ?></strong><span class="mobile-header-end"><?php if($routeName==='inbox'): ?><details class="notification-menu" data-notification-menu data-dismiss-outside><summary class="icon-button notification-bell" aria-label="Ouvrir les notifications" aria-expanded="false"><?= icon('bell') ?><i data-notification-count <?= !$notificationUnread?'hidden':'' ?>><?= min(9,(int)$notificationUnread) ?></i></summary><div class="notification-popover"><header><strong>Notifications</strong><span data-notification-preview-count><?= (int)$notificationUnread ?> non lue<?= (int)$notificationUnread===1?'':'s' ?></span></header><div class="notification-preview-list" data-notification-preview aria-live="polite"><p>Ouvre le menu pour voir tes notifications.</p></div><a class="notification-popover-all" href="<?= e(route('notifications')) ?>">Voir toutes mes notifications <?= icon('arrow') ?></a></div></details><?php elseif($routeName==='notifications-settings' || $routeName==='security'): ?><a class="icon-button" href="<?= e(route('settings')) ?>" aria-label="Paramètres"><?= icon('settings') ?></a><?php endif ?></span>
    <?php endif ?>
</header>
<?php else: ?>
<header class="public-header">
    <a class="brand-lockup" href="<?= e(route('home')) ?>"><?= brand_mark() ?><span>Secret<span class="brand-accent">Me</span></span></a>
    <nav class="public-nav" aria-label="Navigation"><a href="<?= e(route('about')) ?>">Découvrir</a><a href="<?= e(route('truths')) ?>">Les 3 vérités</a><a href="<?= e(route('pricing')) ?>">Offres</a></nav>
    <div class="public-actions"><a class="text-link" href="<?= e(route('login')) ?>">Connexion</a><a class="button button-small" href="<?= e(route('register')) ?>">Créer un compte</a></div>
</header>
<?php endif ?>

<main id="main" class="main-content <?= $user ? 'with-sidebar' : '' ?> <?= $isPublic ? 'main-public' : '' ?>">
    <?php if (!empty($flash)): ?><div class="toast toast-<?= e($flash['type']) ?>" role="status" data-toast><span><?= e($flash['message']) ?></span><button type="button" aria-label="Fermer" data-toast-close>×</button></div><?php endif ?>
    <?= $content ?>
    <?php if ($user): ?><p class="site-credit">Built by <a href="https://tkode.tech" target="_blank" rel="noopener noreferrer">tkode.tech</a></p><?php endif ?>
</main>
<?php if ($user): ?>
<nav class="mobile-nav" aria-label="Navigation mobile">
    <a class="<?= $routeName==='home'?'is-active':'' ?>" href="<?= e(route('home')) ?>"><?= icon('home') ?><span>Accueil</span></a>
    <a class="<?= in_array($routeName,['inbox','message'],true)?'is-active':'' ?>" href="<?= e(route('inbox')) ?>"><?= icon('envelope') ?><span>Secrets</span><i data-secret-unread <?= !$unread?'hidden':'' ?>><?= min(9,(int)$unread) ?></i></a>
    <details class="mobile-create-menu"><summary aria-label="Ouvrir tous les menus"><span class="create-plus"><?= icon('plus') ?></span><span class="create-close"><?= icon('close') ?></span></summary><div class="mobile-create-panel"><a href="<?= e(route('stories')) ?>"><span class="create-menu-icon"><?= icon('camera') ?></span><span><strong>Story</strong><small>Publie un statut (24h)</small></span><?= icon('chevron') ?></a><a href="<?= e(route('surprises')) ?>"><span class="create-menu-icon"><?= icon('message') ?></span><span><strong>Surprises</strong><small>Découvre tes surprises</small></span><?= icon('chevron') ?></a><a href="<?= e(route('moments')) ?>"><span class="create-menu-icon"><?= icon('calendar') ?></span><span><strong>Calendrier</strong><small>Ne rate aucun événement</small></span><?= icon('chevron') ?></a><a href="<?= e(route('activities')) ?>"><span class="create-menu-icon"><?= icon('flame') ?></span><span><strong>Sorties</strong><small>Découvre les sorties</small></span><?= icon('chevron') ?></a><a href="<?= e(route('games')) ?>"><span class="create-menu-icon"><?= icon('gamepad') ?></span><span><strong>Jeux</strong><small>Joue et amuse-toi</small></span><?= icon('chevron') ?></a><a href="<?= e(route('albums')) ?>"><span class="create-menu-icon"><?= icon('image') ?></span><span><strong>Souvenirs</strong><small>Gère tes albums</small></span><?= icon('chevron') ?></a><p class="create-menu-caption">Explorer</p><a href="<?= e(route('truths')) ?>"><span class="create-menu-icon"><?= icon('spark') ?></span><span><strong>Les 3 vérités</strong><small>Découvre les questions du jour</small></span><?= icon('chevron') ?></a><a href="<?= e(route('challenges')) ?>"><span class="create-menu-icon"><?= icon('star') ?></span><span><strong>Défis</strong><small>Relève un nouveau défi</small></span><?= icon('chevron') ?></a><a href="<?= e(route('reveals')) ?>"><span class="create-menu-icon"><?= icon('lock') ?></span><span><strong>Révélations</strong><small>Partage tes révélations</small></span><?= icon('chevron') ?></a><a href="<?= e(route('posts')) ?>"><span class="create-menu-icon"><?= icon('image') ?></span><span><strong>Publications</strong><small>Découvre les publications</small></span><?= icon('chevron') ?></a><a href="<?= e(route('polls')) ?>"><span class="create-menu-icon"><?= icon('message') ?></span><span><strong>Sondages</strong><small>Donne ton avis</small></span><?= icon('chevron') ?></a><p class="create-menu-caption">Compte</p><a href="<?= e(route('notifications')) ?>"><span class="create-menu-icon"><?= icon('bell') ?></span><span><strong>Notifications</strong><small>Retrouve tes alertes</small></span><?= icon('chevron') ?></a><a href="<?= e(route('settings')) ?>"><span class="create-menu-icon"><?= icon('settings') ?></span><span><strong>Paramètres</strong><small>Personnalise ton compte</small></span><?= icon('chevron') ?></a><a href="<?= e(route('subscription')) ?>"><span class="create-menu-icon"><?= icon('diamond') ?></span><span><strong>SecretMe Plus</strong><small>Découvre l’abonnement</small></span><?= icon('chevron') ?></a><?php if (($user['role']??'')==='administrateur'): ?><a href="<?= e(route('admin')) ?>"><span class="create-menu-icon"><?= icon('settings') ?></span><span><strong>Administration</strong><small>Gère SecretMe</small></span><?= icon('chevron') ?></a><?php endif ?></div></details>
    <a class="<?= $routeName==='chat'?'is-active':'' ?> chat-nav-link" href="<?= e(route('chat')) ?>"><?= icon('message') ?><span>Chat</span><i data-chat-unread <?= !$chatUnread?'hidden':'' ?>><?= min(9,(int)$chatUnread) ?></i></a>
    <a class="<?= in_array($routeName,['settings','profile','security','notifications-settings'],true)?'is-active':'' ?>" href="<?= e(route('settings')) ?>"><?= icon('user') ?><span>Profil</span></a>
</nav>
<?php else: ?>
<footer class="public-footer"><span>© <?= date('Y') ?> SecretMe</span><div><a href="<?= e(route('terms')) ?>">Conditions</a><a href="<?= e(route('privacy')) ?>">Confidentialité</a></div><span class="footer-promise"><?= icon('shield') ?> Anonymat respecté</span><span class="footer-attribution">Built by <a href="https://tkode.tech" target="_blank" rel="noopener noreferrer">tkode.tech</a></span></footer>
<?php endif ?>
<?php if ($user): ?>
<dialog class="confirm-dialog" data-confirm-dialog aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-message">
    <div class="confirm-dialog-heading">
        <span class="confirm-dialog-icon" aria-hidden="true">!</span>
        <div>
            <span class="eyebrow">Confirmation requise</span>
            <h2 id="confirm-dialog-title">Confirmer cette action</h2>
            <p id="confirm-dialog-message" data-confirm-message></p>
        </div>
    </div>
    <div class="confirm-dialog-actions">
        <button class="button button-quiet" type="button" data-confirm-cancel>Annuler</button>
        <button class="button button-danger" type="button" data-confirm-submit>Confirmer</button>
    </div>
</dialog>
<?php endif ?>
<script src="<?= e($appBase) ?>/assets/js/app.js?v=13" defer></script>
<script src="<?= e($appBase) ?>/assets/js/realtime-client.js?v=4" defer></script>
<script src="<?= e($appBase) ?>/assets/js/social.js?v=7" defer></script>
<script src="<?= e($appBase) ?>/assets/js/profile-sharing.js?v=1" defer></script>
</body>
</html>
