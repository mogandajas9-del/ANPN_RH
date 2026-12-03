<?php
if (!isset($activeTab, $visibleTabs, $modules, $syncRevision)
    || !is_string($activeTab)
    || !is_array($visibleTabs)
    || !is_array($modules)
    || !is_int($syncRevision)
) {
    throw new LogicException('Les données requises pour afficher l’application sont manquantes.');
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$appBasePath = is_string($requestPath)
    ? preg_replace('~/(?:app|workspace)/?$~i', '/', $requestPath)
    : null;
if (!is_string($appBasePath) || $appBasePath === '') {
    throw new LogicException('Impossible de déterminer le chemin de base de l’application.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ANPN - Espace de gestion</title>
    <base href="<?= htmlspecialchars($appBasePath, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" type="image/png" href="images/anpn.png">
    <link href="bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($appCssPath, ENT_QUOTES, 'UTF-8') ?>?v=<?= filemtime(__DIR__ . '/../public/' . $appCssPath) ?>">
    <style>
        .app-tabs-shell { display:flex; flex-direction:column; min-height:0; flex:1; background:var(--page-bg); }
        .app-tabs { display:none; }
        .app-tab { border:0; border-bottom:3px solid transparent; background:transparent; color:#526273; padding:11px 16px 10px; white-space:nowrap; cursor:pointer; font-weight:600; }
        .app-tab:hover { color:#1e3a5f; background:transparent; }
        .app-tab.active { color:#1e3a5f; border-bottom-color:#2c4c75; background:transparent; }
        .app-tab i { margin-right:7px; }
        .app-panel { display:none; flex:1; min-height:0; overflow:auto; background:var(--page-bg); }
        .app-panel.active { display:block; animation: app-panel-enter 0.22s ease-out both; }
        @keyframes app-panel-enter {
            from { opacity:0; }
            to { opacity:1; }
        }
        @media (prefers-reduced-motion: reduce) {
            .app-panel.active { animation:none; }
        }
        .app-panel > .main-content { min-height:100%; overflow:visible; }
        .app-panel[data-panel="parametres"] { overflow:hidden; }
        .app-panel[data-panel="parametres"] > .parametres-page-shell { height:100%; min-height:0; overflow-y:auto; overflow-x:hidden; }
    </style>
</head>
<body data-initial-tab="<?= htmlspecialchars($activeTab, ENT_QUOTES, 'UTF-8') ?>" data-can-write="<?= canWriteData() ? '1' : '0' ?>" data-sync-revision="<?= $syncRevision ?>" data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <output class="page-loading" id="pageLoading" aria-label="Chargement">
        <div class="page-loading-content">
            <img src="images/anpn.png" alt="ANPN" class="page-loading-logo">
            <span class="page-loading-spinner" aria-hidden="true"></span>
        </div>
    </output>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="main-content">
        <?php include __DIR__ . '/../includes/topheader.php'; ?>
        <div class="app-tabs-shell">
            <nav class="app-tabs" aria-label="Modules de l'application">
                <?php foreach ($visibleTabs as $key => $tab): ?>
                    <button type="button" class="app-tab <?= $key === $activeTab ? 'active' : '' ?>" data-tab="<?= htmlspecialchars($key) ?>">
                        <i class="bi <?= htmlspecialchars($tab['icon']) ?>"></i><?= htmlspecialchars($tab['label']) ?>
                    </button>
                <?php endforeach; ?>
            </nav>
            <?php foreach ($visibleTabs as $key => $tab): ?>
                <section class="app-panel <?= $key === $activeTab ? 'active' : '' ?>" data-panel="<?= htmlspecialchars($key) ?>" data-sync-revision="<?= $syncRevision ?>" aria-hidden="<?= $key === $activeTab ? 'false' : 'true' ?>">
                    <?= $modules[$key] ?>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
    <script defer src="bootstrap/js/bootstrap.bundle.min.js"></script>
    <script defer src="assets/vendor/leaflet/leaflet.js"></script>
    <script defer src="assets/js/app.js?v=<?= filemtime(__DIR__ . '/../public/assets/js/app.js') ?>"></script>
    <?php if (isset($visibleTabs['dossier'])): ?>
        <script defer src="assets/js/dossier_agent.js?v=<?= filemtime(__DIR__ . '/../public/assets/js/dossier_agent.js') ?>"></script>
    <?php endif; ?>
    <script defer src="assets/js/app_bootstrap.js?v=<?= filemtime(__DIR__ . '/../public/assets/js/app_bootstrap.js') ?>"></script>
</body>
</html>
