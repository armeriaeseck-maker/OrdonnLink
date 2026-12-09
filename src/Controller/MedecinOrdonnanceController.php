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
        PrescriptionRepository $prescriptionRepository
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
         * une deuxième prescription.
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

        /*
         * Aucun enregistrement n’est encore effectué.
         * Cette étape sert uniquement à valider :
         *
         * - le préremplissage de l’ordonnance ;
         * - le préremplissage de la prescription existante ;
         * - le contrôle ORDONNANCE_EDIT.
         *
         * L’enregistrement et la régénération du PDF seront
         * ajoutés après validation visuelle du formulaire.
         */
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
