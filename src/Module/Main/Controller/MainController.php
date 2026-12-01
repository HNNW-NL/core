<?php

namespace App\Module\Main\Controller;

use App\Entity\Account\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/', name: 'main.')]
final class MainController extends AbstractController
{
    #[Route('', name: 'home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('pages/main/index.html.twig');
    }

    #[Route('/about', name: 'about', methods: ['GET'])]
    public function about(): Response
    {
        return $this->render('pages/main/about.html.twig');
    }

    #[Route('/profile/{slug}', name: 'profile', methods: ['GET'])]
    public function viewProfile(string $slug, EntityManagerInterface $entityManager): Response
    {
        $account = $entityManager->getRepository(Account::class)->findOneBy(['username' => $slug]);
        $profile = $account?->getProfile();

        if (
            $account === null
            || $account->getDeletedAt() !== null
            || $profile === null
            || $profile->getDeletedAt() !== null
            || $account->getSetting()?->getProfileVisibility() !== 'public'
        ) {
            throw $this->createNotFoundException();
        }

        return $this->render('pages/main/profile.html.twig', [
            'profile' => $profile,
        ]);
    }
}
