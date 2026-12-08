<?php
require_once __DIR__ . '/config/connexion.php';

function h($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function fcfa($montant): string {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

$recherche = trim($_GET['recherche'] ?? '');
$categorie = trim($_GET['categorie'] ?? '');
$etat = $_GET['etat'] ?? 'tous';

$etatsAutorises = ['tous', 'normal', 'faible', 'rupture'];

if (!in_array($etat, $etatsAutorises, true)) {
    $etat = 'tous';
}

$erreur = '';
$produits = [];
$categories = [];

try {
    // Liste des catégories existantes
    $categories = $connexion->query(
        "SELECT DISTINCT categorie
         FROM produits
         WHERE actif = 1
         ORDER BY categorie ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    // Construire la requête de recherche
    $sql = "SELECT id_produit, nom, categorie, prix_achat,
                   prix_vente, stock_actuel, stock_minimum,
                   unite, actif
            FROM produits
            WHERE actif = 1";

    $parametres = [];

    if ($recherche !== '') {
        $sql .= " AND (nom LIKE :nom OR categorie LIKE :categorie_recherche)";
        $parametres[':nom'] = '%' . $recherche . '%';
        $parametres[':categorie_recherche'] = '%' . $recherche . '%';
    }

    if ($categorie !== '') {
        $sql .= " AND categorie = :categorie";
        $parametres[':categorie'] = $categorie;
    }

    if ($etat === 'rupture') {
        $sql .= " AND stock_actuel <= 0";
    } elseif ($etat === 'faible') {
        $sql .= " AND stock_actuel > 0
                  AND stock_actuel <= stock_minimum";
    } elseif ($etat === 'normal') {
        $sql .= " AND stock_actuel > stock_minimum";
    }

    $sql .= " ORDER BY
                CASE
                    WHEN stock_actuel <= 0 THEN 1
                    WHEN stock_actuel <= stock_minimum THEN 2
                    ELSE 3
                END,
                nom ASC";

    $requete = $connexion->prepare($sql);
    $requete->execute($parametres);
    $produits = $requete->fetchAll();

    // Statistiques générales sur tous les produits actifs
    $statistiques = $connexion->query(
        "SELECT
            COUNT(*) AS nombre_produits,
            COALESCE(SUM(
                CASE WHEN stock_actuel <= 0 THEN 1 ELSE 0 END
            ), 0) AS ruptures,
            COALESCE(SUM(
                CASE WHEN stock_actuel > 0
                     AND stock_actuel <= stock_minimum
                     THEN 1 ELSE 0 END
            ), 0) AS stock_faible,
            COALESCE(SUM(stock_actuel * prix_achat), 0)
                AS valeur_stock
         FROM produits
         WHERE actif = 1"
    )->fetch();

} catch (PDOException $e) {
    $erreur = "Impossible de récupérer les informations du stock. Vérifie la base de données.";
    $statistiques = [
        'nombre_produits' => 0,
        'ruptures' => 0,
        'stock_faible' => 0,
        'valeur_stock' => 0
    ];
}

function statutStock($stock, $minimum): array {
    if ((float) $stock <= 0) {
        return ['Rupture', 'rupture'];
    }

    if ((float) $stock <= (float) $minimum) {
        return ['Stock faible', 'faible'];
    }

    return ['Stock normal', 'normal'];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion du stock - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-stock {
            padding: 25px;
            color: #302744;
        }

        .entete-stock {
            margin-bottom: 24px;
        }

        .entete-stock h1 {
            color: #59358c;
            margin-bottom: 8px;
        }

        .entete-stock p {
            color: #777;
        }

        .statistiques-stock {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 25px;
        }

        .carte-stat-stock {
            padding: 20px;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
            border-left: 5px solid #8055bd;
        }

        .carte-stat-stock small {
            display: block;
            color: #777;
            margin-bottom: 10px;
        }

        .carte-stat-stock strong {
            display: block;
            color: #59358c;
            font-size: 21px;
        }

        .carte-stat-stock.orange {
            border-left-color: #ed9b42;
        }

        .carte-stat-stock.rouge {
            border-left-color: #d94848;
        }

        .carte-stat-stock.vert {
            border-left-color: #2d9a61;
        }

        .carte-stock {
            background: #fff;
            padding: 22px;
            border-radius: 14px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .carte-stock h2 {
            color: #59358c;
            margin-top: 0;
        }

        .filtres-stock {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 14px;
            align-items: end;
        }

        .champ-stock {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .champ-stock label {
            font-weight: 700;
        }

        .champ-stock input,
        .champ-stock select {
            width: 100%;
            box-sizing: border-box;
            padding: 11px;
            border: 1px solid #ded5ed;
            border-radius: 8px;
            font: inherit;
            background: #fff;
        }

        .actions-stock {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        .btn-stock {
            display: inline-block;
            border: none;
            border-radius: 8px;
            padding: 11px 16px;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-violet {
            background: #7042a6;
            color: #fff;
        }

        .btn-orange {
            background: #fff0e3;
            color: #b85d18;
        }

        .table-stock-responsive {
            overflow-x: auto;
        }

        .table-stock {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .table-stock th,
        .table-stock td {
            padding: 13px 11px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-stock th {
            background: #f1e9ff;
            color: #59358c;
        }

        .table-stock tbody tr:hover {
            background: #faf7ff;
        }

        .badge-stock {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        .badge-stock.normal {
            background: #e6f8ec;
            color: #207442;
        }

        .badge-stock.faible {
            background: #fff0d8;
            color: #a55b00;
        }

        .badge-stock.rupture {
            background: #fdeaea;
            color: #a32323;
        }

        .message-stock {
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 20px;
            background: #fdeaea;
            color: #a32323;
            font-weight: 700;
        }

        .vide-stock {
            text-align: center;
            color: #777;
            padding: 25px !important;
        }

        .note-stock {
            color: #777;
            font-size: 13px;
            margin-top: 15px;
        }

        @media (max-width: 1000px) {
            .statistiques-stock {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .page-stock {
                padding: 14px;
            }

            .carte-stock {
                padding: 15px;
            }

            .filtres-stock,
            .statistiques-stock {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<main class="page-stock">

    <header class="entete-stock">
        <h1>📦 Gestion du stock</h1>
        <p>Surveille les quantités disponibles et identifie les besoins de réapprovisionnement.</p>
    </header>

    <?php if ($erreur !== ''): ?>
        <div class="message-stock"><?= h($erreur) ?></div>
    <?php endif; ?>

    <section class="statistiques-stock">
        <div class="carte-stat-stock">
            <small>Produits actifs</small>
            <strong><?= (int) $statistiques['nombre_produits'] ?></strong>
        </div>

        <div class="carte-stat-stock rouge">
            <small>Produits en rupture</small>
            <strong><?= (int) $statistiques['ruptures'] ?></strong>
        </div>

        <div class="carte-stat-stock orange">
            <small>Stocks faibles</small>
            <strong><?= (int) $statistiques['stock_faible'] ?></strong>
        </div>

        <div class="carte-stat-stock vert">
            <small>Valeur du stock au prix d'achat</small>
            <strong><?= h(fcfa($statistiques['valeur_stock'])) ?></strong>
        </div>
    </section>

    <section class="carte-stock">
        <h2>🔎 Rechercher un produit</h2>

        <form method="GET" action="stock.php">
            <div class="filtres-stock">
                <div class="champ-stock">
                    <label for="recherche">Nom ou catégorie</label>
                    <input
                        type="text"
                        id="recherche"
                        name="recherche"
                        value="<?= h($recherche) ?>"
                        placeholder="Ex. : riz, boissons...">
                </div>

                <div class="champ-stock">
                    <label for="categorie">Catégorie</label>
                    <select name="categorie" id="categorie">
                        <option value="">Toutes les catégories</option>
                        <?php foreach ($categories as $nomCategorie): ?>
                            <option
                                value="<?= h($nomCategorie) ?>"
                                <?= $categorie === $nomCategorie ? 'selected' : '' ?>>
                                <?= h($nomCategorie) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="champ-stock">
                    <label for="etat">État du stock</label>
                    <select name="etat" id="etat">
                        <option value="tous" <?= $etat === 'tous' ? 'selected' : '' ?>>
                            Tous les états
                        </option>
                        <option value="normal" <?= $etat === 'normal' ? 'selected' : '' ?>>
                            Stock normal
                        </option>
                        <option value="faible" <?= $etat === 'faible' ? 'selected' : '' ?>>
                            Stock faible
                        </option>
                        <option value="rupture" <?= $etat === 'rupture' ? 'selected' : '' ?>>
                            Rupture
                        </option>
                    </select>
                </div>
            </div>

            <div class="actions-stock">
                <button type="submit" class="btn-stock btn-violet">
                    Rechercher
                </button>

                <a href="stock.php" class="btn-stock btn-orange">
                    Réinitialiser
                </a>
            </div>
        </form>
    </section>

    <section class="carte-stock">
        <h2>📋 État des produits</h2>

        <div class="table-stock-responsive">
            <table class="table-stock">
                <thead>
                    <tr>
                        <th>Produit</th>
                        <th>Catégorie</th>
                        <th>Stock actuel</th>
                        <th>Stock minimum</th>
                        <th>Prix d'achat</th>
                        <th>Valeur du stock</th>
                        <th>État</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$produits): ?>
                        <tr>
                            <td colspan="7" class="vide-stock">
                                Aucun produit ne correspond à ces filtres.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($produits as $produit): ?>
                            <?php
                                [$libelleStatut, $classeStatut] = statutStock(
                                    $produit['stock_actuel'],
                                    $produit['stock_minimum']
                                );

                                $valeurStock =
                                    (float) $produit['stock_actuel'] *
                                    (float) $produit['prix_achat'];
                            ?>
                            <tr>
                                <td>
                                    <strong><?= h($produit['nom']) ?></strong>
                                </td>

                                <td><?= h($produit['categorie']) ?></td>

                                <td>
                                    <?= h($produit['stock_actuel']) ?>
                                    <?= h($produit['unite']) ?>
                                </td>

                                <td>
                                    <?= h($produit['stock_minimum']) ?>
                                    <?= h($produit['unite']) ?>
                                </td>

                                <td><?= h(fcfa($produit['prix_achat'])) ?></td>

                                <td><?= h(fcfa($valeurStock)) ?></td>

                                <td>
                                    <span class="badge-stock <?= h($classeStatut) ?>">
                                        <?= h($libelleStatut) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p class="note-stock">
            Les stocks sont mis à jour par les achats et les ventes validées.
            La valeur affichée correspond au stock actuel multiplié par le prix d'achat enregistré.
        </p>
    </section>

</main>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>