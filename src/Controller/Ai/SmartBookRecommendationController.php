<?php

namespace App\Controller\Ai;

use App\Ai\Contract\SmartBookRecommendationInterface;
use App\Ai\Dto\RecommendationRequest;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_STUDENT')]
final class SmartBookRecommendationController extends AbstractController
{
    #[Route('/student/ai-recommendations', name: 'app_student_ai_recommendations', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('student/ai_recommendations.html.twig', [
            'result' => null,
            'submittedQuery' => '',
        ]);
    }

    #[Route('/student/ai-recommendations', name: 'app_student_ai_recommendations_submit', methods: ['POST'])]
    public function recommend(Request $request, SmartBookRecommendationInterface $recommendationAgent): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent utiliser les recommandations IA.');
        }

        if (!$this->isCsrfTokenValid('ai_recommendation', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $query = $request->request->getString('request');
        $result = $recommendationAgent->recommend($student, new RecommendationRequest($query));

        return $this->render('student/ai_recommendations.html.twig', [
            'result' => $result,
            'submittedQuery' => mb_check_encoding($query, 'UTF-8') ? $query : '',
        ]);
    }
}
