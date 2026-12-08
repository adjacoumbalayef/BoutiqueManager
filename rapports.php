<?php
require_once __DIR__ . '/config/connexion.php';

function h($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function fcfa($montant): string {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

$dateDebut = trim($_GET['date_debut'] ?? date('Y-m-01'));
$dateFin = trim($_GET['date_fin'] ?? date('Y-m-d'));
$erreur = '';

function dateValide(string $date): bool {
    $objet = DateTime::createFromFormat('!Y-m-d', $date);
    return $objet !== false && $objet->format('Y-m-d') === $date;
}

$chiffreAffaires = 0;
$coutProduitsVendus = 0;
$beneficeBrut = 0;
$totalAchats = 0;
$totalDepenses = 0;
$nombreVentes = 0;
$nombreDepenses = 0;
$ventesParJour = [];
$depensesParMode = [];

if (
    !dateValide($dateDebut) ||
    !dateValide($dateFin) ||
    $dateFin < $dateDebut
) {
    $erreur = "Sélectionne une période valide : la date de fin doit être égale ou postérieure à la date de début.";
} else {
    try {
        $debut = $dateDebut . ' 00:00:00';
        $finExclusive = date(
            'Y-m-d',
            strtotime($dateFin . ' +1 day')
        ) . ' 00:00:00';

        // Chiffre d'affaires et nombre de ventes validées
        $requete = $connexion->prepare(
            "SELECT COUNT(*) AS nombre_ventes,
                    COALESCE(SUM(montant_total), 0) AS chiffre_affaires
             FROM ventes
             WHERE statut = 'Validée'
               AND date_vente >= ?
               AND date_vente < ?"
        );
        $requete->execute([$debut, $finExclusive]);
        $resultatVentes = $requete->fetch();

        $nombreVentes = (int) $resultatVentes['nombre_ventes'];
        $chiffreAffaires = (float) $resultatVentes['chiffre_affaires'];

        // Coût d'achat des produits vendus
        $requete = $connexion->prepare(
            "SELECT COALESCE(
                SUM(lv.quantite * lv.prix_achat_unitaire), 0
             ) AS cout_produits
             FROM lignes_ventes lv
             INNER JOIN ventes v ON v.id_vente = lv.id_vente
             WHERE v.statut = 'Validée'
               AND v.date_vente >= ?
               AND v.date_vente < ?"
        );
        $requete->execute([$debut, $finExclusive]);
        $coutProduitsVendus = (float) $requete->fetchColumn();

        $beneficeBrut = $chiffreAffaires - $coutProduitsVendus;

        // Achats de marchandises enregistrés pendant la période
        $requete = $connexion->prepare(
            "SELECT COALESCE(SUM(montant_total), 0)
             FROM achats
             WHERE date_achat >= ?
               AND date_achat < ?"
        );
        $requete->execute([$debut, $finExclusive]);
        $totalAchats = (float) $requete->fetchColumn();

        // Dépenses de fonctionnement
        $requete = $connexion->prepare(
            "SELECT COUNT(*) AS nombre,
                    COALESCE(SUM(montant), 0) AS total
             FROM depenses
             WHERE date_depense >= ?
               AND date_depense <= ?"
        );
        $requete->execute([$dateDebut, $dateFin]);
        $resultatDepenses = $requete->fetch();

        $nombreDepenses = (int) $resultatDepenses['nombre'];
        $totalDepenses = (float) $resultatDepenses['total'];

        // Résultat estimé après dépenses
        $resultatNetEstime = $beneficeBrut - $totalDepenses;

        // Ventes regroupées par jour
        $requete = $connexion->prepare(
            "SELECT DATE(date_vente) AS jour,
                    SUM(montant_total) AS total
             FROM ventes
             WHERE statut = 'Validée'
               AND date_vente >= ?
               AND date_vente < ?
             GROUP BY DATE(date_vente)
             ORDER BY jour ASC"
        );
        $requete->execute([$debut, $finExclusive]);
        $ventesParJour = $requete->fetchAll();

        // Dépenses regroupées par mode de paiement
        $requete = $connexion->prepare(
            "SELECT mode_paiement, SUM(montant) AS total
             FROM depenses
             WHERE date_depense >= ?
               AND date_depense <= ?
             GROUP BY mode_paiement
             ORDER BY total DESC"
        );
        $requete->execute([$dateDebut, $dateFin]);
        $depensesParMode = $requete->fetchAll();

    } catch (PDOException $e) {
        $erreur = "Impossible de calculer les rapports. Vérifie les tables et la connexion à la base de données.";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports financiers - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-rapports {
            padding: 25px;
            color: #302744;
        }

        .entete-rapports {
            margin-bottom: 24px;
        }

        .entete-rapports h1 {
            color: #59358c;
            margin-bottom: 8px;
        }

        .entete-rapports p {
            color: #777;
        }

        .carte-rapports {
            background: #fff;
            padding: 22px;
            border-radius: 14px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .carte-rapports h2 {
            color: #59358c;
            margin-top: 0;
        }

        .filtres-rapports {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .champ-rapport {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .champ-rapport label {
            font-weight: 700;
        }

        .champ-rapport input {
            width: 100%;
            box-sizing: border-box;
            padding: 11px;
            border: 1px solid #ded5ed;
            border-radius: 8px;
            font: inherit;
        }

        .boutons-rapports {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        .btn-rapport {
            display: inline-block;
            padding: 11px 16px;
            border: none;
            border-radius: 8px;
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

        .grille-rapports {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-rapport {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            border-left: 5px solid #8055bd;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
            min-width: 0;
        }

        .stat-rapport small {
            display: block;
            color: #777;
            margin-bottom: 10px;
        }

        .stat-rapport strong {
            display: block;
            color: #59358c;
            font-size: 21px;
            overflow-wrap: anywhere;
        }

        .stat-rapport.vert {
            border-left-color: #2d9a61;
        }

        .stat-rapport.orange {
            border-left-color: #ed9b42;
        }

        .stat-rapport.rouge {
            border-left-color: #d94848;
        }

        .table-rapport-responsive {
            overflow-x: auto;
        }

        .table-rapport {
            width: 100%;
            min-width: 450px;
            border-collapse: collapse;
        }

        .table-rapport th,
        .table-rapport td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-rapport th {
            background: #f1e9ff;
            color: #59358c;
        }

        .alerte-rapport {
            padding: 14px;
            background: #fdeaea;
            color: #a32323;
            border-radius: 9px;
            margin-bottom: 20px;
            font-weight: 700;
        }

        .note-rapport {
            color: #777;
            font-size: 13px;
            line-height: 1.6;
        }

        .barre-simple {
            height: 10px;
            border-radius: 20px;
            background: #eee8f5;
            overflow: hidden;
            margin-top: 8px;
        }

        .barre-simple span {
            display: block;
            height: 100%;
            background: #8055bd;
            border-radius: 20px;
        }

        @media (max-width: 1000px) {
            .grille-rapports {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
            .page-rapports {
                padding: 14px;
            }

            .carte-rapports {
                padding: 15px;
            }

            .grille-rapports,
            .filtres-rapports {
                grid-template-columns: 1fr;
            }
        }

        @media print {
            .menu-lateral,
            .barre-haut,
            .filtres-rapports,
            .boutons-rapports {
                display: none !important;
            }

            .application {
                display: block !important;
            }

            .contenu-application,
            .page-rapports {
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
            }

            .carte-rapports,
            .stat-rapport {
                box-shadow: none;
                break-inside: avoid;
            }
        }
    </style>
</head>

<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<main class="page-rapports">

    <header class="entete-rapports">
        <h1>📈 Rapports financiers</h1>
        <p>Analyse les ventes, le coût des produits vendus et les dépenses.</p>
    </header>

    <?php if ($erreur !== ''): ?>
        <div class="alerte-rapport"><?= h($erreur) ?></div>
    <?php endif; ?>

    <section class="carte-rapports">
        <h2>📅 Choisir une période</h2>

        <form method="GET" action="rapports.php">
            <div class="filtres-rapports">
                <div class="champ-rapport">
                    <label for="date_debut">Date de début</label>
                    <input type="date" id="date_debut" name="date_debut"
                           value="<?= h($dateDebut) ?>" required>
                </div>

                <div class="champ-rapport">
                    <label for="date_fin">Date de fin</label>
                    <input type="date" id="date_fin" name="date_fin"
                           value="<?= h($dateFin) ?>" required>
                </div>
            </div>

            <div class="boutons-rapports">
                <button type="submit" class="btn-rapport btn-violet">
                    Générer le rapport
                </button>

                <a href="rapports.php" class="btn-rapport btn-orange">
                    Ce mois-ci
                </a>

                <button type="button" onclick="window.print()"
                        class="btn-rapport btn-orange">
                    🖨️ Imprimer le rapport
                </button>
            </div>
        </form>
    </section>

    <?php if ($erreur === ''): ?>

        <section class="grille-rapports">
            <div class="stat-rapport">
                <small>Chiffre d'affaires</small>
                <strong><?= h(fcfa($chiffreAffaires)) ?></strong>
                <p><?= $nombreVentes ?> vente(s) validée(s)</p>
            </div>

            <div class="stat-rapport orange">
                <small>Coût des produits vendus</small>
                <strong><?= h(fcfa($coutProduitsVendus)) ?></strong>
            </div>

            <div class="stat-rapport vert">
                <small>Bénéfice brut estimé</small>
                <strong><?= h(fcfa($beneficeBrut)) ?></strong>
            </div>

            <div class="stat-rapport">
                <small>Achats enregistrés</small>
                <strong><?= h(fcfa($totalAchats)) ?></strong>
            </div>

            <div class="stat-rapport orange">
                <small>Dépenses de fonctionnement</small>
                <strong><?= h(fcfa($totalDepenses)) ?></strong>
                <p><?= $nombreDepenses ?> dépense(s)</p>
            </div>

            <div class="stat-rapport <?= $resultatNetEstime >= 0 ? 'vert' : 'rouge' ?>">
                <small>Résultat estimé après dépenses</small>
                <strong><?= h(fcfa($resultatNetEstime)) ?></strong>
            </div>
        </section>

        <section class="carte-rapports">
            <h2>📊 Ventes par jour</h2>

            <?php if (!$ventesParJour): ?>
                <p>Aucune vente validée sur cette période.</p>
            <?php else: ?>
                <?php
                    $maximumVente = max(array_map(
                        fn($ligne) => (float) $ligne['total'],
                        $ventesParJour
                    ));
                ?>

                <div class="table-rapport-responsive">
                    <table class="table-rapport">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Chiffre d'affaires</th>
                                <th>Comparaison visuelle</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($ventesParJour as $ligne): ?>
                                <?php
                                    $pourcentage = $maximumVente > 0
                                        ? ((float) $ligne['total'] / $maximumVente) * 100
                                        : 0;
                                ?>
                                <tr>
                                    <td>
                                        <?= h(date(
                                            'd/m/Y',
                                            strtotime($ligne['jour'])
                                        )) ?>
                                    </td>
                                    <td><?= h(fcfa($ligne['total'])) ?></td>
                                    <td>
                                        <div class="barre-simple">
                                            <span style="width:<?= $pourcentage ?>%"></span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="carte-rapports">
            <h2>💳 Dépenses par mode de paiement</h2>

            <?php if (!$depensesParMode): ?>
                <p>Aucune dépense enregistrée sur cette période.</p>
            <?php else: ?>
                <div class="table-rapport-responsive">
                    <table class="table-rapport">
                        <thead>
                            <tr>
                                <th>Mode de paiement</th>
                                <th>Montant total</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($depensesParMode as $ligne): ?>
                                <tr>
                                    <td><?= h($ligne['mode_paiement']) ?></td>
                                    <td><?= h(fcfa($ligne['total'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="carte-rapports">
            <h2>ℹ️ Comment lire ce rapport ?</h2>

            <p>
                <strong>Chiffre d'affaires :</strong>
                somme des ventes validées, sans déduire les coûts.
            </p>

            <p>
                <strong>Bénéfice brut estimé :</strong>
                chiffre d'affaires moins le coût d'achat des marchandises vendues.
            </p>

            <p>
                <strong>Résultat estimé après dépenses :</strong>
                bénéfice brut estimé moins les dépenses de fonctionnement enregistrées.
            </p>

            <p class="note-rapport">
                Les achats de marchandises sont affichés séparément : on ne les
                soustrait pas une deuxième fois du bénéfice brut, car le coût des
                produits vendus est déjà calculé à partir de
                lignes_ventes.prix_achat_unitaire. Ce résultat reste une estimation :
                il ne comprend pas nécessairement toutes les charges, taxes,
                pertes ou variations de stock.
            </p>
        </section>

    <?php endif; ?>

</main>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>