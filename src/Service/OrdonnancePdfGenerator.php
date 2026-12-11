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

    private string $repertoireQrCodes;

    public function __construct(
        private readonly Environment $twig,
        string $projectDir
    ) {
        $this->repertoirePdfPrive =
            $projectDir . '/var/storage/ordonnances';

        $this->repertoireQrCodes =
            $projectDir . '/public/uploads/qrcodes';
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

        /*
         * La date de génération est calculée une seule fois.
         * Elle est ensuite transmise au template PDF afin
         * d’éviter plusieurs valeurs différentes dans
         * le même document.
         */
        $dateGeneration =
            new \DateTimeImmutable();

        /*
         * Le QR Code est converti en URI Base64 afin que
         * Dompdf puisse l’intégrer sans accès distant.
         */
        $qrCodeDataUri = $this->obtenirQrCodeDataUri(
            $ordonnance
        );

        $html = $this->twig->render(
            'pdf/ordonnance.html.twig',
            [
                'ordonnance' => $ordonnance,
                'prescription' => $prescription,
                'qrCodeDataUri' => $qrCodeDataUri,
                'dateGeneration' => $dateGeneration,
            ]
        );

        $options = new Options();

        $options->set(
            'defaultFont',
            'DejaVu Sans'
        );

        /*
         * Les ressources distantes restent désactivées.
         * Toutes les images intégrées au PDF doivent être
         * disponibles localement ou encodées en Base64.
         */
        $options->set(
            'isRemoteEnabled',
            false
        );

        $dompdf = new Dompdf(
            $options
        );

        $dompdf->loadHtml(
            $html,
            'UTF-8'
        );

        $dompdf->setPaper(
            'A4',
            'portrait'
        );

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
            basename(
                $fichierPdf
            )
        );

        return $this->construireCheminAbsolu(
            $nomFichierSecurise
        );
    }

    public function existe(
        string $fichierPdf
    ): bool {
        return is_file(
            $this->obtenirCheminAbsolu(
                $fichierPdf
            )
        );
    }

    public function supprimer(
        string $fichierPdf
    ): void {
        $cheminAbsolu = $this->obtenirCheminAbsolu(
            $fichierPdf
        );

        if (is_file($cheminAbsolu)) {
            unlink(
                $cheminAbsolu
            );
        }
    }

    private function obtenirQrCodeDataUri(
        Ordonnance $ordonnance
    ): ?string {
        $identifiantQr = strtolower(
            trim(
                (string) $ordonnance->getQrCode()
            )
        );

        /*
         * Le jeton utilisé par OrdonnLink est constitué
         * exactement de 32 caractères hexadécimaux.
         */
        if (
            preg_match(
                '/^[a-f0-9]{32}$/',
                $identifiantQr
            ) !== 1
        ) {
            return null;
        }

        $nomFichierQr = sprintf(
            'ordonnance-%s.png',
            $identifiantQr
        );

        $cheminQr = $this->repertoireQrCodes
            . DIRECTORY_SEPARATOR
            . $nomFichierQr;

        /*
         * La compatibilité avec les anciens tests est
         * conservée : un PDF peut encore être produit
         * lorsque l’image QR n’a pas été préparée.
         */
        if (!is_file($cheminQr)) {
            return null;
        }

        $contenuQr = file_get_contents(
            $cheminQr
        );

        if ($contenuQr === false) {
            throw new \RuntimeException(
                'Impossible de lire l’image du QR Code.'
            );
        }

        return sprintf(
            'data:image/png;base64,%s',
            base64_encode(
                $contenuQr
            )
        );
    }

    private function securiserNomFichier(
        string $nomFichier
    ): string {
        $nomFichierSecurise = basename(
            trim(
                $nomFichier
            )
        );

        if ($nomFichierSecurise === '') {
            throw new \InvalidArgumentException(
                'Le nom du fichier PDF est obligatoire.'
            );
        }

        if (
            !str_ends_with(
                strtolower(
                    $nomFichierSecurise
                ),
                '.pdf'
            )
        ) {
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
            && !is_dir(
                $this->repertoirePdfPrive
            )
        ) {
            throw new \RuntimeException(
                'Impossible de créer le répertoire privé des PDF.'
            );
        }
    }
}