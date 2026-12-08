<?php
$pageActuelle = basename($_SERVER['PHP_SELF']);

$menus = [
    ['titre' => 'Tableau de bord', 'url' => 'index.php', 'icone' => '🏠'],
    ['titre' => 'Catalogue des produits', 'url' => 'produits.php', 'icone' => '📦'],
    ['titre' => 'Gestion des prix', 'url' => 'gestion_produits.php', 'icone' => '🏷️'],
    ['titre'=>'Fournisseurs','url'=>'fournisseurs.php','icone'=>'🤝'],
    ['titre' => 'Achats', 'url' => 'achats.php', 'icone' => '🛒'],
    ['titre' => 'Caisse', 'url' => 'caisse.php', 'icone' => '🧾'],
    ['titre' => 'Historique des ventes', 'url' => 'ventes.php', 'icone' => '💰'],
    ['titre' => 'Gestion du stock', 'url' => 'stock.php', 'icone' => '📊'],
    ['titre' => 'Dépenses', 'url' => 'depenses.php', 'icone' => '💸'],
    ['titre' => 'Rapports', 'url' => 'rapports.php', 'icone' => '📈'],
];
?>

<header class="barre-haut">
    <a class="marque" href="index.php">
        <span class="marque-icone">🛍️</span>
        <span>
            Boutique <strong>Manager</strong>
            <small>SÉNÉGAL 🇸🇳</small>
        </span>
    </a>
</header>

<div class="application">

    <nav class="menu-lateral">
        <p class="menu-titre">MENU PRINCIPAL</p>

        <?php foreach ($menus as $menu): ?>
            <a
                href="<?= htmlspecialchars($menu['url'], ENT_QUOTES, 'UTF-8') ?>"
                class="menu-lien <?= $pageActuelle === $menu['url'] ? 'actif' : '' ?>"
            >
                <span><?= $menu['icone'] ?></span>
                <?= htmlspecialchars($menu['titre'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <main class="contenu-application">