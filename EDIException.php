<?php
/**
 * FrontAccounting EDI Module Exceptions
 *
 * Custom exception classes for EDI functionality.
 *
 * @package FA\Modules\EDI
 * @version 1.0.0
 * @author FrontAccounting Team
 * @license GPL-3.0
 */

namespace FA\Modules\EDI;

/**
 * Base EDI Exception
 */
class EDIException extends \Exception
{
    protected $context;

    public function __construct(string $message, array $context = [], int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->context = $context;
    }

    public function getContext(): array
    {
        return $this->context;
    }
}

/**
 * Trading Partner Not Found Exception
 */
class TradingPartnerNotFoundException extends EDIException
{
    public function __construct(string $partnerId, array $context = [])
    {
        $message = "Trading partner with ID '{$partnerId}' not found.";
        parent::__construct($message, array_merge($context, ['partner_id' => $partnerId]));
    }
}

/**
 * EDI Document Not Found Exception
 */
class EDIDocumentNotFoundException extends EDIException
{
    public function __construct(string $documentId, array $context = [])
    {
        $message = "EDI document with ID '{$documentId}' not found.";
        parent::__construct($message, array_merge($context, ['document_id' => $documentId]));
    }
}

/**
 * Invalid EDI Standard Exception
 */
class InvalidEDIStandardException extends EDIException
{
    public function __construct(string $standard, array $validStandards = [], array $context = [])
    {
        $validStandardsStr = implode(', ', $validStandards);
        $message = "Invalid EDI standard '{$standard}'. Valid standards are: {$validStandardsStr}";
        parent::__construct($message, array_merge($context, [
            'standard' => $standard,
            'valid_standards' => $validStandards
        ]));
    }
}

/**
 * Invalid EDI Document Type Exception
 */
class InvalidEDIDocumentTypeException extends EDIException
{
    public function __construct(string $documentType, array $validTypes = [], array $context = [])
    {
        $validTypesStr = implode(', ', $validTypes);
        $message = "Invalid EDI document type '{$documentType}'. Valid types are: {$validTypesStr}";
        parent::__construct($message, array_merge($context, [
            'document_type' => $documentType,
            'valid_types' => $validTypes
        ]));
    }
}

/**
 * EDI Parsing Exception
 */
class EDIParseException extends EDIException
{
    public function __construct(string $message, string $rawContent = '', array $context = [])
    {
        $truncatedContent = strlen($rawContent) > 100 ? substr($rawContent, 0, 100) . '...' : $rawContent;
        parent::__construct($message, array_merge($context, ['raw_content' => $truncatedContent]));
    }
}

/**
 * EDI Validation Exception
 */
class EDIValidationException extends EDIException
{
    public function __construct(string $message, array $validationErrors = [], array $context = [])
    {
        parent::__construct($message, array_merge($context, ['validation_errors' => $validationErrors]));
    }

    public function getValidationErrors(): array
    {
        return $this->context['validation_errors'] ?? [];
    }
}

/**
 * EDI Processing Exception
 */
class EDIProcessingException extends EDIException
{
    public function __construct(string $message, string $documentId = '', array $context = [])
    {
        parent::__construct($message, array_merge($context, ['document_id' => $documentId]));
    }
}

/**
 * EDI Communication Exception
 */
class EDICommunicationException extends EDIException
{
    public function __construct(string $message, string $partnerId = '', array $context = [])
    {
        parent::__construct($message, array_merge($context, ['partner_id' => $partnerId]));
    }
}

/**
 * EDI Configuration Exception
 */
class EDIConfigurationException extends EDIException
{
    public function __construct(string $message, array $context = [])
    {
        parent::__construct($message, $context);
    }
}

/**
 * EDI Duplicate Document Exception
 */
class EDIDuplicateDocumentException extends EDIException
{
    public function __construct(string $documentId, string $partnerId, array $context = [])
    {
        $message = "Duplicate EDI document '{$documentId}' received from partner '{$partnerId}'.";
        parent::__construct($message, array_merge($context, [
            'document_id' => $documentId,
            'partner_id' => $partnerId
        ]));
    }
}

/**
 * EDI Partner Inactive Exception
 */
class EDIPartnerInactiveException extends EDIException
{
    public function __construct(string $partnerId, array $context = [])
    {
        $message = "Trading partner '{$partnerId}' is inactive and cannot process EDI documents.";
        parent::__construct($message, array_merge($context, ['partner_id' => $partnerId]));
    }
}

/**
 * EDI Batch Processing Exception
 */
class EDIBatchProcessingException extends EDIException
{
    private array $batchErrors;

    public function __construct(string $message, array $batchErrors = [], array $context = [])
    {
        parent::__construct($message, array_merge($context, ['batch_errors' => $batchErrors]));
        $this->batchErrors = $batchErrors;
    }

    public function getBatchErrors(): array
    {
        return $this->batchErrors;
    }

    public function getErrorCount(): int
    {
        return count($this->batchErrors);
    }
}