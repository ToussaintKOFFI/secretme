<?php $pageTitle='Ta surprise — SecretMe'; ?>
<div class="page-wrap surprise-reveal-page">
    <a class="surprise-back-link" href="<?= e(route('surprises')) ?>"><?= icon('back') ?> Toutes les cases</a>
    <section class="reveal-scene">
        <div class="reveal-confetti" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>
        <div class="reveal-heart" aria-hidden="true">♥</div>
        <article class="reveal-letter">
            <span class="letter-case">Case <?= (int)$surprise['numero_case'] ?> · <?= e(ucfirst($surprise['categorie'])) ?></span>
            <p class="letter-message"><?= nl2br(e($surprise['contenu'])) ?></p>
            <span class="letter-signature">— Un mot anonyme, pour toi</span>
        </article>
        <div class="reveal-flowers" aria-hidden="true">✿</div>
        <div class="reveal-actions">
            <form method="post" action="<?= e(route('surprise-react')) ?>"><?= csrf_field() ?><input type="hidden" name="surprise_id" value="<?= (int)$surprise['id'] ?>"><input type="hidden" name="reaction" value="coeur"><button class="button reveal-react" type="submit"><?= !empty($surprise['reaction'])?'Tu as aimé':'Réagir' ?> <?= !empty($surprise['reaction'])?'💜':'❤️' ?></button></form>
            <button class="button button-outline reveal-share" type="button" data-share-text="<?= e($surprise['contenu']) ?>">Partager <?= icon('arrow') ?></button>
        </div>
    </section>
</div>
