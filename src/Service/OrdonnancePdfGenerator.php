<?php

namespace App\Service;

use App\Entity\Ordonnance;
use App\Entity\Prescription;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

final class OrdonnancePdfGenerator
{
    private string $repertoirePdfPrive;

    public function __construct(
        private readonly Environment $twig,
        string $projectDir
    ) {
        $this->repertoirePdfPrive =
            $projectDir . '/var/storage/ordonnances';
    }

    public function generer(
        Ordonnance $ordonnance,
        Prescription $prescription,
        string $nomFichier
    ): string {
        $this->creerRepertoireSiNecessaire();

        $nomFichierSecurise = $this->securiserNomFichier(
            $nomFichier
        );

        $html = $this->twig->render(
            'pdf/ordonnance.html.twig',
            [
                'ordonnance' => $ordonnance,
                'prescription' => $prescription,
            ]
        );

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $cheminAbsolu = $this->construireCheminAbsolu(
            $nomFichierSecurise
        );

        $octetsEcrits = file_put_contents(
            $cheminAbsolu,
            $dompdf->output()
        );

        if ($octetsEcrits === false) {
            throw new \RuntimeException(
                'Impossible d’enregistrer le PDF.'
            );
        }

        /*
         * Seul le nom du fichier est enregistré en base.
         * Le chemin physique privé reste défini par le service.
         */
        return $nomFichierSecurise;
    }

    public function obtenirCheminAbsolu(
        string $fichierPdf
    ): string {
        /*
         * basename() permet également de lire temporairement
         * les anciennes valeurs de type :
         * /uploads/ordonnances/ordonnance-xxx.pdf
         */
        $nomFichierSecurise = $this->securiserNomFichier(
            basename($fichierPdf)
        );

        return $this->construireCheminAbsolu(
            $nomFichierSecurise
        );
    }

    public function existe(string $fichierPdf): bool
    {
        return is_file(
            $this->obtenirCheminAbsolu($fichierPdf)
        );
    }

    public function supprimer(string $fichierPdf): void
    {
        $cheminAbsolu = $this->obtenirCheminAbsolu(
            $fichierPdf
        );

        if (is_file($cheminAbsolu)) {
            unlink($cheminAbsolu);
        }
    }

    private function securiserNomFichier(
        string $nomFichier
    ): string {
        $nomFichierSecurise = basename(
            trim($nomFichier)
        );

        if ($nomFichierSecurise === '') {
            throw new \InvalidArgumentException(
                'Le nom du fichier PDF est obligatoire.'
            );
        }

        if (!str_ends_with(
            strtolower($nomFichierSecurise),
            '.pdf'
        )) {
            $nomFichierSecurise .= '.pdf';
        }

        if (
            preg_match(
                '/^[a-zA-Z0-9._-]+$/',
                $nomFichierSecurise
            ) !== 1
        ) {
            throw new \InvalidArgumentException(
                'Le nom du fichier PDF est invalide.'
            );
        }

        return $nomFichierSecurise;
    }

    private function construireCheminAbsolu(
        string $nomFichier
    ): string {
        return $this->repertoirePdfPrive
            . DIRECTORY_SEPARATOR
            . $nomFichier;
    }

    private function creerRepertoireSiNecessaire(): void
    {
        if (is_dir($this->repertoirePdfPrive)) {
            return;
        }

        $creationReussie = mkdir(
            $this->repertoirePdfPrive,
            0775,
            true
        );

        if (
            !$creationReussie
            && !is_dir($this->repertoirePdfPrive)
        ) {
            throw new \RuntimeException(
                'Impossible de créer le répertoire privé des PDF.'
            );
        }
    }
}