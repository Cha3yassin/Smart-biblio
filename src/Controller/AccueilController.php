<?php

namespace App\Controller;

use App\Service\Vitrine;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * La page d'accueil « vitrine » : ouverte à tous (visiteurs compris), avec les vrais livres du catalogue.
 * Le bibliothécaire garde son tableau de bord sur « / ».
 */
final class AccueilController extends AbstractController
{
    #[Route('/accueil', name: 'app_accueil', methods: ['GET'])]
    public function index(
        Vitrine $vitrine,
        #[Autowire(param: 'app.emprunt.duree_jours')] int $dureeEmprunt,
    ): Response
    {
        return $this->render('accueil/index.html.twig', [
            'chiffres' => $vitrine->chiffres(),
            'nouveautes' => $vitrine->nouveautes(8),
            'plusEmpruntes' => $vitrine->plusEmpruntes(8),
            'rayons' => $vitrine->rayons(),
            'dureeEmprunt' => $dureeEmprunt,
            'auteur' => $vitrine->auteurALaUne(),
        ]);
    }
}
