<?php

namespace App\Service;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

final class QrCodeGenerator
{
    private string $repertoirePublic;
    private string $repertoireQrCodes;

    public function __construct(
        string $projectDir
    ) {
        $this->repertoirePublic = $projectDir . '/public';

        $this->repertoireQrCodes =
            $this->repertoirePublic . '/uploads/qrcodes';
    }

    public function generer(
        string $contenu,
        string $nomFichier
    ): string {
        $this->creerRepertoireSiNecessaire();

        $nomFichierSecurise = basename($nomFichier);

        if (!str_ends_with(
            strtolower($nomFichierSecurise),
            '.png'
        )) {
            $nomFichierSecurise .= '.png';
        }

        $cheminAbsolu =
            $this->repertoireQrCodes
            . '/'
            . $nomFichierSecurise;

        $qrCode = new QrCode(
            data: $contenu,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin
        );

        $writer = new PngWriter();
        $resultat = $writer->write($qrCode);

        $resultat->saveToFile($cheminAbsolu);

        return '/uploads/qrcodes/' . $nomFichierSecurise;
    }

    public function supprimer(string $cheminPublic): void
    {
        $prefixeAttendu = '/uploads/qrcodes/';

        if (!str_starts_with($cheminPublic, $prefixeAttendu)) {
            return;
        }

        $nomFichier = basename($cheminPublic);

        $cheminAbsolu =
            $this->repertoireQrCodes . '/' . $nomFichier;

        if (is_file($cheminAbsolu)) {
            unlink($cheminAbsolu);
        }
    }

    private function creerRepertoireSiNecessaire(): void
    {
        if (is_dir($this->repertoireQrCodes)) {
            return;
        }

        $creationReussie = mkdir(
            $this->repertoireQrCodes,
            0775,
            true
        );

        if (!$creationReussie && !is_dir(
            $this->repertoireQrCodes
        )) {
            throw new \RuntimeException(
                'Impossible de créer le répertoire des QR Codes.'
            );
        }
    }
}
