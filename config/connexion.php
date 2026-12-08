<?php
$host = 'localhost';
$base = 'boutique_manager';
$utilisateur = 'root';
$motDePasse = '';

try {
    $connexion = new PDO(
        "mysql:host=$host;dbname=$base;charset=utf8mb4",
        $utilisateur,
        $motDePasse
    );

    $connexion->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $connexion->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {
    exit("Erreur de connexion à la base de données.");
}
?>