<?php
$pageTitle = 'SmartSentiment';
$fitScreen = true;   // dashboard : tout tient dans l'écran sans scroll
require_once __DIR__ . '/config.php';

function appeler_api(string $texte): ?array {
    $ch = curl_init(API_URL . '/predict');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-API-Key: ' . API_KEY],
        CURLOPT_POSTFIELDS     => json_encode(['texte' => $texte], JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $rep  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($rep !== false && $code === 200) ? json_decode($rep, true) : null;
}

function normaliser(string $v): string {
    return str_replace(['é', 'è', 'ê'], 'e', mb_strtolower(trim($v)));
}

function compter(PDO $pdo, string $where = ''): array {
    $l = $pdo->query("SELECT COUNT(*) t,
            COALESCE(SUM(sentiment = 'positif'), 0) p,
            COALESCE(SUM(sentiment = 'negatif'), 0) n,
            COALESCE(SUM(sentiment = 'neutre'), 0) u,
            COALESCE(SUM(sarcasme = 1), 0) s
        FROM commentaires WHERE confiance_sentiment IS NOT NULL $where")->fetch();
    return array_map('intval', $l);
}

function pourcent(array $l, string $k): int {
    return $l['t'] > 0 ? (int)round($l[$k] * 100 / $l['t']) : 0;
}

function variation(?array $a, ?array $b, string $k): ?int {
    if (!$a || !$b || $a['t'] === 0 || $b['t'] === 0) {
        return null;
    }
    return pourcent($a, $k) - pourcent($b, $k);
}

$resultat = [];
$erreur   = '';
$saisie   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saisie = trim($_POST['commentaire'] ?? '');

    if ($saisie === '') {
        $erreur = 'Veuillez saisir un commentaire.';
    } elseif (strlen($saisie) > 5000) {
        $erreur = 'Le commentaire est trop long.';
    } else {
        try {
            $api = appeler_api($saisie);

            if ($api) {
                $correspondance = [
                    'positif' => 'positif', 'positive' => 'positif', 'pos' => 'positif',
                    'negatif' => 'negatif', 'negative' => 'negatif', 'neg' => 'negatif',
                    'neutre'  => 'neutre',  'neutral'  => 'neutre',
                ];
                $sentiment = $correspondance[normaliser((string)$api['sentiment'])] ?? null;
                $sarcasme  = in_array(normaliser((string)$api['sarcasme']), ['oui', '1', 'true', 'yes', 'sarcastic', 'sarcastique'], true) ? 1 : 0;

                $req = $pdo->prepare('INSERT INTO commentaires (texte, sentiment, confiance_sentiment, sarcasme, confiance_sarcasme) VALUES (?, ?, ?, ?, ?)');
                $req->execute([$saisie, $sentiment, $api['confiance_sentiment'], $sarcasme, $api['confiance_sarcasme']]);
            } else {
                $req = $pdo->prepare('INSERT INTO commentaires (texte) VALUES (?)');
                $req->execute([$saisie]);
                $erreur = "Le service d'analyse est momentanément indisponible.";
            }

            if ($erreur === '') {
                header('Location: index.php?id=' . $pdo->lastInsertId());
                exit;
            }
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $erreur = "L'enregistrement a échoué.";
        }
    }
}

if (isset($_GET['id'])) {
    $req = $pdo->prepare('SELECT * FROM commentaires WHERE id = ?');
    $req->execute([(int)$_GET['id']]);
    $ligne = $req->fetch();

    if ($ligne) {
        $saisie = $ligne['texte'];
        $noms = ['positif' => 'Positif', 'negatif' => 'Négatif', 'neutre' => 'Neutre'];
        $resultat = [
            'sentiment'      => $noms[$ligne['sentiment']] ?? '—',
            'conf_sentiment' => $ligne['confiance_sentiment'],
            'sarcasme'       => $ligne['sarcasme'] === null ? '—' : ($ligne['sarcasme'] ? 'Oui' : 'Non'),
            'conf_sarcasme'  => $ligne['confiance_sarcasme'],
        ];
    }
}

$colonnes = $pdo->query('SHOW COLUMNS FROM commentaires')->fetchAll(PDO::FETCH_COLUMN);
$colDate  = null;
foreach (['date_creation', 'created_at', 'date_analyse', 'date_commentaire', 'date'] as $c) {
    if (in_array($c, $colonnes, true)) {
        $colDate = $c;
        break;
    }
}

$glob  = compter($pdo);
$stats = [
    'positif'  => pourcent($glob, 'p'),
    'negatif'  => pourcent($glob, 'n'),
    'neutre'   => pourcent($glob, 'u'),
    'sarcasme' => pourcent($glob, 's'),
    'total'    => $glob['t'],
];

$aujourdhui = $colDate ? compter($pdo, "AND DATE($colDate) = CURDATE()") : null;
$avant      = $colDate ? compter($pdo, "AND DATE($colDate) < CURDATE()") : null;

$cartes = [
    ['val' => $stats['positif'],  'label' => 'Commentaires positifs',     'couleur' => '#15803d', 'var' => variation($aujourdhui, $avant, 'p')],
    ['val' => $stats['negatif'],  'label' => 'Commentaires négatifs',     'couleur' => '#b91c1c', 'var' => variation($aujourdhui, $avant, 'n')],
    ['val' => $stats['neutre'],   'label' => 'Commentaires neutres',      'couleur' => '#6b7280', 'var' => variation($aujourdhui, $avant, 'u')],
    ['val' => $stats['sarcasme'], 'label' => 'Commentaires sarcastiques', 'couleur' => '#4338ca', 'var' => variation($aujourdhui, $avant, 's')],
];

$finPositif = $stats['positif'];
$finNegatif = $finPositif + $stats['negatif'];
$donut = $stats['total'] > 0
    ? "conic-gradient(#15803d 0 {$finPositif}%, #b91c1c {$finPositif}% {$finNegatif}%, #9ca3af {$finNegatif}% 100%)"
    : '#e5e7eb';

$courbe = [];
if ($colDate) {
    $periodes = [
        "Aujourd'hui"  => "AND DATE($colDate) = CURDATE()",
        'Hier'         => "AND DATE($colDate) = CURDATE() - INTERVAL 1 DAY",
        'Cette semaine' => "AND YEARWEEK($colDate, 1) = YEARWEEK(CURDATE(), 1)",
        'Ce mois'      => "AND YEAR($colDate) = YEAR(CURDATE()) AND MONTH($colDate) = MONTH(CURDATE())",
    ];
    foreach ($periodes as $nom => $where) {
        $courbe[$nom] = pourcent(compter($pdo, $where), 's');
    }
}

$maxY = 50;
if ($courbe) {
    $maxY = max(50, (int)(ceil(max($courbe) / 25) * 25));
}
$gx0 = 70; $gx1 = 570; $gy0 = 30; $gy1 = 180;
$yDe = fn(int $v): float => $gy1 - ($gy1 - $gy0) * $v / $maxY;
$points = [];
$i = 0;
$n = count($courbe);
foreach ($courbe as $nom => $taux) {
    $x = $n > 1 ? $gx0 + ($gx1 - $gx0) * $i / ($n - 1) : ($gx0 + $gx1) / 2;
    $points[] = ['nom' => $nom, 'taux' => $taux, 'x' => $x, 'y' => $yDe($taux)];
    $i++;
}
$trace = implode(' ', array_map(fn($p) => round($p['x'], 1) . ',' . round($p['y'], 1), $points));

$barres = [];
if ($colDate) {
    $jours = [];
    for ($k = 6; $k >= 0; $k--) {
        $jours[date('Y-m-d', strtotime("-$k day"))] = 0;
    }
    $lignes = $pdo->query("SELECT DATE($colDate) d, ROUND(100 * SUM(sarcasme = 1) / COUNT(*)) t
        FROM commentaires WHERE confiance_sentiment IS NOT NULL AND DATE($colDate) >= CURDATE() - INTERVAL 6 DAY
        GROUP BY d")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($lignes as $d => $t) {
        if (isset($jours[$d])) {
            $jours[$d] = (int)$t;
        }
    }
    $barres = array_values($jours);
}
$maxBarre = $barres ? max(max($barres), 1) : 1;

$couleurSent = ['Positif' => '#15803d', 'Négatif' => '#b91c1c', 'Neutre' => '#6b7280'];
$couleurSarc = ['Oui' => '#4338ca', 'Non' => '#374151'];
$cs = $resultat ? ($couleurSent[$resultat['sentiment']] ?? '#6b7280') : '#6b7280';
$cc = $resultat ? ($couleurSarc[$resultat['sarcasme']] ?? '#6b7280') : '#6b7280';

ob_start();
?>
<style>
    /* Conteneur du dashboard : colonne de 3 rangées */
    .dash { display: flex; flex-direction: column; gap: 12px; }
    .row { display: grid; gap: 14px; }
    .r4 { grid-template-columns: repeat(4, 1fr); }
    .r-chart { grid-template-columns: 1fr 1.35fr; }
    .r-half { grid-template-columns: 1fr 1fr; }
    @media (max-width: 900px) {
        .r4 { grid-template-columns: repeat(2, 1fr); }
        .r-chart, .r-half { grid-template-columns: 1fr; }
    }
    @media (max-width: 480px) { .r4 { grid-template-columns: 1fr; } }

    /* Cartes KPI compactes */
    .kpi { position: relative; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 18px 22px 8px; display: flex; flex-direction: column; }
    .kpi::before { content: ''; position: absolute; top: 0; left: 22px; right: 22px; height: 4px; background: var(--c); }
    .kpi strong { font-size: 1.9rem; line-height: 1.1; color: #111827; }
    .kpi span { color: #4b5563; margin-top: 2px; font-size: .92rem; }
    .kpi em { font-style: normal; font-size: .85rem; margin-top: 2px; align-self: flex-end; color: var(--c); }

    .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px 18px; display: flex; flex-direction: column; min-height: 0; min-width: 0; overflow: hidden; }
    .panel h2 { font-size: 1.05rem; color: #111827; margin-bottom: 6px; flex-shrink: 0; }

    .donut-box { flex: 1; min-height: 0; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 28px; }
    .donut { width: clamp(100px, 17vh, 160px); height: clamp(100px, 17vh, 160px); border-radius: 50%; display: flex; align-items: center; justify-content: center; }
    .donut span { width: 50%; height: 50%; border-radius: 50%; background: #fff; display: flex; align-items: center; justify-content: center; font-weight: bold; color: #111827; }
    .legend { list-style: none; padding: 0; margin: 0; }
    .legend li { display: flex; align-items: center; margin: 8px 0; font-size: 1rem; color: #111827; }
    .legend li::before { content: ''; width: 14px; height: 14px; border-radius: 3px; margin-right: 10px; background: var(--c); }

    .chart-box { flex: 1; min-height: 190px; min-width: 0; }
    .chart { width: 100%; height: 100%; display: block; }
    .chart text { font-family: inherit; fill: #4b5563; font-size: 14px; }
    .empty { color: #6b7280; text-align: center; padding: 40px 10px; }

    /* Blocs du bas */
    .col { display: flex; flex-direction: column; min-height: 0; min-width: 0; }
    .bloc-titre { background: #1f2937; color: #fff; font-size: 1.1rem; padding: 10px 20px; border-radius: 8px 8px 0 0; flex-shrink: 0; }
    .bloc { flex: 1; min-height: 0; overflow: hidden; background: #fff; border: 1px solid #e5e7eb; border-top: 0; border-radius: 0 0 8px 8px; padding: 10px 16px 12px; display: flex; flex-direction: column; }
    .bloc label { font-size: .92rem; }
    .bloc textarea { width: 100%; border: 1px solid #9ca3af; border-radius: 6px; padding: 8px 12px; font: inherit; height: 54px; min-height: 54px; resize: none; box-sizing: border-box; margin-top: 4px; }
    .bouton { display: inline-block; align-self: flex-start; background: #4338ca; color: #fff; border: 0; border-radius: 6px; padding: 9px 22px; font: inherit; font-weight: bold; cursor: pointer; margin: 10px 0; }
    .res { display: grid; grid-template-columns: 1fr 1fr; border: 1px solid #e5e7eb; border-radius: 6px; background: #f9fafb; padding: 8px 0; text-align: center; font-size: .92rem; }
    .res div + div { border-left: 1px solid #d1d5db; }
    .res b { display: block; font-size: 1.4rem; margin: 4px 0; }
    .res small { color: #4b5563; }

    .depot { display: block; border: 2px dashed #9ca3af; border-radius: 8px; text-align: center; padding: 16px 10px; color: #111827; text-decoration: none; font-size: .92rem; }
    .depot strong { display: block; font-size: 1.05rem; margin-bottom: 4px; }
    .note { text-align: center; color: #4b5563; font-size: .82rem; margin: 6px 0 0; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb; }
    .apercu-titre { margin: 8px 0 0; font-weight: bold; color: #111827; font-size: .95rem; }
    .apercu { display: grid; grid-template-columns: 1fr 1fr; margin-top: 4px; font-size: .92rem; }
    .apercu ul { list-style: none; padding: 0; margin: 0; }
    .apercu li { margin: 3px 0; color: #111827; }
    .apercu .sarc { border-left: 1px solid #e5e7eb; text-align: center; padding-left: 10px; }
    .mini { display: flex; align-items: flex-end; justify-content: center; gap: 8px; height: clamp(40px, 8vh, 70px); margin-top: 6px; }
    .mini i { width: 24px; background: #4338ca; border-radius: 3px; display: block; }

    /* Mode « tout dans l'écran » : les rangées se partagent la hauteur disponible */
    @media (min-width: 1101px) and (min-height: 650px) {
        .dash { flex: 1; min-height: 0; }
        .r4 { flex: 0 0 auto; }
        .r-chart { flex: 1 1 0; min-height: 0; grid-template-rows: minmax(0, 1fr); }
        .r-half  { flex: 1.3 1 0; min-height: 0; grid-template-rows: minmax(0, 1fr); }
        .chart-box { min-height: 0; }
    }
</style>

<div class="dash">
    <div class="row r4">
        <?php foreach ($cartes as $c): ?>
            <div class="kpi" style="--c: <?= $c['couleur'] ?>">
                <strong><?= (int)$c['val'] ?>%</strong>
                <span><?= $c['label'] ?></span>
                <em><?= $c['var'] === null ? '&nbsp;' : (($c['var'] > 0 ? '+' : '') . $c['var'] . '%') ?></em>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row r-chart">
        <section class="panel">
            <h2>Répartition des sentiments</h2>
            <div class="donut-box">
                <div class="donut" style="background: <?= $donut ?>"><span><?= $stats['total'] ?></span></div>
                <ul class="legend">
                    <li style="--c:#15803d">Positif (<?= $stats['positif'] ?>%)</li>
                    <li style="--c:#b91c1c">Négatif (<?= $stats['negatif'] ?>%)</li>
                    <li style="--c:#9ca3af">Neutre (<?= $stats['neutre'] ?>%)</li>
                </ul>
            </div>
        </section>
        <section class="panel">
            <h2>Détection du sarcasme</h2>
            <?php if (!$points): ?>
                <p class="empty">Aucune donnée pour le moment.</p>
            <?php else: ?>
                <div class="chart-box">
                    <svg class="chart" viewBox="0 0 600 230" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Taux de sarcasme par période">
                        <?php foreach ([0, $maxY / 2, $maxY] as $g): ?>
                            <line x1="<?= $gx0 ?>" x2="<?= $gx1 ?>" y1="<?= $yDe((int)$g) ?>" y2="<?= $yDe((int)$g) ?>" stroke="#e5e7eb"/>
                            <text x="<?= $gx0 - 12 ?>" y="<?= $yDe((int)$g) + 5 ?>" text-anchor="end"><?= (int)$g ?>%</text>
                        <?php endforeach; ?>
                        <polyline points="<?= $trace ?>" fill="none" stroke="#4338ca" stroke-width="3" stroke-linejoin="round"/>
                        <?php foreach ($points as $k => $p): ?>
                            <circle cx="<?= round($p['x'], 1) ?>" cy="<?= round($p['y'], 1) ?>" r="6" fill="#4338ca"/>
                            <text x="<?= round($p['x'], 1) ?>" y="212" text-anchor="<?= $k === 0 ? 'start' : ($k === count($points) - 1 ? 'end' : 'middle') ?>"><?= htmlspecialchars($p['nom']) ?></text>
                        <?php endforeach; ?>
                        <?php $dernier = end($points); ?>
                        <text x="<?= round($dernier['x'], 1) + 6 ?>" y="<?= round($dernier['y'], 1) - 14 ?>" text-anchor="end" style="font-weight:bold;fill:#111827;font-size:16px"><?= $dernier['taux'] ?>%</text>
                    </svg>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="row r-half">
        <section class="col">
            <h2 class="bloc-titre">1. Analyser un commentaire</h2>
            <div class="bloc">
                <?php if ($erreur): ?><p role="alert" style="color:#b91c1c;font-size:.9rem"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>
                <form method="post" action="index.php">
                    <label for="commentaire">Entrez votre commentaire :</label>
                    <textarea id="commentaire" name="commentaire" rows="2" required><?= htmlspecialchars($saisie) ?></textarea>
                    <button type="submit" class="bouton">Analyser le commentaire</button>
                </form>
                <div class="res">
                    <div>
                        Sentiment
                        <b style="color: <?= $cs ?>"><?= $resultat ? htmlspecialchars($resultat['sentiment']) : '—' ?></b>
                        <small><?= isset($resultat['conf_sentiment']) ? '(' . (float)$resultat['conf_sentiment'] . '% de confiance)' : '(confiance : —)' ?></small>
                    </div>
                    <div>
                        Sarcasme
                        <b style="color: <?= $cc ?>"><?= $resultat ? htmlspecialchars($resultat['sarcasme']) : '—' ?></b>
                        <small><?= isset($resultat['conf_sarcasme']) ? '(' . (float)$resultat['conf_sarcasme'] . '% de confiance)' : '(confiance : —)' ?></small>
                    </div>
                </div>
            </div>
        </section>

        <section class="col">
            <h2 class="bloc-titre">2. Analyser un fichier CSV</h2>
            <div class="bloc">
                <a class="depot" href="analyse_csv.php">
                    <strong>Glissez-déposez votre fichier CSV ici</strong>
                    ou cliquez pour sélectionner un fichier
                </a>
                <p class="note">Votre fichier doit contenir une colonne « commentaire »</p>
                <p class="apercu-titre">Aperçu des résultats après analyse :</p>
                <div class="apercu">
                    <ul>
                        <li>Total des commentaires : <?= $stats['total'] ?></li>
                        <li>Positifs : <?= $stats['positif'] ?>%</li>
                        <li>Négatifs : <?= $stats['negatif'] ?>%</li>
                        <li>Neutres : <?= $stats['neutre'] ?>%</li>
                    </ul>
                    <div class="sarc">
                        <div>Sarcastiques : <?= $stats['sarcasme'] ?>%</div>
                        <div class="mini">
                            <?php foreach ($barres as $b): ?>
                                <i style="height: <?= max(5, round($b * 100 / $maxBarre)) ?>%"></i>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
