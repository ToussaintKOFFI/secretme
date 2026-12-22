<?php $pageTitle='Surprises du jour — SecretMe'; ?>
<div class="page-wrap surprises-page">
    <header class="page-heading moments-heading"><div><span class="eyebrow">Une attention pour toi</span><h1>Les surprises du jour</h1><p>Douze petites cases, douze mots à découvrir à ton rythme.</p></div><span class="heading-mark">✦</span></header>
    <section class="surprise-cover">
        <div class="gift-art gift-art-large" aria-hidden="true"><span class="gift-lid"></span><span class="gift-box"></span><i class="gift-ribbon"></i><b class="gift-bow"></b><em class="gift-spark spark-one">✦</em><em class="gift-spark spark-two">✧</em></div>
        <div><span class="surprise-kicker">Ta parenthèse SecretMe</span><h2><?= (int)$available ?> <?= $available===1?'case à ouvrir':'cases à ouvrir' ?></h2><p>Un compliment, une vérité douce ou une petite surprise pensée pour égayer ta journée.</p></div>
    </section>
    <div class="surprise-grid" aria-label="Les douze cases du jour">
        <?php foreach($cases as $item): $isOpen=!empty($item['ouverte_le']); ?>
        <article class="surprise-tile <?= $isOpen?'is-open':'' ?> <?= (int)$item['numero_case']===7?'is-featured':'' ?>">
            <?php if($isOpen): ?><a class="surprise-tile-link" href="<?= e(route('surprise',['id'=>$item['id']])) ?>" aria-label="Revoir la surprise numéro <?= (int)$item['numero_case'] ?>"><?php else: ?><form method="post" action="<?= e(route('surprise-open')) ?>" class="surprise-tile-form"><?= csrf_field() ?><input type="hidden" name="surprise_id" value="<?= (int)$item['id'] ?>"><button type="submit" aria-label="Ouvrir la case numéro <?= (int)$item['numero_case'] ?>"><?php endif ?>
                <span class="tile-number"><?= str_pad((string)$item['numero_case'],2,'0',STR_PAD_LEFT) ?></span><span class="tile-gift" aria-hidden="true"><?= $isOpen?'✧':'🎁' ?></span><small><?= $isOpen?'Découverte':'Ouvrir' ?></small>
            <?php if($isOpen): ?></a><?php else: ?></button></form><?php endif ?>
        </article>
        <?php endforeach ?>
    </div>
    <p class="surprise-privacy"><?= icon('lock') ?> Chaque surprise reste dans ton espace personnel.</p>
</div>
