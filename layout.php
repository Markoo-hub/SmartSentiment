<?php
$pageTitle    = $pageTitle    ?? 'SmartSentiment';
$pageSubtitle = $pageSubtitle ?? 'Analyse des commentaires et des opinions';
$content      = $content      ?? '';
$current      = basename($_SERVER['PHP_SELF']);

$menu = [
    'index.php'       => ['Dashboard',   'fa-home'],
    'analyse_csv.php' => ['Analyse CSV', 'fa-file-text-o'],
    'about.php'       => ['À propos',    'fa-info-circle'],
];

function e(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | SmartSentiment</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet">
    <style>
        :root {
            --dark: #2A3F54; --dark-active: #35495d; --bg: #f7f9fb; --accent: #1ABB9C;
            --border: #d9dde3; --text: #111827; --muted: #4b5563;
            --primary: #117a65; --positive: #15803d; --negative: #b91c1c; --neutral: #6b7280;
            --sidebar: 210px; --top: 48px;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; background: var(--bg); color: var(--text); line-height: 1.4; }

        /* ---------- Sidebar ---------- */
        .sidebar { position: fixed; top: 0; bottom: 0; left: 0; width: var(--sidebar); background: var(--dark); display: flex; flex-direction: column; overflow: hidden; z-index: 20; transition: width .25s; }
        .logo { display: flex; align-items: center; gap: 12px; height: var(--top); padding: 0 20px; color: #fff; font-size: 17px; font-weight: bold; text-decoration: none; white-space: nowrap; flex-shrink: 0; }
        .logo i { color: var(--accent); font-size: 22px; width: 26px; text-align: center; }
        .sidebar nav { flex: 1; overflow-y: auto; padding-top: 8px; }
        .section { color: #fff; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: .5px; padding: 6px 20px; white-space: nowrap; }
        .sidebar nav a { display: flex; align-items: center; gap: 12px; min-height: 42px; padding: 0 20px; color: #e7e7e7; text-decoration: none; white-space: nowrap; border-right: 4px solid transparent; font-size: 14px; }
        .sidebar nav a i { width: 26px; text-align: center; font-size: 16px; flex-shrink: 0; }
        .sidebar nav a:hover, .sidebar nav a.active { background: var(--dark-active); border-right-color: var(--accent); }
        .sidebar-footer { background: #223245; border-top: 1px solid #1a2a38; }
        .sidebar-footer button { width: 100%; height: 36px; background: none; border: 0; color: #aab4be; font-size: 15px; cursor: pointer; }
        .sidebar-footer button:hover { background: #1a2a38; color: var(--accent); }

        /* ---------- Zone principale ---------- */
        .wrapper { margin-left: var(--sidebar); min-height: 100vh; display: flex; flex-direction: column; transition: margin-left .25s; }

        /* Header compact : bouton menu + titre sur une seule ligne (remplace topnav + header) */
        .header { display: flex; align-items: center; gap: 12px; padding: 8px 24px; background: #fff; border-bottom: 1px solid #e0e6ea; flex-shrink: 0; }
        .menu-btn { width: 40px; height: 40px; background: none; border: 0; border-radius: 8px; color: #555; font-size: 19px; cursor: pointer; flex-shrink: 0; }
        .menu-btn:hover { background: #f0f2f5; }
        .header h1 { font-size: 20px; line-height: 1.2; color: var(--dark); }
        .header p { color: var(--muted); font-size: 13px; line-height: 1.2; }

        .content { flex: 1; width: 100%; min-width: 0; padding: 14px 24px; }
        .footer { padding: 6px 24px; background: var(--dark); color: #fff; font-size: 12px; text-align: center; flex-shrink: 0; }
        .overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 10; }

        @media (min-width: 801px) {
            body.collapsed .sidebar { width: 70px; }
            body.collapsed .wrapper { margin-left: 70px; }
            body.collapsed .label, body.collapsed .section { display: none; }
        }

        /* ---------- Mode « tout dans l'écran » (PC uniquement) ---------- */
        /* Activé seulement si la page définit $fitScreen = true (dashboard) */
        @media (min-width: 1101px) and (min-height: 650px) {
            body.fit { height: 100vh; overflow: hidden; }
            body.fit .wrapper { height: 100vh; min-height: 0; }
            body.fit .content { min-height: 0; overflow: hidden; display: flex; flex-direction: column; padding: 12px 24px; }
        }

        /* ---------- Composants communs (autres pages) ---------- */
        .grid { display: grid; gap: 20px; margin-bottom: 20px; }
        .grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .card { background: #fff; border: 1px solid var(--border); border-radius: 6px; padding: 20px; min-width: 0; }
        .card-title { background: #fff; color: var(--dark); border-bottom: 2px solid #e6e9ed; font-size: 18px; margin: -20px -20px 20px; padding: 14px 20px; border-radius: 5px 5px 0 0; }
        .stat { border-top: 4px solid var(--neutral); }
        .stat strong { display: block; font-size: 34px; }
        .stat.positive { border-top-color: var(--positive); }
        .stat.negative { border-top-color: var(--negative); }
        .stat.sarcasm { border-top-color: var(--primary); }
        .btn { display: inline-block; min-height: 44px; padding: 10px 22px; background: var(--primary); color: #fff; border: 0; border-radius: 6px; font: inherit; font-weight: bold; cursor: pointer; }
        .input { width: 100%; padding: 12px; margin: 6px 0 16px; border: 1px solid #9ca3af; border-radius: 6px; font: inherit; }
        .table-box { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px; border-bottom: 1px solid var(--border); }
        img, canvas, svg { max-width: 100%; }

        @media (max-width: 1100px) {
            .grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .grid-2 { grid-template-columns: minmax(0, 1fr); }
        }
        @media (max-width: 800px) {
            .sidebar { transform: translateX(-100%); visibility: hidden; transition: transform .25s, visibility .25s; }
            .sidebar.open { transform: translateX(0); visibility: visible; }
            .overlay.open { display: block; }
            .wrapper { margin-left: 0; }
            .header { padding: 8px 16px; }
            .header h1 { font-size: 18px; }
            .content { padding: 14px 16px; }
        }
        @media (max-width: 480px) {
            .grid-4 { grid-template-columns: minmax(0, 1fr); }
        }
    </style>
</head>
<body<?= !empty($fitScreen) ? ' class="fit"' : '' ?>>
    <aside class="sidebar" id="sidebar">
        <a class="logo" href="index.php"><i class="fa fa-comments" aria-hidden="true"></i><span class="label">SmartSentiment</span></a>
        <nav>
            <div class="section">Principal</div>
            <?php foreach ($menu as $file => [$label, $icon]): ?>
                <a href="<?= $file ?>" title="<?= $label ?>"<?= $current === $file ? ' class="active" aria-current="page"' : '' ?>>
                    <i class="fa <?= $icon ?>" aria-hidden="true"></i><span class="label"><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <button type="button" id="fullscreenBtn" title="Plein écran" aria-label="Plein écran"><i class="fa fa-expand"></i></button>
        </div>
    </aside>
    <div class="overlay" id="overlay"></div>

    <div class="wrapper">
        <header class="header">
            <button type="button" class="menu-btn" id="menuBtn" aria-label="Ouvrir ou réduire le menu" aria-controls="sidebar"><i class="fa fa-bars"></i></button>
            <div>
                <h1><?= e($pageTitle) ?></h1>
                <p><?= e($pageSubtitle) ?></p>
            </div>
        </header>

        <main class="content">
            <?= $content ?>
        </main>

        <footer class="footer">SmartSentiment &copy; <?= date('Y') ?></footer>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('overlay');
        const mobile  = window.matchMedia('(max-width: 800px)');

        function setMenu(open) {
            sidebar.classList.toggle('open', open);
            overlay.classList.toggle('open', open);
        }
        try { document.body.classList.toggle('collapsed', localStorage.getItem('sidebar') === 'closed'); } catch (e) {}

        document.getElementById('menuBtn').addEventListener('click', () => {
            if (mobile.matches) {
                document.body.classList.remove('collapsed');
                setMenu(true);
            } else {
                const closed = document.body.classList.toggle('collapsed');
                try { localStorage.setItem('sidebar', closed ? 'closed' : 'open'); } catch (e) {}
            }
        });
        overlay.addEventListener('click', () => setMenu(false));
        document.addEventListener('keydown', e => { if (e.key === 'Escape') setMenu(false); });

        document.getElementById('fullscreenBtn').addEventListener('click', () => {
            if (document.fullscreenElement) document.exitFullscreen();
            else document.documentElement.requestFullscreen();
        });
    </script>
</body>
</html>
