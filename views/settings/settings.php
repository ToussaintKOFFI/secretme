<?php $pageTitle='Paramètres — SecretMe'; ?>
<div class="page-wrap narrow-page settings-page">
    <header class="settings-profile"><span class="avatar avatar-large settings-avatar"><?= avatar_initial($user) ?></span><span><strong><?= e($user['nom_affiche'] ?: $user['pseudonyme']) ?></strong><small>@<?= e($user['pseudonyme']) ?></small></span><a class="settings-chevron" href="<?= e(route('profile')) ?>" aria-label="Modifier mon profil"><?= icon('chevron') ?></a>
    </header>
    <section class="settings-menu" aria-label="Paramètres du compte">
        <a class="settings-menu-row" href="<?= e(route('profile')) ?>"><span class="settings-row-icon"><?= icon('user') ?></span><span><strong>Mon profil</strong><small>Mon nom, mon lien et mes secrets</small></span><?= icon('chevron') ?></a>
        <a class="settings-menu-row" href="<?= e(route('notifications-settings')) ?>"><span class="settings-row-icon"><?= icon('bell') ?></span><span><strong>Notifications</strong><small>Push, sonnerie et préférences</small></span><?= icon('chevron') ?></a>
        <a class="settings-menu-row" href="<?= e(route('identifications')) ?>"><span class="settings-row-icon"><?= icon('user') ?></span><span><strong>Mes identifications</strong><small>Gérer les tags et les demandes de validation</small></span><?= icon('chevron') ?></a>
        <a class="settings-menu-row" href="<?= e(route('security')) ?>"><span class="settings-row-icon"><?= icon('lock') ?></span><span><strong>Confidentialité</strong><small>Accès et sécurité du compte</small></span><?= icon('chevron') ?></a>
        <button class="settings-menu-row appearance-row" type="button" data-theme-toggle aria-pressed="false"><span class="settings-row-icon"><?= icon('moon') ?></span><span><strong>Apparence</strong><small data-theme-label>Sombre</small></span><span class="theme-switch" aria-hidden="true"><i></i></span></button>
        <div class="settings-menu-row language-row"><span class="settings-row-icon"><?= icon('globe') ?></span><span><strong>Langue</strong><small>Français 🇫🇷</small></span><?= icon('chevron') ?></div>
        <a class="settings-menu-row" href="<?= e(route('about')) ?>"><span class="settings-row-icon"><?= icon('spark') ?></span><span><strong>À propos de SecretMe</strong></span><?= icon('chevron') ?></a>
        <a class="settings-menu-row" href="<?= e(route('help')) ?>"><span class="settings-row-icon"><?= icon('help') ?></span><span><strong>Aide &amp; Support</strong></span><?= icon('chevron') ?></a>
    </section>
    <form method="post" action="<?= e(route('logout')) ?>" class="settings-logout"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?> Se déconnecter</button></form>
</div>
