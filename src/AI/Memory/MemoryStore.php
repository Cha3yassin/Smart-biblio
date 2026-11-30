<?php

namespace App\AI\Memory;

use App\Entity\AgentMemory;
use App\Entity\User;
use App\Repository\AgentMemoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Mémoire persistante de l'agent (MySQL) : ce qu'il retient de chaque adhérent.
 * Les souvenirs proposés par le LLM sont filtrés avant d'être enregistrés.
 */
class MemoryStore
{
    private const LONGUEUR_MAX = 200;

    /** Pas de données personnelles sensibles dans la mémoire (email, téléphone). */
    private const DONNEES_INTERDITES = '/[\w.+-]+@[\w-]+\.[\w.]+|\+?\d[\d .-]{7,}\d/u';

    public function __construct(
        private AgentMemoryRepository $souvenirs,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Souvenirs à donner au LLM, du plus récent au plus ancien, sous forme de phrases datées.
     *
     * @return list<string>
     */
    public function rappeler(User $adherent, int $limite = 8): array
    {
        // On lit plus large puis on retire les doublons (ex. la même question posée plusieurs fois).
        $souvenirs = [];
        foreach ($this->souvenirs->findRecents($adherent, $limite * 3) as $m) {
            $cle = $m->getType().'|'.mb_strtolower(preg_replace('/\s+/u', ' ', $m->getContenu()));
            $souvenirs[$cle] ??= sprintf('[%s, %s] %s', $m->getCreeLe()->format('d/m/Y'), $m->getType(), $m->getContenu());
        }

        return \array_slice(array_values($souvenirs), 0, $limite);
    }

    /** Enregistre un souvenir écrit par l'application (texte maîtrisé). */
    public function retenir(User $adherent, string $type, string $contenu): AgentMemory
    {
        $souvenir = new AgentMemory($adherent, $type, $contenu, 'systeme', $this->clock->now());
        $this->em->persist($souvenir);

        return $souvenir;
    }

    /**
     * Enregistre un fait proposé par le LLM, s'il est acceptable.
     *
     * @return string|null la raison du refus, ou null si le fait est retenu
     */
    public function retenirFaitDuModele(User $adherent, string $fait): ?string
    {
        $fait = trim(preg_replace('/\s+/u', ' ', $fait));

        $refus = match (true) {
            '' === $fait => 'vide',
            mb_strlen($fait) > self::LONGUEUR_MAX => 'trop long',
            (bool) preg_match(self::DONNEES_INTERDITES, $fait) => 'contient un email ou un numéro de téléphone',
            default => null,
        };
        if (null === $refus) {
            $this->em->persist(new AgentMemory($adherent, AgentMemory::FAIT, $fait, 'llm', $this->clock->now()));
        }

        return $refus;
    }
}
