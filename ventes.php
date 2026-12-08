<?php
require_once __DIR__ . '/config/connexion.php';

function h($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function fcfa($montant): string {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

$erreur = '';
$recherche = trim($_GET['recherche'] ?? '');
$dateDebut = trim($_GET['date_debut'] ?? '');
$dateFin = trim($_GET['date_fin'] ?? '');
$idDetail = filter_input(INPUT_GET, 'detail', FILTER_VALIDATE_INT);

$ventes = [];
$details = [];
$venteSelectionnee = null;

try {
    // Historique des ventes avec filtres
    $sql = "SELECT id_vente, date_vente, montant_total,
                   montant_recu, monnaie_rendue,
                   mode_paiement, statut
            FROM ventes
            WHERE 1 = 1";

    $parametres = [];

    if ($recherche !== '' && ctype_digit($recherche)) {
        $sql .= " AND id_vente = :id_vente";
        $parametres[':id_vente'] = (int) $recherche;
    } elseif ($recherche !== '') {
        $sql .= " AND mode_paiement LIKE :recherche";
        $parametres[':recherche'] = '%' . $recherche . '%';
    }

    if ($dateDebut !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $dateDebut);
        if (!$date || $date->format('Y-m-d') !== $dateDebut) {
            throw new InvalidArgumentException("La date de début est invalide.");
        }

        $sql .= " AND date_vente >= :date_debut";
        $parametres[':date_debut'] = $dateDebut . ' 00:00:00';
    }

    if ($dateFin !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $dateFin);
        if (!$date || $date->format('Y-m-d') !== $dateFin) {
            throw new InvalidArgumentException("La date de fin est invalide.");
        }

        if ($dateDebut !== '' && $dateFin < $dateDebut) {
            throw new InvalidArgumentException(
                "La date de fin doit être égale ou postérieure à la date de début."
            );
        }

        $sql .= " AND date_vente < :date_fin";
        $parametres[':date_fin'] = date(
            'Y-m-d',
            strtotime($dateFin . ' +1 day')
        ) . ' 00:00:00';
    }

    $sql .= " ORDER BY date_vente DESC, id_vente DESC LIMIT 200";

    $requeteVentes = $connexion->prepare($sql);
    $requeteVentes->execute($parametres);
    $ventes = $requeteVentes->fetchAll();

    // Consulter le détail d'une vente
    if ($idDetail !== false && $idDetail !== null && $idDetail > 0) {
        $requeteDetail = $connexion->prepare(
            "SELECT id_vente, date_vente, montant_total,
                    montant_recu, monnaie_rendue,
                    mode_paiement, statut
             FROM ventes
             WHERE id_vente = ?"
        );
        $requeteDetail->execute([$idDetail]);
        $venteSelectionnee = $requeteDetail->fetch();

        if ($venteSelectionnee) {
            $requeteLignes = $connexion->prepare(
                "SELECT lv.id_ligne_vente, lv.quantite,
                        lv.prix_unitaire, lv.sous_total,
                        p.nom, p.unite
                 FROM lignes_ventes lv
                 INNER JOIN produits p
                    ON p.id_produit = lv.id_produit
                 WHERE lv.id_vente = ?
                 ORDER BY lv.id_ligne_vente ASC"
            );
            $requeteLignes->execute([$idDetail]);
            $details = $requeteLignes->fetchAll();
        } else {
            $erreur = "Cette vente n'existe pas.";
        }
    }

} catch (InvalidArgumentException $e) {
    $erreur = $e->getMessage();
} catch (PDOException $e) {
    $erreur = "Impossible de récupérer les ventes. Vérifie la connexion à la base.";
}

// Statistiques de la période sélectionnée
$statistiques = [
    'nombre' => 0,
    'montant' => 0
];

try {
    $sqlStats = "SELECT COUNT(*) AS nombre,
                        COALESCE(SUM(montant_total), 0) AS montant
                 FROM ventes
                 WHERE statut = 'Validée'";
    $paramsStats = [];

    if ($dateDebut !== '') {
        $sqlStats .= " AND date_vente >= :date_debut";
        $paramsStats[':date_debut'] = $dateDebut . ' 00:00:00';
    }

    if ($dateFin !== '') {
        $sqlStats .= " AND date_vente < :date_fin";
        $paramsStats[':date_fin'] = date(
            'Y-m-d',
            strtotime($dateFin . ' +1 day')
        ) . ' 00:00:00';
    }

    $requeteStats = $connexion->prepare($sqlStats);
    $requeteStats->execute($paramsStats);
    $statistiques = $requeteStats->fetch();

} catch (PDOException $e) {
    // Les statistiques ne doivent pas empêcher l'affichage de la page.
}

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historique des ventes - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-ventes {
            padding: 25px;
            color: #302744;
        }

        .entete-ventes {
            margin-bottom: 24px;
        }

        .entete-ventes h1 {
            color: #59358c;
            margin-bottom: 8px;
        }

        .entete-ventes p {
            color: #777;
        }

        .carte-ventes {
            background: #fff;
            padding: 22px;
            border-radius: 14px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .carte-ventes h2 {
            color: #59358c;
            margin-top: 0;
        }

        .stats-ventes {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-vente {
            background: #f3edff;
            border-left: 5px solid #8055bd;
            padding: 20px;
            border-radius: 10px;
        }

        .stat-vente small {
            display: block;
            color: #6c617c;
            margin-bottom: 8px;
        }

        .stat-vente strong {
            color: #59358c;
            font-size: 22px;
        }

        .filtres-ventes {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            align-items: end;
        }

        .champ-vente {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .champ-vente label {
            font-weight: 700;
        }

        .champ-vente input {
            width: 100%;
            box-sizing: border-box;
            padding: 11px;
            border: 1px solid #ded5ed;
            border-radius: 8px;
            font: inherit;
        }

        .boutons-ventes {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        .btn-vente {
            display: inline-block;
            border: none;
            border-radius: 8px;
            padding: 10px 15px;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            cursor: pointer;
            text-align: center;
        }

        .btn-violet {
            background: #7042a6;
            color: #fff;
        }

        .btn-orange {
            background: #fff0e3;
            color: #b85d18;
        }

        .btn-vente:hover {
            opacity: .88;
        }

        .table-ventes-responsive {
            overflow-x: auto;
        }

        .table-ventes {
            width: 100%;
            min-width: 800px;
            border-collapse: collapse;
        }

        .table-ventes th,
        .table-ventes td {
            padding: 13px 11px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-ventes th {
            background: #f1e9ff;
            color: #59358c;
        }

        .table-ventes tbody tr:hover {
            background: #faf7ff;
        }

        .statut-validee {
            display: inline-block;
            background: #e6f8ec;
            color: #207442;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 800;
        }

        .message-ventes {
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 20px;
            background: #fdeaea;
            color: #a32323;
            font-weight: 700;
        }

        .recu-vente {
            max-width: 700px;
            margin: 0 auto;
        }

        .recu-entete {
            text-align: center;
            border-bottom: 1px dashed #cfc2df;
            padding-bottom: 15px;
            margin-bottom: 15px;
        }

        .recu-entete h2 {
            margin-bottom: 5px;
        }

        .recu-totaux {
            background: #f8f4ff;
            border-radius: 9px;
            padding: 15px;
            margin-top: 18px;
        }

        .recu-ligne {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 7px 0;
        }

        .recu-ligne.total {
            border-top: 1px solid #ddd0ee;
            margin-top: 8px;
            padding-top: 13px;
            font-size: 18px;
            font-weight: 800;
            color: #59358c;
        }

        .texte-vide {
            text-align: center;
            padding: 25px;
            color: #777;
        }

        @media (max-width: 800px) {
            .page-ventes {
                padding: 14px;
            }

            .carte-ventes {
                padding: 15px;
            }

            .filtres-ventes {
                grid-template-columns: 1fr;
            }

            .stats-ventes {
                grid-template-columns: 1fr;
            }
        }

        @media print {
            body * {
                visibility: hidden;
            }

            #recuImpression,
            #recuImpression * {
                visibility: visible;
            }

            #recuImpression {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                max-width: none;
                box-shadow: none;
                padding: 0;
                margin: 0;
            }

            .ne-pas-imprimer {
                display: none !important;
            }
        }
    </style>
</head>

<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<main class="page-ventes">

    <header class="entete-ventes">
        <h1>💰 Historique des ventes</h1>
        <p>Retrouve les ventes enregistrées et consulte leurs reçus.</p>
    </header>

    <?php if ($erreur !== ''): ?>
        <div class="message-ventes"><?= h($erreur) ?></div>
    <?php endif; ?>

    <section class="stats-ventes">
        <div class="stat-vente">
            <small>Nombre de ventes validées</small>
            <strong><?= (int) ($statistiques['nombre'] ?? 0) ?></strong>
        </div>

        <div class="stat-vente">
            <small>Montant total des ventes validées</small>
            <strong><?= h(fcfa($statistiques['montant'] ?? 0)) ?></strong>
        </div>
    </section>

    <?php if ($venteSelectionnee): ?>
        <section class="carte-ventes recu-vente" id="recuImpression">
            <div class="recu-entete">
                <h2>🛍️ Boutique Manager Sénégal</h2>
                <p>Reçu de vente</p>
                <p><strong>Vente n° <?= (int) $venteSelectionnee['id_vente'] ?></strong></p>
                <p>
                    <?= h(date(
                        'd/m/Y à H:i',
                        strtotime($venteSelectionnee['date_vente'])
                    )) ?>
                </p>
            </div>

            <p>
                <strong>Statut :</strong>
                <?= h($venteSelectionnee['statut']) ?>
            </p>

            <div class="table-ventes-responsive">
                <table class="table-ventes">
                    <thead>
                        <tr>
                            <th>Produit</th>
                            <th>Quantité</th>
                            <th>Prix unitaire</th>
                            <th>Sous-total</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!$details): ?>
                            <tr>
                                <td colspan="4">Aucun détail de produit disponible.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($details as $ligne): ?>
                                <tr>
                                    <td><?= h($ligne['nom']) ?></td>
                                    <td>
                                        <?= h($ligne['quantite']) ?>
                                        <?= h($ligne['unite']) ?>
                                    </td>
                                    <td><?= h(fcfa($ligne['prix_unitaire'])) ?></td>
                                    <td><?= h(fcfa($ligne['sous_total'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="recu-totaux">
                <div class="recu-ligne total">
                    <span>Total</span>
                    <span><?= h(fcfa($venteSelectionnee['montant_total'])) ?></span>
                </div>

                <div class="recu-ligne">
                    <span>Montant reçu</span>
                    <strong><?= h(fcfa($venteSelectionnee['montant_recu'])) ?></strong>
                </div>

                <div class="recu-ligne">
                    <span>Monnaie rendue</span>
                    <strong><?= h(fcfa($venteSelectionnee['monnaie_rendue'])) ?></strong>
                </div>

                <div class="recu-ligne">
                    <span>Mode de paiement</span>
                    <strong><?= h($venteSelectionnee['mode_paiement']) ?></strong>
                </div>
            </div>

            <p style="text-align:center; margin-top:20px;">
                Merci pour votre achat !
            </p>
        </section>

        <div class="boutons-ventes ne-pas-imprimer" style="margin-bottom:24px;">
            <button type="button" class="btn-vente btn-violet"
                onclick="window.print()">
                🖨️ Imprimer le reçu
            </button>

            <a class="btn-vente btn-orange" href="ventes.php">
                Retour à l'historique
            </a>
        </div>
    <?php endif; ?>

    <section class="carte-ventes ne-pas-imprimer">
        <h2>🔎 Rechercher une vente</h2>

        <form method="GET" action="ventes.php">
            <div class="filtres-ventes">
                <div class="champ-vente">
                    <label for="recherche">Numéro de vente ou mode de paiement</label>
                    <input
                        type="text"
                        id="recherche"
                        name="recherche"
                        value="<?= h($recherche) ?>"
                        placeholder="Ex. : 12 ou Wave">
                </div>

                <div class="champ-vente">
                    <label for="date_debut">Date de début</label>
                    <input
                        type="date"
                        id="date_debut"
                        name="date_debut"
                        value="<?= h($dateDebut) ?>">
                </div>

                <div class="champ-vente">
                    <label for="date_fin">Date de fin</label>
                    <input
                        type="date"
                        id="date_fin"
                        name="date_fin"
                        value="<?= h($dateFin) ?>">
                </div>
            </div>

            <div class="boutons-ventes">
                <button type="submit" class="btn-vente btn-violet">
                    Rechercher
                </button>

                <a href="ventes.php" class="btn-vente btn-orange">
                    Réinitialiser
                </a>
            </div>
        </form>
    </section>

    <section class="carte-ventes ne-pas-imprimer">
        <h2>📋 Liste des ventes</h2>

        <div class="table-ventes-responsive">
            <table class="table-ventes">
                <thead>
                    <tr>
                        <th>N° vente</th>
                        <th>Date</th>
                        <th>Total</th>
                        <th>Montant reçu</th>
                        <th>Monnaie rendue</th>
                        <th>Paiement</th>
                        <th>Statut</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$ventes): ?>
                        <tr>
                            <td colspan="8" class="texte-vide">
                                Aucune vente ne correspond à ta recherche.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ventes as $vente): ?>
                            <tr>
                                <td>#<?= (int) $vente['id_vente'] ?></td>

                                <td>
                                    <?= h(date(
                                        'd/m/Y H:i',
                                        strtotime($vente['date_vente'])
                                    )) ?>
                                </td>

                                <td><?= h(fcfa($vente['montant_total'])) ?></td>

                                <td><?= h(fcfa($vente['montant_recu'])) ?></td>

                                <td><?= h(fcfa($vente['monnaie_rendue'])) ?></td>

                                <td><?= h($vente['mode_paiement']) ?></td>

                                <td>
                                    <span class="statut-validee">
                                        <?= h($vente['statut']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        class="btn-vente btn-violet"
                                        href="ventes.php?detail=<?= (int) $vente['id_vente'] ?>">
                                        Voir le reçu
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p style="color:#777; margin-top:14px;">
            Les 200 ventes les plus récentes au maximum sont affichées.
            Utilise les filtres pour retrouver une vente.
        </p>
    </section>

</main>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>