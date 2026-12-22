<?php $pageTitle='Notifications — SecretMe'; ?>
<div class="page-wrap narrow-page">
    <header class="page-heading">
        <div>
            <span class="eyebrow">Quand tu le souhaites</span>
            <h1>Notifications</h1>
            <p>Les nouvelles importantes, sans bruit.</p>
        </div>
        <a class="quiet-link" href="<?= e(route('notifications-settings')) ?>"><?= icon('settings') ?> Préférences</a>
    </header>
    <?php if($notifications): ?>
        <div class="notification-list">
            <?php foreach($notifications as $item):
                $notificationQuery=[];
                $queryString=parse_url((string)($item['url']??''),PHP_URL_QUERY);
                if(is_string($queryString))parse_str($queryString,$notificationQuery);
                $notificationRoute=(string)($notificationQuery['r']??'');
                $notificationParams=[];
                $notificationLinkLabel='Ouvrir';
                switch($notificationRoute){
                    case 'chat':
                        $conversationId=(int)($notificationQuery['c']??0);
                        if($conversationId>0){$notificationParams=['c'=>$conversationId];$notificationLinkLabel='Ouvrir la conversation';}
                        break;
                    case 'message':
                        $messageId=(int)($notificationQuery['id']??0);
                        if($messageId>0){$notificationParams=['id'=>$messageId];$notificationLinkLabel='Lire le secret';}
                        break;
                    case 'sent-message':
                        $messageId=(int)($notificationQuery['id']??0);
                        if($messageId>0){$notificationParams=['id'=>$messageId];$notificationLinkLabel='Voir la réponse';}
                        break;
                    case 'reveals':
                        $notificationLinkLabel='Voir la révélation';
                        break;
                    case 'story-view':
                        $ownerId=(int)($notificationQuery['owner']??0);
                        $storyId=(int)($notificationQuery['id']??0);
                        if($ownerId>0){$notificationParams=['owner'=>$ownerId];if($storyId>0)$notificationParams['id']=$storyId;$notificationLinkLabel='Voir la story';}
                        break;
                }
                $notificationHref=$notificationRoute!==''&&($notificationRoute==='reveals'||$notificationParams)?route($notificationRoute,$notificationParams):null;
                $notificationIcon=match((string)$item['type']){'message','group_message','group_added'=>'message','revelation'=>'lock','story','reaction_story'=>'camera',default=>'spark'};
            ?>
                <article class="notification-row <?= $item['lu_le']?'':'is-new' ?>">
                    <span class="notification-icon"><?= icon($notificationIcon) ?></span>
                    <div>
                        <strong><?= e($item['titre']) ?></strong>
                        <p><?= e($item['contenu']) ?></p>
                        <time><?= e(date('j M · H:i',strtotime($item['cree_le']))) ?></time>
                        <?php if($notificationHref): ?><a class="quiet-link" href="<?= e($notificationHref) ?>"><?= e($notificationLinkLabel) ?> <?= icon('arrow') ?></a><?php endif ?>
                    </div>
                </article>
            <?php endforeach ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <span class="empty-glyph"><?= icon('bell') ?></span>
            <h2>Tu es à jour.</h2>
            <p>Les notifications importantes apparaîtront ici.</p>
            <a class="quiet-link" href="<?= e(route('notifications-settings')) ?>">Gérer mes préférences <?= icon('arrow') ?></a>
        </div>
    <?php endif ?>
</div>
