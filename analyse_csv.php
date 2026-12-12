<?php
$pageTitle    = 'Analyse CSV';
$pageSubtitle = 'Analyser plusieurs commentaires à partir d\'un fichier';
require_once __DIR__ . '/config.php';

const CSV_MAX_LIGNES = 5000;
const CSV_MAX_OCTETS = 2 * 1024 * 1024;
const CSV_MAX_CARACT = 5000;
const TYPES_ACCEPTES = ['csv', 'xlsx', 'txt', 'json'];
const NOMS_COLONNE   = ['commentaire', 'commentaires', 'comment', 'comments', 'text', 'texte', 'avis'];

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function normaliser(string $v): string {
    return str_replace(['é', 'è', 'ê'], 'e', mb_strtolower(trim($v)));
}

function pourcent(int $n, int $total): int {
    return $total > 0 ? (int)round($n * 100 / $total) : 0;
}

function appeler_api(string $chemin, array $payload): ?array {
    $ch = curl_init(API_URL . $chemin);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-API-Key: ' . API_KEY],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
    ]);
    $rep  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = ($rep !== false && $code === 200) ? json_decode($rep, true) : null;
    return is_array($json) ? $json : null;
}

function est_liste(array $a): bool {
    return $a === [] || array_keys($a) === range(0, count($a) - 1);
}

function decoder(string $brut): string {
    if (str_starts_with($brut, "\xEF\xBB\xBF")) {
        $brut = substr($brut, 3);
    }
    if (!mb_check_encoding($brut, 'UTF-8')) {
        $brut = mb_convert_encoding($brut, 'UTF-8', 'Windows-1252');
    }
    return $brut;
}

function lignes_delimitees(string $brut): array {
    $premiere = strtok($brut, "\n") ?: '';
    $delim = ',';
    $max   = -1;
    foreach ([',', ';', "\t", '|'] as $d) {
        $n = substr_count($premiere, $d);
        if ($n > $max) { $max = $n; $delim = $d; }
    }
    $flux = fopen('php://temp', 'r+');
    fwrite($flux, $brut);
    rewind($flux);
    $lignes = [];
    while (($l = fgetcsv($flux, null, $delim, '"', '')) !== false) {
        $lignes[] = $l;
    }
    fclose($flux);
    return $lignes;
}

function trouver_colonne(array $entete): ?int {
    foreach ($entete as $i => $nom) {
        if (in_array(normaliser((string)$nom), NOMS_COLONNE, true)) {
            return $i;
        }
    }
    return null;
}

function textes_depuis_tableau(array $lignes): array {
    $entete = array_shift($lignes);
    if (!$entete) {
        return [[], 'Impossible de lire la première ligne du fichier.'];
    }
    $col = trouver_colonne($entete);
    if ($col === null) {
        return [[], 'Colonne « commentaire » introuvable. Colonnes trouvées : '
            . implode(', ', array_map(fn($c) => trim((string)$c), $entete)) . '.'];
    }
    return [array_map(fn($l) => (string)($l[$col] ?? ''), $lignes), ''];
}

function colonne_index(string $ref): int {
    preg_match('/^[A-Z]+/', strtoupper($ref), $m);
    $n = 0;
    foreach (str_split($m[0] ?? 'A') as $ch) {
        $n = $n * 26 + (ord($ch) - 64);
    }
    return $n - 1;
}

function zip_index(string $d): ?array {
    $fin = strrpos($d, "PK\x05\x06");
    if ($fin === false || strlen($d) < $fin + 22) { return null; }
    $e = unpack('vdisque/vdebut/vnb/vtotal/Vtaille/Voffset', substr($d, $fin + 4, 16));
    $index = [];
    $p = $e['offset'];
    for ($i = 0; $i < $e['total']; $i++) {
        if (substr($d, $p, 4) !== "PK\x01\x02") { return null; }
        $h = unpack('vmade/vneed/vflags/vmethode/vheure/vdate/Vcrc/Vcomp/Vtaille/vnl/vel/vcl/vdisk/vint/Vext/Vpos', substr($d, $p + 4, 42));
        $nom = str_replace('\\', '/', substr($d, $p + 46, $h['nl']));
        $index[$nom] = ['methode' => $h['methode'], 'comp' => $h['comp'], 'taille' => $h['taille'], 'pos' => $h['pos']];
        $p += 46 + $h['nl'] + $h['el'] + $h['cl'];
    }
    return $index;
}

function zip_extraire(string $d, array $index, string $nom): ?string {
    $f = $index[$nom] ?? null;
    if (!$f || $f['taille'] > 30 * 1024 * 1024 || $f['comp'] === 0xFFFFFFFF) { return null; }
    if (substr($d, $f['pos'], 4) !== "PK\x03\x04") { return null; }
    $l = unpack('vnl/vel', substr($d, $f['pos'] + 26, 4));
    $brut = substr($d, $f['pos'] + 30 + $l['nl'] + $l['el'], $f['comp']);
    if ($f['methode'] === 0) { return $brut; }
    if ($f['methode'] === 8) {
        $out = @gzinflate($brut, $f['taille'] + 1);
        return $out === false ? null : $out;
    }
    return null;
}

function lire_xlsx(string $chemin): array {
    if (!function_exists('gzinflate')) {
        return [[], "L'extension PHP « zlib » n'est pas activée. Enregistrez le fichier en .csv."];
    }
    $donnees = file_get_contents($chemin);
    $index   = $donnees !== false ? zip_index($donnees) : null;
    if ($index === null) {
        return [[], 'Fichier Excel illisible ou corrompu.'];
    }
    $lire = fn(string $nom): ?string => zip_extraire($donnees, $index, $nom);

    $partages = [];
    if (($x = $lire('xl/sharedStrings.xml')) !== null && ($sx = simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET))) {
        foreach ($sx->si as $si) {
            $t = isset($si->t) ? (string)$si->t : '';
            if ($t === '') { foreach ($si->r as $r) { $t .= (string)$r->t; } }
            $partages[] = $t;
        }
    }

    $feuille = 'xl/worksheets/sheet1.xml';
    $wb  = ($x = $lire('xl/workbook.xml')) !== null ? simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET) : null;
    $rel = ($x = $lire('xl/_rels/workbook.xml.rels')) !== null ? simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET) : null;
    if ($wb && $rel && isset($wb->sheets->sheet[0])) {
        $rid = (string)$wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        foreach ($rel->Relationship as $r) {
            if ((string)$r['Id'] === $rid) {
                $cible = ltrim((string)$r['Target'], '/');
                $feuille = str_starts_with($cible, 'xl/') ? $cible : 'xl/' . $cible;
                break;
            }
        }
    }

    $xml = $lire($feuille);
    $sx  = $xml !== null ? simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET) : null;
    if (!$sx || !isset($sx->sheetData)) {
        return [[], 'Impossible de lire la première feuille du fichier Excel.'];
    }

    $lignes = [];
    foreach ($sx->sheetData->row as $row) {
        $ligne = [];
        foreach ($row->c as $c) {
            $t = (string)$c['t'];
            if ($t === 's') {
                $v = $partages[(int)$c->v] ?? '';
            } elseif ($t === 'inlineStr') {
                $v = isset($c->is->t) ? (string)$c->is->t : '';
                if ($v === '') { foreach ($c->is->r as $r) { $v .= (string)$r->t; } }
            } else {
                $v = (string)$c->v;
            }
            $ligne[colonne_index((string)$c['r'])] = $v;
        }
        if ($ligne) {
            $plein = [];
            for ($k = 0, $max = max(array_keys($ligne)); $k <= $max; $k++) { $plein[$k] = $ligne[$k] ?? ''; }
            $lignes[] = $plein;
        }
    }
    return [$lignes, ''];
}

function lire_json(string $brut): array {
    $data = json_decode($brut, true);
    if (!is_array($data)) {
        return [[], 'Fichier JSON invalide.'];
    }
    if (!est_liste($data)) {
        foreach ($data as $k => $v) {
            if (is_array($v) && est_liste($v) && in_array(normaliser((string)$k), array_merge(NOMS_COLONNE, ['data', 'donnees', 'items']), true)) {
                $data = $v;
                break;
            }
        }
    }
    if (!est_liste($data)) {
        $data = [$data];
    }
    $textes = [];
    foreach ($data as $item) {
        if (is_string($item)) {
            $textes[] = $item;
        } elseif (is_array($item)) {
            foreach ($item as $k => $v) {
                if (is_string($v) && in_array(normaliser((string)$k), NOMS_COLONNE, true)) { $textes[] = $v; break; }
            }
        }
    }
    return $textes ? [$textes, ''] : [[], 'Aucun commentaire trouvé : attendu une liste de textes ou des objets avec une clé « commentaire ».'];
}

function lire_txt(string $brut): array {
    $lignes = lignes_delimitees($brut);
    if ($lignes && trouver_colonne($lignes[0]) !== null) {
        return textes_depuis_tableau($lignes);
    }
    return [preg_split('/\R/u', $brut), ''];
}

function lire_fichier(string $chemin, string $ext): array {
    $res = ['textes' => [], 'ignores' => 0, 'tronque' => false, 'erreur' => ''];

    if ($ext === 'xlsx') {
        [$lignes, $err] = lire_xlsx($chemin);
        [$bruts, $err] = $err === '' ? textes_depuis_tableau($lignes) : [[], $err];
    } else {
        $brut = file_get_contents($chemin);
        if ($brut === false || trim($brut) === '') {
            $res['erreur'] = 'Le fichier est vide.';
            return $res;
        }
        $brut = decoder($brut);
        [$bruts, $err] = match ($ext) {
            'json'  => lire_json($brut),
            'txt'   => lire_txt($brut),
            default => textes_depuis_tableau(lignes_delimitees($brut)),
        };
    }
    if ($err !== '') {
        $res['erreur'] = $err;
        return $res;
    }

    foreach ($bruts as $b) {
        $t = trim(preg_replace('/\s+/u', ' ', (string)$b));
        if ($t === '') { continue; }
        if (mb_strlen($t) > CSV_MAX_CARACT) { $res['ignores']++; continue; }
        if (count($res['textes']) >= CSV_MAX_LIGNES) { $res['tronque'] = true; break; }
        $res['textes'][] = $t;
    }
    if (!$res['textes']) {
        $res['erreur'] = 'Aucun commentaire exploitable dans le fichier.';
    }
    return $res;
}

function preparer_tables(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS historique_fichiers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(255) NOT NULL,
        empreinte CHAR(64) NOT NULL,
        date_import DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        total INT NOT NULL DEFAULT 0,
        positifs INT NOT NULL DEFAULT 0,
        negatifs INT NOT NULL DEFAULT 0,
        neutres INT NOT NULL DEFAULT 0,
        sarcastiques INT NOT NULL DEFAULT 0,
        UNIQUE KEY uniq_empreinte (empreinte)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS historique_resultats (
        id INT AUTO_INCREMENT PRIMARY KEY,
        import_id INT NOT NULL,
        texte TEXT NOT NULL,
        sentiment VARCHAR(10) NULL,
        confiance_sentiment FLOAT NULL,
        sarcasme TINYINT NULL,
        confiance_sarcasme FLOAT NULL,
        KEY idx_import (import_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

function trouver_import(PDO $pdo, string $empreinte): ?array {
    $req = $pdo->prepare('SELECT id, nom, date_import FROM historique_fichiers WHERE empreinte = ?');
    $req->execute([$empreinte]);
    $ligne = $req->fetch(PDO::FETCH_ASSOC);
    return $ligne ?: null;
}

function charger_import(PDO $pdo, int $id): ?array {
    $req = $pdo->prepare('SELECT * FROM historique_fichiers WHERE id = ?');
    $req->execute([$id]);
    $import = $req->fetch(PDO::FETCH_ASSOC);
    if (!$import) {
        return null;
    }
    $req = $pdo->prepare('SELECT texte, sentiment, confiance_sentiment, sarcasme, confiance_sarcasme FROM historique_resultats WHERE import_id = ? ORDER BY id');
    $req->execute([$id]);
    return ['import' => $import, 'lignes' => $req->fetchAll(PDO::FETCH_ASSOC)];
}

function lister_imports(PDO $pdo): array {
    return $pdo->query('SELECT id, nom, date_import, total, positifs, negatifs, neutres, sarcastiques FROM historique_fichiers ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
}

function enregistrer_import(PDO $pdo, string $nom, string $empreinte, array $lignes, array $sansAnalyse): int {
    $compte = ['positif' => 0, 'negatif' => 0, 'neutre' => 0, 'sarcasme' => 0];
    foreach ($lignes as $l) {
        if ($l['sentiment'] !== null) { $compte[$l['sentiment']]++; }
        $compte['sarcasme'] += $l['sarcasme'];
    }

    $pdo->beginTransaction();
    try {
        $req = $pdo->prepare('INSERT INTO historique_fichiers (nom, empreinte, total, positifs, negatifs, neutres, sarcastiques) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $req->execute([$nom, $empreinte, count($lignes), $compte['positif'], $compte['negatif'], $compte['neutre'], $compte['sarcasme']]);
        $id = (int)$pdo->lastInsertId();

        $resultat = $pdo->prepare('INSERT INTO historique_resultats (import_id, texte, sentiment, confiance_sentiment, sarcasme, confiance_sarcasme) VALUES (?, ?, ?, ?, ?, ?)');
        $commentaire = $pdo->prepare('INSERT INTO commentaires (texte, sentiment, confiance_sentiment, sarcasme, confiance_sarcasme) VALUES (?, ?, ?, ?, ?)');
        foreach ($lignes as $l) {
            $resultat->execute([$id, $l['texte'], $l['sentiment'], $l['conf_s'], $l['sarcasme'], $l['conf_c']]);
            $commentaire->execute([$l['texte'], $l['sentiment'], $l['conf_s'], $l['sarcasme'], $l['conf_c']]);
        }
        $brut = $pdo->prepare('INSERT INTO commentaires (texte) VALUES (?)');
        foreach ($sansAnalyse as $texte) {
            $brut->execute([$texte]);
        }
        $pdo->commit();
        return $id;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $ex;
    }
}

function traiter_envoi(PDO $pdo, ?array $f): array {
    $sortie = ['id' => null, 'infos' => [], 'erreur' => ''];

    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
        $sortie['erreur'] = 'Veuillez choisir un fichier.';
        return $sortie;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $sortie['erreur'] = in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Le fichier est trop volumineux (2 Mo maximum).'
            : "Le téléversement a échoué (code {$f['error']}).";
        return $sortie;
    }
    if ($f['size'] > CSV_MAX_OCTETS) {
        $sortie['erreur'] = 'Le fichier est trop volumineux (2 Mo maximum).';
        return $sortie;
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, TYPES_ACCEPTES, true)) {
        $sortie['erreur'] = 'Format non pris en charge. Formats acceptés : .csv, .xlsx, .txt, .json.';
        return $sortie;
    }

    $empreinte = hash_file('sha256', $f['tmp_name']);
    $existant  = trouver_import($pdo, $empreinte);
    if ($existant) {
        $sortie['id'] = (int)$existant['id'];
        $sortie['infos'][] = 'Ce fichier a déjà été traité le ' . date('d/m/Y à H:i', strtotime($existant['date_import']))
            . ' sous le nom « ' . $existant['nom'] . ' ». Les résultats enregistrés sont affichés, aucune nouvelle analyse n\'a été lancée.';
        return $sortie;
    }

    $lu = lire_fichier($f['tmp_name'], $ext);
    if ($lu['erreur'] !== '') {
        $sortie['erreur'] = $lu['erreur'];
        return $sortie;
    }

    @set_time_limit(60);
    $test = appeler_api('/predict', ['texte' => $lu['textes'][0]]);
    if ($test === null) {
        $sortie['erreur'] = "Le service d'analyse est injoignable. Réessayez plus tard.";
        return $sortie;
    }

    $correspondance = [
        'positif' => 'positif', 'positive' => 'positif', 'pos' => 'positif',
        'negatif' => 'negatif', 'negative' => 'negatif', 'neg' => 'negatif',
        'neutre'  => 'neutre',  'neutral'  => 'neutre',
    ];
    $oui = ['oui', '1', 'true', 'yes', 'sarcastic', 'sarcastique'];
    $lignes = [];
    $sansAnalyse = [];

    foreach (array_chunk($lu['textes'], 50) as $lot) {
        $rep = appeler_api('/predict_batch', ['textes' => $lot]);
        foreach ($lot as $i => $texte) {
            $api = $rep['resultats'][$i] ?? null;
            if (!$api) { $sansAnalyse[] = $texte; continue; }
            $lignes[] = [
                'texte'     => $texte,
                'sentiment' => $correspondance[normaliser((string)$api['sentiment'])] ?? null,
                'sarcasme'  => in_array(normaliser((string)$api['sarcasme']), $oui, true) ? 1 : 0,
                'conf_s'    => $api['confiance_sentiment'] ?? null,
                'conf_c'    => $api['confiance_sarcasme'] ?? null,
            ];
        }
    }

    try {
        $sortie['id'] = enregistrer_import($pdo, basename($f['name']), $empreinte, $lignes, $sansAnalyse);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $sortie['erreur'] = "L'enregistrement a échoué : rien n'a été sauvegardé.";
        return $sortie;
    }

    $sortie['infos'][] = count($lignes) . ' commentaire(s) analysé(s) et enregistré(s).';
    if ($sansAnalyse) { $sortie['infos'][] = count($sansAnalyse) . " commentaire(s) enregistré(s) sans analyse (l'API n'a pas répondu)."; }
    if ($lu['ignores'] > 0) { $sortie['infos'][] = $lu['ignores'] . ' ligne(s) ignorée(s) car trop longues.'; }
    if ($lu['tronque']) { $sortie['infos'][] = 'Seuls les ' . CSV_MAX_LIGNES . ' premiers commentaires ont été analysés.'; }
    return $sortie;
}

$erreur = '';
$infos  = [];
$vue    = null;
$tablesPretes = true;

try {
    preparer_tables($pdo);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $erreur = "Impossible de préparer les tables de l'historique.";
    $tablesPretes = false;
}

if ($tablesPretes && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sortie = traiter_envoi($pdo, $_FILES['fichier'] ?? null);
    $erreur = $sortie['erreur'];
    $infos  = $sortie['infos'];
    if ($sortie['id'] !== null) {
        $vue = charger_import($pdo, $sortie['id']);
    }
} elseif ($tablesPretes && isset($_GET['import'])) {
    $vue = charger_import($pdo, (int)$_GET['import']);
    if (!$vue) {
        $erreur = 'Fichier introuvable dans l\'historique.';
    }
}

$historique = $tablesPretes ? lister_imports($pdo) : [];

$stats = ['total' => 0, 'positif' => 0, 'negatif' => 0, 'neutre' => 0, 'sarcasme' => 0];
$lignes = [];
if ($vue) {
    $i = $vue['import'];
    $stats = [
        'total'    => (int)$i['total'],
        'positif'  => pourcent((int)$i['positifs'], (int)$i['total']),
        'negatif'  => pourcent((int)$i['negatifs'], (int)$i['total']),
        'neutre'   => pourcent((int)$i['neutres'], (int)$i['total']),
        'sarcasme' => pourcent((int)$i['sarcastiques'], (int)$i['total']),
    ];
    $lignes = $vue['lignes'];
}

$noms = ['positif' => 'Positif', 'negatif' => 'Négatif', 'neutre' => 'Neutre'];

ob_start();
?>
<style>
    .depot { display: block; position: relative; border: 1px dashed #9ca3af; border-radius: 6px; text-align: center; padding: 22px 10px; cursor: pointer; background: #fff; }
    .depot.over { border-color: #374151; background: #f3f4f6; }
    .depot input { position: absolute; width: 1px; height: 1px; opacity: 0; }
    .depot .nom { display: block; margin-top: 6px; font-weight: bold; }
    .aide { color: #4b5563; font-size: .88rem; margin: 8px 0 14px; }
    .message { border: 1px solid #d1d5db; border-left-width: 4px; padding: 10px 14px; margin-bottom: 14px; background: #fff; }
    .message.erreur { border-left-color: #b91c1c; }
    .message.info { border-left-color: #374151; }
    .message p + p { margin-top: 4px; }
    .stats5 { display: grid; gap: 16px; grid-template-columns: repeat(5, minmax(0, 1fr)); margin-bottom: 20px; }
    .stats5 .stat strong { font-size: 30px; }
    @media (max-width: 1100px) { .stats5 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .table-box { max-height: 50vh; overflow: auto; }
    .table-box thead th { position: sticky; top: 0; background: #f3f4f6; }
    .historique { max-height: 240px; }
    .historique tr.actif td { background: #f3f4f6; font-weight: bold; }
    td.texte { max-width: 520px; word-break: break-word; }
    .positif { color: #15803d; }
    .negatif { color: #b91c1c; }
    .neutre  { color: #4b5563; }
    .vide { color: #4b5563; }
</style>

<section class="card" style="margin-bottom:20px">
    <h2 class="card-title">Importer un fichier</h2>

    <?php if ($erreur): ?><div class="message erreur" role="alert"><?= h($erreur) ?></div><?php endif; ?>
    <?php if ($infos): ?><div class="message info" role="status"><?php foreach ($infos as $texte): ?><p><?= h($texte) ?></p><?php endforeach; ?></div><?php endif; ?>

    <form method="post" action="analyse_csv.php" enctype="multipart/form-data" id="formulaire">
        <label class="depot" id="depot" for="fichier">
            <strong>Glissez-déposez votre fichier ici</strong>
            ou cliquez pour sélectionner un fichier
            <span class="nom" id="nomFichier"></span>
            <input type="file" id="fichier" name="fichier" accept=".csv,.xlsx,.txt,.json" required>
        </label>
        <p class="aide">Formats : .csv, .xlsx, .txt, .json. Colonne « commentaire » ou « text ». Maximum <?= CSV_MAX_LIGNES ?> commentaires, 2 Mo.</p>
        <button type="submit" class="btn" id="bouton">Lancer l'analyse</button>
    </form>
</section>

<section class="card" style="margin-bottom:20px">
    <h2 class="card-title">Fichiers déjà traités</h2>
    <div class="table-box historique">
        <table>
            <thead><tr><th>Fichier</th><th>Date</th><th>Commentaires</th><th>Positifs</th><th>Négatifs</th><th>Neutres</th><th>Sarcastiques</th><th></th></tr></thead>
            <tbody>
            <?php if (!$historique): ?>
                <tr><td colspan="8" class="vide">Aucun fichier traité pour le moment.</td></tr>
            <?php endif; ?>
            <?php foreach ($historique as $ligne): ?>
                <tr<?= $vue && (int)$vue['import']['id'] === (int)$ligne['id'] ? ' class="actif"' : '' ?>>
                    <td><?= h($ligne['nom']) ?></td>
                    <td><?= h(date('d/m/Y H:i', strtotime($ligne['date_import']))) ?></td>
                    <td><?= (int)$ligne['total'] ?></td>
                    <td><?= pourcent((int)$ligne['positifs'], (int)$ligne['total']) ?>%</td>
                    <td><?= pourcent((int)$ligne['negatifs'], (int)$ligne['total']) ?>%</td>
                    <td><?= pourcent((int)$ligne['neutres'], (int)$ligne['total']) ?>%</td>
                    <td><?= pourcent((int)$ligne['sarcastiques'], (int)$ligne['total']) ?>%</td>
                    <td><a href="analyse_csv.php?import=<?= (int)$ligne['id'] ?>">Afficher</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="stats5">
    <div class="card stat"><strong><?= $stats['total'] ?></strong>Total des commentaires</div>
    <div class="card stat positive"><strong><?= $stats['positif'] ?>%</strong>Positifs</div>
    <div class="card stat negative"><strong><?= $stats['negatif'] ?>%</strong>Négatifs</div>
    <div class="card stat"><strong><?= $stats['neutre'] ?>%</strong>Neutres</div>
    <div class="card stat sarcasm"><strong><?= $stats['sarcasme'] ?>%</strong>Sarcastiques</div>
</div>

<section class="card">
    <h2 class="card-title">Résultats<?= $vue ? ' : ' . h($vue['import']['nom']) : '' ?></h2>
    <div class="table-box">
        <table>
            <thead><tr><th>Commentaire</th><th>Sentiment</th><th>Confiance</th><th>Sarcasme</th><th>Confiance</th></tr></thead>
            <tbody>
            <?php if (!$lignes): ?>
                <tr><td colspan="5" class="vide">Aucun commentaire à afficher.</td></tr>
            <?php endif; ?>
            <?php foreach ($lignes as $l): ?>
                <tr>
                    <td class="texte" dir="auto"><?= h($l['texte']) ?></td>
                    <td class="<?= h($l['sentiment'] ?? '') ?>"><?= h($noms[$l['sentiment']] ?? '—') ?></td>
                    <td><?= $l['confiance_sentiment'] !== null ? (float)$l['confiance_sentiment'] . '%' : '—' ?></td>
                    <td><?= $l['sarcasme'] === null ? '—' : ((int)$l['sarcasme'] === 1 ? 'Oui' : 'Non') ?></td>
                    <td><?= $l['confiance_sarcasme'] !== null ? (float)$l['confiance_sarcasme'] . '%' : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
    const depot  = document.getElementById('depot');
    const champ  = document.getElementById('fichier');
    const nom    = document.getElementById('nomFichier');
    const form   = document.getElementById('formulaire');
    const bouton = document.getElementById('bouton');

    const afficherNom = () => { nom.textContent = champ.files.length ? champ.files[0].name : ''; };
    champ.addEventListener('change', afficherNom);

    ['dragenter', 'dragover'].forEach(ev => depot.addEventListener(ev, e => { e.preventDefault(); depot.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => depot.addEventListener(ev, e => { e.preventDefault(); depot.classList.remove('over'); }));
    depot.addEventListener('drop', e => {
        if (e.dataTransfer.files.length) { champ.files = e.dataTransfer.files; afficherNom(); }
    });

    form.addEventListener('submit', () => { bouton.disabled = true; bouton.textContent = 'Analyse en cours...'; });
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';