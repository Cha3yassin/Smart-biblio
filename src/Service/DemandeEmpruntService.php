<?php

namespace App\Service;

use App\Entity\DemandeEmprunt;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\Notification;
use App\Entity\User;
use App\Exception\DemandeImpossibleException;
use App\Exception\EmpruntImpossibleException;
use App\Repository\DemandeEmpruntRepository;
use App\Repository\EmpruntRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Demandes d'emprunt en ligne : l'adhérent demande un livre depuis le catalogue,
 * le bibliothécaire est notifié, puis accepte (l'emprunt est créé) ou refuse.
 */
class DemandeEmpruntService
{
    public function __construct(
        private EntityManagerInterface $em,
        private DemandeEmpruntRepository $demandes,
        private EmpruntRepository $emprunts,
        private EmpruntService $empruntService,
        private ClockInterface $clock,
        #[Autowire(param: 'app.emprunt.max_par_adherent')]
        private int $maxParAdherent,
    ) {
    }

    /**
     * Pourquoi l'adhérent ne peut pas demander ce livre (null : il peut).
     * Les mêmes règles servent à afficher le bouton et à enregistrer la demande.
     */
    public function pourquoiImpossible(User $adherent, Livre $livre): ?string
    {
        if ($this->demandes->findEnAttente($adherent, $livre)) {
            return 'Vous avez déjà demandé ce livre : demande en attente.';
        }
        foreach ($this->emprunts->findHistoriqueAdherent($adherent) as $e) {
            if ($e->isEnCours() && $e->getLivre()->getId() === $livre->getId()) {
                return 'Vous avez déjà ce livre en emprunt.';
            }
        }
        if (!$this->empruntService->estDisponible($livre)) {
            return 'Aucun exemplaire disponible pour le moment.';
        }
        $occupes = $this->emprunts->countEnCoursPourAdherent($adherent) + $this->demandes->compterEnAttentePourAdherent($adherent);
        if ($occupes >= $this->maxParAdherent) {
            return sprintf('Vous avez déjà %d emprunts en cours ou demandes en attente (maximum %d).', $occupes, $this->maxParAdherent);
        }

        return null;
    }

    /**
     * L'état du bouton « Demander » pour chaque livre d'une liste, en quelques requêtes.
     *
     * @param Livre[]          $livres
     * @param array<int, int>  $disponibles exemplaires disponibles par id de livre
     *
     * @return array<int, array{possible: bool, libelle: string}>
     */
    public function etatsPourCatalogue(User $adherent, array $livres, array $disponibles): array
    {
        $enAttente = array_flip($this->demandes->livresEnAttente($adherent));
        $empruntes = [];
        foreach ($this->emprunts->findHistoriqueAdherent($adherent) as $e) {
            if ($e->isEnCours()) {
                $empruntes[$e->getLivre()->getId()] = true;
            }
        }
        $limiteAtteinte = $this->emprunts->countEnCoursPourAdherent($adherent) + \count($enAttente) >= $this->maxParAdherent;

        $etats = [];
        foreach ($livres as $livre) {
            $id = $livre->getId();
            $etats[$id] = match (true) {
                isset($enAttente[$id]) => ['possible' => false, 'libelle' => 'Demande envoyée'],
                isset($empruntes[$id]) => ['possible' => false, 'libelle' => 'Déjà emprunté'],
                ($disponibles[$id] ?? 0) < 1 => ['possible' => false, 'libelle' => 'Indisponible'],
                $limiteAtteinte => ['possible' => false, 'libelle' => 'Limite atteinte'],
                default => ['possible' => true, 'libelle' => 'Demander'],
            };
        }

        return $etats;
    }

    /** @throws DemandeImpossibleException */
    public function demander(User $adherent, Livre $livre, ?string $message = null): DemandeEmprunt
    {
        if ($raison = $this->pourquoiImpossible($adherent, $livre)) {
            throw new DemandeImpossibleException($raison);
        }

        $maintenant = $this->clock->now();
        $demande = new DemandeEmprunt($adherent, $livre, $message, $maintenant);
        $this->em->persist($demande);
        $this->em->persist(Notification::pourDemande($demande, $maintenant));
        $this->em->flush();

        return $demande;
    }

    /**
     * Le bibliothécaire accepte : l'emprunt est créé avec les règles habituelles (disponibilité, limite, 15 jours).
     *
     * @throws DemandeImpossibleException si la demande n'est plus en attente ou si l'emprunt est impossible
     */
    public function accepter(DemandeEmprunt $demande, User $bibliothecaire): Emprunt
    {
        if (!$demande->isEnAttente()) {
            throw new DemandeImpossibleException('Cette demande a déjà été traitée.');
        }

        try {
            $emprunt = $this->empruntService->emprunter($demande->getLivre(), $demande->getAdherent());
        } catch (EmpruntImpossibleException $e) {
            throw new DemandeImpossibleException($e->getMessage(), previous: $e);
        }
        $demande->accepter($emprunt, $bibliothecaire, $this->clock->now());
        $this->em->flush();

        return $emprunt;
    }

    /** @throws DemandeImpossibleException */
    public function refuser(DemandeEmprunt $demande, User $bibliothecaire, ?string $motif): void
    {
        if (!$demande->isEnAttente()) {
            throw new DemandeImpossibleException('Cette demande a déjà été traitée.');
        }
        $demande->refuser($motif, $bibliothecaire, $this->clock->now());
        $this->em->flush();
    }

    /** L'adhérent annule sa propre demande, tant qu'elle est en attente. */
    public function annuler(DemandeEmprunt $demande, User $adherent): void
    {
        if ($demande->getAdherent()->getId() !== $adherent->getId()) {
            throw new DemandeImpossibleException('Cette demande ne vous appartient pas.');
        }
        if (!$demande->isEnAttente()) {
            throw new DemandeImpossibleException('Cette demande a déjà été traitée.');
        }
        $demande->annuler($this->clock->now());
        $this->em->flush();
    }
}
