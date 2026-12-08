<?php
session_start();

require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';
$erreur = '';

$modesPaiement = [
    'Espèces',
    'Wave',
    'Orange Money',
    'Carte bancaire',
    'Crédit fournisseur'
];

$panier = [];

try {
    // Récupérer les fournisseurs
    $requeteFournisseurs = $connexion->query(
        "SELECT id_fournisseur, nom
         FROM fournisseurs
         ORDER BY nom ASC"
    );
    $fournisseurs = $requeteFournisseurs->fetchAll();

    // Récupérer les produits actifs
    $requeteProduits = $connexion->query(
        "SELECT id_produit, nom, categorie, prix_achat,
                prix_vente, stock_actuel, unite
         FROM produits
         WHERE actif = 1
         ORDER BY nom ASC"
    );
    $produits = $requeteProduits->fetchAll();

} catch (PDOException $e) {
    die("Impossible de charger les produits et fournisseurs.");
}

// Enregistrement d'un achat
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idFournisseur = $_POST['id_fournisseur'] ?? '';
    $modePaiement = $_POST['mode_paiement'] ?? '';
    $notes = trim($_POST['notes'] ?? '');

    $idsProduits = $_POST['id_produit'] ?? [];
    $quantites = $_POST['quantite'] ?? [];
    $prixUnitaires = $_POST['prix_unitaire'] ?? [];

    try {
        if (
            !is_array($idsProduits) ||
            !is_array($quantites) ||
            !is_array($prixUnitaires) ||
            count($idsProduits) === 0 ||
            count($idsProduits) !== count($quantites) ||
            count($idsProduits) !== count($prixUnitaires)
        ) {
            throw new Exception("Ajoute au moins un produit à l'achat.");
        }

        if (!in_array($modePaiement, $modesPaiement, true)) {
            throw new Exception("Le mode de paiement sélectionné est invalide.");
        }

        if (
            $idFournisseur !== '' &&
            (!ctype_digit((string) $idFournisseur) ||
             (int) $idFournisseur <= 0)
        ) {
            throw new Exception("Le fournisseur sélectionné est invalide.");
        }

        $connexion->beginTransaction();

        // Vérifier le fournisseur
        if ($idFournisseur !== '') {
            $verification = $connexion->prepare(
                "SELECT id_fournisseur
                 FROM fournisseurs
                 WHERE id_fournisseur = ?"
            );
            $verification->execute([(int) $idFournisseur]);

            if (!$verification->fetch()) {
                throw new Exception("Ce fournisseur n'existe pas.");
            }
        }

        $lignes = [];
        $montantTotal = 0;

        // Vérifier chaque ligne côté serveur
        foreach ($idsProduits as $i => $idProduitBrut) {
            $idProduitBrut = (string) $idProduitBrut;
            $quantiteBrute = trim((string) ($quantites[$i] ?? ''));
            $prixBrut = trim((string) ($prixUnitaires[$i] ?? ''));

            if (
                !ctype_digit($idProduitBrut) ||
                (int) $idProduitBrut <= 0
            ) {
                throw new Exception("Un produit sélectionné est invalide.");
            }

            if (
                $quantiteBrute === '' ||
                !is_numeric($quantiteBrute) ||
                !is_finite((float) $quantiteBrute) ||
                (float) $quantiteBrute <= 0
            ) {
                throw new Exception("Chaque quantité doit être supérieure à zéro.");
            }

            if (
                $prixBrut === '' ||
                !is_numeric($prixBrut) ||
                !is_finite((float) $prixBrut) ||
                (float) $prixBrut < 0
            ) {
                throw new Exception("Chaque prix d'achat doit être positif ou nul.");
            }

            $idProduit = (int) $idProduitBrut;
            $quantite = round((float) $quantiteBrute, 3);
            $prixUnitaire = round((float) $prixBrut, 2);

            if (
                $quantite <= 0 ||
                $quantite > 9999999.999 ||
                $prixUnitaire > 99999999.99
            ) {
                throw new Exception("Une quantité ou un prix dépasse la limite autorisée.");
            }

            // Verrouiller le produit pendant la transaction
            $requeteProduit = $connexion->prepare(
                "SELECT id_produit, nom, prix_achat
                 FROM produits
                 WHERE id_produit = ? AND actif = 1
                 FOR UPDATE"
            );
            $requeteProduit->execute([$idProduit]);
            $produit = $requeteProduit->fetch();

            if (!$produit) {
                throw new Exception(
                    "Un produit sélectionné n'existe plus ou est inactif."
                );
            }

            $sousTotal = round($quantite * $prixUnitaire, 2);
            $montantTotal = round($montantTotal + $sousTotal, 2);

            $lignes[] = [
                'id_produit' => $idProduit,
                'quantite' => $quantite,
                'prix_unitaire' => $prixUnitaire,
                'sous_total' => $sousTotal
            ];
        }

        if ($montantTotal > 999999999999.99) {
            throw new Exception("Le montant total est trop élevé.");
        }

        // Enregistrer l'achat
        $requeteAchat = $connexion->prepare(
            "INSERT INTO achats
                (id_fournisseur, montant_total, mode_paiement, notes)
             VALUES (?, ?, ?, ?)"
        );

        $requeteAchat->execute([
            $idFournisseur === '' ? null : (int) $idFournisseur,
            $montantTotal,
            $modePaiement,
            $notes !== '' ? $notes : null
        ]);

        $idAchat = (int) $connexion->lastInsertId();

        // Enregistrer les lignes et mettre à jour le stock
        $requeteLigne = $connexion->prepare(
            "INSERT INTO lignes_achats
                (id_achat, id_produit, quantite,
                 prix_unitaire, sous_total)
             VALUES (?, ?, ?, ?, ?)"
        );

        $requeteStock = $connexion->prepare(
            "UPDATE produits
             SET stock_actuel = stock_actuel + ?,
                 prix_achat = ?
             WHERE id_produit = ? AND actif = 1"
        );

        foreach ($lignes as $ligne) {
            $requeteLigne->execute([
                $idAchat,
                $ligne['id_produit'],
                $ligne['quantite'],
                $ligne['prix_unitaire'],
                $ligne['sous_total']
            ]);

            $requeteStock->execute([
                $ligne['quantite'],
                $ligne['prix_unitaire'],
                $ligne['id_produit']
            ]);

            if ($requeteStock->rowCount() === 0) {
                // Un stock peut être inchangé si la quantité est arrondie
                // ou si la ligne n'a pas été mise à jour : vérifier le produit.
                $verificationStock = $connexion->prepare(
                    "SELECT id_produit FROM produits
                     WHERE id_produit = ? AND actif = 1"
                );
                $verificationStock->execute([$ligne['id_produit']]);

                if (!$verificationStock->fetch()) {
                    throw new Exception("Impossible de mettre à jour un produit.");
                }
            }
        }

        $connexion->commit();

        // Éviter de réenregistrer l'achat lors d'un rafraîchissement
        header(
            'Location: achats.php?succes=1&achat=' . $idAchat
        );
        exit;

    } catch (Throwable $e) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }

        $erreur = $e instanceof PDOException
            ? "L'achat n'a pas pu être enregistré. Vérifie les données puis réessaie."
            : $e->getMessage();
    }

    // Restaurer les valeurs saisies en cas d'erreur
    foreach ($idsProduits as $i => $idProduit) {
        $panier[] = [
            'id_produit' => $idProduit,
            'quantite' => $quantites[$i] ?? '1',
            'prix_unitaire' => $prixUnitaires[$i] ?? '0'
        ];
    }
}

if (isset($_GET['succes'], $_GET['achat']) && $_GET['succes'] === '1') {
    $message = "Achat n° " .
        (int) $_GET['achat'] .
        " enregistré avec succès. Le stock a été mis à jour.";
    $typeMessage = 'succes';
}

// Historique des achats
$achats = $connexion->query(
    "SELECT a.id_achat, a.date_achat, a.montant_total,
            a.mode_paiement, f.nom AS nom_fournisseur,
            COUNT(la.id_ligne_achat) AS nombre_lignes
     FROM achats a
     LEFT JOIN fournisseurs f
        ON a.id_fournisseur = f.id_fournisseur
     LEFT JOIN lignes_achats la
        ON a.id_achat = la.id_achat
     GROUP BY a.id_achat, a.date_achat, a.montant_total,
              a.mode_paiement, f.nom
     ORDER BY a.date_achat DESC, a.id_achat DESC
     LIMIT 20"
)->fetchAll();

function h($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function fcfa($montant): string {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

$ancienFournisseur = $_POST['id_fournisseur'] ?? '';
$ancienMode = $_POST['mode_paiement'] ?? 'Espèces';

if (!in_array($ancienMode, $modesPaiement, true)) {
    $ancienMode = 'Espèces';
}

if (!$panier) {
    $panier[] = [
        'id_produit' => '',
        'quantite' => '1',
        'prix_unitaire' => ''
    ];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des achats - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-achats { padding: 24px; }
        .titre-page {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }
        .titre-page h1 { margin: 0 0 7px; color: #29213f; }
        .titre-page p { margin: 0; color: #777; }
        .carte-achats {
            background: #fff;
            border-radius: 15px;
            padding: 22px;
            margin-bottom: 24px;
            box-shadow: 0 5px 20px rgba(35, 25, 55, .07);
        }
        .grille-formulaire {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        .champ { display: flex; flex-direction: column; gap: 7px; }
        .champ label { font-weight: 700; color: #393047; }
        .champ input, .champ select, .champ textarea {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #ddd7e9;
            border-radius: 9px;
            padding: 11px;
            background: #fff;
            font: inherit;
        }
        .table-conteneur { overflow-x: auto; margin-top: 16px; }
        .table-achats {
            width: 100%;
            min-width: 720px;
            border-collapse: collapse;
        }
        .table-achats th, .table-achats td {
            padding: 12px 10px;
            text-align: left;
            border-bottom: 1px solid #eeeaf4;
        }
        .table-achats th {
            background: #f5f0ff;
            color: #4d347e;
        }
        .table-achats input, .table-achats select {
            width: 100%;
            min-width: 90px;
            box-sizing: border-box;
            padding: 9px;
            border: 1px solid #ddd7e9;
            border-radius: 7px;
            font: inherit;
        }
        .btn-achats {
            border: 0;
            border-radius: 9px;
            padding: 11px 16px;
            font-weight: 700;
            cursor: pointer;
            font: inherit;
        }
        .btn-principal { background: #6f42c1; color: white; }
        .btn-secondaire { background: #fff0e6; color: #b75a12; }
        .btn-supprimer { background: #fdeaea; color: #b42318; }
        .actions-achats {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }
        .total-achats {
            margin-top: 20px;
            padding: 17px;
            border-radius: 10px;
            background: #f6f1ff;
            text-align: right;
            font-size: 1.15rem;
            font-weight: 800;
            color: #4d347e;
        }
        .alerte {
            padding: 13px 16px;
            margin-bottom: 18px;
            border-radius: 9px;
            font-weight: 600;
        }
        .alerte.succes { background: #e5f8eb; color: #176b36; }
        .alerte.erreur { background: #fdeaea; color: #a32323; }
        .historique-achats {
            width: 100%;
            min-width: 620px;
            border-collapse: collapse;
        }
        .historique-achats th, .historique-achats td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eeeaf4;
        }
        .historique-achats th { background: #f5f0ff; color: #4d347e; }
        .petit-texte { font-size: .88rem; color: #777; margin-top: 8px; }
        @media (max-width: 700px) {
            .page-achats { padding: 14px; }
            .grille-formulaire { grid-template-columns: 1fr; }
            .carte-achats { padding: 15px; }
        }
    </style>
</head>
<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<main class="page-achats">

    <div class="titre-page">
        <div>
            <h1>🛒 Gestion des achats</h1>
            <p>Enregistre les approvisionnements et mets à jour ton stock.</p>
        </div>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alerte <?= h($typeMessage) ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($erreur !== ''): ?>
        <div class="alerte erreur"><?= h($erreur) ?></div>
    <?php endif; ?>

    <?php if (count($produits) === 0): ?>
        <div class="alerte erreur">
            Aucun produit actif n'est disponible.
            Vérifie d'abord la page de gestion des produits.
        </div>
    <?php else: ?>

    <section class="carte-achats">
        <h2>Nouvel achat</h2>

        <form method="POST" action="achats.php" id="formAchat">

            <div class="grille-formulaire">
                <div class="champ">
                    <label for="id_fournisseur">Fournisseur</label>
                    <select name="id_fournisseur" id="id_fournisseur">
                        <option value="">Aucun fournisseur</option>
                        <?php foreach ($fournisseurs as $fournisseur): ?>
                            <option
                                value="<?= (int) $fournisseur['id_fournisseur'] ?>"
                                <?= (string) $ancienFournisseur ===
                                    (string) $fournisseur['id_fournisseur']
                                    ? 'selected' : '' ?>>
                                <?= h($fournisseur['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="champ">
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

                <div class="champ" style="grid-column: 1 / -1;">
                    <label for="notes">Notes (facultatif)</label>
                    <textarea name="notes" id="notes" rows="2"
                        placeholder="Ex. : livraison du fournisseur"><?= h($_POST['notes'] ?? '') ?></textarea>
                </div>
            </div>

            <h3>Produits achetés</h3>

            <div class="table-conteneur">
                <table class="table-achats" id="tableLignes">
                    <thead>
                        <tr>
                            <th>Produit</th>
                            <th>Quantité</th>
                            <th>Prix d'achat unitaire (FCFA)</th>
                            <th>Sous-total</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="corpsLignes">
                        <?php foreach ($panier as $ligne): ?>
                            <tr>
                                <td>
                                    <select name="id_produit[]" class="produit-select" required>
                                        <option value="">Choisir un produit</option>
                                        <?php foreach ($produits as $produit): ?>
                                            <option
                                                value="<?= (int) $produit['id_produit'] ?>"
                                                data-prix="<?= h($produit['prix_achat']) ?>"
                                                data-unite="<?= h($produit['unite']) ?>"
                                                <?= (string) $ligne['id_produit'] ===
                                                    (string) $produit['id_produit']
                                                    ? 'selected' : '' ?>>
                                                <?= h($produit['nom']) ?>
                                                (stock : <?= h($produit['stock_actuel']) ?>
                                                <?= h($produit['unite']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="number" name="quantite[]"
                                        class="quantite" min="0.001" step="0.001"
                                        value="<?= h($ligne['quantite']) ?>" required>
                                </td>
                                <td>
                                    <input type="number" name="prix_unitaire[]"
                                        class="prix" min="0" step="0.01"
                                        value="<?= h($ligne['prix_unitaire']) ?>"
                                        placeholder="Prix en FCFA" required>
                                </td>
                                <td class="sous-total">0 FCFA</td>
                                <td>
                                    <button type="button"
                                        class="btn-achats btn-supprimer supprimer-ligne">
                                        Retirer
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="petit-texte">
                Le prix proposé correspond au dernier prix d'achat enregistré.
                Tu peux le modifier pour cette livraison.
            </p>

            <div class="total-achats">
                Total de l'achat : <span id="totalAchat">0 FCFA</span>
            </div>

            <div class="actions-achats">
                <button type="button" class="btn-achats btn-secondaire"
                    id="ajouterLigne">
                    + Ajouter un produit
                </button>

                <button type="submit" class="btn-achats btn-principal">
                    Enregistrer l'achat
                </button>
            </div>
        </form>
    </section>

    <?php endif; ?>

    <section class="carte-achats">
        <h2>📋 Historique des achats</h2>

        <div class="table-conteneur">
            <table class="historique-achats">
                <thead>
                    <tr>
                        <th>N° achat</th>
                        <th>Date</th>
                        <th>Fournisseur</th>
                        <th>Nombre de lignes</th>
                        <th>Paiement</th>
                        <th>Montant total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$achats): ?>
                        <tr>
                            <td colspan="6">Aucun achat enregistré pour le moment.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($achats as $achat): ?>
                            <tr>
                                <td>#<?= (int) $achat['id_achat'] ?></td>
                                <td><?= h(date(
                                    'd/m/Y H:i',
                                    strtotime($achat['date_achat'])
                                )) ?></td>
                                <td><?= h($achat['nom_fournisseur'] ?? 'Non renseigné') ?></td>
                                <td><?= (int) $achat['nombre_lignes'] ?></td>
                                <td><?= h($achat['mode_paiement']) ?></td>
                                <td><?= h(fcfa($achat['montant_total'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<script>
const corpsLignes = document.getElementById('corpsLignes');
const boutonAjouter = document.getElementById('ajouterLigne');
const totalAchat = document.getElementById('totalAchat');

const produitsOptions = <?= json_encode(
    array_map(function ($p) {
        return [
            'id' => (int) $p['id_produit'],
            'nom' => $p['nom'],
            'stock' => $p['stock_actuel'],
            'unite' => $p['unite'],
            'prix' => $p['prix_achat']
        ];
    }, $produits),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

function formaterFCFA(montant) {
    return new Intl.NumberFormat('fr-FR', {
        maximumFractionDigits: 0
    }).format(montant) + ' FCFA';
}

function calculerTotal() {
    let total = 0;

    corpsLignes.querySelectorAll('tr').forEach((ligne) => {
        const quantite = parseFloat(ligne.querySelector('.quantite').value) || 0;
        const prix = parseFloat(ligne.querySelector('.prix').value) || 0;
        const sousTotal = quantite * prix;

        ligne.querySelector('.sous-total').textContent =
            formaterFCFA(sousTotal);

        total += sousTotal;
    });

    totalAchat.textContent = formaterFCFA(total);
}

function creerLigne() {
    const ligne = document.createElement('tr');

    let options = '<option value="">Choisir un produit</option>';

    produitsOptions.forEach((p) => {
        options += `<option value="${p.id}" data-prix="${p.prix}" data-unite="${p.unite}">`
            + `${echapperHTML(p.nom)} (stock : ${p.stock} ${echapperHTML(p.unite)})`
            + `</option>`;
    });

    ligne.innerHTML = `
        <td>
            <select name="id_produit[]" class="produit-select" required>
                ${options}
            </select>
        </td>
        <td>
            <input type="number" name="quantite[]" class="quantite"
                min="0.001" step="0.001" value="1" required>
        </td>
        <td>
            <input type="number" name="prix_unitaire[]" class="prix"
                min="0" step="0.01" placeholder="Prix en FCFA" required>
        </td>
        <td class="sous-total">0 FCFA</td>
        <td>
            <button type="button"
                class="btn-achats btn-supprimer supprimer-ligne">
                Retirer
            </button>
        </td>
    `;

    corpsLignes.appendChild(ligne);
    calculerTotal();
}

function echapperHTML(valeur) {
    return String(valeur).replace(/[&<>"']/g, (caractere) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    })[caractere]);
}

corpsLignes.addEventListener('change', (evenement) => {
    if (evenement.target.classList.contains('produit-select')) {
        const ligne = evenement.target.closest('tr');
        const option = evenement.target.selectedOptions[0];

        if (option && option.value !== '') {
            ligne.querySelector('.prix').value = option.dataset.prix || '0';
        }

        calculerTotal();
    }
});

corpsLignes.addEventListener('input', calculerTotal);

corpsLignes.addEventListener('click', (evenement) => {
    if (evenement.target.classList.contains('supprimer-ligne')) {
        const lignes = corpsLignes.querySelectorAll('tr');

        if (lignes.length > 1) {
            evenement.target.closest('tr').remove();
            calculerTotal();
        } else {
            alert('Il faut conserver au moins une ligne de produit.');
        }
    }
});

boutonAjouter.addEventListener('click', creerLigne);

document.getElementById('formAchat').addEventListener('submit', (evenement) => {
    if (corpsLignes.querySelectorAll('tr').length === 0) {
        evenement.preventDefault();
        alert('Ajoute au moins un produit.');
    }
});

calculerTotal();
</script>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>