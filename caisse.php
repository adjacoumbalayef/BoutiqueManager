<?php
session_start();

require_once __DIR__ . '/config/connexion.php';

function h($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function fcfa($montant): string {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

$message = '';
$erreur = '';

$modesPaiement = [
    'Espèces',
    'Wave',
    'Orange Money',
    'Carte bancaire',
    'Paiement mixte'
];

$panier = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ids = $_POST['id_produit'] ?? [];
    $quantites = $_POST['quantite'] ?? [];
    $modePaiement = $_POST['mode_paiement'] ?? '';
    $montantRecuBrut = trim((string) ($_POST['montant_recu'] ?? ''));

    try {
        if (
            !is_array($ids) ||
            !is_array($quantites) ||
            count($ids) === 0 ||
            count($ids) !== count($quantites)
        ) {
            throw new Exception("Ajoute au moins un produit à la vente.");
        }

        if (!in_array($modePaiement, $modesPaiement, true)) {
            throw new Exception("Le mode de paiement est invalide.");
        }

        if (
            $montantRecuBrut === '' ||
            !is_numeric($montantRecuBrut) ||
            !is_finite((float) $montantRecuBrut) ||
            (float) $montantRecuBrut < 0
        ) {
            throw new Exception("Saisis un montant reçu valide.");
        }

        $montantRecu = round((float) $montantRecuBrut, 2);

        if ($montantRecu > 999999999999.99) {
            throw new Exception("Le montant reçu est trop élevé.");
        }

        $connexion->beginTransaction();

        $lignes = [];
        $total = 0;

        foreach ($ids as $i => $idBrut) {
            $idBrut = (string) $idBrut;
            $quantiteBrute = trim((string) ($quantites[$i] ?? ''));

            if (!ctype_digit($idBrut) || (int) $idBrut <= 0) {
                throw new Exception("Un produit sélectionné est invalide.");
            }

            if (
                $quantiteBrute === '' ||
                !is_numeric($quantiteBrute) ||
                !is_finite((float) $quantiteBrute) ||
                (float) $quantiteBrute <= 0
            ) {
                throw new Exception("Toutes les quantités doivent être supérieures à zéro.");
            }

            $idProduit = (int) $idBrut;
            $quantite = round((float) $quantiteBrute, 3);

            if ($quantite <= 0 || $quantite > 9999999.999) {
                throw new Exception("Une quantité dépasse la limite autorisée.");
            }

            // Verrouiller le produit pendant la vente
            $requeteProduit = $connexion->prepare(
                "SELECT id_produit, nom, prix_vente, prix_achat, stock_actuel
                 FROM produits
                 WHERE id_produit = ? AND actif = 1
                 FOR UPDATE"
            );

            $requeteProduit->execute([$idProduit]);
            $produit = $requeteProduit->fetch();

            if (!$produit) {
                throw new Exception("Un produit n'existe plus ou est inactif.");
            }

            // Calculer les quantités déjà demandées pour ce même produit
            $quantiteTotaleProduit = $quantite;

            foreach ($lignes as $ligneExistante) {
                if ($ligneExistante['id_produit'] === $idProduit) {
                    $quantiteTotaleProduit += $ligneExistante['quantite'];
                }
            }

            if ($quantiteTotaleProduit > (float) $produit['stock_actuel']) {
                throw new Exception(
                    "Stock insuffisant pour « " . $produit['nom'] .
                    " ». Stock disponible : " .
                    $produit['stock_actuel'] . "."
                );
            }

            $prixVente = round((float) $produit['prix_vente'], 2);
            $prixAchat = round((float) $produit['prix_achat'], 2);

            if ($prixVente < 0 || $prixAchat < 0) {
                throw new Exception("Le prix du produit est invalide.");
            }

            $sousTotal = round($quantite * $prixVente, 2);
            $total = round($total + $sousTotal, 2);

            $lignes[] = [
                'id_produit' => $idProduit,
                'nom' => $produit['nom'],
                'quantite' => $quantite,
                'prix_unitaire' => $prixVente,
                'prix_achat_unitaire' => $prixAchat,
                'sous_total' => $sousTotal
            ];
        }

        if ($total <= 0) {
            throw new Exception(
                "Le total doit être supérieur à zéro. Vérifie les prix de vente."
            );
        }

        if ($montantRecu < $total) {
            throw new Exception(
                "Le montant reçu est insuffisant. Total à payer : " .
                fcfa($total) . "."
            );
        }

        $monnaieRendue = round($montantRecu - $total, 2);

        // Enregistrer la vente
        $requeteVente = $connexion->prepare(
            "INSERT INTO ventes
                (montant_total, montant_recu, monnaie_rendue,
                 mode_paiement, statut)
             VALUES (?, ?, ?, ?, 'Validée')"
        );

        $requeteVente->execute([
            $total,
            $montantRecu,
            $monnaieRendue,
            $modePaiement
        ]);

        $idVente = (int) $connexion->lastInsertId();

        $requeteLigne = $connexion->prepare(
            "INSERT INTO lignes_ventes
                (id_vente, id_produit, quantite,
                 prix_unitaire, prix_achat_unitaire, sous_total)
             VALUES (?, ?, ?, ?, ?, ?)"
        );

        $requeteStock = $connexion->prepare(
            "UPDATE produits
             SET stock_actuel = stock_actuel - ?
             WHERE id_produit = ?
               AND actif = 1
               AND stock_actuel >= ?"
        );

        foreach ($lignes as $ligne) {
            $requeteStock->execute([
                $ligne['quantite'],
                $ligne['id_produit'],
                $ligne['quantite']
            ]);

            if ($requeteStock->rowCount() !== 1) {
                throw new Exception(
                    "Le stock a changé pendant la vente. Réessaie."
                );
            }

            $requeteLigne->execute([
                $idVente,
                $ligne['id_produit'],
                $ligne['quantite'],
                $ligne['prix_unitaire'],
                $ligne['prix_achat_unitaire'],
                $ligne['sous_total']
            ]);
        }

        $connexion->commit();

        header('Location: caisse.php?vente=ok&id=' . $idVente);
        exit;

    } catch (Throwable $e) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }

        $erreur = $e instanceof PDOException
            ? "La vente n'a pas pu être enregistrée. Vérifie les données et réessaie."
            : $e->getMessage();

        foreach ($ids as $i => $id) {
            $panier[] = [
                'id_produit' => $id,
                'quantite' => $quantites[$i] ?? '1'
            ];
        }
    }
}

// Produits actifs disponibles
$produits = $connexion->query(
    "SELECT id_produit, nom, categorie, prix_vente,
            prix_achat, stock_actuel, unite
     FROM produits
     WHERE actif = 1
     ORDER BY nom ASC"
)->fetchAll();

// Historique récent
$ventes = $connexion->query(
    "SELECT id_vente, date_vente, montant_total,
            montant_recu, monnaie_rendue, mode_paiement
     FROM ventes
     WHERE statut = 'Validée'
     ORDER BY date_vente DESC, id_vente DESC
     LIMIT 10"
)->fetchAll();

$venteReussie = (
    isset($_GET['vente'], $_GET['id']) &&
    $_GET['vente'] === 'ok' &&
    ctype_digit((string) $_GET['id'])
) ? (int) $_GET['id'] : 0;

$detailsVente = [];
$venteConfirmee = null;

if ($venteReussie > 0) {
    $requeteConfirmation = $connexion->prepare(
        "SELECT id_vente, date_vente, montant_total,
                montant_recu, monnaie_rendue, mode_paiement
         FROM ventes
         WHERE id_vente = ? AND statut = 'Validée'"
    );
    $requeteConfirmation->execute([$venteReussie]);
    $venteConfirmee = $requeteConfirmation->fetch();

    if ($venteConfirmee) {
        $requeteDetails = $connexion->prepare(
            "SELECT lv.quantite, lv.prix_unitaire,
                    lv.sous_total, p.nom, p.unite
             FROM lignes_ventes lv
             JOIN produits p ON p.id_produit = lv.id_produit
             WHERE lv.id_vente = ?
             ORDER BY lv.id_ligne_vente"
        );
        $requeteDetails->execute([$venteReussie]);
        $detailsVente = $requeteDetails->fetchAll();
    }
}

if (!$panier) {
    $panier[] = ['id_produit' => '', 'quantite' => '1'];
}

$ancienMode = $_POST['mode_paiement'] ?? 'Espèces';

if (!in_array($ancienMode, $modesPaiement, true)) {
    $ancienMode = 'Espèces';
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Caisse - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-caisse {
            padding: 25px;
            color: #302744;
        }

        .entete-caisse { margin-bottom: 24px; }

        .entete-caisse h1 {
            color: #59358c;
            margin-bottom: 8px;
        }

        .entete-caisse p { color: #777; }

        .carte-caisse {
            background: #fff;
            padding: 22px;
            border-radius: 14px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .carte-caisse h2 {
            color: #59358c;
            margin-top: 0;
        }

        .form-caisse {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 16px;
        }

        .champ-caisse {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .champ-caisse label { font-weight: 700; }

        .champ-caisse input,
        .champ-caisse select {
            width: 100%;
            box-sizing: border-box;
            padding: 11px;
            border: 1px solid #ded5ed;
            border-radius: 8px;
            font: inherit;
        }

        .table-caisse-responsive { overflow-x: auto; }

        .table-caisse {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
            margin-top: 18px;
        }

        .table-caisse th,
        .table-caisse td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-caisse th {
            background: #f1e9ff;
            color: #59358c;
        }

        .table-caisse input,
        .table-caisse select {
            width: 100%;
            min-width: 90px;
            box-sizing: border-box;
            padding: 9px;
            border: 1px solid #ded5ed;
            border-radius: 7px;
        }

        .btn-caisse {
            border: none;
            border-radius: 8px;
            padding: 11px 16px;
            font-weight: 700;
            cursor: pointer;
            font: inherit;
        }

        .btn-valider {
            background: #7042a6;
            color: #fff;
        }

        .btn-valider:hover { background: #512b80; }

        .btn-ajouter {
            background: #fff0e3;
            color: #b85d18;
        }

        .btn-retirer {
            background: #fde8e8;
            color: #b42323;
        }

        .actions-caisse {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .total-caisse {
            padding: 18px;
            margin-top: 20px;
            background: #f3edff;
            border-left: 5px solid #8055bd;
            border-radius: 8px;
            text-align: right;
            color: #59358c;
            font-size: 19px;
            font-weight: 800;
        }

        .resume-paiement {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-top: 18px;
        }

        .resume-paiement > div {
            background: #faf7ff;
            border: 1px solid #eee5fa;
            border-radius: 10px;
            padding: 15px;
        }

        .resume-paiement small {
            display: block;
            color: #777;
            margin-bottom: 7px;
        }

        .resume-paiement strong {
            color: #59358c;
            font-size: 17px;
        }

        .alerte-caisse {
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-weight: 700;
        }

        .alerte-erreur {
            background: #fdeaea;
            color: #a32323;
        }

        .alerte-succes {
            background: #e6f8ec;
            color: #207442;
        }

        .table-historique {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        .table-historique th,
        .table-historique td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-historique th {
            background: #f1e9ff;
            color: #59358c;
        }

        .details-ticket {
            border: 1px dashed #8055bd;
            background: #fcfaff;
            padding: 18px;
            border-radius: 10px;
            margin-top: 15px;
        }

        .details-ticket h3 { color: #59358c; }

        @media (max-width: 700px) {
            .page-caisse { padding: 14px; }
            .carte-caisse { padding: 15px; }
            .form-caisse { grid-template-columns: 1fr; }
            .resume-paiement { grid-template-columns: 1fr; }
        }
    </style>
</head>

<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<main class="page-caisse">

    <header class="entete-caisse">
        <h1>🧾 Caisse</h1>
        <p>Enregistre les ventes et suis les paiements de ta boutique.</p>
    </header>

    <?php if ($erreur !== ''): ?>
        <div class="alerte-caisse alerte-erreur">
            <?= h($erreur) ?>
        </div>
    <?php endif; ?>

    <?php if ($venteConfirmee): ?>
        <div class="alerte-caisse alerte-succes">
            Vente n° <?= (int) $venteConfirmee['id_vente'] ?>
            enregistrée avec succès. Le stock a été mis à jour.
        </div>

        <section class="carte-caisse details-ticket">
            <h2>✅ Reçu de vente</h2>
            <p><strong>Numéro :</strong> #<?= (int) $venteConfirmee['id_vente'] ?></p>
            <p><strong>Date :</strong>
                <?= h(date('d/m/Y H:i', strtotime($venteConfirmee['date_vente']))) ?>
            </p>

            <div class="table-caisse-responsive">
                <table class="table-caisse">
                    <thead>
                        <tr>
                            <th>Produit</th>
                            <th>Quantité</th>
                            <th>Prix unitaire</th>
                            <th>Sous-total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($detailsVente as $detail): ?>
                            <tr>
                                <td><?= h($detail['nom']) ?></td>
                                <td><?= h($detail['quantite']) ?> <?= h($detail['unite']) ?></td>
                                <td><?= h(fcfa($detail['prix_unitaire'])) ?></td>
                                <td><?= h(fcfa($detail['sous_total'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p><strong>Total :</strong> <?= h(fcfa($venteConfirmee['montant_total'])) ?></p>
            <p><strong>Montant reçu :</strong> <?= h(fcfa($venteConfirmee['montant_recu'])) ?></p>
            <p><strong>Monnaie rendue :</strong> <?= h(fcfa($venteConfirmee['monnaie_rendue'])) ?></p>
            <p><strong>Paiement :</strong> <?= h($venteConfirmee['mode_paiement']) ?></p>

            <button type="button" class="btn-caisse btn-valider"
                onclick="window.print()">
                🖨️ Imprimer le reçu
            </button>
        </section>
    <?php endif; ?>

    <?php if (count($produits) === 0): ?>
        <div class="alerte-caisse alerte-erreur">
            Aucun produit actif. Ajoute des produits et renseigne leurs prix
            de vente et leurs stocks avant de commencer.
        </div>
    <?php else: ?>

    <section class="carte-caisse">
        <h2>Nouvelle vente</h2>

        <form method="POST" action="caisse.php" id="formCaisse">

            <div class="form-caisse">
                <div class="champ-caisse">
                    <label for="mode_paiement">Mode de paiement</label>
                    <select name="mode_paiement" id="mode_paiement" required>
                        <?php foreach ($modesPaiement as $mode): ?>
                            <option value="<?= h($mode) ?>"
                                <?= $ancienMode === $mode ? 'selected' : '' ?>>
                                <?= h($mode) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="champ-caisse">
                    <label for="montant_recu">Montant reçu (FCFA)</label>
                    <input type="number" id="montant_recu"
                        name="montant_recu" min="0" step="0.01"
                        value="<?= h($_POST['montant_recu'] ?? '') ?>"
                        required>
                </div>
            </div>

            <div class="table-caisse-responsive">
                <table class="table-caisse">
                    <thead>
                        <tr>
                            <th>Produit</th>
                            <th>Stock disponible</th>
                            <th>Quantité vendue</th>
                            <th>Prix unitaire</th>
                            <th>Sous-total</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody id="corpsCaisse">
                        <?php foreach ($panier as $ligne): ?>
                            <tr>
                                <td>
                                    <select name="id_produit[]"
                                        class="select-produit" required>
                                        <option value="">Choisir un produit</option>
                                        <?php foreach ($produits as $produit): ?>
                                            <option
                                                value="<?= (int) $produit['id_produit'] ?>"
                                                data-prix="<?= h($produit['prix_vente']) ?>"
                                                data-stock="<?= h($produit['stock_actuel']) ?>"
                                                data-unite="<?= h($produit['unite']) ?>"
                                                <?= (string) $ligne['id_produit'] ===
                                                    (string) $produit['id_produit']
                                                    ? 'selected' : '' ?>>
                                                <?= h($produit['nom']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>

                                <td class="stock-disponible">—</td>

                                <td>
                                    <input type="number" name="quantite[]"
                                        class="quantite-caisse"
                                        min="0.001" step="0.001"
                                        value="<?= h($ligne['quantite']) ?>"
                                        required>
                                </td>

                                <td class="prix-caisse">—</td>

                                <td class="sous-total-caisse">0 FCFA</td>

                                <td>
                                    <button type="button"
                                        class="btn-caisse btn-retirer retirer-ligne">
                                        Retirer
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="resume-paiement">
                <div>
                    <small>Total à payer</small>
                    <strong id="totalCaisse">0 FCFA</strong>
                </div>
                <div>
                    <small>Montant reçu</small>
                    <strong id="recuCaisse">0 FCFA</strong>
                </div>
                <div>
                    <small>Monnaie à rendre</small>
                    <strong id="monnaieCaisse">0 FCFA</strong>
                </div>
            </div>

            <div class="actions-caisse">
                <button type="button" class="btn-caisse btn-ajouter"
                    id="ajouterProduit">
                    + Ajouter un produit
                </button>

                <button type="submit" class="btn-caisse btn-valider">
                    Valider la vente
                </button>
            </div>
        </form>
    </section>

    <?php endif; ?>

    <section class="carte-caisse">
        <h2>📋 Dernières ventes</h2>

        <div class="table-caisse-responsive">
            <table class="table-historique">
                <thead>
                    <tr>
                        <th>N° vente</th>
                        <th>Date</th>
                        <th>Total</th>
                        <th>Montant reçu</th>
                        <th>Monnaie rendue</th>
                        <th>Paiement</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ventes): ?>
                        <tr>
                            <td colspan="6">Aucune vente enregistrée.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ventes as $vente): ?>
                            <tr>
                                <td>#<?= (int) $vente['id_vente'] ?></td>
                                <td><?= h(date('d/m/Y H:i', strtotime($vente['date_vente']))) ?></td>
                                <td><?= h(fcfa($vente['montant_total'])) ?></td>
                                <td><?= h(fcfa($vente['montant_recu'])) ?></td>
                                <td><?= h(fcfa($vente['monnaie_rendue'])) ?></td>
                                <td><?= h($vente['mode_paiement']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<script>
const corpsCaisse = document.getElementById('corpsCaisse');
const boutonAjouter = document.getElementById('ajouterProduit');
const champMontantRecu = document.getElementById('montant_recu');

const produitsCaisse = <?= json_encode(
    array_map(function ($p) {
        return [
            'id' => (int) $p['id_produit'],
            'nom' => $p['nom'],
            'stock' => $p['stock_actuel'],
            'unite' => $p['unite'],
            'prix' => $p['prix_vente']
        ];
    }, $produits),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

function fcfaJS(montant) {
    return new Intl.NumberFormat('fr-FR', {
        maximumFractionDigits: 0
    }).format(montant) + ' FCFA';
}

function echapperJS(texte) {
    return String(texte).replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    })[c]);
}

function recalculerCaisse() {
    let total = 0;

    corpsCaisse.querySelectorAll('tr').forEach(ligne => {
        const select = ligne.querySelector('.select-produit');
        const quantite = parseFloat(
            ligne.querySelector('.quantite-caisse').value
        ) || 0;

        const option = select.selectedOptions[0];

        if (!option || !option.value) {
            ligne.querySelector('.stock-disponible').textContent = '—';
            ligne.querySelector('.prix-caisse').textContent = '—';
            ligne.querySelector('.sous-total-caisse').textContent = '0 FCFA';
            return;
        }

        const stock = parseFloat(option.dataset.stock) || 0;
        const prix = parseFloat(option.dataset.prix) || 0;
        const sousTotal = quantite * prix;

        ligne.querySelector('.stock-disponible').textContent =
            stock + ' ' + (option.dataset.unite || '');

        ligne.querySelector('.prix-caisse').textContent = fcfaJS(prix);
        ligne.querySelector('.sous-total-caisse').textContent =
            fcfaJS(sousTotal);

        total += sousTotal;
    });

    const recu = parseFloat(champMontantRecu.value) || 0;
    const monnaie = Math.max(0, recu - total);

    document.getElementById('totalCaisse').textContent = fcfaJS(total);
    document.getElementById('recuCaisse').textContent = fcfaJS(recu);
    document.getElementById('monnaieCaisse').textContent = fcfaJS(monnaie);
}

function ajouterLigneCaisse() {
    const ligne = document.createElement('tr');

    let options = '<option value="">Choisir un produit</option>';

    produitsCaisse.forEach(p => {
        options += `<option value="${p.id}"
            data-prix="${p.prix}"
            data-stock="${p.stock}"
            data-unite="${echapperJS(p.unite)}">
            ${echapperJS(p.nom)}
        </option>`;
    });

    ligne.innerHTML = `
        <td>
            <select name="id_produit[]" class="select-produit" required>
                ${options}
            </select>
        </td>
        <td class="stock-disponible">—</td>
        <td>
            <input type="number" name="quantite[]"
                class="quantite-caisse" min="0.001" step="0.001"
                value="1" required>
        </td>
        <td class="prix-caisse">—</td>
        <td class="sous-total-caisse">0 FCFA</td>
        <td>
            <button type="button"
                class="btn-caisse btn-retirer retirer-ligne">
                Retirer
            </button>
        </td>
    `;

    corpsCaisse.appendChild(ligne);
    recalculerCaisse();
}

corpsCaisse.addEventListener('change', evenement => {
    if (evenement.target.classList.contains('select-produit')) {
        recalculerCaisse();
    }
});

corpsCaisse.addEventListener('input', recalculerCaisse);
champMontantRecu.addEventListener('input', recalculerCaisse);

corpsCaisse.addEventListener('click', evenement => {
    if (evenement.target.classList.contains('retirer-ligne')) {
        if (corpsCaisse.querySelectorAll('tr').length > 1) {
            evenement.target.closest('tr').remove();
            recalculerCaisse();
        } else {
            alert('Il faut conserver au moins une ligne de produit.');
        }
    }
});

if (boutonAjouter) {
    boutonAjouter.addEventListener('click', ajouterLigneCaisse);
}

recalculerCaisse();
</script>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>