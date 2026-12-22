<?php
$pageTitle = 'Mon profil — SecretMe';
$profileAvatar = profile_avatar_url($user);
$profileLink = absolute_route('public-profile', ['u' => $user['pseudonyme']]);
$shareTemplates = [
    'curiosite' => 'J’ai envie de connaître ce que tu penses vraiment de moi. 💜',
    'franchise' => 'Un secret, une question, une vérité… écris-moi sans filtre.',
    'mystere' => 'À ton tour de lever un peu le mystère : que voulais-tu me dire ?',
];
$initialShareText = reset($shareTemplates);
$initialShareMessage = $initialShareText . "\n\nEnvoie-moi un message anonyme :\n" . $profileLink;
$whatsappShareUrl = 'https://wa.me/?text=' . rawurlencode($initialShareMessage);
$telegramShareUrl = 'https://t.me/share/url?url=' . rawurlencode($profileLink) . '&text=' . rawurlencode($initialShareText);
$facebookShareUrl = 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($profileLink);
?>
<div class="page-wrap narrow-page">
    <header class="page-heading">
        <div><span class="eyebrow">Ton espace public</span><h1>Mon profil</h1><p>Partage un peu de toi, à ta façon.</p></div>
        <span class="avatar avatar-large"><?php if($profileAvatar): ?><img src="<?= e($profileAvatar) ?>" alt="Photo de profil"><?php else: ?><?= avatar_initial($user) ?><?php endif ?></span>
    </header>

    <section class="profile-link-panel">
        <div><span class="eyebrow">Ton lien personnel</span><strong>@<?= e($user['pseudonyme']) ?></strong><small>Les personnes qui ont ce lien peuvent t’envoyer un secret.</small></div>
        <button class="button button-small" type="button" data-copy-value="<?= e($profileLink) ?>">Copier mon lien</button>
    </section>

    <section class="profile-share" data-profile-sharing
        data-profile-url="<?= e($profileLink) ?>"
        data-profile-name="<?= e($user['nom_affiche'] ?: $user['pseudonyme']) ?>"
        data-profile-pseudonym="<?= e($user['pseudonyme']) ?>">
        <header class="profile-share-heading">
            <span class="eyebrow">Une invitation à ta façon</span>
            <h2>Choisis tes mots</h2>
            <p>La personne qui ouvre ton lien peut t’écrire sans créer de compte.</p>
        </header>

        <div class="share-template-list" role="group" aria-label="Modèles de message">
            <?php $templateLabels = ['curiosite'=>'Curiosité','franchise'=>'Sans filtre','mystere'=>'Mystère']; foreach ($shareTemplates as $key => $text): ?>
                <button type="button" class="share-template-button" data-share-template="<?= e($text) ?>" aria-pressed="<?= $key === 'curiosite' ? 'true' : 'false' ?>"><?= e($templateLabels[$key]) ?></button>
            <?php endforeach ?>
        </div>

        <p class="share-message-preview" data-share-preview aria-live="polite"><?= e($initialShareText) ?> <span>Envoie-moi un message anonyme :</span> <strong><?= e($profileLink) ?></strong></p>

        <div class="profile-share-actions" aria-label="Partager le lien">
            <a class="share-network-button" data-share-network="whatsapp" href="<?= e($whatsappShareUrl) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
            <a class="share-network-button" data-share-network="facebook" href="<?= e($facebookShareUrl) ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
            <a class="share-network-button" data-share-network="telegram" href="<?= e($telegramShareUrl) ?>" target="_blank" rel="noopener noreferrer">Telegram</a>
            <button class="share-network-button" type="button" data-native-share>Partager…</button>
            <button class="share-network-button" type="button" data-copy-share-message>Copier le texte</button>
        </div>

        <div class="story-share-tools">
            <div><strong>Une carte pour tes Stories</strong><small>Format vertical, avec ton pseudonyme et ton lien.</small></div>
            <div class="story-share-buttons">
                <button class="button button-small button-outline" type="button" data-story-share="instagram">Instagram</button>
                <button class="button button-small button-outline" type="button" data-story-share="snapchat">Snapchat</button>
                <button class="button button-small" type="button" data-story-download>Télécharger la carte</button>
            </div>
            <p>Le menu de partage dépend des applications installées. Sinon, télécharge la carte et ajoute-la manuellement à ta Story.</p>
        </div>
        <p class="profile-share-status" data-share-status role="status" aria-live="polite"></p>
    </section>

    <form method="post" enctype="multipart/form-data" class="settings-form">
        <?= csrf_field() ?>
        <label>Photo de profil <span class="optional">JPEG, PNG ou WebP · 6 Mo maximum</span><input type="file" name="avatar" accept="image/jpeg,image/png,image/webp"></label>
        <?php if($profileAvatar): ?><label class="setting-toggle"><span><strong>Supprimer ma photo</strong><small>Ton profil affichera de nouveau ton initiale.</small></span><input type="checkbox" name="supprimer_avatar" value="1"><i></i></label><?php endif ?>
        <label>Nom affiché<input name="nom_affiche" maxlength="80" required value="<?= e($user['nom_affiche']) ?>"></label>
        <label>À propos de toi <span class="optional">280 caractères max.</span><textarea name="biographie" maxlength="280" rows="4" placeholder="Quelques mots, si tu en as envie."><?= e($user['biographie']) ?></textarea></label>
        <label>Pays<input name="pays" maxlength="80" value="<?= e($user['pays']) ?>" placeholder="Côte d’Ivoire"></label>
        <label class="setting-toggle"><span><strong>Recevoir de nouveaux secrets</strong><small>Tu peux mettre ta boîte en pause à tout moment.</small></span><input type="checkbox" name="messages_ouverts" value="1" <?= (int)($user['messages_ouverts']??1)?'checked':'' ?>><i></i></label>
        <label class="setting-toggle"><span><strong>Afficher ma présence</strong><small>Les personnes avec qui tu partages une conversation peuvent voir si tu es en ligne et ta dernière activité.</small></span><input type="checkbox" name="presence_visible" value="1" <?= (int)($user['presence_visible']??1)?'checked':'' ?>><i></i></label>
        <label>Qui peut t’identifier ?
            <select name="qui_peut_identifier">
                <option value="tout_le_monde" <?= $identificationPreferences['qui_peut_identifier']==='tout_le_monde'?'selected':'' ?>>Tout le monde</option>
                <option value="contacts" <?= $identificationPreferences['qui_peut_identifier']==='contacts'?'selected':'' ?>>Mes contacts de discussion</option>
                <option value="personne" <?= $identificationPreferences['qui_peut_identifier']==='personne'?'selected':'' ?>>Personne</option>
            </select>
        </label>
        <label class="setting-toggle"><span><strong>Valider les identifications avant leur affichage</strong><small>Les identifications reçues resteront privées jusqu’à ton approbation.</small></span><input type="checkbox" name="validation_identification" value="1" <?= (int)$identificationPreferences['validation_requise']===1?'checked':'' ?>><i></i></label>
        <button class="button button-large" type="submit">Enregistrer mon profil</button>
    </form>
    <p class="settings-footer-link"><a href="<?= e(route('security')) ?>">Mot de passe et suppression du compte <?= icon('arrow') ?></a></p>
</div>
