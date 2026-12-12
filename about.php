<?php
$pageTitle    = 'À propos';
$pageSubtitle = 'Découvrez SmartSentiment';

$fonctions = [
    ['fa-bar-chart',   'Analyse des sentiments',  "Découvrez l'opinion générale de vos commentaires."],
    ['fa-file-text-o', 'Analyse de fichiers CSV', 'Téléchargez votre fichier et obtenez des résultats détaillés.'],
    ['fa-smile-o',     'Détection du sarcasme',   'Identifiez les commentaires ironiques et sarcastiques.'],
    ['fa-bolt',        'Rapidité et précision',   'Des résultats fiables en quelques secondes.'],
];

ob_start();
?>
<style>
    .about p + p { margin-top: 14px; }
    .feature { text-align: center; }
    .feature i { font-size: 28px; color: var(--primary); }
    .feature h3 { font-size: 16px; margin: 10px 0 6px; }
    .feature p { font-size: 14px; color: var(--muted); }
    .infos { list-style: none; }
    .infos li { margin-bottom: 10px; overflow-wrap: anywhere; }
    .infos i { width: 24px; color: var(--primary); }
    .infos a { color: var(--primary); }
</style>

<section class="card about" style="margin-bottom:20px">
    <h2 class="card-title">Notre application</h2>
    <p>SmartSentiment est une application web intelligente qui permet d'analyser les commentaires et les avis des clients grâce à l'intelligence artificielle. Elle détecte automatiquement le sentiment derrière chaque texte : positif, négatif, neutre ou sarcastique.</p>
    <p>Que ce soit pour un opérateur télécom, une marque ou tout autre service, SmartSentiment vous aide à mieux comprendre la voix de vos clients et à prendre des décisions éclairées.</p>
</section>

<section class="card" style="margin-bottom:20px">
    <h2 class="card-title">Nos fonctionnalités</h2>
    <div class="grid grid-4" style="margin-bottom:0">
        <?php foreach ($fonctions as [$icone, $titre, $texte]): ?>
            <div class="card feature">
                <i class="fa <?= $icone ?>" aria-hidden="true"></i>
                <h3><?= htmlspecialchars($titre) ?></h3>
                <p><?= htmlspecialchars($texte) ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="card">
    <h2 class="card-title">Contact</h2>
    <ul class="infos">
        <li><i class="fa fa-envelope" aria-hidden="true"></i> Contactez-nous : <a href="mailto:contact@smartsentiment.ma">contact@smartsentiment.ma</a></li>
        <li><i class="fa fa-github" aria-hidden="true"></i> GitHub : <a href="https://github.com/Markoo-hub/SmartSentiment" target="_blank" rel="noopener">SmartSentiment.Repo</a></li>
    </ul>
    <p><em>Merci d'utiliser SmartSentiment !</em></p>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';