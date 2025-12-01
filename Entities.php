<?php
/**
 * FrontAccounting EDI Module Entities
 *
 * Entity classes for EDI functionality.
 *
 * @package FA\Modules\EDI
 * @version 1.0.0
 * @author FrontAccounting Team
 * @license GPL-3.0
 */

namespace FA\Modules\EDI;

/**
 * Trading Partner Entity
 */
class TradingPartner
{
    private string $partnerId;
    private string $name;
    private string $ediStandard;
    private ?string $senderId;
    private ?string $receiverId;
    private ?string $contactEmail;
    private ?string $contactPhone;
    private ?string $address;
    private bool $isActive;
    private ?string $notes;
    private string $createdAt;
    private string $updatedAt;

    public function __construct(array $data)
    {
        $this->partnerId = $data['partner_id'];
        $this->name = $data['name'];
        $this->ediStandard = $data['edi_standard'];
        $this->senderId = $data['sender_id'] ?? null;
        $this->receiverId = $data['receiver_id'] ?? null;
        $this->contactEmail = $data['contact_email'] ?? null;
        $this->contactPhone = $data['contact_phone'] ?? null;
        $this->address = $data['address'] ?? null;
        $this->isActive = (bool)($data['is_active'] ?? true);
        $this->notes = $data['notes'] ?? null;
        $this->createdAt = $data['created_at'];
        $this->updatedAt = $data['updated_at'];
    }

    public function getPartnerId(): string
    {
        return $this->partnerId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEdiStandard(): string
    {
        return $this->ediStandard;
    }

    public function getSenderId(): ?string
    {
        return $this->senderId;
    }

    public function getReceiverId(): ?string
    {
        return $this->receiverId;
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function getContactPhone(): ?string
    {
        return $this->contactPhone;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): string
    {
        return $this->updatedAt;
    }

    public function toArray(): array
    {
        return [
            'partner_id' => $this->partnerId,
            'name' => $this->name,
            'edi_standard' => $this->ediStandard,
            'sender_id' => $this->senderId,
            'receiver_id' => $this->receiverId,
            'contact_email' => $this->contactEmail,
            'contact_phone' => $this->contactPhone,
            'address' => $this->address,
            'is_active' => $this->isActive,
            'notes' => $this->notes,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt
        ];
    }

    public function update(array $data): void
    {
        if (isset($data['name'])) {
            $this->name = $data['name'];
        }
        if (isset($data['edi_standard'])) {
            $this->ediStandard = $data['edi_standard'];
        }
        if (isset($data['sender_id'])) {
            $this->senderId = $data['sender_id'];
        }
        if (isset($data['receiver_id'])) {
            $this->receiverId = $data['receiver_id'];
        }
        if (isset($data['contact_email'])) {
            $this->contactEmail = $data['contact_email'];
        }
        if (isset($data['contact_phone'])) {
            $this->contactPhone = $data['contact_phone'];
        }
        if (isset($data['address'])) {
            $this->address = $data['address'];
        }
        if (isset($data['is_active'])) {
            $this->isActive = (bool)$data['is_active'];
        }
        if (isset($data['notes'])) {
            $this->notes = $data['notes'];
        }
        $this->updatedAt = date('Y-m-d H:i:s');
    }
}

/**
 * EDI Document Entity
 */
class EDIDocument
{
    private string $documentId;
    private string $partnerId;
    private string $documentType;
    private string $direction;
    private string $standard;
    private string $rawContent;
    private ?array $parsedData;
    private string $status;
    private ?string $receivedAt;
    private ?string $processedAt;
    private ?string $errorMessage;

    public function __construct(array $data)
    {
        $this->documentId = $data['document_id'];
        $this->partnerId = $data['partner_id'];
        $this->documentType = $data['document_type'];
        $this->direction = $data['direction'];
        $this->standard = $data['standard'];
        $this->rawContent = $data['raw_content'];
        $this->parsedData = isset($data['parsed_data']) ? json_decode($data['parsed_data'], true) : null;
        $this->status = $data['status'];
        $this->receivedAt = $data['received_at'];
        $this->processedAt = $data['processed_at'];
        $this->errorMessage = $data['error_message'];
    }

    public function getDocumentId(): string
    {
        return $this->documentId;
    }

    public function getPartnerId(): string
    {
        return $this->partnerId;
    }

    public function getDocumentType(): string
    {
        return $this->documentType;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getStandard(): string
    {
        return $this->standard;
    }

    public function getRawContent(): string
    {
        return $this->rawContent;
    }

    public function getParsedData(): ?array
    {
        return $this->parsedData;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getReceivedAt(): ?string
    {
        return $this->receivedAt;
    }

    public function getProcessedAt(): ?string
    {
        return $this->processedAt;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function isInbound(): bool
    {
        return $this->direction === 'INBOUND';
    }

    public function isOutbound(): bool
    {
        return $this->direction === 'OUTBOUND';
    }

    public function isProcessed(): bool
    {
        return $this->status === 'PROCESSED';
    }

    public function hasError(): bool
    {
        return $this->status === 'ERROR';
    }

    public function toArray(): array
    {
        return [
            'document_id' => $this->documentId,
            'partner_id' => $this->partnerId,
            'document_type' => $this->documentType,
            'direction' => $this->direction,
            'standard' => $this->standard,
            'raw_content' => $this->rawContent,
            'parsed_data' => $this->parsedData ? json_encode($this->parsedData) : null,
            'status' => $this->status,
            'received_at' => $this->receivedAt,
            'processed_at' => $this->processedAt,
            'error_message' => $this->errorMessage
        ];
    }

    public function updateStatus(string $status, ?string $errorMessage = null): void
    {
        $this->status = $status;
        $this->errorMessage = $errorMessage;
        $this->processedAt = date('Y-m-d H:i:s');
    }
}