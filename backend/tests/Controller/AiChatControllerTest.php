<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Ai\ChatAgent;
use App\Ai\ChatException;
use App\Ai\ChatRateLimiter;
use App\Ai\ChatTurnResult;
use App\Ai\ConversationManager;
use App\Controller\AiChatController;
use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Enum\AiActionOperation;
use App\Enum\AiMessageRole;
use App\Repository\AiActionRepository;
use App\Repository\AiConversationRepository;
use App\Repository\AiMessageRepository;
use Symfony\Component\HttpFoundation\Response;

final class AiChatControllerTest extends ControllerTestCase
{
    public function testChatReturnsTheTurnPayload(): void
    {
        $conversation = $this->conversation(12, 'Called Jane');
        $userMessage = $this->message(40, AiMessageRole::User, 'Called Jane today');
        $assistantMessage = $this->message(41, AiMessageRole::Assistant, 'Added the contact.');
        $toolMessage = $this->message(42, AiMessageRole::Tool, '{"contact":{"id":9}}');
        $action = $this->action(7, 'turn-1');

        $agent = $this->createMock(ChatAgent::class);
        $agent->expects($this->once())
            ->method('send')
            ->with($this->user, 12, 'Called Jane today', null)
            ->willReturn(new ChatTurnResult($conversation, 'turn-1', [$userMessage, $assistantMessage, $toolMessage], [$action]));

        $rateLimiter = $this->createMock(ChatRateLimiter::class);
        $rateLimiter->expects($this->once())->method('consume')->with(1);

        $controller = $this->controller($agent, $rateLimiter, $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', [
            'conversationId' => 12,
            'message' => 'Called Jane today',
        ]));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = $this->decodeJson($response);
        $this->assertSame(12, $data['conversation']['id']);
        $this->assertSame('Called Jane', $data['conversation']['title']);
        $this->assertCount(2, $data['messages']);
        $this->assertSame('user', $data['messages'][0]['role']);
        $this->assertSame('assistant', $data['messages'][1]['role']);
        $this->assertSame('Added the contact.', $data['messages'][1]['content']);
        $this->assertCount(1, $data['actions']);
        $this->assertSame('create_contact', $data['actions'][0]['toolName']);
        $this->assertSame('create', $data['actions'][0]['operation']);
        $this->assertSame('contact', $data['actions'][0]['entityType']);
        $this->assertSame(9, $data['actions'][0]['entityId']);
        $this->assertSame([['field' => 'description', 'before' => null, 'after' => 'Intro call']], $data['actions'][0]['changes']);
    }

    public function testChatRejectsAnEmptyMessage(): void
    {
        $agent = $this->createMock(ChatAgent::class);
        $agent->expects($this->never())->method('send');

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', ['message' => '   ']));

        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $this->assertSame('A message is required.', $this->decodeJson($response)['error']);
    }

    public function testChatRejectsANonIntegerConversationId(): void
    {
        $agent = $this->createMock(ChatAgent::class);
        $agent->expects($this->never())->method('send');

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', [
            'conversationId' => ['nope'],
            'message' => 'Hello',
        ]));

        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testChatPassesPastedContentToTheAgent(): void
    {
        $conversation = $this->conversation(12, 'Called Jane');
        $userMessage = $this->message(40, AiMessageRole::User, 'Called Jane today');

        $agent = $this->createMock(ChatAgent::class);
        $agent->expects($this->once())
            ->method('send')
            ->with($this->user, 12, 'Called Jane today', 'Dear candidate, we regret to inform you…')
            ->willReturn(new ChatTurnResult($conversation, 'turn-1', [$userMessage], []));

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', [
            'conversationId' => 12,
            'message' => 'Called Jane today',
            'pastedContent' => 'Dear candidate, we regret to inform you…',
        ]));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testChatIgnoresABlankPastedContent(): void
    {
        $conversation = $this->conversation(12, 'Called Jane');
        $userMessage = $this->message(40, AiMessageRole::User, 'Called Jane today');

        $agent = $this->createMock(ChatAgent::class);
        $agent->expects($this->once())
            ->method('send')
            ->with($this->user, null, 'Called Jane today', null)
            ->willReturn(new ChatTurnResult($conversation, 'turn-1', [$userMessage], []));

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', [
            'message' => 'Called Jane today',
            'pastedContent' => '   ',
        ]));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testChatMapsConfigurationProblemsTo503(): void
    {
        $agent = $this->createMock(ChatAgent::class);
        $agent->method('send')->willThrowException(ChatException::configuration('OpenRouter is not configured.'));

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', ['message' => 'Hello']));

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $this->assertSame('OpenRouter is not configured.', $this->decodeJson($response)['error']);
    }

    public function testChatErrorCarriesTheConversationIdSoClientsCanContinue(): void
    {
        $agent = $this->createMock(ChatAgent::class);
        $agent->method('send')->willThrowException(
            ChatException::upstream('OpenRouter could not answer.')
                ->withConversationId(12),
        );

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', ['message' => 'Hello']));

        $this->assertSame(Response::HTTP_BAD_GATEWAY, $response->getStatusCode());
        $data = $this->decodeJson($response);
        $this->assertSame('OpenRouter could not answer.', $data['error']);
        $this->assertSame(12, $data['conversationId']);
    }

    public function testChatReturnsTheRateLimitWithRetryAfter(): void
    {
        $agent = $this->createMock(ChatAgent::class);
        $agent->expects($this->never())->method('send');

        $rateLimiter = $this->createMock(ChatRateLimiter::class);
        $rateLimiter->method('consume')->willThrowException(ChatException::rateLimited('Too many requests.', 30));

        $controller = $this->controller($agent, $rateLimiter, $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', ['message' => 'Hello']));

        $this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        $this->assertSame('30', $response->headers->get('Retry-After'));
        $this->assertSame('Too many requests.', $this->decodeJson($response)['error']);
    }

    public function testChatMapsAnUnknownConversationTo404(): void
    {
        $agent = $this->createMock(ChatAgent::class);
        $agent->method('send')->willThrowException(ChatException::notFound('Conversation not found.'));

        $controller = $this->controller($agent, $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class));
        $this->bindController($controller);

        $response = $controller->chat($this->jsonRequest('POST', '/api/ai/chat', [
            'conversationId' => 99,
            'message' => 'Hello',
        ]));

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testConversationsListsOwnedConversations(): void
    {
        $repository = $this->createMock(AiConversationRepository::class);
        $repository->expects($this->once())
            ->method('findByUser')
            ->with(1, 50)
            ->willReturn([$this->conversation(12, 'Second'), $this->conversation(11, 'First')]);

        $controller = $this->controller($this->createMock(ChatAgent::class), $this->createMock(ChatRateLimiter::class), $this->createMock(ConversationManager::class), $repository);
        $this->bindController($controller);

        $response = $controller->conversations();

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = $this->decodeJson($response);
        $this->assertCount(2, $data['conversations']);
        $this->assertSame(12, $data['conversations'][0]['id']);
        $this->assertSame('Second', $data['conversations'][0]['title']);
    }

    public function testConversationReturnsItsMessagesAndActions(): void
    {
        $conversation = $this->conversation(12, 'Called Jane');

        $manager = $this->createMock(ConversationManager::class);
        $manager->expects($this->once())->method('load')->with($this->user, 12)->willReturn($conversation);

        $messageRepository = $this->createMock(AiMessageRepository::class);
        $messageRepository->method('findForConversation')
            ->with(12, 200)
            ->willReturn([
                $this->message(40, AiMessageRole::User, 'Called Jane today'),
                $this->message(41, AiMessageRole::Assistant, 'Added the contact.'),
            ]);

        $actionRepository = $this->createMock(AiActionRepository::class);
        $actionRepository->method('findForConversation')->with(12)->willReturn([$this->action(7, 'turn-1')]);

        $controller = $this->controller(
            $this->createMock(ChatAgent::class),
            $this->createMock(ChatRateLimiter::class),
            $manager,
            $this->createMock(AiConversationRepository::class),
            $messageRepository,
            $actionRepository,
        );
        $this->bindController($controller);

        $response = $controller->conversation(12);

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = $this->decodeJson($response);
        $this->assertSame(12, $data['conversation']['id']);
        $this->assertCount(2, $data['messages']);
        $this->assertCount(1, $data['actions']);
    }

    public function testConversationReturns404WhenNotOwned(): void
    {
        $manager = $this->createMock(ConversationManager::class);
        $manager->method('load')->willThrowException(ChatException::notFound('Conversation not found.'));

        $controller = $this->controller($this->createMock(ChatAgent::class), $this->createMock(ChatRateLimiter::class), $manager);
        $this->bindController($controller);

        $response = $controller->conversation(99);

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        $this->assertSame('Conversation not found.', $this->decodeJson($response)['error']);
    }

    private function controller(
        ChatAgent $agent,
        ChatRateLimiter $rateLimiter,
        ConversationManager $conversationManager,
        ?AiConversationRepository $conversationRepository = null,
        ?AiMessageRepository $messageRepository = null,
        ?AiActionRepository $actionRepository = null,
    ): AiChatController {
        return new AiChatController(
            $agent,
            $rateLimiter,
            $conversationManager,
            $conversationRepository ?? $this->createMock(AiConversationRepository::class),
            $messageRepository ?? $this->createMock(AiMessageRepository::class),
            $actionRepository ?? $this->createMock(AiActionRepository::class),
        );
    }

    private function conversation(int $id, string $title): AiConversation
    {
        $conversation = new AiConversation();
        $this->setId($conversation, $id);
        $conversation->setUser($this->user)->setTitle($title);

        return $conversation;
    }

    private function message(int $id, AiMessageRole $role, string $content): AiMessage
    {
        $message = new AiMessage();
        $this->setId($message, $id);
        $message->setRole($role)->setContent($content)->setTurnId('turn-1');

        return $message;
    }

    private function action(int $id, string $turnId): AiAction
    {
        $action = new AiAction();
        $this->setId($action, $id);
        $action
            ->setConversation($this->conversation(12, 'Called Jane'))
            ->setUser($this->user)
            ->setTurnId($turnId)
            ->setToolName('create_contact')
            ->setOperation(AiActionOperation::Create)
            ->setEntityType('contact')
            ->setEntityId(9)
            ->setSummary('Added a contact with Jane Doe on 2026-11-06')
            ->setChanges([['field' => 'description', 'before' => null, 'after' => 'Intro call']]);

        return $action;
    }
}
