<?php

namespace App\Controller;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class LibrarianUserController extends AbstractController
{
    #[Route('/admin/user', name: 'app_librarian_users', methods: ['GET'])]
    public function index(UserRepository $userRepository): Response
    {
        return $this->render('librarian/users.html.twig', [
            'users' => $userRepository->findBy([], ['email' => 'ASC']),
        ]);
    }
}
