<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\Prescription;
use App\Entity\Utilisateur;
use App\Form\OrdonnanceType;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;
use App\Service\OrdonnancePdfGenerator;
use App\Service\PriseEnChargeService;
use App\Service\QrCodeGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin/ordonnances')]
#[IsGranted('ROLE_MEDECIN')]
final class MedecinOrdonnanceController extends AbstractController
{
    #[Route(
        '/nouvelle/patient/{idPatient}',
        name: 'app_medecin_ordonnance_new',
        requirements: ['idPatient' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function nouvelle(
        int $idPatient,
        Request $request,
        PatientRepository $patientRepository,
        MedecinRepository $medecinRepository,
        EntityManagerInterface $entityManager,
        QrCodeGenerator $qrCodeGenerator,
        OrdonnancePdfGenerator $pdfGenerator,
        PriseEnChargeService $priseEnChargeService
    ): Response {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        $medecin = $medecinRepository->findOneBy([
            'utilisateur' => $utilisateur,
        ]);

        if ($medecin === null) {
            throw $this->createNotFoundException(
                'Aucun profil médecin associé à ce compte.'
            );
        }

        $patient = $patientRepository->find($idPatient);

        if (!$patient instanceof Patient) {
            throw $this->createNotFoundException(
                'Patient introuvable.'
            );
        }

        /*
         * La création d’une ordonnance est autorisée seulement
         * lorsque la prise en charge entre le médecin connecté
         * et le patient est active et confirmée.
         */
        if (
            !$priseEnChargeService->estAutorisee(
                $medecin,
                $patient
            )
        ) {
            throw $this->createAccessDeniedException(
                'La création d’une ordonnance n’est pas autorisée.'
            );
        }

        /*
         * Les champs automatiques sont initialisés avant
         * la validation du formulaire, car ils sont obligatoires.
         */
        $identifiantQr = bin2hex(random_bytes(16));

        $nomQr = 'ordonnance-'
            . $identifiantQr
            . '.png';

        $nomPdf = 'ordonnance-'
            . $identifiantQr
            . '.pdf';

        $ordonnance = new Ordonnance();

        $ordonnance
            ->setPatient($patient)
            ->setMedecin($medecin)
            ->setStatut('ACTIVE')
            ->setQrCode($identifiantQr)
            ->setFichierPDF(
                '/uploads/ordonnances/' . $nomPdf
            );

        $formulaire = $this->createForm(
            OrdonnanceType::class,
            $ordonnance,
            [
                'method' => 'POST',
            ]
        );

        $formulaire->handleRequest($request);

        if (
            $formulaire->isSubmitted()
            && $formulaire->isValid()
        ) {
            $prescription = $formulaire
                ->get('prescription')
                ->getData();

            if (!$prescription instanceof Prescription) {
                throw new \LogicException(
                    'La prescription est obligatoire.'
                );
            }

            $prescription->setOrdonnance($ordonnance);

            $cheminQr = null;
            $cheminPdf = null;

            try {
                /*
                 * Le contenu scanné correspond exactement à la
                 * valeur enregistrée dans ordonnance.qrCode.
                 */
                $cheminQr = $qrCodeGenerator->generer(
                    $identifiantQr,
                    $nomQr
                );

                $cheminPdf = $pdfGenerator->generer(
                    $ordonnance,
                    $prescription,
                    $nomPdf
                );

                $ordonnance->setFichierPDF($cheminPdf);

                $entityManager->persist($ordonnance);
                $entityManager->persist($prescription);
                $entityManager->flush();
            } catch (\Throwable $exception) {
                /*
                 * Si l’enregistrement échoue, les fichiers déjà
                 * générés sont supprimés pour éviter les fichiers
                 * orphelins.
                 */
                if ($cheminPdf !== null) {
                    $pdfGenerator->supprimer($cheminPdf);
                }

                if ($cheminQr !== null) {
                    $qrCodeGenerator->supprimer($cheminQr);
                }

                throw $exception;
            }

            $this->addFlash(
                'success',
                'L’ordonnance a été créée avec son QR Code et son PDF.'
            );

            return $this->redirectToRoute(
                'app_medecin_dashboard',
                [
                    'recherche' => $patient
                        ->getUtilisateur()
                        ->getEmail(),
                ]
            );
        }

        return $this->render(
            'medecin_ordonnance/new.html.twig',
            [
                'medecin' => $medecin,
                'patient' => $patient,
                'formulaire' => $formulaire,
            ]
        );
    }
}