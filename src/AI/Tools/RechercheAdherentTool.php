<?php

namespace App\AI\Tools;

use App\AI\Agent\AgentContext;
use App\Entity\DemandeEmprunt;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** Bibliothécaire seulement : retrouver un adhérent et sa situation (emprunts, retards, demandes, consentement). */
final class RechercheAdherentTool implements AgentToolInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function nom(): string
    {
        return 'recherche_adherent';
    }

    public function description(): string
    {
        return 'Cherche un adhérent par nom, prénom ou e-mail et donne sa situation : emprunts en cours (retards), demandes en attente, accord pour les rappels.';
    }

    public function parametres(): array
    {
        return ['nom' => ['type' => 'string', 'description' => 'Nom, prénom ou e-mail (au moins 2 caractères)']];
    }

    public function taches(): array
    {
        return [AgentContext::BIBLIOTHECAIRE];
    }

    public function executer(AgentContext $contexte, array $arguments): array
    {
        $nom = mb_substr(trim((string) ($arguments['nom'] ?? '')), 0, 80);
        if (mb_strlen($nom) < 2) {
            throw new \InvalidArgumentException('Donne au moins 2 caractères du nom ou de l\'e-mail.');
        }
        $aujourdhui = $this->clock->now()->setTime(0, 0);

        $adherents = $this->em->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->andWhere("LOWER(CONCAT(u.prenom, ' ', u.nom)) LIKE :q OR LOWER(CONCAT(u.nom, ' ', u.prenom)) LIKE :q OR LOWER(u.email) LIKE :q")
            ->setParameter('q', '%'.mb_strtolower(addcslashes($nom, '%_')).'%')
            ->setMaxResults(5)
            ->getQuery()
            ->getResult();

        return [
            'recherche' => $nom,
            'nombre' => \count($adherents),
            'adherents' => array_map(function (User $u) use ($aujourdhui) {
                $enCours = array_filter($u->getEmprunts()->toArray(), fn ($e) => $e->isEnCours());
                $demandes = $this->em->getRepository(DemandeEmprunt::class)->findBy(['adherent' => $u, 'statut' => DemandeEmprunt::EN_ATTENTE]);

                return [
                    'nom' => $u->getNomComplet(),
                    'email' => $u->getEmail(),
                    'accepte_les_rappels' => $u->hasConsentementRelances(),
                    'emprunts_en_cours' => array_values(array_map(fn ($e) => [
                        'livre' => $e->getLivre()->getTitre(),
                        'retour_prevu' => $e->getDateRetourPrevue()->format('d/m/Y'),
                        'jours_de_retard' => max(0, $e->getJoursDeRetard($aujourdhui)),
                    ], $enCours)),
                    'demandes_en_attente' => array_map(fn (DemandeEmprunt $d) => $d->getLivre()->getTitre(), $demandes),
                ];
            }, $adherents),
        ];
    }
}
