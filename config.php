<?php
// Détection automatique : sur votre PC (localhost) ou en ligne (InfinityFree)
$enLocal = PHP_SAPI === 'cli'
    || in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'], true);

if ($enLocal) {
    // Base de données locale (XAMPP / WAMP)
    $dbHote = 'localhost';
    $dbNom  = 'smartsentiment';
    $dbUser = 'root';
    $dbPass = '';
} else {
    // Base de données InfinityFree
    $dbHote = 'sql312.infinityfree.com';
    $dbNom  = 'if0_43663865_smartsentiment';
    $dbUser = 'if0_43663865';
    $dbPass = 'wMY1LGMBWI3';
}

try {
    $pdo = new PDO(
        "mysql:host=$dbHote;dbname=$dbNom;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    exit('Connexion à la base de données impossible.');
}

// API d'analyse : la même en local et en ligne.
// Pour utiliser api.py lancé sur votre PC, remplacez par 'http://127.0.0.1:5000'.
const API_URL = 'https://silvaxs.pythonanywhere.com';
const API_KEY = 'ss-f8d577ffad40f69e0334aab736f5d01a4e6dbbde5118f818';
