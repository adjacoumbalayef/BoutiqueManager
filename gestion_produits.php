<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$erreur = '';

function e($valeur) {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id_produit', FILTER_VALIDATE_INT);
    $prixAchat = filter_input(INPUT_POST, 'prix_achat', FILTER_VALIDATE_FLOAT);
    $prixVente = filter_input(INPUT_POST, 'prix_vente', FILTER_VALIDATE_FLOAT);
    $stockMinimum = filter_input(INPUT_POST, 'stock_minimum', FILTER_VALIDATE_FLOAT);
    $unite = trim($_POST['unite'] ?? '');

    if (
        !$id ||
        $prixAchat === false || $prixAchat === null || $prixAchat < 0 ||
        $prixVente === false || $prixVente === null || $prixVente < 0 ||
        $stockMinimum === false || $stockMinimum === null || $stockMinimum < 0 ||
        $unite === '' || mb_strlen($unite) > 30
    ) {
        $erreur = "Vérifie les prix, l'unité et le seuil de stock.";
    } else {
        $requete = $connexion->prepare(
            "UPDATE produits
             SET prix_achat = ?, prix_vente = ?,
                 stock_minimum = ?, unite = ?
             WHERE id_produit = ?"
        );

        $requete->execute([
            $prixAchat, $prixVente, $stockMinimum, $unite, $id
        ]);

        header('Location: gestion_produits.php?modifie=1');
        exit;
    }
}

if (isset($_GET['modifie'])) {
    $message = "Le produit a été mis à jour.";
}

$recherche = trim($_GET['recherche'] ?? '');

$sql = "SELECT * FROM produits WHERE actif = 1";
$params = [];

if ($recherche !== '') {
    $sql .= " AND (nom LIKE ? OR categorie LIKE ?)";
    $params = ["%$recherche%", "%$recherche%"];
}

$sql .= " ORDER BY categorie, nom";

$stmt = $connexion->prepare($sql);
$stmt->execute($params);
$produits = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des produits - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .prix-form {
            display: grid;
            grid-template-columns: repeat(4, minmax(100px, 1fr)) auto;
            gap: 8px;
            align-items: end;
            min-width: 700px;
        }
        .prix-form label {
            display: block;
            font-size: 12px;
            margin-bottom: 5px;
            color: #54258a;
            font-weight: bold;
        }
        .prix-form input, .prix-form select {
            width: 100%;
            padding: 9px;
            border: 1px solid #ded6e9;
            border-radius: 6px;
        }
        .ligne-produit {
            padding: 16px;
            margin-bottom: 12px;
            background: white;
            border: 1px solid #eee7f5;
            border-radius: 12px;
            overflow-x: auto;
        }
        .ligne-produit h3 {
            margin: 0 0 12px;
            color: #32145b;
        }
        .message {
            padding: 12px;
            background: #e1f6e8;
            color: #176b37;
            border-radius: 8px;
            margin-bottom: 15px;
        }
        .erreur {
            padding: 12px;
            background: #ffe7e7;
            color: #b42323;
            border-radius: 8px;
            margin-bottom: 15px;
        }
        @media (max-width: 700px) {
            .conteneur { padding: 0 10px; }
        }
    </style>
</head>
<body>
<?php require __DIR__ . '/includes/menu.php'; ?>


<main class="conteneur">
    <div class="titre-ligne">
        <div>
            <h2>Modifier les produits</h2>
            <p>Renseigne les prix réels de ta boutique.</p>
        </div>
        <a href="produits.php" class="bouton">Catalogue</a>
    </div>

    <?php if ($message): ?>
        <p class="message"><?= e($message) ?></p>
    <?php endif; ?>

    <?php if ($erreur): ?>
        <p class="erreur"><?= e($erreur) ?></p>
    <?php endif; ?>

    <form method="GET" class="recherche">
        <input type="search" name="recherche"
               placeholder="Rechercher un produit..."
               value="<?= e($recherche) ?>">
        <button class="bouton" type="submit">Rechercher</button>
        <a class="lien" href="gestion_produits.php">Tout afficher</a>
    </form>

    <?php foreach ($produits as $p): ?>
        <section class="ligne-produit">
            <h3><?= e($p['nom']) ?> <small>— <?= e($p['categorie']) ?></small></h3>

            <form method="POST" class="prix-form">
                <input type="hidden" name="id_produit"
                       value="<?= (int)$p['id_produit'] ?>">

                <div>
                    <label>Prix d'achat (FCFA)</label>
                    <input type="number" name="prix_achat" min="0"
                           step="0.01" required
                           value="<?= e($p['prix_achat']) ?>">
                </div>

                <div>
                    <label>Prix de vente (FCFA)</label>
                    <input type="number" name="prix_vente" min="0"
                           step="0.01" required
                           value="<?= e($p['prix_vente']) ?>">
                </div>

                <div>
                    <label>Stock minimum</label>
                    <input type="number" name="stock_minimum" min="0"
                           step="0.001" required
                           value="<?= e($p['stock_minimum']) ?>">
                </div>

                <div>
                    <label>Unité</label>
                    <input type="text" name="unite" maxlength="30"
                           required value="<?= e($p['unite']) ?>">
                </div>

                <button class="bouton" type="submit">Enregistrer</button>
            </form>

            <p>
                Stock actuel :
                <strong><?= e($p['stock_actuel']) ?> <?= e($p['unite']) ?></strong>
            </p>
        </section>
    <?php endforeach; ?>

    <?php if (!$produits): ?>
        <p>Aucun produit trouvé.</p>
    <?php endif; ?>
</main>
</body>
</html>