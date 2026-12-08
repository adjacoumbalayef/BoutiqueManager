<?php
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
    'Carte bancaire'
];

// Enregistrement d'une dépense
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $libelle = trim($_POST['libelle'] ?? '');
    $montantBrut = trim((string) ($_POST['montant'] ?? ''));
    $dateDepense = trim($_POST['date_depense'] ?? '');
    $modePaiement = $_POST['mode_paiement'] ?? '';
    $notes = trim($_POST['notes'] ?? '');

    try {
        if ($libelle === '') {
            throw new Exception("Le libellé de la dépense est obligatoire.");
        }

        if (mb_strlen($libelle) > 150) {
            throw new Exception("Le libellé ne doit pas dépasser 150 caractères.");
        }

        if (
            $montantBrut === '' ||
            !is_numeric($montantBrut) ||
            !is_finite((float) $montantBrut) ||
            (float) $montantBrut <= 0 ||
            (float) $montantBrut > 999999999999.99
        ) {
            throw new Exception("Saisis un montant valide supérieur à zéro.");
        }

        $montant = round((float) $montantBrut, 2);

        $date = DateTime::createFromFormat('!Y-m-d', $dateDepense);

        if (!$date || $date->format('Y-m-d') !== $dateDepense) {
            throw new Exception("La date de la dépense est invalide.");
        }

        if (!in_array($modePaiement, $modesPaiement, true)) {
            throw new Exception("Le mode de paiement est invalide.");
        }

        if (mb_strlen($notes) > 5000) {
            throw new Exception("Les notes sont trop longues.");
        }

        $requete = $connexion->prepare(
            "INSERT INTO depenses
                (libelle, montant, date_depense, mode_paiement, notes)
             VALUES
                (:libelle, :montant, :date_depense, :mode_paiement, :notes)"
        );

        $requete->execute([
            ':libelle' => $libelle,
            ':montant' => $montant,
            ':date_depense' => $dateDepense,
            ':mode_paiement' => $modePaiement,
            ':notes' => $notes !== '' ? $notes : null
        ]);

        header('Location: depenses.php?ajout=ok');
        exit;

    } catch (PDOException $e) {
        $erreur = "Impossible d'enregistrer cette dépense. Vérifie les informations et réessaie.";
    } catch (Throwable $e) {
        $erreur = $e->getMessage();
    }
}

if (isset($_GET['ajout']) && $_GET['ajout'] === 'ok') {
    $message = "La dépense a été enregistrée avec succès.";
}

// Filtres de l'historique
$dateDebut = trim($_GET['date_debut'] ?? '');
$dateFin = trim($_GET['date_fin'] ?? '');
$recherche = trim($_GET['recherche'] ?? '');

$depenses = [];
$totalDepenses = 0;
$nombreDepenses = 0;

try {
    $sql = "SELECT id_depense, libelle, montant, date_depense,
                   mode_paiement, notes
            FROM depenses
            WHERE 1 = 1";

    $parametres = [];

    if ($recherche !== '') {
        $sql .= " AND (
            libelle LIKE :libelle
            OR mode_paiement LIKE :mode
            OR notes LIKE :notes
        )";

        $parametres[':libelle'] = '%' . $recherche . '%';
        $parametres[':mode'] = '%' . $recherche . '%';
        $parametres[':notes'] = '%' . $recherche . '%';
    }

    if ($dateDebut !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $dateDebut);

        if (!$date || $date->format('Y-m-d') !== $dateDebut) {
            throw new InvalidArgumentException("La date de début est invalide.");
        }

        $sql .= " AND date_depense >= :date_debut";
        $parametres[':date_debut'] = $dateDebut;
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

        $sql .= " AND date_depense <= :date_fin";
        $parametres[':date_fin'] = $dateFin;
    }

    $sql .= " ORDER BY date_depense DESC, id_depense DESC LIMIT 200";

    $requete = $connexion->prepare($sql);
    $requete->execute($parametres);
    $depenses = $requete->fetchAll();

    // Total correspondant aux filtres appliqués
    $sqlTotal = "SELECT COUNT(*) AS nombre,
                        COALESCE(SUM(montant), 0) AS total
                 FROM depenses
                 WHERE 1 = 1";

    $paramsTotal = [];

    if ($recherche !== '') {
        $sqlTotal .= " AND (
            libelle LIKE :libelle
            OR mode_paiement LIKE :mode
            OR notes LIKE :notes
        )";

        $paramsTotal[':libelle'] = '%' . $recherche . '%';
        $paramsTotal[':mode'] = '%' . $recherche . '%';
        $paramsTotal[':notes'] = '%' . $recherche . '%';
    }

    if ($dateDebut !== '') {
        $sqlTotal .= " AND date_depense >= :date_debut";
        $paramsTotal[':date_debut'] = $dateDebut;
    }

    if ($dateFin !== '') {
        $sqlTotal .= " AND date_depense <= :date_fin";
        $paramsTotal[':date_fin'] = $dateFin;
    }

    $requeteTotal = $connexion->prepare($sqlTotal);
    $requeteTotal->execute($paramsTotal);
    $totaux = $requeteTotal->fetch();

    $nombreDepenses = (int) $totaux['nombre'];
    $totalDepenses = (float) $totaux['total'];

} catch (InvalidArgumentException $e) {
    $erreur = $e->getMessage();
} catch (PDOException $e) {
    $erreur = "Impossible de récupérer l'historique des dépenses.";
}

$dateAujourdhui = date('Y-m-d');
$dateFormulaire = $_POST['date_depense'] ?? $dateAujourdhui;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des dépenses - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-depenses {
            padding: 25px;
            color: #302744;
        }

        .entete-depenses {
            margin-bottom: 24px;
        }

        .entete-depenses h1 {
            color: #59358c;
            margin-bottom: 8px;
        }

        .entete-depenses p {
            color: #777;
        }

        .carte-depenses {
            background: #fff;
            padding: 22px;
            border-radius: 14px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .carte-depenses h2 {
            color: #59358c;
            margin-top: 0;
            margin-bottom: 20px;
        }

        .stats-depenses {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-depense {
            padding: 20px;
            border-radius: 12px;
            background: #fff;
            border-left: 5px solid #ed9b42;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .stat-depense small {
            display: block;
            color: #777;
            margin-bottom: 8px;
        }

        .stat-depense strong {
            font-size: 22px;
            color: #59358c;
        }

        .form-depenses {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .champ-depense {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .champ-depense label {
            font-weight: 700;
        }

        .champ-depense input,
        .champ-depense select,
        .champ-depense textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 11px;
            border: 1px solid #ded5ed;
            border-radius: 8px;
            font: inherit;
            background: #fff;
        }

        .champ-depense input:focus,
        .champ-depense select:focus,
        .champ-depense textarea:focus {
            outline: none;
            border-color: #8055bd;
            box-shadow: 0 0 0 3px rgba(128, 85, 189, .12);
        }

        .champ-large {
            grid-column: 1 / -1;
        }

        .btn-depense {
            display: inline-block;
            border: none;
            border-radius: 8px;
            padding: 11px 16px;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-violet {
            background: #7042a6;
            color: #fff;
        }

        .btn-orange {
            background: #fff0e3;
            color: #b85d18;
        }

        .filtres-depenses {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 14px;
            align-items: end;
        }

        .table-depenses-responsive {
            overflow-x: auto;
        }

        .table-depenses {
            width: 100%;
            min-width: 750px;
            border-collapse: collapse;
        }

        .table-depenses th,
        .table-depenses td {
            padding: 13px 11px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-depenses th {
            background: #f1e9ff;
            color: #59358c;
        }

        .table-depenses tbody tr:hover {
            background: #faf7ff;
        }

        .message-depense {
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-weight: 700;
        }

        .message-ok {
            background: #e6f8ec;
            color: #207442;
        }

        .message-erreur {
            background: #fdeaea;
            color: #a32323;
        }

        .note-depenses {
            margin-top: 14px;
            color: #777;
            font-size: 13px;
        }

        @media (max-width: 750px) {
            .page-depenses {
                padding: 14px;
            }

            .carte-depenses {
                padding: 15px;
            }

            .form-depenses,
            .stats-depenses,
            .filtres-depenses {
                grid-template-columns: 1fr;
            }

            .champ-large {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<?php require __DIR__ . '/includes/menu.php'; ?>

<main class="page-depenses">

    <header class="entete-depenses">
        <h1>💸 Gestion des dépenses</h1>
        <p>Enregistre les frais de fonctionnement de ta boutique.</p>
    </header>

    <?php if ($message !== ''): ?>
        <div class="message-depense message-ok">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($erreur !== ''): ?>
        <div class="message-depense message-erreur">
            <?= h($erreur) ?>
        </div>
    <?php endif; ?>

    <section class="stats-depenses">
        <div class="stat-depense">
            <small>Nombre de dépenses trouvées</small>
            <strong><?= $nombreDepenses ?></strong>
        </div>

        <div class="stat-depense">
            <small>Montant total des dépenses filtrées</small>
            <strong><?= h(fcfa($totalDepenses)) ?></strong>
        </div>
    </section>

    <section class="carte-depenses">
        <h2>➕ Enregistrer une dépense</h2>

        <form method="POST" action="depenses.php" class="form-depenses">

            <div class="champ-depense">
                <label for="libelle">Libellé de la dépense *</label>
                <input
                    type="text"
                    id="libelle"
                    name="libelle"
                    maxlength="150"
                    required
                    value="<?= h($_POST['libelle'] ?? '') ?>"
                    placeholder="Ex. : transport, électricité, loyer">
            </div>

            <div class="champ-depense">
                <label for="montant">Montant en FCFA *</label>
                <input
                    type="number"
                    id="montant"
                    name="montant"
                    min="0.01"
                    step="0.01"
                    required
                    value="<?= h($_POST['montant'] ?? '') ?>"
                    placeholder="Ex. : 5000">
            </div>

            <div class="champ-depense">
                <label for="date_depense">Date de la dépense *</label>
                <input
                    type="date"
                    id="date_depense"
                    name="date_depense"
                    value="<?= h($dateFormulaire) ?>"
                    required>
            </div>

            <div class="champ-depense">
                <label for="mode_paiement">Mode de paiement *</label>
                <select name="mode_paiement" id="mode_paiement" required>
                    <?php foreach ($modesPaiement as $mode): ?>
                        <option
                            value="<?= h($mode) ?>"
                            <?= ($_POST['mode_paiement'] ?? 'Espèces') === $mode
                                ? 'selected' : '' ?>>
                            <?= h($mode) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="champ-depense champ-large">
                <label for="notes">Notes (facultatif)</label>
                <textarea
                    id="notes"
                    name="notes"
                    rows="3"
                    maxlength="5000"
                    placeholder="Informations complémentaires..."><?= h($_POST['notes'] ?? '') ?></textarea>
            </div>

            <div class="champ-large">
                <button type="submit" class="btn-depense btn-violet">
                    Enregistrer la dépense
                </button>
            </div>

        </form>
    </section>

    <section class="carte-depenses">
        <h2>🔎 Rechercher dans l'historique</h2>

        <form method="GET" action="depenses.php">
            <div class="filtres-depenses">
                <div class="champ-depense">
                    <label for="recherche">Libellé, note ou paiement</label>
                    <input
                        type="text"
                        id="recherche"
                        name="recherche"
                        value="<?= h($recherche) ?>"
                        placeholder="Ex. : électricité">
                </div>

                <div class="champ-depense">
                    <label for="date_debut">Du</label>
                    <input
                        type="date"
                        id="date_debut"
                        name="date_debut"
                        value="<?= h($dateDebut) ?>">
                </div>

                <div class="champ-depense">
                    <label for="date_fin">Au</label>
                    <input
                        type="date"
                        id="date_fin"
                        name="date_fin"
                        value="<?= h($dateFin) ?>">
                </div>
            </div>

            <div class="boutons-depenses" style="display:flex; gap:10px; margin-top:16px; flex-wrap:wrap;">
                <button type="submit" class="btn-depense btn-violet">
                    Rechercher
                </button>

                <a href="depenses.php" class="btn-depense btn-orange">
                    Réinitialiser
                </a>
            </div>
        </form>
    </section>

    <section class="carte-depenses">
        <h2>📋 Historique des dépenses</h2>

        <div class="table-depenses-responsive">
            <table class="table-depenses">
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>Date</th>
                        <th>Libellé</th>
                        <th>Montant</th>
                        <th>Paiement</th>
                        <th>Notes</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$depenses): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding:25px;">
                                Aucune dépense trouvée.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($depenses as $depense): ?>
                            <tr>
                                <td>#<?= (int) $depense['id_depense'] ?></td>
                                <td>
                                    <?= h(date(
                                        'd/m/Y',
                                        strtotime($depense['date_depense'])
                                    )) ?>
                                </td>
                                <td>
                                    <strong><?= h($depense['libelle']) ?></strong>
                                </td>
                                <td><?= h(fcfa($depense['montant'])) ?></td>
                                <td><?= h($depense['mode_paiement']) ?></td>
                                <td><?= h($depense['notes'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p class="note-depenses">
            L'historique affiche au maximum les 200 dépenses les plus récentes
            correspondant aux filtres. Le total tient compte de toutes les dépenses
            correspondant à ces filtres.
        </p>
    </section>

</main>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>