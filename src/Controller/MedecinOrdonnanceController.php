<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\Prescription;
use App\Entity\Utilisateur;
use App\Form\OrdonnanceType;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;
use App\Repository\PrescriptionRepository;
use App\Security\Voter\OrdonnanceVoter;
use App\Service\OrdonnancePdfGenerator;
use App\Service\PriseEnChargeService;
use App\Service\QrCodeGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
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
        requirements: [
            'idPatient' => '\d+',
        ],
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
         * La création d’une ordonnance est autorisée uniquement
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
         * Un identifiant aléatoire commun est utilisé pour
         * identifier le QR Code et le fichier PDF.
         */
        $identifiantQr = bin2hex(random_bytes(16));

        $nomQr = sprintf(
            'ordonnance-%s.png',
            $identifiantQr
        );

        $nomPdf = sprintf(
            'ordonnance-%s.pdf',
            $identifiantQr
        );

        $ordonnance = new Ordonnance();

        /*
         * Seul le nom du PDF est enregistré en base.
         * Le chemin privé complet est géré par
         * OrdonnancePdfGenerator.
         */
        $ordonnance
            ->setPatient($patient)
            ->setMedecin($medecin)
            ->setStatut('ACTIVE')
            ->setQrCode($identifiantQr)
            ->setFichierPDF($nomPdf);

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
            $fichierPdf = null;

            try {
                /*
                 * Le QR Code reste actuellement dans son
                 * emplacement public.
                 */
                $cheminQr = $qrCodeGenerator->generer(
                    $identifiantQr,
                    $nomQr
                );

                /*
                 * Le PDF est généré dans :
                 * var/storage/ordonnances
                 *
                 * Le générateur retourne seulement le nom
                 * du fichier enregistré.
                 */
                $fichierPdf = $pdfGenerator->generer(
                    $ordonnance,
                    $prescription,
                    $nomPdf
                );

                $ordonnance->setFichierPDF($fichierPdf);

                $entityManager->persist($ordonnance);
                $entityManager->persist($prescription);
                $entityManager->flush();
            } catch (\Throwable $exception) {
                /*
                 * En cas d’échec, les fichiers déjà générés
                 * sont supprimés pour éviter les fichiers
                 * orphelins.
                 */
                if ($fichierPdf !== null) {
                    $pdfGenerator->supprimer($fichierPdf);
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

    #[Route(
        '/{idOrdonnance}/modifier',
        name: 'app_medecin_ordonnance_edit',
        requirements: [
            'idOrdonnance' => '\d+',
        ],
        methods: ['GET', 'POST']
    )]
    public function modifier(
        #[MapEntity(id: 'idOrdonnance')]
        Ordonnance $ordonnance,
        Request $request,
        PrescriptionRepository $prescriptionRepository,
        OrdonnancePdfGenerator $pdfGenerator,
        PriseEnChargeService $priseEnChargeService
    ): Response {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException(
                'Utilisateur non authentifié.'
            );
        }

        /*
         * Le Voter vérifie que l’utilisateur connecté est
         * le médecin prescripteur et que le statut de
         * l’ordonnance permet sa modification.
         */
        $this->denyAccessUnlessGranted(
            OrdonnanceVoter::EDIT,
            $ordonnance,
            'La modification de cette ordonnance n’est pas autorisée.'
        );

        $prescriptions = $prescriptionRepository
            ->trouverPourOrdonnance($ordonnance);

        /*
         * Le formulaire actuel prend en charge exactement
         * une prescription par ordonnance.
         *
         * Une erreur explicite empêche toute modification
         * ambiguë en présence de plusieurs prescriptions.
         */
        if (count($prescriptions) !== 1) {
            throw new \LogicException(
                'Cette version de l’édition exige exactement une prescription.'
            );
        }

        $prescription = $prescriptions[0];

        if (!$prescription instanceof Prescription) {
            throw new \LogicException(
                'La prescription associée est introuvable.'
            );
        }

        /*
         * L’objet Prescription existant est transmis au
         * sous-formulaire. Le formulaire ne crée donc pas
         * une nouvelle prescription.
         */
        $formulaire = $this->createForm(
            OrdonnanceType::class,
            $ordonnance,
            [
                'method' => 'POST',
                'prescription' => $prescription,
                'bouton_label' =>
                'Enregistrer les modifications',
            ]
        );

        $formulaire->handleRequest($request);

        if (
            $formulaire->isSubmitted()
            && $formulaire->isValid()
        ) {
            $prescriptionModifiee = $formulaire
                ->get('prescription')
                ->getData();

            /*
             * Le formulaire doit conserver l’instance existante
             * afin de ne pas créer une prescription en double.
             */
            if ($prescriptionModifiee !== $prescription) {
                throw new \LogicException(
                    'La prescription soumise ne correspond pas à la prescription existante.'
                );
            }

            /*
             * Le patient et le médecin restent ceux qui étaient
             * déjà rattachés à l’ordonnance. Ces relations ne
             * sont pas exposées dans le formulaire.
             */
            if (
                !$ordonnance->getPatient() instanceof Patient
                || $ordonnance->getMedecin() === null
            ) {
                throw new \LogicException(
                    'L’ordonnance ne possède pas les rattachements requis.'
                );
            }

            $fichierPdf = $ordonnance->getFichierPDF();

            if (
                $fichierPdf === null
                || trim($fichierPdf) === ''
            ) {
                throw new \LogicException(
                    'Aucun PDF n’est associé à cette ordonnance.'
                );
            }

            /*
             * Le fichier existant doit être présent dans le
             * stockage privé avant son remplacement.
             */
            if (!$pdfGenerator->existe($fichierPdf)) {
                throw $this->createNotFoundException(
                    'Le PDF privé de cette ordonnance est introuvable.'
                );
            }

            $nomPdf = basename($fichierPdf);

            $cheminPdf = $pdfGenerator
                ->obtenirCheminAbsolu($nomPdf);

            /*
             * L’ancien PDF est conservé en mémoire afin de
             * pouvoir être restauré si la génération du nouveau
             * document ou l’enregistrement échoue.
             */
            $ancienPdf = file_get_contents($cheminPdf);

            if ($ancienPdf === false) {
                throw new \RuntimeException(
                    'Impossible de sauvegarder temporairement l’ancien PDF.'
                );
            }

            try {
                /*
                 * Le générateur écrase le fichier privé existant
                 * avec un PDF produit à partir des données
                 * modifiées et validées.
                 */
                $nomPdfGenere = $pdfGenerator->generer(
                    $ordonnance,
                    $prescription,
                    $nomPdf
                );

                $ordonnance->setFichierPDF(
                    $nomPdfGenere
                );

                /*
                 * Cette méthode ajoute la trace d’activité,
                 * puis appelle flush().
                 *
                 * Ce flush enregistre :
                 *
                 * - l’ordonnance modifiée ;
                 * - la prescription existante modifiée ;
                 * - la trace MODIFICATION_ORDONNANCE.
                 */
                $priseEnChargeService
                    ->journaliserModificationOrdonnance(
                        ordonnance: $ordonnance,
                        utilisateur: $utilisateur,
                        adresseIp: $request->getClientIp()
                    );
            } catch (\Throwable $exception) {
                /*
                 * Si la génération ou l’enregistrement échoue,
                 * la version précédente du PDF est restaurée.
                 */
                $restauration = file_put_contents(
                    $cheminPdf,
                    $ancienPdf
                );

                if ($restauration === false) {
                    throw new \RuntimeException(
                        'La modification a échoué et l’ancien PDF n’a pas pu être restauré.',
                        0,
                        $exception
                    );
                }

                throw $exception;
            }

            $this->addFlash(
                'success',
                'L’ordonnance a été modifiée et son PDF a été régénéré.'
            );

            return $this->redirectToRoute(
                'app_ordonnance_consulter',
                [
                    'idOrdonnance' => $ordonnance
                        ->getIdOrdonnance(),
                ]
            );
        }

        return $this->render(
            'medecin_ordonnance/edit.html.twig',
            [
                'ordonnance' => $ordonnance,
                'patient' => $ordonnance->getPatient(),
                'medecin' => $ordonnance->getMedecin(),
                'prescription' => $prescription,
                'formulaire' => $formulaire,
            ]
        );
    }
}
