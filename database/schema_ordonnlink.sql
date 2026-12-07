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

-- ============================================================
-- 3. TABLE PATIENT
-- ============================================================

CREATE TABLE `patient` (
    `idPatient` INT NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(255) NOT NULL,
    `prenom` VARCHAR(255) NOT NULL,
    `numeroSecuriteSociale` VARCHAR(255) NOT NULL,
    `dateNaissance` DATE NOT NULL,
    `adresse` VARCHAR(255) DEFAULT NULL,
    `telephone` VARCHAR(255) DEFAULT NULL,
    `idUtilisateur` INT NOT NULL,

    CONSTRAINT `pk_patient`
        PRIMARY KEY (`idPatient`),

    CONSTRAINT `uq_patient_numero_securite_sociale`
        UNIQUE (`numeroSecuriteSociale`),

    CONSTRAINT `uq_patient_utilisateur`
        UNIQUE (`idUtilisateur`),

    CONSTRAINT `fk_patient_utilisateur`
        FOREIGN KEY (`idUtilisateur`)
        REFERENCES `utilisateur` (`idUtilisateur`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- 4. TABLE PHARMACIEN
-- ============================================================

CREATE TABLE `pharmacien` (
    `idPharmacien` INT NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(255) NOT NULL,
    `prenom` VARCHAR(255) NOT NULL,
    `numeroOrdre` VARCHAR(255) NOT NULL,
    `nomPharmacie` VARCHAR(255) NOT NULL,
    `adressePharmacie` VARCHAR(255) NOT NULL,
    `telephone` VARCHAR(255) NOT NULL,
    `idUtilisateur` INT NOT NULL,

    CONSTRAINT `pk_pharmacien`
        PRIMARY KEY (`idPharmacien`),

    CONSTRAINT `uq_pharmacien_numero_ordre`
        UNIQUE (`numeroOrdre`),

    CONSTRAINT `uq_pharmacien_utilisateur`
        UNIQUE (`idUtilisateur`),

    CONSTRAINT `fk_pharmacien_utilisateur`
        FOREIGN KEY (`idUtilisateur`)
        REFERENCES `utilisateur` (`idUtilisateur`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- 5. TABLE ADMINISTRATEUR
-- ============================================================

CREATE TABLE `administrateur` (
    `idAdministrateur` INT NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(255) NOT NULL,
    `prenom` VARCHAR(255) NOT NULL,
    `idUtilisateur` INT NOT NULL,

    CONSTRAINT `pk_administrateur`
        PRIMARY KEY (`idAdministrateur`),

    CONSTRAINT `uq_administrateur_utilisateur`
        UNIQUE (`idUtilisateur`),

    CONSTRAINT `fk_administrateur_utilisateur`
        FOREIGN KEY (`idUtilisateur`)
        REFERENCES `utilisateur` (`idUtilisateur`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- 6. TABLE ORDONNANCE
-- ============================================================

CREATE TABLE `ordonnance` (
    `idOrdonnance` INT NOT NULL AUTO_INCREMENT,
    `dateCreation` DATETIME NOT NULL,
    `statut` VARCHAR(255) NOT NULL,
    `qrCode` VARCHAR(255) NOT NULL,
    `dateExpiration` DATE NOT NULL,
    `fichierPDF` VARCHAR(255) NOT NULL,
    `diagnostic` VARCHAR(255) NOT NULL,
    `fk_Patient` INT NOT NULL,
    `fk_Medecin` INT NOT NULL,

    CONSTRAINT `pk_ordonnance`
        PRIMARY KEY (`idOrdonnance`),

    CONSTRAINT `uq_ordonnance_qr_code`
        UNIQUE (`qrCode`),

    CONSTRAINT `fk_ordonnance_patient`
        FOREIGN KEY (`fk_Patient`)
        REFERENCES `patient` (`idPatient`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION,

    CONSTRAINT `fk_ordonnance_medecin`
        FOREIGN KEY (`fk_Medecin`)
        REFERENCES `medecin` (`idMedecin`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- 7. TABLE PRESCRIPTION
-- ============================================================

CREATE TABLE `prescription` (
    `idPrescription` INT NOT NULL AUTO_INCREMENT,
    `nomMedicament` VARCHAR(255) NOT NULL,
    `dosage` VARCHAR(255) NOT NULL,
    `posologie` VARCHAR(255) NOT NULL,
    `dureeTraitement` VARCHAR(255) NOT NULL,
    `quantite` INT NOT NULL,
    `instruction` VARCHAR(255) NOT NULL,
    `fk_Ordonnance` INT NOT NULL,

    CONSTRAINT `pk_prescription`
        PRIMARY KEY (`idPrescription`),

    CONSTRAINT `fk_prescription_ordonnance`
        FOREIGN KEY (`fk_Ordonnance`)
        REFERENCES `ordonnance` (`idOrdonnance`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- 8. TABLE DELIVRANCE
-- ============================================================

CREATE TABLE `delivrance` (
    `idDelivrance` INT NOT NULL AUTO_INCREMENT,
    `dateDelivrance` DATETIME NOT NULL,
    `statut` VARCHAR(255) NOT NULL,
    `commentaire` VARCHAR(255) DEFAULT NULL,
    `fk_Pharmacien` INT NOT NULL,
    `fk_Ordonnance` INT NOT NULL,

    CONSTRAINT `pk_delivrance`
        PRIMARY KEY (`idDelivrance`),

    CONSTRAINT `uq_delivrance_ordonnance`
        UNIQUE (`fk_Ordonnance`),

    CONSTRAINT `fk_delivrance_pharmacien`
        FOREIGN KEY (`fk_Pharmacien`)
        REFERENCES `pharmacien` (`idPharmacien`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION,

    CONSTRAINT `fk_delivrance_ordonnance`
        FOREIGN KEY (`fk_Ordonnance`)
        REFERENCES `ordonnance` (`idOrdonnance`)
        ON DELETE NO ACTION
        ON UPDATE NO ACTION
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;