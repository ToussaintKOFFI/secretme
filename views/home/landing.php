<?php $pageTitle='SecretMe — Ose dire. Reste anonyme.'; ?>
<section class="mobile-splash" aria-labelledby="mobile-splash-title">
    <img class="splash-city" src="<?= e($app['base_url']) ?>/assets/images/auth-mobile-bg-love.jpg" alt="" aria-hidden="true" fetchpriority="low">
    <div class="splash-waves" aria-hidden="true"><i></i><i></i><i></i></div>
    <div class="splash-mark-wrap"><?= brand_mark('splash-mark') ?></div>
    <h1 id="mobile-splash-title">Secret<span>Me</span></h1>
    <p>Dis. Reste anonyme.<br>Découvre la vérité.</p>
    <a class="button button-large splash-cta" href="<?= e(route('register')) ?>">Commencer <?= icon('arrow') ?></a>
    <small>Une communauté africaine qui se confie en toute liberté 🌍</small>
</section>
<section class="mobile-trust-strip" aria-label="Les engagements SecretMe"><span><?= icon('shield') ?> Anonymat garanti</span><span><?= icon('bell') ?> Notifications Push</span><span><?= icon('diamond') ?> Les 3 vérités</span><span><?= icon('star') ?> Défis quotidiens</span></section>
<section class="hero-wrap">
    <div class="hero-copy">
        <span class="eyebrow"><span class="eyebrow-dot"></span> Tes mots, ton espace</span>
        <h1>Ose dire.<br><span>Reste anonyme.</span></h1>
        <p>Les pensées qu’on garde pour soi méritent parfois d’être entendues. Reçois des mots sincères, partage les tiens et découvre <em>les 3 vérités</em>.</p>
        <div class="hero-actions"><a class="button button-large" href="<?= e(route('register')) ?>">Commencer <?= icon('arrow') ?></a><a class="quiet-link" href="<?= e(route('about')) ?>">Découvrir SecretMe</a></div>
        <div class="hero-note"><?= icon('shield') ?><span>Ton identité reste cachée, sauf si tu choisis de la partager.</span></div>
    </div>
    <div class="hero-art" aria-label="Aperçu de l’application SecretMe">
        <div class="art-orbit orbit-one"></div><div class="art-orbit orbit-two"></div>
        <div class="phone-mockup">
            <div class="phone-top"><span>9:41</span><span class="phone-status"><i></i><i></i><i></i></span></div>
            <div class="mock-brand"><?= brand_mark() ?><strong>Secret<span>Me</span></strong><span class="mock-avatar">S</span></div>
            <div class="mock-greeting"><small>TON SECRET DU JOUR</small><h3>Un mot peut tout changer.</h3><p>Chaque message commence par le courage d’une personne.</p><span class="mock-action">Découvrir <b>↗</b></span></div>
            <div class="mock-section"><div><strong>Ta boîte secrète</strong><small>Un espace rien qu’à toi</small></div><span class="mock-count">03</span></div>
            <div class="mock-message"><span class="mock-chat">···</span><div><strong>Un message t’attend</strong><small>Quelqu’un pense à toi.</small></div><b>›</b></div>
            <div class="mock-tiles"><div><?= icon('spark') ?><small>Les 3<br>vérités</small></div><div><?= icon('star') ?><small>Défi<br>du jour</small></div><div><?= icon('user') ?><small>Mon<br>profil</small></div></div>
            <div class="mock-tabs"><span>⌂<small>Accueil</small></span><span>◌<small>Messages</small></span><span>✧<small>Défis</small></span><span>○<small>Profil</small></span></div>
        </div>
        <div class="floating-note note-top"><span class="note-gem">✦</span><span><small>SecretMe</small><strong>Un nouveau secret t’attend</strong></span></div>
        <div class="floating-note note-bottom"><span class="note-face">S</span><span><small>Vérité douce</small><strong>Tu rends les choses plus belles.</strong></span></div>
        <div class="art-caption">Une communauté qui s’écoute.</div>
    </div>
</section>
<section class="landing-strip" aria-label="Ce que tu peux faire"><div><span class="strip-symbol">01</span><strong>Reçois des mots sincères</strong><small>Un lien simple à partager.</small></div><div><span class="strip-symbol">02</span><strong>Réponds à ton rythme</strong><small>Chaque échange reste le tien.</small></div><div><span class="strip-symbol">03</span><strong>Choisis ce que tu révèles</strong><small>Le consentement passe d’abord.</small></div></section>
<section class="landing-bottom"><p>Trois façons de dire ce qui compte.</p><a href="<?= e(route('truths')) ?>">Explorer les 3 vérités <?= icon('arrow') ?></a></section>
