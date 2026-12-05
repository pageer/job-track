<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ai\ChatAgent;
use App\Ai\ChatException;
use App\Ai\ChatPresenter;
use App\Ai\ChatRateLimiter;
use App\Ai\ConversationManager;
use App\Entity\User;
use App\Repository\AiActionRepository;
use App\Repository\AiConversationRepository;
use App\Repository\AiMessageRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/ai', name: 'api_ai_')]
class AiChatController extends AbstractController
{
    public function __construct(
        private ChatAgent $chatAgent,
        private ChatRateLimiter $chatRateLimiter,
        private ConversationManager $conversationManager,
        private AiConversationRepository $conversationRepository,
        private AiMessageRepository $messageRepository,
        private AiActionRepository $actionRepository,
    ) {
    }

    #[Route('/chat', name: 'chat', methods: ['POST'])]
    public function chat(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $message = $data['message'] ?? null;
        if (!is_string($message) || '' === trim($message)) {
            return $this->json(['error' => 'A message is required.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $conversationId = $data['conversationId'] ?? null;
        if (null !== $conversationId && !is_int($conversationId) && !(is_string($conversationId) && ctype_digit($conversationId))) {
            return $this->json(['error' => 'The conversationId must be an integer.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $pastedContent = $data['pastedContent'] ?? null;
        if (null !== $pastedContent && (!is_string($pastedContent) || '' === trim($pastedContent))) {
            $pastedContent = null;
        }

        // A turn can involve several sequential model calls (up to 8 tool
        // round-trips); PHP's default 30s limit is not enough.
        set_time_limit(180);

        try {
            $this->chatRateLimiter->consume((int) $user->getId());
            $result = $this->chatAgent->send(
                $user,
                null === $conversationId ? null : (int) $conversationId,
                $message,
                $pastedContent,
            );
        } catch (ChatException $exception) {
            $response = $this->json([
                'error' => $exception->getMessage(),
                'conversationId' => $exception->getConversationId(),
            ], $exception->getStatusCode());
            if (null !== $exception->getRetryAfterSeconds()) {
                $response->headers->set('Retry-After', (string) $exception->getRetryAfterSeconds());
            }

            return $response;
        }

        return $this->json(ChatPresenter::turn($result->conversation, $result->messages, $result->actions));
    }

    #[Route('/conversations', name: 'conversations', methods: ['GET'])]
    public function conversations(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json([
            'conversations' => array_map(
                ChatPresenter::conversation(...),
                $this->conversationRepository->findByUser((int) $user->getId(), 50),
            ),
        ]);
    }

    #[Route('/conversations/{id}', name: 'conversation', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function conversation(int $id): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            $conversation = $this->conversationManager->load($user, $id);
        } catch (ChatException $exception) {
            return $this->json(['error' => $exception->getMessage()], $exception->getStatusCode());
        }

        $conversationId = (int) $conversation->getId();

        return $this->json(ChatPresenter::turn(
            $conversation,
            $this->messageRepository->findForConversation($conversationId, 200),
            $this->actionRepository->findForConversation($conversationId),
        ));
    }
}
