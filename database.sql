CREATE DATABASE IF NOT EXISTS smartsentiment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smartsentiment;

CREATE TABLE imports (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom_fichier   VARCHAR(255) NOT NULL,
    nb_lignes     INT UNSIGNED NOT NULL DEFAULT 0,
    statut        ENUM('en_attente','termine','erreur') NOT NULL DEFAULT 'en_attente',
    date_import   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE commentaires (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_id            INT UNSIGNED NULL,         
    texte                TEXT NOT NULL,
    sentiment            ENUM('positif','negatif','neutre') NULL,  
    confiance_sentiment  DECIMAL(5,2) NULL,
    sarcasme             TINYINT(1) NULL,           
    confiance_sarcasme   DECIMAL(5,2) NULL,
    date_creation        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (import_id) REFERENCES imports(id) ON DELETE CASCADE,
    INDEX (date_creation)
) ENGINE=InnoDB;
