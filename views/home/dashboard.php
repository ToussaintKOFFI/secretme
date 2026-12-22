<?php $pageTitle='Accueil — SecretMe'; ?>
<div class="page-wrap dashboard-page">
    <div class="mobile-moment-heading"><span class="eyebrow">Ton espace, à toi</span><p>Ose dire. Reste anonyme. Vis tes moments.</p></div>
    <a class="mobile-surprise-card" href="<?= e(route('surprises')) ?>"><img class="dashboard-gift-image" src="<?= e($app['base_url']) ?>/assets/images/dashboard-surprise.jpg" alt="" aria-hidden="true" fetchpriority="high"><span class="surprise-count-badge"><?= (int)$availableSurprises ?></span><span class="mobile-surprise-copy"><strong>Découvre tes surprises du jour !</strong><small><?= (int)$availableSurprises ?> <?= $availableSurprises===1?'case prête':'cases à ouvrir' ?></small></span><span class="mobile-surprise-cta">Ouvrir ma case 🎁</span></a>
    <nav class="dashboard-shortcut-grid" aria-label="Découvrir SecretMe">
        <a href="<?= e(route('inbox')) ?>"><span class="shortcut-symbol shortcut-violet"><?= icon('message') ?></span><strong>Secrets<br>&amp; Vérités</strong></a>
        <a href="<?= e(route('moments')) ?>"><span class="shortcut-symbol shortcut-gold">▣</span><strong>Moments<br><small>Anniversaires</small></strong></a>
        <a href="<?= e(route('posts')) ?>"><span class="shortcut-symbol shortcut-pink">♧</span><strong>Entre Nous<br><small>Discussions</small></strong></a>
        <a href="<?= e(route('games')) ?>"><span class="shortcut-symbol shortcut-gold">♜</span><strong>Play<br><small>Jeux</small></strong></a>
        <a href="<?= e(route('activities')) ?>"><span class="shortcut-symbol shortcut-violet"><?= icon('flame') ?></span><strong>Activités<br><small>Sorties</small></strong></a>
        <a href="<?= e(route('albums')) ?>"><span class="shortcut-symbol shortcut-pink">▧</span><strong>Souvenirs<br><small>Albums</small></strong></a>
    </nav>
    <section class="mobile-upcoming-section"><div class="mobile-upcoming-heading"><div><span class="eyebrow">À ne pas manquer</span><h2>Prochains événements</h2></div><a href="<?= e(route('moments')) ?>">Voir tout <?= icon('arrow') ?></a></div>
        <?php if($nextEvent): $eventImage=$nextEvent['type']==='sortie'?'activity-beach.jpg':($nextEvent['type']==='anniversaire'?'dashboard-surprise.jpg':'calendar-sunset.jpg'); ?><a class="mobile-upcoming-card" href="<?= e(route('activity',['id'=>$nextEvent['id']])) ?>"><span class="upcoming-event-art" aria-hidden="true"><img src="<?= e($app['base_url']) ?>/assets/images/<?= e($eventImage) ?>" alt="" loading="lazy"></span><span><strong><?= e($nextEvent['titre']) ?></strong><small><?= e($nextEvent['date_affichee']) ?><?= $nextEvent['lieu']?' · '.e($nextEvent['lieu']):'' ?></small><small><?= (int)$nextEvent['participants'] ?> participant<?= (int)$nextEvent['participants']===1?'':'s' ?></small></span><span class="button button-small"><?= icon('arrow') ?></span></a><?php else: ?><a class="mobile-upcoming-empty" href="<?= e(route('activities')) ?>"><span>🎂</span><span><strong>Le prochain moment est à inventer.</strong><small>Propose une sortie ou ajoute une date à ton calendrier.</small></span><?= icon('arrow') ?></a><?php endif ?>
    </section>
    <header class="page-heading greeting-heading"><div><span class="eyebrow">Ton espace, à toi</span><h1>Salut <?= e($user['nom_affiche'] ?: $user['pseudonyme']) ?>.</h1><p>Un endroit calme pour les mots qui comptent.</p></div><a class="avatar avatar-large" href="<?= e(route('profile')) ?>" aria-label="Modifier mon profil"><?= avatar_initial($user) ?></a></header>
    <section class="share-banner">
        <div class="share-banner-copy"><span class="share-kicker">Ton lien SecretMe</span><h2>Laisse une porte ouverte.</h2><p>Partage ton lien pour recevoir un message anonyme, sans avoir à le demander.</p><div class="share-controls"><label class="share-url" id="profile-url" data-copy-value="<?= e(absolute_route('public-profile',['u'=>$user['pseudonyme']])) ?>">@<?= e($user['pseudonyme']) ?> · lien à partager</label><button class="button button-small" type="button" data-copy="profile-url">Copier le lien</button><a class="button button-small button-outline" href="<?= e(route('profile')) ?>">Options de partage</a></div></div>
        <div class="share-symbol" aria-hidden="true"><span class="symbol-ring"></span><span class="symbol-star">✦</span><span class="symbol-word">secret<br>well kept</span><?= brand_mark('share-mark') ?></div>
    </section>
    <div class="dashboard-grid">
        <section class="dashboard-main">
            <div class="section-head"><div><span class="eyebrow">Dans ta boîte</span><h2>Les derniers mots</h2></div><a class="quiet-link" href="<?= e(route('inbox')) ?>">Tout voir <?= icon('arrow') ?></a></div>
            <?php if ($recent): ?>
                <div class="message-list recent-list">
                <?php foreach ($recent as $item): ?>
                    <a class="message-row" href="<?= e(route('message',['id'=>$item['id']])) ?>"><span class="message-orb" style="--item-accent:<?= e($item['couleur']) ?>"><?= icon('message') ?></span><span class="message-copy"><span class="message-meta"><span class="category-label" style="--item-accent:<?= e($item['couleur']) ?>"><?= e($item['categorie']) ?></span><time><?= e(date('j M', strtotime($item['cree_le']))) ?></time></span><strong><?= e(mb_strimwidth($item['contenu'],0,80,'…')) ?></strong></span><?= icon('chevron') ?></a>
                <?php endforeach ?>
                </div>
            <?php else: ?>
                <div class="empty-state compact-empty"><span class="empty-glyph"><?= icon('message') ?></span><div><h3>Ta boîte est silencieuse pour l’instant.</h3><p>Partage ton lien pour recevoir ton premier secret.</p></div><a class="quiet-link" href="<?= e(route('profile')) ?>">Voir mon lien <?= icon('arrow') ?></a></div>
            <?php endif ?>
            <section class="question-block"><div class="question-shape" aria-hidden="true">“</div><div><span class="eyebrow">La question du jour</span><h3><?= e($question['question'] ?? 'Quel mot aimerais-tu entendre aujourd’hui ?') ?></h3><p>Prends un moment pour y penser. La réponse t’appartient.</p></div><a class="round-arrow" href="<?= e(route('truths')) ?>" aria-label="Découvrir les 3 vérités"><?= icon('arrow') ?></a></section>
        </section>
        <aside class="dashboard-aside">
            <section class="unread-panel"><span class="eyebrow">À découvrir</span><div class="unread-number"><?= str_pad((string)$unread,2,'0',STR_PAD_LEFT) ?></div><h3><?= $unread===1?'message non lu':'messages non lus' ?></h3><p>Des mots t’attendent, à ouvrir quand tu veux.</p><a href="<?= e(route('inbox',['filter'=>'non_lus'])) ?>">Ouvrir ma boîte <?= icon('arrow') ?></a></section>
            <section class="three-truths-mini"><div class="mini-gem">✦</div><span class="eyebrow">Une expérience SecretMe</span><h3>Les 3 vérités</h3><p>Un peu de douceur, de franchise et d’inattendu.</p><a class="text-link" href="<?= e(route('truths')) ?>">Explorer <?= icon('arrow') ?></a></section>
            <nav class="community-links" aria-label="Explorer la communauté"><span class="eyebrow">Ta communauté</span><div><a href="<?= e(route('stories')) ?>">Stories</a><a href="<?= e(route('posts')) ?>">Publications</a><a href="<?= e(route('polls')) ?>">Sondages</a></div></nav>
            <p class="privacy-note"><?= icon('lock') ?><span>L’anonymat concerne la personne qui reçoit ton message. Toi seul·e choisis de signer.</span></p>
        </aside>
    </div>
</div>
