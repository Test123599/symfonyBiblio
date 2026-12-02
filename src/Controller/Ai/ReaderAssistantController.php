<?php

namespace App\Controller\Ai;

use App\Ai\Contract\ReaderAssistantInterface;
use App\Ai\Dto\AiMessage;
use App\Ai\Dto\CatalogueBook;
use App\Ai\Dto\ReaderAssistantAnswer;
use App\Ai\Dto\ReaderAssistantRequest;
use App\Ai\Exception\AiProviderTimeoutException;
use App\Ai\Exception\AiProviderUnavailableException;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_STUDENT')]
final class ReaderAssistantController extends AbstractController
{
    #[Route('/student/reader-assistant', name: 'app_student_reader_assistant', methods: ['GET'])]
    public function index(ReaderAssistantInterface $readerAssistant): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent utiliser l’assistant conversationnel.');
        }

        return $this->render('student/reader_assistant.html.twig', [
            'answer' => null,
            'conversation' => $readerAssistant->conversation($student),
            'submittedMessage' => '',
        ]);
    }

    #[Route('/student/reader-assistant', name: 'app_student_reader_assistant_ask', methods: ['POST'])]
    public function ask(Request $request, ReaderAssistantInterface $readerAssistant): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent utiliser l’assistant conversationnel.');
        }

        if (!$this->isCsrfTokenValid('reader_assistant', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $message = $request->request->getString('message');
        $wantsJson = $this->wantsJson($request);

        try {
            $answer = $readerAssistant->answer($student, new ReaderAssistantRequest($message));
        } catch (AiProviderTimeoutException $exception) {
            // Normalement converti par le service ; filet de sécurité : erreur JSON claire, aucune réponse simulée.
            return $this->providerErrorResponse($wantsJson, $exception->getMessage(), 'provider_timeout', $student, $readerAssistant);
        } catch (AiProviderUnavailableException $exception) {
            return $this->providerErrorResponse($wantsJson, $exception->getMessage(), 'provider_unavailable', $student, $readerAssistant);
        } catch (\Throwable) {
            // Aucune fuite d'interne ; le frontend sort toujours de l'état « chargement ».
            return $this->providerErrorResponse(
                $wantsJson,
                'Une erreur inattendue est survenue. Aucune réponse IA n’est simulée. Réessayez.',
                'internal_error',
                $student,
                $readerAssistant,
            );
        }

        // Le service convertit déjà l'indisponibilité provider en réponse claire ; on sérialise correctement.
        if ($answer->status === ReaderAssistantAnswer::STATUS_PROVIDER_UNAVAILABLE) {
            if ($wantsJson) {
                return new JsonResponse(
                    $this->answerToArray($answer) + ['error' => 'provider_unavailable'],
                    Response::HTTP_SERVICE_UNAVAILABLE,
                );
            }
        }

        if ($answer->status === ReaderAssistantAnswer::STATUS_FORBIDDEN) {
            if ($wantsJson) {
                return new JsonResponse($this->answerToArray($answer) + ['error' => 'forbidden'], Response::HTTP_FORBIDDEN);
            }
        }

        if ($wantsJson) {
            $status = match ($answer->status) {
                ReaderAssistantAnswer::STATUS_OK => Response::HTTP_OK,
                ReaderAssistantAnswer::STATUS_PROVIDER_UNAVAILABLE => Response::HTTP_SERVICE_UNAVAILABLE,
                ReaderAssistantAnswer::STATUS_FORBIDDEN => Response::HTTP_FORBIDDEN,
                default => Response::HTTP_UNPROCESSABLE_ENTITY,
            };

            return new JsonResponse($this->answerToArray($answer), $status);
        }

        return $this->render('student/reader_assistant.html.twig', [
            'answer' => $answer,
            'conversation' => $answer->conversation,
            'submittedMessage' => mb_check_encoding($message, 'UTF-8') ? $message : '',
        ]);
    }

    #[Route('/student/reader-assistant/clear', name: 'app_student_reader_assistant_clear', methods: ['POST'])]
    public function clear(Request $request, ReaderAssistantInterface $readerAssistant): Response
    {
        $student = $this->getUser();

        if (!$student instanceof User) {
            throw $this->createAccessDeniedException('Seuls les étudiants peuvent utiliser l’assistant conversationnel.');
        }

        if (!$this->isCsrfTokenValid('reader_assistant_clear', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $readerAssistant->clearConversation($student);

        return $this->redirectToRoute('app_student_reader_assistant', [], Response::HTTP_SEE_OTHER);
    }

    private function wantsJson(Request $request): bool
    {
        $accept = (string) $request->headers->get('Accept', '');

        return $request->isXmlHttpRequest()
            || str_contains($accept, 'application/json')
            || $request->headers->get('X-Reader-Assistant-Json') === '1';
    }

    private function providerErrorResponse(bool $wantsJson, string $message, string $error, User $student, ReaderAssistantInterface $readerAssistant): Response
    {
        $conversation = $this->safeConversation($student, $readerAssistant);

        if ($wantsJson) {
            return new JsonResponse([
                'status' => ReaderAssistantAnswer::STATUS_PROVIDER_UNAVAILABLE,
                'error' => $error,
                'message' => $message,
                'providerAvailable' => false,
                'books' => [],
                'conversation' => $conversation,
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $answer = new ReaderAssistantAnswer(
            status: ReaderAssistantAnswer::STATUS_PROVIDER_UNAVAILABLE,
            message: $message,
            providerAvailable: false,
            conversation: $conversation,
        );

        return $this->render('student/reader_assistant.html.twig', [
            'answer' => $answer,
            'conversation' => $conversation,
            'submittedMessage' => '',
        ]);
    }

    /** @return list<array{role:string,content:string}> */
    private function safeConversation(User $student, ReaderAssistantInterface $readerAssistant): array
    {
        try {
            return array_map(
                static fn (AiMessage $m): array => ['role' => $m->role, 'content' => $m->content],
                $readerAssistant->conversation($student),
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string, mixed> */
    private function answerToArray(ReaderAssistantAnswer $answer): array
    {
        return [
            'status' => $answer->status,
            'message' => $answer->message,
            'providerAvailable' => $answer->providerAvailable,
            'books' => array_map(static fn (CatalogueBook $b): array => $b->toArray(), $answer->books),
            'conversation' => array_map(
                static fn (AiMessage $m): array => ['role' => $m->role, 'content' => $m->content],
                $answer->conversation,
            ),
        ];
    }
}
