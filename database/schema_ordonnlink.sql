-- ============================================================
-- OrdonnLink
-- Schema initial de la base de donnees
-- MySQL 8.4.3
-- ============================================================

CREATE DATABASE IF NOT EXISTS `ordonnlink`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;

USE `ordonnlink`;

-- ============================================================
-- 1. TABLE UTILISATEUR
-- ============================================================

CREATE TABLE `utilisateur` (
    `idUtilisateur` INT NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(255) NOT NULL,
    `motDePasse` VARCHAR(255) NOT NULL,
    `roles` JSON NOT NULL,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `derniereConnexion` DATETIME DEFAULT NULL,
    `dateCreation` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT `pk_utilisateur`
        PRIMARY KEY (`idUtilisateur`),

    CONSTRAINT `uq_utilisateur_email`
        UNIQUE (`email`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- 2. TABLE MEDECIN
-- ============================================================

CREATE TABLE `medecin` (
    `idMedecin` INT NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(255) NOT NULL,
    `prenom` VARCHAR(255) NOT NULL,
    `specialite` VARCHAR(255) NOT NULL,
    `numeroOrdre` VARCHAR(255) NOT NULL,
    `telephone` VARCHAR(255) NOT NULL,
    `idUtilisateur` INT NOT NULL,

    CONSTRAINT `pk_medecin`
        PRIMARY KEY (`idMedecin`),

    CONSTRAINT `uq_medecin_numero_ordre`
        UNIQUE (`numeroOrdre`),

    CONSTRAINT `uq_medecin_utilisateur`
        UNIQUE (`idUtilisateur`),

    CONSTRAINT `fk_medecin_utilisateur`
        FOREIGN KEY (`idUtilisateur`)
        REFERENCES `utilisateur` (`idUtilisateur`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;