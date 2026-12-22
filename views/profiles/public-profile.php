<?php
$pageTitle='Envoyer un secret à @'.$profile['pseudonyme'].' — SecretMe';
$pageDescription='Envoie un message anonyme à @'.$profile['pseudonyme'].' sur SecretMe.';
$pageUrl=absolute_route('public-profile',['u'=>$profile['pseudonyme']]);
$profileAvatar=profile_avatar_url($profile);
$profileAvatarAllowed=$profileAvatar!==null;
$pageImage=is_string($profileAvatar)&&preg_match('~^https://~i',$profileAvatar)===1?$profileAvatar:null;
?>
<section class="public-profile-wrap">
    <a class="back-link" href="<?= e(route('home')) ?>"><?= icon('back') ?> SecretMe</a>
    <div class="public-profile-intro"><span class="avatar avatar-profile"><?php if($profileAvatarAllowed): ?><img src="<?= e($profileAvatar) ?>" alt="Photo de <?= e($profile['nom_affiche']) ?>"><?php else: ?><?= e(mb_strtoupper(mb_substr($profile['nom_affiche'],0,1))) ?><?php endif ?></span><span class="profile-spark" aria-hidden="true">✦</span><h1>Un mot pour <?= e($profile['nom_affiche']) ?>.</h1><p>@<?= e($profile['pseudonyme']) ?><?= $profile['pays']?' · '.e($profile['pays']):'' ?></p><?php if($profile['biographie']): ?><p class="profile-bio"><?= e($profile['biographie']) ?></p><?php endif ?></div>
    <?php if (!(int)$profile['messages_ouverts']): ?><div class="empty-state"><span class="empty-glyph"><?= icon('lock') ?></span><h2>Les messages sont en pause.</h2><p>Cette personne n’accepte pas de nouveaux secrets pour le moment.</p></div>
    <?php else: ?><form method="post" action="<?= e(route('send-message')) ?>" class="send-secret-form">
        <?= csrf_field() ?><input type="hidden" name="destinataire_id" value="<?= (int)$profile['id'] ?>"><input type="hidden" name="pseudo" value="<?= e($profile['pseudonyme']) ?>">
        <div class="form-section-title"><span class="eyebrow">Choisis ton intention</span><h2>Les 3 vérités</h2></div>
        <fieldset class="truth-choice-set"><legend class="sr-only">Type de message</legend><?php foreach($types as $index=>$type): ?><label class="truth-choice <?= $index===0?'is-selected':'' ?>" style="--truth-accent:<?= e($type['couleur']) ?>"><input type="radio" name="type_verite_id" value="<?= (int)$type['id'] ?>" <?= $index===0?'checked':'' ?>><span class="choice-gem"><?= ['✦','◈','✧'][$index%3] ?></span><strong><?= e($type['nom']) ?></strong><small><?= e($type['description']) ?></small></label><?php endforeach ?></fieldset>
        <label class="message-label" for="secret-content"><span>Ton message</span><span class="character-count"><b data-count="secret-content">0</b> / 1000</span></label><textarea id="secret-content" name="contenu" maxlength="1000" minlength="2" rows="5" required placeholder="Écris ce que tu n’as pas encore osé dire…"></textarea>
        <details class="sign-option"><summary><span class="sign-mark">✍</span><span><strong>Signer mon secret</strong><small>Ton choix, sans pression.</small></span><span class="optional">facultatif</span></summary><label class="sign-input">Le nom que tu souhaites partager<input name="signature" maxlength="80" placeholder="Ton prénom ou ton pseudonyme"></label><input type="hidden" name="signer" value="0" data-sign-state><label class="check-line sign-check"><input type="checkbox" data-sign-toggle><span>J’accepte que ce nom soit visible avec mon message.</span></label></details>
        <button class="button button-full button-large" type="submit">Envoyer mon secret <?= icon('arrow') ?></button><p class="privacy-note centered"><?= icon('lock') ?> Ton identité reste cachée, à moins que tu choisisses de signer.<?php if(!$viewer): ?> Sans compte, tu ne pourras pas recevoir la réponse dans l’application.<?php endif ?></p>
    </form><?php endif ?>
</section>
