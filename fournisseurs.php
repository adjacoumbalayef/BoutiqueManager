<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$erreur = '';

function h($valeur): string {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

// Ajouter un fournisseur
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $adresse = trim($_POST['adresse'] ?? '');

    try {
        if ($nom === '') {
            throw new Exception("Le nom du fournisseur est obligatoire.");
        }

        if (mb_strlen($nom) > 150) {
            throw new Exception("Le nom ne doit pas dépasser 150 caractères.");
        }

        if (mb_strlen($telephone) > 30) {
            throw new Exception("Le téléphone ne doit pas dépasser 30 caractères.");
        }

        if (mb_strlen($adresse) > 255) {
            throw new Exception("L'adresse ne doit pas dépasser 255 caractères.");
        }

        $requete = $connexion->prepare(
            "INSERT INTO fournisseurs (nom, telephone, adresse)
             VALUES (:nom, :telephone, :adresse)"
        );

        $requete->execute([
            ':nom' => $nom,
            ':telephone' => $telephone !== '' ? $telephone : null,
            ':adresse' => $adresse !== '' ? $adresse : null
        ]);

        header('Location: fournisseurs.php?ajout=ok');
        exit;

    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $erreur = "Impossible d'enregistrer ce fournisseur. Vérifie les informations saisies.";
        } else {
            $erreur = "Une erreur est survenue pendant l'enregistrement.";
        }
    } catch (Throwable $e) {
        $erreur = $e->getMessage();
    }
}

if (isset($_GET['ajout']) && $_GET['ajout'] === 'ok') {
    $message = "Le fournisseur a été enregistré avec succès.";
}

// Liste des fournisseurs
$requeteListe = $connexion->query(
    "SELECT f.id_fournisseur, f.nom, f.telephone, f.adresse,
            f.date_creation,
            COUNT(DISTINCT a.id_achat) AS nombre_achats
     FROM fournisseurs f
     LEFT JOIN achats a
        ON a.id_fournisseur = f.id_fournisseur
     GROUP BY f.id_fournisseur, f.nom, f.telephone,
              f.adresse, f.date_creation
     ORDER BY f.date_creation DESC, f.id_fournisseur DESC"
);

$fournisseurs = $requeteListe->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fournisseurs - Boutique Manager</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .page-fournisseurs {
            padding: 25px;
            color: #302744;
        }

        .entete-fournisseurs {
            margin-bottom: 25px;
        }

        .entete-fournisseurs h1 {
            color: #59358c;
            margin-bottom: 8px;
        }

        .entete-fournisseurs p {
            color: #777;
        }

        .carte-fournisseurs {
            background: #fff;
            padding: 24px;
            margin-bottom: 25px;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(65, 40, 100, .08);
        }

        .carte-fournisseurs h2 {
            color: #59358c;
            margin-top: 0;
            margin-bottom: 20px;
        }

        .form-fournisseur {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .champ-fournisseur {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .champ-fournisseur label {
            font-weight: 700;
        }

        .champ-fournisseur input,
        .champ-fournisseur textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border: 1px solid #ded5ed;
            border-radius: 8px;
            font: inherit;
        }

        .champ-fournisseur input:focus,
        .champ-fournisseur textarea:focus {
            outline: none;
            border-color: #8055bd;
            box-shadow: 0 0 0 3px rgba(128, 85, 189, .12);
        }

        .champ-large {
            grid-column: 1 / -1;
        }

        .btn-enregistrer {
            background: #7042a6;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 18px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-enregistrer:hover {
            background: #512b80;
        }

        .table-fournisseurs {
            width: 100%;
            border-collapse: collapse;
        }

        .table-fournisseurs th,
        .table-fournisseurs td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee8f5;
        }

        .table-fournisseurs th {
            background: #f1e9ff;
            color: #59358c;
        }

        .table-fournisseurs tbody tr:hover {
            background: #faf7ff;
        }

        .message-fournisseur {
            padding: 14px;
            margin-bottom: 20px;
            border-radius: 9px;
            font-weight: 700;
        }

        .message-ok {
            color: #207442;
            background: #e6f8ec;
        }

        .message-erreur {
            color: #a32323;
            background: #fdeaea;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .badge-nombre {
            display: inline-block;
            background: #fff0e3;
            color: #b85d18;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: 700;
        }

        @media (max-width: 700px) {
            .page-fournisseurs {
                padding: 14px;
            }

            .carte-fournisseurs {
                padding: 16px;
            }

            .form-fournisseur {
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

<main class="page-fournisseurs">

    <header class="entete-fournisseurs">
        <h1>🤝 Gestion des fournisseurs</h1>
        <p>Enregistre et retrouve les fournisseurs de ta boutique.</p>
    </header>

    <?php if ($message !== ''): ?>
        <div class="message-fournisseur message-ok">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($erreur !== ''): ?>
        <div class="message-fournisseur message-erreur">
            <?= h($erreur) ?>
        </div>
    <?php endif; ?>

    <section class="carte-fournisseurs">
        <h2>➕ Ajouter un fournisseur</h2>

        <form method="POST" action="fournisseurs.php"
              class="form-fournisseur">

            <div class="champ-fournisseur">
                <label for="nom">Nom du fournisseur *</label>
                <input
                    type="text"
                    id="nom"
                    name="nom"
                    maxlength="150"
                    required
                    value="<?= h($_POST['nom'] ?? '') ?>"
                    placeholder="Ex. : Boutique Ndiaye">
            </div>

            <div class="champ-fournisseur">
                <label for="telephone">Téléphone</label>
                <input
                    type="text"
                    id="telephone"
                    name="telephone"
                    maxlength="30"
                    value="<?= h($_POST['telephone'] ?? '') ?>"
                    placeholder="Ex. : 77 000 00 00">
            </div>

            <div class="champ-fournisseur champ-large">
                <label for="adresse">Adresse</label>
                <textarea
                    id="adresse"
                    name="adresse"
                    maxlength="255"
                    rows="3"
                    placeholder="Quartier, ville, marché..."><?= h($_POST['adresse'] ?? '') ?></textarea>
            </div>

            <div class="champ-large">
                <button type="submit" class="btn-enregistrer">
                    Enregistrer le fournisseur
                </button>
            </div>

        </form>
    </section>

    <section class="carte-fournisseurs">
        <h2>📋 Liste des fournisseurs</h2>

        <div class="table-responsive">
            <table class="table-fournisseurs">
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Adresse</th>
                        <th>Nombre d'achats</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($fournisseurs)): ?>
                        <tr>
                            <td colspan="5">
                                Aucun fournisseur enregistré.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($fournisseurs as $fournisseur): ?>
                            <tr>
                                <td>
                                    #<?= (int) $fournisseur['id_fournisseur'] ?>
                                </td>

                                <td>
                                    <strong><?= h($fournisseur['nom']) ?></strong>
                                </td>

                                <td>
                                    <?= h($fournisseur['telephone'] ?: 'Non renseigné') ?>
                                </td>

                                <td>
                                    <?= h($fournisseur['adresse'] ?: 'Non renseignée') ?>
                                </td>

                                <td>
                                    <span class="badge-nombre">
                                        <?= (int) $fournisseur['nombre_achats'] ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<?php require __DIR__ . '/includes/fin_menu.php'; ?>
</body>
</html>