<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209165552 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de la prise en charge multi-medecins et du journal d activite';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE journal_activite (idJournalActivite INT AUTO_INCREMENT NOT NULL, action VARCHAR(100) NOT NULL, dateAction DATETIME NOT NULL, adresseIp VARCHAR(45) DEFAULT NULL, details LONGTEXT DEFAULT NULL, fk_Utilisateur INT NOT NULL, fk_Patient INT DEFAULT NULL, fk_Ordonnance INT DEFAULT NULL, INDEX IDX_68C5F8ACF2764050 (fk_Utilisateur), INDEX IDX_68C5F8AC2548D35B (fk_Patient), INDEX IDX_68C5F8AC2D78FB2F (fk_Ordonnance), PRIMARY KEY (idJournalActivite)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE prise_en_charge_patient (idPriseEnChargePatient INT AUTO_INCREMENT NOT NULL, dateDebut DATETIME NOT NULL, dateFin DATETIME DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, autorisationConfirmee TINYINT DEFAULT 0 NOT NULL, dateAutorisation DATETIME DEFAULT NULL, fk_Medecin INT NOT NULL, fk_Patient INT NOT NULL, UNIQUE INDEX uq_prise_en_charge_medecin_patient (fk_Medecin, fk_Patient), INDEX IDX_E4A5534824485776 (fk_Medecin), INDEX IDX_E4A553482548D35B (fk_Patient), PRIMARY KEY (idPriseEnChargePatient)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE journal_activite ADD CONSTRAINT FK_68C5F8ACF2764050 FOREIGN KEY (fk_Utilisateur) REFERENCES utilisateur (idUtilisateur) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE journal_activite ADD CONSTRAINT FK_68C5F8AC2548D35B FOREIGN KEY (fk_Patient) REFERENCES patient (idPatient) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE journal_activite ADD CONSTRAINT FK_68C5F8AC2D78FB2F FOREIGN KEY (fk_Ordonnance) REFERENCES ordonnance (idOrdonnance) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE prise_en_charge_patient ADD CONSTRAINT FK_E4A5534824485776 FOREIGN KEY (fk_Medecin) REFERENCES medecin (idMedecin) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE prise_en_charge_patient ADD CONSTRAINT FK_E4A553482548D35B FOREIGN KEY (fk_Patient) REFERENCES patient (idPatient) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE journal_activite DROP FOREIGN KEY FK_68C5F8ACF2764050');
        $this->addSql('ALTER TABLE journal_activite DROP FOREIGN KEY FK_68C5F8AC2548D35B');
        $this->addSql('ALTER TABLE journal_activite DROP FOREIGN KEY FK_68C5F8AC2D78FB2F');
        $this->addSql('ALTER TABLE prise_en_charge_patient DROP FOREIGN KEY FK_E4A5534824485776');
        $this->addSql('ALTER TABLE prise_en_charge_patient DROP FOREIGN KEY FK_E4A553482548D35B');
        $this->addSql('DROP TABLE journal_activite');
        $this->addSql('DROP TABLE prise_en_charge_patient');
    }
}
