<?php
/**
 * FrontAccounting EDI Module Events
 *
 * Event classes for EDI functionality.
 *
 * @package FA\Modules\EDI
 * @version 1.0.0
 * @author FrontAccounting Team
 * @license GPL-3.0
 */

namespace FA\Modules\EDI;

/**
 * Base EDI Event
 */
abstract class EDIEvent
{
    protected $entity;

    public function __construct($entity)
    {
        $this->entity = $entity;
    }

    public function getEntity()
    {
        return $this->entity;
    }
}

/**
 * Trading Partner Created Event
 */
class TradingPartnerCreatedEvent extends EDIEvent
{
    public function __construct(TradingPartner $partner)
    {
        parent::__construct($partner);
    }

    public function getTradingPartner(): TradingPartner
    {
        return $this->entity;
    }

    public function getPartnerId(): string
    {
        return $this->entity->getPartnerId();
    }

    public function getPartnerName(): string
    {
        return $this->entity->getName();
    }
}

/**
 * Trading Partner Updated Event
 */
class TradingPartnerUpdatedEvent extends EDIEvent
{
    private array $changes;

    public function __construct(TradingPartner $partner, array $changes)
    {
        parent::__construct($partner);
        $this->changes = $changes;
    }

    public function getTradingPartner(): TradingPartner
    {
        return $this->entity;
    }

    public function getChanges(): array
    {
        return $this->changes;
    }

    public function getPartnerId(): string
    {
        return $this->entity->getPartnerId();
    }
}

/**
 * EDI Document Received Event
 */
class EDIDocumentReceivedEvent extends EDIEvent
{
    public function __construct(EDIDocument $document)
    {
        parent::__construct($document);
    }

    public function getEDIDocument(): EDIDocument
    {
        return $this->entity;
    }

    public function getDocumentId(): string
    {
        return $this->entity->getDocumentId();
    }

    public function getPartnerId(): string
    {
        return $this->entity->getPartnerId();
    }

    public function getDocumentType(): string
    {
        return $this->entity->getDocumentType();
    }

    public function isInbound(): bool
    {
        return $this->entity->isInbound();
    }
}

/**
 * EDI Document Generated Event
 */
class EDIDocumentGeneratedEvent extends EDIEvent
{
    public function __construct(EDIDocument $document)
    {
        parent::__construct($document);
    }

    public function getEDIDocument(): EDIDocument
    {
        return $this->entity;
    }

    public function getDocumentId(): string
    {
        return $this->entity->getDocumentId();
    }

    public function getPartnerId(): string
    {
        return $this->entity->getPartnerId();
    }

    public function getDocumentType(): string
    {
        return $this->entity->getDocumentType();
    }

    public function isOutbound(): bool
    {
        return $this->entity->isOutbound();
    }
}

/**
 * EDI Document Processed Event
 */
class EDIDocumentProcessedEvent extends EDIEvent
{
    private $relatedEntity;

    public function __construct(EDIDocument $document, $relatedEntity = null)
    {
        parent::__construct($document);
        $this->relatedEntity = $relatedEntity;
    }

    public function getEDIDocument(): EDIDocument
    {
        return $this->entity;
    }

    public function getRelatedEntity()
    {
        return $this->relatedEntity;
    }

    public function getDocumentId(): string
    {
        return $this->entity->getDocumentId();
    }

    public function getPartnerId(): string
    {
        return $this->entity->getPartnerId();
    }
}

/**
 * EDI Purchase Order Processed Event
 */
class EDIPurchaseOrderProcessedEvent extends EDIDocumentProcessedEvent
{
    public function __construct(EDIDocument $document, $purchaseOrder)
    {
        parent::__construct($document, $purchaseOrder);
    }

    public function getPurchaseOrder()
    {
        return $this->relatedEntity;
    }
}

/**
 * EDI Invoice Processed Event
 */
class EDIInvoiceProcessedEvent extends EDIDocumentProcessedEvent
{
    public function __construct(EDIDocument $document, $invoice)
    {
        parent::__construct($document, $invoice);
    }

    public function getInvoice()
    {
        return $this->relatedEntity;
    }
}

/**
 * EDI Document Error Event
 */
class EDIDocumentErrorEvent
{
    private EDIDocument $document;
    private string $errorMessage;
    private ?\Exception $exception;

    public function __construct(EDIDocument $document, string $errorMessage, ?\Exception $exception = null)
    {
        $this->document = $document;
        $this->errorMessage = $errorMessage;
        $this->exception = $exception;
    }

    public function getEDIDocument(): EDIDocument
    {
        return $this->document;
    }

    public function getErrorMessage(): string
    {
        return $this->errorMessage;
    }

    public function getException(): ?\Exception
    {
        return $this->exception;
    }

    public function getDocumentId(): string
    {
        return $this->document->getDocumentId();
    }

    public function getPartnerId(): string
    {
        return $this->document->getPartnerId();
    }
}

/**
 * EDI Batch Processed Event
 */
class EDIBatchProcessedEvent
{
    private array $documents;
    private int $processedCount;
    private int $errorCount;
    private string $batchId;

    public function __construct(array $documents, int $processedCount, int $errorCount, string $batchId)
    {
        $this->documents = $documents;
        $this->processedCount = $processedCount;
        $this->errorCount = $errorCount;
        $this->batchId = $batchId;
    }

    public function getDocuments(): array
    {
        return $this->documents;
    }

    public function getProcessedCount(): int
    {
        return $this->processedCount;
    }

    public function getErrorCount(): int
    {
        return $this->errorCount;
    }

    public function getBatchId(): string
    {
        return $this->batchId;
    }

    public function getTotalCount(): int
    {
        return count($this->documents);
    }

    public function getSuccessRate(): float
    {
        $total = $this->getTotalCount();
        return $total > 0 ? ($this->processedCount / $total) * 100 : 0;
    }
}

/**
 * EDI Partner Communication Event
 */
class EDIPartnerCommunicationEvent
{
    private TradingPartner $partner;
    private string $communicationType;
    private string $direction;
    private array $metadata;

    public function __construct(TradingPartner $partner, string $communicationType, string $direction, array $metadata = [])
    {
        $this->partner = $partner;
        $this->communicationType = $communicationType;
        $this->direction = $direction;
        $this->metadata = $metadata;
    }

    public function getTradingPartner(): TradingPartner
    {
        return $this->partner;
    }

    public function getCommunicationType(): string
    {
        return $this->communicationType;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function getPartnerId(): string
    {
        return $this->partner->getPartnerId();
    }

    public function isInbound(): bool
    {
        return $this->direction === 'INBOUND';
    }

    public function isOutbound(): bool
    {
        return $this->direction === 'OUTBOUND';
    }
}