<?php
$pageTitle='Action ou Vérité — Administration SecretMe';
$categoryNames=['couple'=>'Couple','amitie'=>'Amitié','mixte'=>'Mixte'];
$typeNames=['action'=>'Action','verite'=>'Vérité'];
$totalPages=max(1,(int)ceil($total/$perPage));
?>
<div class="page-wrap admin-game-page">
    <a class="calendar-back-link" href="<?= e(route('admin')) ?>"><?= icon('back') ?> Administration</a>
    <header class="page-heading"><div><span class="eyebrow">Banque de contenu</span><h1>Action ou Vérité</h1><p>Les questions publiées ici alimentent les prochaines grilles. Les parties en cours gardent leur version.</p></div><span class="heading-mark">⚡</span></header>

    <section class="av-admin-stats" aria-label="Statistiques de la banque">
        <article><span>Questions au total</span><strong><?= number_format((int)$summary['total'],0,',',' ') ?></strong></article>
        <article><span>Actives</span><strong><?= number_format((int)$summary['actives'],0,',',' ') ?></strong></article>
        <article><span>Désactivées</span><strong><?= number_format((int)$summary['inactives'],0,',',' ') ?></strong></article>
        <article><span>Actions</span><strong><?= number_format((int)$summary['actions'],0,',',' ') ?></strong></article>
        <article><span>Vérités</span><strong><?= number_format((int)$summary['verites'],0,',',' ') ?></strong></article>
    </section>

    <section class="av-category-grid" aria-label="Banques par catégorie">
        <?php foreach($categoryNames as $key=>$label): $stats=$byCategory[$key]??['total'=>0,'actives'=>0,'actions'=>0,'verites'=>0]; ?>
            <a class="av-category-stat av-category-<?= e($key) ?>" href="<?= e(route('game-questions',['categorie'=>$key])) ?>"><span><?= e($label) ?></span><strong><?= (int)$stats['actives'] ?> active<?= (int)$stats['actives']===1?'':'s' ?></strong><small><?= (int)$stats['actions'] ?> actions · <?= (int)$stats['verites'] ?> vérités · <?= (int)$availability[$key]['paires'] ?> paire<?= (int)$availability[$key]['paires']===1?'':'s' ?> jouable<?= (int)$availability[$key]['paires']===1?'':'s' ?></small></a>
        <?php endforeach ?>
    </section>

    <section class="av-schedule-panel">
        <div><span class="eyebrow">Numérotation</span><strong>Dernière réorganisation</strong><small><?= $schedule['last']?e(date('j M Y',strtotime($schedule['last']))):'Pas encore effectuée' ?></small><strong>Prochaine réorganisation</strong><small><?= e(date('j M Y · H:i',strtotime($schedule['next']))) ?></small></div>
        <form method="post" action="<?= e(route('game-question-action')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="horaire"><label for="av-renew-time">Chaque jour à</label><div><input id="av-renew-time" type="time" name="heure_renouvellement" value="<?= e(substr($schedule['time'],0,5)) ?>" required><button class="button button-small" type="submit">Enregistrer</button></div></form>
        <form method="post" action="<?= e(route('game-question-renew')) ?>" data-confirm="Créer une nouvelle grille pour chaque catégorie ? Les parties en cours gardent leur grille actuelle."><?= csrf_field() ?><button class="button button-outline button-small" type="submit">Réorganiser maintenant</button></form>
    </section>

    <?php if($editing): ?><section class="av-editor-panel" id="av-editor"><div class="section-head"><div><span class="eyebrow">Modification</span><h2>Modifier la question</h2></div><a class="button button-quiet button-small" href="<?= e(route('game-questions')) ?>">Annuler</a></div>
    <?php else: ?><details class="av-editor-panel" open><summary><span class="eyebrow">Écriture</span><strong>Ajouter une question ou un défi</strong><small>Le contenu est rédigé et validé par l’administration.</small></summary><?php endif ?>
        <form method="post" action="<?= e(route('game-question-action')) ?>" class="av-question-form"><?= csrf_field() ?><input type="hidden" name="action" value="enregistrer"><?php if($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif ?>
            <label>Catégorie<select name="categorie" required><?php foreach($categoryNames as $key=>$label): ?><option value="<?= e($key) ?>" <?= ($editing['categorie']??$category)===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
            <label>Type<select name="type_prompt" required><?php foreach($typeNames as $key=>$label): ?><option value="<?= e($key) ?>" <?= ($editing['type_prompt']??'verite')===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
            <label class="av-content-field">Question ou défi<textarea name="contenu" rows="3" maxlength="1000" minlength="3" required placeholder="Saisis le texte rédigé par l’administration."><?= e($editing['contenu']??'') ?></textarea></label>
            <section class="av-question-preview" aria-labelledby="av-preview-title">
                <span class="eyebrow" id="av-preview-title">Aperçu avant publication</span>
                <div class="av-preview-meta"><span data-av-preview-category><?= e($categoryNames[$editing['categorie']??$category]??'Couple') ?></span><span class="av-type-tag av-type-<?= e($editing['type_prompt']??'verite') ?>" data-av-preview-type><?= e($typeNames[$editing['type_prompt']??'verite']??'Vérité') ?></span></div>
                <p data-av-preview-content><?= e($editing['contenu']??'Le contenu apparaîtra ici.') ?></p>
            </section>
            <label class="av-active-field"><input type="checkbox" name="actif" value="1" <?= !isset($editing['actif'])||(int)$editing['actif']===1?'checked':'' ?>><span>Disponible dans les nouvelles grilles</span></label>
            <button class="button button-small" type="submit"><?= $editing?'Enregistrer les modifications':'Ajouter à la banque' ?></button>
        </form>
    <?php if(!$editing): ?></details><?php else: ?></section><?php endif ?>

    <section class="av-import-panel"><div><span class="eyebrow">Import en lot</span><h2>Importer un fichier CSV ou Excel</h2><p>La première ligne doit contenir les colonnes <code>categorie</code>, <code>type</code>, <code>contenu</code> et, si besoin, <code>actif</code>. Valeurs de catégorie : couple, amitie, mixte. Valeurs de type : action, verite. Les doublons annulent l’import et sont signalés par ligne.</p></div>
        <?php if($importErrors): ?><ul class="av-import-errors" role="alert"><?php foreach($importErrors as $error): ?><li><?= e($error) ?></li><?php endforeach ?></ul><?php endif ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(route('game-question-import')) ?>" class="av-import-form"><?= csrf_field() ?><label for="av-import-file">Fichier (.csv ou .xlsx, 5 Mo maximum)</label><input id="av-import-file" type="file" name="fichier" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required><button class="button button-outline button-small" type="submit">Valider et importer</button></form>
    </section>

    <section class="av-question-list">
        <div class="section-head"><div><span class="eyebrow">Questions existantes</span><h2><?= number_format($total,0,',',' ') ?> résultat<?= $total===1?'':'s' ?></h2></div></div>
        <nav class="av-category-tabs" aria-label="Filtrer par catégorie"><a class="<?= $category==='toutes'?'is-active':'' ?>" href="<?= e(route('game-questions')) ?>">Toutes</a><?php foreach($categoryNames as $key=>$label): ?><a class="<?= $category===$key?'is-active':'' ?>" href="<?= e(route('game-questions',['categorie'=>$key])) ?>"><?= e($label) ?></a><?php endforeach ?></nav>
        <form method="get" action="<?= e(route('game-questions')) ?>" class="av-filter-form"><?php if($category!=='toutes'): ?><input type="hidden" name="categorie" value="<?= e($category) ?>"><?php endif ?><label class="sr-only" for="av-type-filter">Type de contenu</label><select id="av-type-filter" name="type"><option value="tous">Actions et vérités</option><?php foreach($typeNames as $key=>$label): ?><option value="<?= e($key) ?>" <?= $type===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select><label class="sr-only" for="av-search">Rechercher une question</label><input id="av-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Rechercher dans le contenu"><button class="button button-small button-outline" type="submit">Filtrer</button></form>
        <?php if($questions): ?><div class="av-question-rows"><?php foreach($questions as $question): ?><article class="av-question-row"><div class="av-question-copy"><div><span class="av-type-tag av-type-<?= e($question['type_prompt']) ?>"><?= e($typeNames[$question['type_prompt']]) ?></span><span class="av-category-tag"><?= e($categoryNames[$question['categorie']]) ?></span><span class="av-status-tag <?= (int)$question['actif']?'is-active':'is-inactive' ?>"><?= (int)$question['actif']?'Active':'Désactivée' ?></span><small>N° <?= (int)$question['id'] ?> · <?= e(date('j M Y',strtotime($question['modifie_le']))) ?></small></div><p><?= e($question['contenu']) ?></p></div><div class="av-question-actions"><a class="button button-quiet button-small" href="<?= e(route('game-questions',['categorie'=>$category,'modifier'=>$question['id']])) ?>#av-editor">Modifier</a><form method="post" action="<?= e(route('game-question-action')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$question['id'] ?>"><input type="hidden" name="action" value="<?= (int)$question['actif']?'desactiver':'activer' ?>"><button class="button button-quiet button-small" type="submit"><?= (int)$question['actif']?'Désactiver':'Activer' ?></button></form><form method="post" action="<?= e(route('game-question-action')) ?>" data-confirm="Supprimer cette question ? Si une ancienne grille l’utilise, elle sera désactivée pour conserver l’historique."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$question['id'] ?>"><input type="hidden" name="action" value="supprimer"><button class="button button-quiet button-small is-danger" type="submit">Supprimer</button></form></div></article><?php endforeach ?></div>
        <?php else: ?><div class="empty-state compact-empty"><span class="empty-glyph"><?= icon('spark') ?></span><h2>Aucune question ne correspond.</h2><p>Ajoute du contenu ou modifie les filtres pour remplir la banque.</p></div><?php endif ?>
        <?php if($totalPages>1): ?><nav class="av-pagination" aria-label="Pages de résultats"><?php for($number=1;$number<=$totalPages;$number++): $params=array_filter(['categorie'=>$category==='toutes'?null:$category,'type'=>$type==='tous'?null:$type,'q'=>$search?:null,'page'=>$number===1?null:$number]); ?><a class="<?= $number===$page?'is-active':'' ?>" href="<?= e(route('game-questions',$params)) ?>" aria-current="<?= $number===$page?'page':'false' ?>"><?= $number ?></a><?php endfor ?></nav><?php endif ?>
    </section>
</div>
