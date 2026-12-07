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