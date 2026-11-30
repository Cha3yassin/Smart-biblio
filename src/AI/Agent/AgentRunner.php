<?php

namespace App\AI\Agent;

use App\AI\Memory\MemoryStore;
use App\AI\Llm\LlmClientInterface;
use App\AI\Llm\LlmException;
use App\AI\Planning\Planificateur;
use App\AI\Reasoning\ReasoningEngine;
use App\AI\Safety\ActionValidator;
use App\AI\Safety\ReglesRelance;
use App\Entity\AgentDecision;
use App\Entity\AgentMemory;
use App\Entity\AgentRun;
use App\Entity\AgentSuivi;
use App\Entity\Emprunt;
use App\Entity\Notification;
use App\Enum\ActionAgent;
use App\Repository\AgentSuiviRepository;
use App\Service\EmailRelance;
use App\Service\EnvoiImpossibleException;
use App\Repository\EmpruntRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Le cœur de l'agent. Une exécution suit toujours le même cycle :
 *   observer → évaluer (règles PHP) → planifier → pour chaque cas : se souvenir → raisonner (LLM)
 *   → valider (PHP) → exécuter → planifier un suivi → mémoriser → journaliser.
 */
class AgentRunner
{
    /** Après « attendre », sans suivi proposé par le modèle, le cas est revu le lendemain. */
    private const SUIVI_PAR_DEFAUT_JOURS = 1;

    public function __construct(
        private EmpruntRepository $emprunts,
        private ReglesRelance $regles,
        private Planificateur $planificateur,
        private ReasoningEngine $raisonnement,
        private ActionValidator $validateur,
        private MemoryStore $memoire,
        private AgentSuiviRepository $suivis,
        private EmailRelance $emails,
        private LlmClientInterface $llm,
        private EntityManagerInterface $em,
        private LockFactory $locks,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(param: 'kernel.environment')]
        private string $environnement,
        /** Plafond d'emprunts traités par exécution. */
        #[Autowire(param: 'app.agent.max_par_execution')]
        private int $maxParExecution = 5,
        /** Rappel envoyé quand l'échéance arrive dans ce nombre de jours. */
        private int $joursAvantEcheance = 2,
    ) {
    }

    public function executer(AgentRun $run): void
    {
        // Une seule exécution à la fois, même si le bouton et le planificateur se déclenchent ensemble.
        // Le nom du verrou inclut l'environnement : dev et test utilisent des bases différentes.
        $verrou = $this->locks->createLock('agent-relances-'.$this->environnement, ttl: 1800);
        if (!$verrou->acquire()) {
            $run->echouer($this->clock->now(), 'Une autre exécution de l\'agent est déjà en cours.');
            $this->em->flush();

            return;
        }

        try {
            $run->demarrer($this->clock->now(), $this->llm->getModel());
            $this->em->flush();
            $this->cycle($run);
            $run->terminer($this->clock->now());
        } catch (\Throwable $e) {
            $this->logger->error('Agent : exécution interrompue', ['exception' => $e]);
            $run->echouer($this->clock->now(), $e->getMessage());
        } finally {
            $this->em->flush();
            $verrou->release();
        }
    }

    private function cycle(AgentRun $run): void
    {
        $maintenant = $this->clock->now();

        // 1. Observer : liste déterministe des emprunts à examiner.
        $candidats = $this->candidats($maintenant);
        $run->setNbCandidats(\count($candidats));
        $run->journaliser('observation', sprintf('%d emprunt(s) en retard ou proche(s) de l\'échéance.', \count($candidats)));

        // 2. Évaluer chaque emprunt avec les règles PHP, puis 3. établir le plan d'action.
        $evaluations = [];
        foreach ($candidats as $emprunt) {
            $evaluations[sprintf('« %s » – %s (emprunt n°%d)', $emprunt->getLivre()->getTitre(), $emprunt->getAdherent()->getNomComplet(), $emprunt->getId())] = $this->regles->evaluer($emprunt, $maintenant);
        }
        $plan = $this->planificateur->planifier($evaluations, $this->maxParExecution);
        $run->setPlan(['etapes' => $plan['etapes'], 'ignores' => $plan['ignores']]);
        $run->journaliser('plan', sprintf('Plan : %d cas à traiter, %d ignoré(s).', \count($plan['etapes']), \count($plan['ignores'])));
        foreach ($plan['ignores'] as $ignore) {
            $run->journaliser('ignore', $ignore['emprunt'].' : '.$ignore['raison'].'.');
        }
        $this->em->flush();

        // 4. Exécuter le plan, cas par cas.
        foreach ($plan['situations'] as $situation) {
            $this->traiter($run, $situation);
            $this->em->flush();
        }
    }

    private function traiter(AgentRun $run, Situation $situation): void
    {
        $emprunt = $situation->emprunt;
        $adherent = $emprunt->getAdherent();
        $libelle = Planificateur::libelle($situation);

        // Se souvenir de l'adhérent avant de raisonner.
        $contexte = AgentContext::pourRelance($situation, $this->memoire->rappeler($adherent));
        $run->journaliser('analyse', sprintf('%s : niveau « %s », %d souvenir(s) sur l\'adhérent.', $libelle, $situation->niveau->libelle(), \count($contexte->souvenirs)));

        // Raisonner avec le LLM (ou se replier sur les règles s'il ne répond pas).
        $proposition = null;
        $dureeMs = 0;
        try {
            $resultat = $this->raisonnement->proposer($contexte, $run->journaliser(...));
            $proposition = $resultat['proposition'];
            $dureeMs = $resultat['dureeMs'];
        } catch (LlmException $e) {
            $run->journaliser('repli', $libelle.' : le modèle n\'a pas pu répondre ('.$e->getMessage().'). Décision par les règles PHP.');
        }

        // Valider : seule la décision validée sera exécutée.
        $validee = $this->validateur->valider($situation, $proposition);
        $decision = new AgentDecision($run, $emprunt, $situation->niveau, $situation->joursDeRetard, $this->clock->now());
        $decision->decider($validee->actionProposee, $validee->action, $validee->justification, $validee->message, $validee->source, $validee->corrections, $dureeMs);
        $run->ajouterDecision($decision);

        // Exécuter l'action autorisée.
        $this->executerAction($run, $decision, $situation);
        $run->journaliser('decision', sprintf('%s : %s%s.', $libelle, $validee->action->libelle(), $validee->corrections ? ' (corrigé par la validation)' : ''));

        // Suivi : le cas en cours est traité ; on planifie éventuellement le prochain examen.
        $this->planifierSuivi($run, $decision, $contexte);

        // Mémoriser ce qui s'est passé, et le fait que le modèle juge utile de retenir.
        $this->memoire->retenir($adherent, AgentMemory::DECISION, sprintf('%s pour « %s » (%s, %d j de retard).', match ($validee->action) {
            ActionAgent::Relancer => 'Message de relance adressé à l\'adhérent',
            ActionAgent::Attendre => 'Attente, aucun message envoyé',
            ActionAgent::Escalader => 'Cas signalé au bibliothécaire, aucun message à l\'adhérent',
        }, $emprunt->getLivre()->getTitre(), $situation->niveau->libelle(), $situation->joursDeRetard));
        $fait = trim((string) ($proposition['fait_a_retenir'] ?? ''));
        if ('' !== $fait) {
            $refus = $this->memoire->retenirFaitDuModele($adherent, $fait);
            $run->journaliser('memoire', null === $refus ? 'Retenu sur '.$adherent->getPrenom().' : '.$fait : 'Souvenir proposé refusé ('.$refus.').');
        }
    }

    private function planifierSuivi(AgentRun $run, AgentDecision $decision, AgentContext $contexte): void
    {
        $emprunt = $decision->getEmprunt();
        $this->suivis->enAttentePour($emprunt)?->marquerTraite();

        $propose = $contexte->getSuiviPropose();
        if (null === $propose && ActionAgent::Attendre !== $decision->getAction()) {
            return;
        }

        [$jours, $raison, $source] = null !== $propose
            ? [$propose['jours'], $propose['raison'], 'llm']
            : [self::SUIVI_PAR_DEFAUT_JOURS, 'Attente décidée : revoir le cas le lendemain.', 'regle'];

        $suivi = new AgentSuivi($emprunt, $decision, $this->clock->now()->modify(sprintf('+%d days', $jours)), $raison, $source, $this->clock->now());
        $this->em->persist($suivi);
        $run->journaliser('suivi', sprintf('Suivi planifié le %s (%s, %s).', $suivi->getPrevuLe()->format('d/m/Y'), $raison, 'llm' === $source ? 'proposé par le modèle' : 'règle par défaut'));
    }

    private function executerAction(AgentRun $run, AgentDecision $decision, Situation $situation): void
    {
        if (ActionAgent::Escalader === $decision->getAction()) {
            // Signalement : le bibliothécaire reçoit une notification dans l'application (cloche de la barre du haut).
            // Elle reste interne, donc elle est créée même en simulation.
            $this->em->persist(Notification::pourEscalade($decision, $this->clock->now()));
            $run->journaliser('envoi', 'Notification envoyée au bibliothécaire.');

            return;
        }
        if (ActionAgent::Relancer !== $decision->getAction()) {
            // Attendre : rien à faire.
            return;
        }

        if ($run->isSimulation()) {
            $decision->marquerEnvoi(AgentDecision::ENVOI_SIMULE, $situation->canal);

            return;
        }

        // Mode réel : le rappel part par e-mail. Sans serveur configuré, on ne prétend pas l'avoir envoyé.
        $destinataire = $decision->getAdherent()->getEmail();
        if (!$this->emails->estConfigure()) {
            $decision->marquerEnvoi(AgentDecision::ENVOI_AUCUN, $situation->canal);
            $run->journaliser('envoi', 'Aucun serveur d\'e-mail configuré (MAILER_DSN) : message conservé dans le journal, rien n\'est parti.');

            return;
        }

        try {
            $this->emails->envoyer($decision);
            $decision->marquerEnvoi(AgentDecision::ENVOI_FAIT, $situation->canal);
            $run->journaliser('envoi', sprintf('E-mail envoyé à %s.', $destinataire));
        } catch (EnvoiImpossibleException $e) {
            // Un échec d'envoi n'arrête pas la tournée : le cas suivant est traité, et l'échec reste visible.
            $decision->marquerEnvoi(AgentDecision::ENVOI_ECHEC, $situation->canal);
            $run->journaliser('erreur', sprintf('E-mail non envoyé à %s : %s', $destinataire, $e->getMessage()));
        }
    }

    /**
     * @return list<Emprunt>
     */
    private function candidats(\DateTimeImmutable $maintenant): array
    {
        $liste = [];
        foreach ([...$this->emprunts->findEnRetard($maintenant), ...$this->emprunts->findEcheancesProches($maintenant, $this->joursAvantEcheance)] as $e) {
            $liste[$e->getId()] = $e;
        }

        return array_values($liste);
    }
}
