<?php

namespace App\Entity;

use App\Enum\AiActionOperation;
use App\Repository\AiActionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AiActionRepository::class)]
#[ORM\Index(name: 'IDX_AI_ACTION_CONVERSATION_CREATED', columns: ['conversation_id', 'created_at'])]
#[ORM\Index(name: 'IDX_AI_ACTION_TURN', columns: ['turn_id'])]
#[ORM\Index(name: 'IDX_AI_ACTION_USER_CREATED', columns: ['user_id', 'created_at'])]
class AiAction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Null for MCP tool calls, which happen without a chat conversation.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?AiConversation $conversation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 36)]
    private string $turnId = '';

    #[ORM\Column(length: 64)]
    private string $toolName = '';

    #[ORM\Column(type: Types::ENUM, enumType: AiActionOperation::class, length: 16)]
    private AiActionOperation $operation = AiActionOperation::Create;

    #[ORM\Column(length: 32)]
    private string $entityType = '';

    #[ORM\Column(nullable: true)]
    private ?int $entityId = null;

    /**
     * The id of the parent/target the UI should link to, when it differs from
     * entityId (e.g. job_note rows carry the note id but link to their job).
     */
    #[ORM\Column(nullable: true)]
    private ?int $targetId = null;

    #[ORM\Column(length: 255)]
    private string $summary = '';

    /**
     * @var list<array{field: string, before: mixed, after: mixed}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $changes = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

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

    public function getToolName(): string
    {
        return $this->toolName;
    }

    public function setToolName(string $toolName): static
    {
        $this->toolName = $toolName;

        return $this;
    }

    public function getOperation(): AiActionOperation
    {
        return $this->operation;
    }

    public function setOperation(AiActionOperation $operation): static
    {
        $this->operation = $operation;

        return $this;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function setEntityType(string $entityType): static
    {
        $this->entityType = $entityType;

        return $this;
    }

    public function getEntityId(): ?int
    {
        return $this->entityId;
    }

    public function setEntityId(?int $entityId): static
    {
        $this->entityId = $entityId;

        return $this;
    }

    public function getTargetId(): ?int
    {
        return $this->targetId;
    }

    public function setTargetId(?int $targetId): static
    {
        $this->targetId = $targetId;

        return $this;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function setSummary(string $summary): static
    {
        // The column is VARCHAR(255); an over-long summary would abort the
        // flush in MySQL strict mode.
        $this->summary = mb_substr($summary, 0, 255);

        return $this;
    }

    /**
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    /**
     * @param list<array{field: string, before: mixed, after: mixed}> $changes
     */
    public function setChanges(array $changes): static
    {
        $this->changes = $changes;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
