<?php

namespace App\Service;

use App\Entity\Ordonnance;
use App\Entity\Prescription;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

final class OrdonnancePdfGenerator
{
    private string $repertoirePdf;

    public function __construct(
        private readonly Environment $twig,
        string $projectDir
    ) {
        $this->repertoirePdf =
            $projectDir . '/public/uploads/ordonnances';
    }

    public function generer(
        Ordonnance $ordonnance,
        Prescription $prescription,
        string $nomFichier
    ): string {
        $this->creerRepertoireSiNecessaire();

        $nomFichierSecurise = basename($nomFichier);

        if (!str_ends_with(
            strtolower($nomFichierSecurise),
            '.pdf'
        )) {
            $nomFichierSecurise .= '.pdf';
        }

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

        $cheminAbsolu =
            $this->repertoirePdf
            . '/'
            . $nomFichierSecurise;

        $octetsEcrits = file_put_contents(
            $cheminAbsolu,
            $dompdf->output()
        );

        if ($octetsEcrits === false) {
            throw new \RuntimeException(
                'Impossible d’enregistrer le PDF.'
            );
        }

        return '/uploads/ordonnances/'
            . $nomFichierSecurise;
    }

    public function supprimer(string $cheminPublic): void
    {
        $prefixeAttendu = '/uploads/ordonnances/';

        if (!str_starts_with($cheminPublic, $prefixeAttendu)) {
            return;
        }

        $nomFichier = basename($cheminPublic);

        $cheminAbsolu =
            $this->repertoirePdf . '/' . $nomFichier;

        if (is_file($cheminAbsolu)) {
            unlink($cheminAbsolu);
        }
    }

    private function creerRepertoireSiNecessaire(): void
    {
        if (is_dir($this->repertoirePdf)) {
            return;
        }

        $creationReussie = mkdir(
            $this->repertoirePdf,
            0775,
            true
        );

        if (
            !$creationReussie
            && !is_dir($this->repertoirePdf)
        ) {
            throw new \RuntimeException(
                'Impossible de créer le répertoire des PDF.'
            );
        }
    }
}
