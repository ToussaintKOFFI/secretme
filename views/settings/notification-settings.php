<?php
$pageTitle='Paramètres des notifications — SecretMe';
$labels=[
    'nouveaux_messages'=>['Nouveaux messages','Un nouveau secret attend dans ta boîte.'],
    'stories'=>['Stories','Une nouvelle story est partagée par tes contacts.'],
    'identifications'=>['Identifications','Une personne t’identifie dans une publication ou une Story.'],
    'reponses'=>['Réponses','Une réponse arrive dans ta conversation.'],
    'reactions'=>['Réactions','Les réactions aux secrets partagés.'],
    'revelations'=>['Révélations','Les demandes et leurs réponses.'],
    'defis'=>['Défis du jour','Les nouvelles questions et invitations.'],
];
?>
<div class="page-wrap narrow-page notification-settings-page">
    <section class="push-card" data-push-settings data-vapid-key="<?= e($pushPublicKey) ?>" data-push-ready="<?= $pushEnabled?'1':'0' ?>" data-push-count="<?= (int)$pushCount ?>">
        <span class="push-bell-icon"><?= icon('bell') ?></span>
        <h1>Active les notifications</h1>
        <p>Reçois tes nouveaux messages, tes défis et tes surprises, même quand SecretMe n’est pas ouvert.</p>
        <p class="push-sound-note">Un son discret joue quand l’application est ouverte. En arrière-plan, le son dépend des réglages de ton téléphone.</p>
        <button class="button button-full button-large" type="button" data-push-enable>Autoriser les notifications</button>
        <button class="button button-full button-muted" type="button" data-push-disable hidden>Désactiver sur cet appareil</button>
        <div class="push-status" data-push-status role="status" aria-live="polite"><?= $pushCount>0?'Notifications actives sur cet appareil.':'' ?></div>
        <?php if($pushCount>0): ?><form method="post" action="<?= e(route('push-test')) ?>" class="push-test-form"><?= csrf_field() ?><button class="text-link" type="submit">M’envoyer une notification test <?= icon('arrow') ?></button></form><?php endif ?>
        <a class="push-later" href="<?= e(route('settings')) ?>">Plus tard</a>
    </section>
    <form method="post" class="notification-preferences settings-form">
        <h2>Ce que tu veux recevoir</h2><?= csrf_field() ?>
        <?php foreach($labels as $key=>[$title,$description]): ?><label class="setting-toggle"><span><strong><?= e($title) ?></strong><small><?= e($description) ?></small></span><input type="checkbox" name="<?= e($key) ?>" value="1" <?= !array_key_exists($key,$preferences)||(int)$preferences[$key]?'checked':'' ?>><i></i></label><?php endforeach ?>
        <label class="setting-toggle sound-setting"><span><strong>Sonnerie dans l’application</strong><small>Un petit signal quand SecretMe est ouvert.</small></span><input type="checkbox" name="sonnerie" value="1" data-sound-preference <?= !array_key_exists('sonnerie',$preferences)||(int)$preferences['sonnerie']?'checked':'' ?>><i></i></label>
        <button class="button button-large" type="submit">Enregistrer mes choix</button>
    </form>
</div>
