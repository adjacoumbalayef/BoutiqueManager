<?php
require_once __DIR__ . '/config/connexion.php';

/**
 * Protection de l'affichage HTML.
 */
function e($valeur) {
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

/**
 * Formatage des montants en FCFA.
 */
function fcfa($montant) {
    return number_format(
        (float) $montant,
        0,
        ',',
        ' '
    ) . ' FCFA';
}

/**
 * 1. Nombre de produits actifs.
 */
$nbProduits = (int) $connexion->query(
    "SELECT COUNT(*)
     FROM produits
     WHERE actif = 1"
)->fetchColumn();

/**
 * 2. Nombre de produits dont le stock est faible.
 */
$stockFaible = (int) $connexion->query(
    "SELECT COUNT(*)
     FROM produits
     WHERE actif = 1
       AND stock_actuel <= stock_minimum"
)->fetchColumn();

/**
 * 3. Valeur du stock au prix d'achat.
 */
$valeurStock = (float) $connexion->query(
    "SELECT COALESCE(SUM(stock_actuel * prix_achat), 0)
     FROM produits
     WHERE actif = 1"
)->fetchColumn();

/**
 * 4. Chiffre d'affaires du jour.
 */
$caJour = (float) $connexion->query(
    "SELECT COALESCE(SUM(montant_total), 0)
     FROM ventes
     WHERE statut = 'Validée'
       AND DATE(date_vente) = CURDATE()"
)->fetchColumn();

/**
 * 5. Nombre de ventes validées aujourd'hui.
 */
$nbVentes = (int) $connexion->query(
    "SELECT COUNT(*)
     FROM ventes
     WHERE statut = 'Validée'
       AND DATE(date_vente) = CURDATE()"
)->fetchColumn();

/**
 * 6. Montant des achats du jour.
 */
$achatsJour = (float) $connexion->query(
    "SELECT COALESCE(SUM(montant_total), 0)
     FROM achats
     WHERE DATE(date_achat) = CURDATE()"
)->fetchColumn();

/**
 * 7. Dernières ventes enregistrées.
 */
$dernieresVentes = $connexion->query(
    "SELECT
        id_vente,
        date_vente,
        montant_total,
        mode_paiement
     FROM ventes
     ORDER BY id_vente DESC
     LIMIT 5"
)->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Tableau de bord - Boutique Manager Sénégal</title>

    <!-- Feuille de style principale -->
    <link rel="stylesheet" href="style.css">
</head>

<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<!-- BANDEAU D'ACCUEIL -->
<section class="bienvenue">
    <h1>Bienvenue dans votre boutique 👋</h1>

    <p>
        Gérez vos produits, vos achats et vos ventes
        au même endroit.
    </p>
</section>

<!-- CARTES DE STATISTIQUES -->
<section class="cartes">

    <article class="carte">
        <span class="icone">📦</span>

        <p>Produits enregistrés</p>

        <h2><?= $nbProduits ?></h2>
    </article>

    <article class="carte">
        <span class="icone">💰</span>

        <p>Chiffre d'affaires du jour</p>

        <h2><?= e(fcfa($caJour)) ?></h2>
    </article>

    <article class="carte">
        <span class="icone">🛒</span>

        <p>Achats du jour</p>

        <h2><?= e(fcfa($achatsJour)) ?></h2>
    </article>

    <article class="carte">
        <span class="icone">⚠️</span>

        <p>Produits en stock faible</p>

        <h2><?= $stockFaible ?></h2>
    </article>

    <article class="carte">
        <span class="icone">🧾</span>

        <p>Ventes du jour</p>

        <h2><?= $nbVentes ?></h2>
    </article>

    <article class="carte">
        <span class="icone">🏪</span>

        <p>Valeur du stock au prix d'achat</p>

        <h2><?= e(fcfa($valeurStock)) ?></h2>
    </article>

</section>

<!-- ACCES RAPIDE -->
<section class="raccourcis">

    <h2>Accès rapide</h2>

    <div class="boutons-rapides">

        <a href="produits.php" class="bouton">
            📦 Produits
        </a>

        <a href="gestion_produits.php" class="bouton">
            🏷️ Modifier les prix
        </a>

        <a href="achats.php" class="bouton bouton-orange">
            🛒 Nouvel achat
        </a>

        <a href="caisse.php" class="bouton bouton-orange">
            🧾 Nouvelle vente
        </a>

        <a href="stock.php" class="bouton bouton-secondaire">
            📊 Voir le stock
        </a>

        <a href="rapports.php" class="bouton bouton-secondaire">
            📈 Rapports
        </a>

    </div>

</section>

<!-- DERNIERES VENTES -->
<section class="bloc-ventes">

    <h2>Dernières ventes</h2>

    <div class="table-dashboard">

        <table>

            <thead>
                <tr>
                    <th>N° vente</th>
                    <th>Date</th>
                    <th>Montant</th>
                    <th>Paiement</th>
                </tr>
            </thead>

            <tbody>

            <?php if (empty($dernieresVentes)): ?>

                <tr>
                    <td colspan="4">
                        Aucune vente enregistrée pour le moment.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($dernieresVentes as $vente): ?>

                    <tr>
                        <td>
                            #<?= (int) $vente['id_vente'] ?>
                        </td>

                        <td>
                            <?php
                            $timestamp = strtotime(
                                $vente['date_vente']
                            );

                            echo $timestamp !== false
                                ? e(date('d/m/Y H:i', $timestamp))
                                : e($vente['date_vente']);
                            ?>
                        </td>

                        <td>
                            <?= e(fcfa($vente['montant_total'])) ?>
                        </td>

                        <td>
                            <?= e($vente['mode_paiement']) ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

    <p>
        <a class="lien" href="ventes.php">
            Voir toutes les ventes →
        </a>
    </p>

</section>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>