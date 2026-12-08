<?php
require_once __DIR__ . '/config/connexion.php';

$recherche = trim($_GET['recherche'] ?? '');

$sql = "SELECT id_produit, nom, categorie, prix_achat,
               prix_vente, stock_actuel, stock_minimum, unite
        FROM produits
        WHERE actif = 1";

$params = [];

if ($recherche !== '') {
    $sql .= " AND (nom LIKE ? OR categorie LIKE ?)";
    $params[] = "%$recherche%";
    $params[] = "%$recherche%";
}

$sql .= " ORDER BY categorie, nom";

$requete = $connexion->prepare($sql);
$requete->execute($params);
$produits = $requete->fetchAll();

function e($valeur) {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Produits - Boutique Manager Sénégal</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php require __DIR__ . '/includes/menu.php'; ?>


<main class="conteneur">
    <div class="titre-ligne">
        <div>
            <h2>Catalogue des produits</h2>
            <p><?= count($produits) ?> produit(s) affiché(s)</p>
        </div>
        <a class="bouton" href="index.php">Tableau de bord</a>
    </div>

    <form method="GET" class="recherche">
        <input
            type="search"
            name="recherche"
            placeholder="Rechercher un produit ou une catégorie..."
            value="<?= e($recherche) ?>"
        >
        <button type="submit" class="bouton">Rechercher</button>
        <a href="produits.php" class="lien">Réinitialiser</a>
    </form>

    <div class="table-conteneur">
        <table>
            <thead>
                <tr>
                    <th>Produit</th>
                    <th>Catégorie</th>
                    <th>Prix d'achat</th>
                    <th>Prix de vente</th>
                    <th>Stock</th>
                    <th>Alerte</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$produits): ?>
                <tr>
                    <td colspan="6">Aucun produit trouvé.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($produits as $produit): ?>
                    <tr>
                        <td><?= e($produit['nom']) ?></td>
                        <td><?= e($produit['categorie']) ?></td>
                        <td><?= number_format((float)$produit['prix_achat'], 0, ',', ' ') ?> FCFA</td>
                        <td><?= number_format((float)$produit['prix_vente'], 0, ',', ' ') ?> FCFA</td>
                        <td>
                            <?= number_format((float)$produit['stock_actuel'], 3, ',', ' ') ?>
                            <?= e($produit['unite']) ?>
                        </td>
                        <td>
                            <?php if ((float)$produit['stock_actuel'] <= (float)$produit['stock_minimum']): ?>
                                <span class="alerte">Stock bas</span>
                            <?php else: ?>
                                <span class="disponible">Disponible</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>

</body>
</html>