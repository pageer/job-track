<?php

namespace App\Entity;

use App\Enum\AiMessageRole;
use App\Repository\AiMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AiMessageRepository::class)]
#[ORM\Index(name: 'IDX_AI_MESSAGE_CONVERSATION_ID', columns: ['conversation_id', 'id'])]
#[ORM\Index(name: 'IDX_AI_MESSAGE_TURN', columns: ['turn_id'])]
class AiMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?AiConversation $conversation = null;

    #[ORM\Column(type: Types::ENUM, enumType: AiMessageRole::class, length: 16)]
    private AiMessageRole $role;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content = null;

    /**
     * Raw OpenRouter tool calls attached to an assistant message.
     *
     * @var list<array<string, mixed>>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $toolCalls = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $toolCallId = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $model = null;

    #[ORM\Column(length: 36)]
    private string $turnId;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->role = AiMessageRole::User;
        $this->turnId = '';
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversation(): ?AiConversation
    {
        return $this->conversation;
    }

    public function setConversation(?AiConversation $conversation): static
    {
        $this->conversation = $conversation;

        return $this;
    }

    public function getRole(): AiMessageRole
    {
        return $this->role;
    }

    public function setRole(AiMessageRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function getToolCalls(): ?array
    {
        return $this->toolCalls;
    }

    /**
     * @param list<array<string, mixed>>|null $toolCalls
     */
    public function setToolCalls(?array $toolCalls): static
    {
        $this->toolCalls = $toolCalls;

        return $this;
    }

    public function getToolCallId(): ?string
    {
        return $this->toolCallId;
    }

    public function setToolCallId(?string $toolCallId): static
    {
        $this->toolCallId = $toolCallId;

        return $this;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function getTurnId(): string
    {
        return $this->turnId;
    }

    public function setTurnId(string $turnId): static
    {
        $this->turnId = $turnId;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
