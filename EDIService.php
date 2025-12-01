<?php
/**
 * FrontAccounting EDI (Electronic Data Interchange) Module
 *
 * Comprehensive EDI capabilities for automated B2B communications.
 *
 * @package FA\Modules\EDI
 * @version 1.0.0
 * @author FrontAccounting Team
 * @license GPL-3.0
 */

namespace FA\Modules\EDI;

use FA\Events\EventDispatcherInterface;
use FA\Database\DBALInterface;
use FA\Services\InventoryService;
use FA\Services\SalesService;
use FA\Services\PurchasingService;
use Psr\Log\LoggerInterface;

/**
 * EDI Service
 *
 * Handles EDI document processing, trading partner management, and B2B communications
 */
class EDIService
{
    private DBALInterface $db;
    private EventDispatcherInterface $events;
    private LoggerInterface $logger;
    private InventoryService $inventoryService;
    private SalesService $salesService;
    private PurchasingService $purchasingService;

    // EDI Standards
    public const STANDARD_X12 = 'X12';
    public const STANDARD_EDIFACT = 'EDIFACT';
    public const STANDARD_XML = 'XML';
    public const STANDARD_JSON = 'JSON';

    // EDI Document Types
    public const DOC_850 = '850'; // Purchase Order
    public const DOC_855 = '855'; // Purchase Order Acknowledgment
    public const DOC_856 = '856'; // Ship Notice/Manifest
    public const DOC_810 = '810'; // Invoice
    public const DOC_820 = '820'; // Payment Order/Remittance Advice
    public const DOC_846 = '846'; // Inventory Inquiry/Advice
    public const DOC_997 = '997'; // Functional Acknowledgment

    public function __construct(
        DBALInterface $db,
        EventDispatcherInterface $events,
        LoggerInterface $logger,
        InventoryService $inventoryService,
        SalesService $salesService,
        PurchasingService $purchasingService
    ) {
        $this->db = $db;
        $this->events = $events;
        $this->logger = $logger;
        $this->inventoryService = $inventoryService;
        $this->salesService = $salesService;
        $this->purchasingService = $purchasingService;
    }

    /**
     * Create a trading partner
     *
     * @param array $partnerData Trading partner configuration
     * @return TradingPartner The created trading partner
     * @throws EDIException
     */
    public function createTradingPartner(array $partnerData): TradingPartner
    {
        // Validate required fields
        $this->validateTradingPartnerData($partnerData);

        // Generate partner ID if not provided
        if (!isset($partnerData['partner_id'])) {
            $partnerData['partner_id'] = $this->generatePartnerId($partnerData['name']);
        }

        // Set defaults
        $partnerData['is_active'] = $partnerData['is_active'] ?? true;
        $partnerData['created_at'] = date('Y-m-d H:i:s');
        $partnerData['updated_at'] = date('Y-m-d H:i:s');

        try {
            $this->db->insert('edi_trading_partners', $partnerData);

            $partner = new TradingPartner($partnerData);

            $this->events->dispatch(new TradingPartnerCreatedEvent($partner));
            $this->logger->info('Trading partner created', ['partner_id' => $partner->getPartnerId()]);

            return $partner;

        } catch (\Exception $e) {
            $this->logger->error('Failed to create trading partner', [
                'error' => $e->getMessage(),
                'partner_data' => $partnerData
            ]);
            throw new EDIException('Failed to create trading partner: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Get trading partner by ID
     *
     * @param string $partnerId Trading partner ID
     * @return TradingPartner The trading partner
     * @throws TradingPartnerNotFoundException
     */
    public function getTradingPartner(string $partnerId): TradingPartner
    {
        $data = $this->db->fetchAssociative(
            'SELECT * FROM edi_trading_partners WHERE partner_id = ?',
            [$partnerId]
        );

        if (!$data) {
            throw new TradingPartnerNotFoundException($partnerId);
        }

        return new TradingPartner($data);
    }

    /**
     * Process incoming EDI document
     *
     * @param string $rawDocument Raw EDI document content
     * @param string $partnerId Trading partner ID
     * @param string $documentType EDI document type
     * @param string $standard EDI standard (X12, EDIFACT, etc.)
     * @return EDIDocument The processed EDI document
     * @throws EDIException
     */
    public function processIncomingDocument(
        string $rawDocument,
        string $partnerId,
        string $documentType,
        string $standard = self::STANDARD_X12
    ): EDIDocument {
        try {
            // Validate trading partner
            $partner = $this->getTradingPartner($partnerId);

            if (!$partner->isActive()) {
                throw new EDIException("Trading partner {$partnerId} is not active");
            }

            // Parse the EDI document
            $parsedData = $this->parseEDIDocument($rawDocument, $standard);

            // Validate document structure
            $this->validateEDIDocument($parsedData, $documentType);

            // Create EDI document record
            $documentId = $this->generateDocumentId();
            $documentData = [
                'document_id' => $documentId,
                'partner_id' => $partnerId,
                'document_type' => $documentType,
                'direction' => 'INBOUND',
                'standard' => $standard,
                'raw_content' => $rawDocument,
                'parsed_data' => json_encode($parsedData),
                'status' => 'RECEIVED',
                'received_at' => date('Y-m-d H:i:s'),
                'processed_at' => null,
                'error_message' => null
            ];

            $this->db->insert('edi_documents', $documentData);

            $document = new EDIDocument($documentData);

            // Process document based on type
            $this->processDocumentByType($document, $parsedData);

            $this->events->dispatch(new EDIDocumentReceivedEvent($document));
            $this->logger->info('EDI document processed', [
                'document_id' => $documentId,
                'partner_id' => $partnerId,
                'type' => $documentType
            ]);

            return $document;

        } catch (\Exception $e) {
            $this->logger->error('Failed to process EDI document', [
                'error' => $e->getMessage(),
                'partner_id' => $partnerId,
                'document_type' => $documentType
            ]);
            throw new EDIException('Failed to process EDI document: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Generate outbound EDI document
     *
     * @param string $partnerId Trading partner ID
     * @param string $documentType EDI document type
     * @param array $documentData Document data to include
     * @param string $standard EDI standard
     * @return EDIDocument The generated EDI document
     * @throws EDIException
     */
    public function generateOutboundDocument(
        string $partnerId,
        string $documentType,
        array $documentData,
        string $standard = self::STANDARD_X12
    ): EDIDocument {
        try {
            // Validate trading partner
            $partner = $this->getTradingPartner($partnerId);

            if (!$partner->isActive()) {
                throw new EDIException("Trading partner {$partnerId} is not active");
            }

            // Generate EDI content
            $ediContent = $this->generateEDIContent($documentType, $documentData, $standard, $partner);

            // Create EDI document record
            $documentId = $this->generateDocumentId();
            $documentRecord = [
                'document_id' => $documentId,
                'partner_id' => $partnerId,
                'document_type' => $documentType,
                'direction' => 'OUTBOUND',
                'standard' => $standard,
                'raw_content' => $ediContent,
                'parsed_data' => json_encode($documentData),
                'status' => 'GENERATED',
                'received_at' => null,
                'processed_at' => date('Y-m-d H:i:s'),
                'error_message' => null
            ];

            $this->db->insert('edi_documents', $documentRecord);

            $document = new EDIDocument($documentRecord);

            $this->events->dispatch(new EDIDocumentGeneratedEvent($document));
            $this->logger->info('EDI document generated', [
                'document_id' => $documentId,
                'partner_id' => $partnerId,
                'type' => $documentType
            ]);

            return $document;

        } catch (\Exception $e) {
            $this->logger->error('Failed to generate EDI document', [
                'error' => $e->getMessage(),
                'partner_id' => $partnerId,
                'document_type' => $documentType
            ]);
            throw new EDIException('Failed to generate EDI document: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Process EDI 850 (Purchase Order)
     *
     * @param EDIDocument $document The EDI document
     * @param array $parsedData Parsed document data
     * @throws EDIException
     */
    public function processPurchaseOrder(EDIDocument $document, array $parsedData): void
    {
        try {
            // Extract PO data
            $poData = [
                'supplier_id' => $document->getPartnerId(),
                'order_date' => $parsedData['date'] ?? date('Y-m-d'),
                'reference' => $parsedData['po_number'] ?? '',
                'comments' => 'EDI Order',
                'items' => []
            ];

            // Process line items
            foreach ($parsedData['items'] ?? [] as $item) {
                $poData['items'][] = [
                    'stock_id' => $item['item_number'] ?? '',
                    'description' => $item['description'] ?? '',
                    'quantity' => (float)($item['quantity'] ?? 0),
                    'price' => (float)($item['unit_price'] ?? 0),
                    'discount' => 0,
                    'uom' => $item['uom'] ?? 'each'
                ];
            }

            // Create purchase order through purchasing service
            $po = $this->purchasingService->createPurchaseOrder($poData);

            // Update EDI document status
            $this->updateDocumentStatus($document->getDocumentId(), 'PROCESSED', 'PO created: ' . $po->getOrderNo());

            $this->events->dispatch(new EDIPurchaseOrderProcessedEvent($document, $po));

        } catch (\Exception $e) {
            $this->updateDocumentStatus($document->getDocumentId(), 'ERROR', $e->getMessage());
            throw $e;
        }
    }

    /**
     * Process EDI 810 (Invoice)
     *
     * @param EDIDocument $document The EDI document
     * @param array $parsedData Parsed document data
     * @throws EDIException
     */
    public function processInvoice(EDIDocument $document, array $parsedData): void
    {
        try {
            // Extract invoice data
            $invoiceData = [
                'customer_id' => $document->getPartnerId(),
                'invoice_date' => $parsedData['date'] ?? date('Y-m-d'),
                'reference' => $parsedData['invoice_number'] ?? '',
                'items' => []
            ];

            // Process line items
            foreach ($parsedData['items'] ?? [] as $item) {
                $invoiceData['items'][] = [
                    'stock_id' => $item['item_number'] ?? '',
                    'description' => $item['description'] ?? '',
                    'quantity' => (float)($item['quantity'] ?? 0),
                    'price' => (float)($item['unit_price'] ?? 0),
                    'discount' => 0
                ];
            }

            // Create sales invoice through sales service
            $invoice = $this->salesService->createSalesInvoice($invoiceData);

            // Update EDI document status
            $this->updateDocumentStatus($document->getDocumentId(), 'PROCESSED', 'Invoice created: ' . $invoice->getInvoiceNo());

            $this->events->dispatch(new EDIInvoiceProcessedEvent($document, $invoice));

        } catch (\Exception $e) {
            $this->updateDocumentStatus($document->getDocumentId(), 'ERROR', $e->getMessage());
            throw $e;
        }
    }

    /**
     * Generate EDI 997 (Functional Acknowledgment)
     *
     * @param EDIDocument $originalDocument The original document to acknowledge
     * @return EDIDocument The acknowledgment document
     * @throws EDIException
     */
    public function generateAcknowledgment(EDIDocument $originalDocument): EDIDocument
    {
        $ackData = [
            'original_document_id' => $originalDocument->getDocumentId(),
            'acknowledgment_code' => 'A', // Accepted
            'acknowledgment_date' => date('Y-m-d H:i:s')
        ];

        return $this->generateOutboundDocument(
            $originalDocument->getPartnerId(),
            self::DOC_997,
            $ackData,
            $originalDocument->getStandard()
        );
    }

    /**
     * Get EDI documents with filtering
     *
     * @param array $filters Filter criteria
     * @return EDIDocument[] Array of EDI documents
     */
    public function getEDIDocuments(array $filters = []): array
    {
        $query = 'SELECT * FROM edi_documents WHERE 1=1';
        $params = [];

        if (isset($filters['partner_id'])) {
            $query .= ' AND partner_id = ?';
            $params[] = $filters['partner_id'];
        }

        if (isset($filters['document_type'])) {
            $query .= ' AND document_type = ?';
            $params[] = $filters['document_type'];
        }

        if (isset($filters['status'])) {
            $query .= ' AND status = ?';
            $params[] = $filters['status'];
        }

        if (isset($filters['direction'])) {
            $query .= ' AND direction = ?';
            $params[] = $filters['direction'];
        }

        if (isset($filters['from_date'])) {
            $query .= ' AND received_at >= ?';
            $params[] = $filters['from_date'];
        }

        if (isset($filters['to_date'])) {
            $query .= ' AND received_at <= ?';
            $params[] = $filters['to_date'];
        }

        $query .= ' ORDER BY received_at DESC';

        $rows = $this->db->fetchAllAssociative($query, $params);

        return array_map(fn($row) => new EDIDocument($row), $rows);
    }

    /**
     * Get EDI processing statistics
     *
     * @param array $filters Filter criteria
     * @return array Statistics data
     */
    public function getEDIStatistics(array $filters = []): array
    {
        $whereClause = '';
        $params = [];

        if (isset($filters['partner_id'])) {
            $whereClause .= ' AND partner_id = ?';
            $params[] = $filters['partner_id'];
        }

        if (isset($filters['from_date'])) {
            $whereClause .= ' AND received_at >= ?';
            $params[] = $filters['from_date'];
        }

        if (isset($filters['to_date'])) {
            $whereClause .= ' AND received_at <= ?';
            $params[] = $filters['to_date'];
        }

        $stats = $this->db->fetchAssociative("
            SELECT
                COUNT(*) as total_documents,
                SUM(CASE WHEN status = 'PROCESSED' THEN 1 ELSE 0 END) as processed,
                SUM(CASE WHEN status = 'ERROR' THEN 1 ELSE 0 END) as errors,
                SUM(CASE WHEN direction = 'INBOUND' THEN 1 ELSE 0 END) as inbound,
                SUM(CASE WHEN direction = 'OUTBOUND' THEN 1 ELSE 0 END) as outbound
            FROM edi_documents
            WHERE 1=1 {$whereClause}
        ", $params);

        return [
            'total_documents' => (int)($stats['total_documents'] ?? 0),
            'processed' => (int)($stats['processed'] ?? 0),
            'errors' => (int)($stats['errors'] ?? 0),
            'inbound' => (int)($stats['inbound'] ?? 0),
            'outbound' => (int)($stats['outbound'] ?? 0),
            'success_rate' => $stats['total_documents'] > 0
                ? round(($stats['processed'] / $stats['total_documents']) * 100, 2)
                : 0
        ];
    }

    /**
     * Validate trading partner data
     *
     * @param array $data Trading partner data
     * @throws EDIException
     */
    private function validateTradingPartnerData(array $data): void
    {
        $required = ['name', 'edi_standard'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new EDIException("Required field '{$field}' is missing");
            }
        }

        $validStandards = [self::STANDARD_X12, self::STANDARD_EDIFACT, self::STANDARD_XML, self::STANDARD_JSON];
        if (!in_array($data['edi_standard'], $validStandards)) {
            throw new EDIException('Invalid EDI standard: ' . $data['edi_standard']);
        }
    }

    /**
     * Generate unique partner ID
     *
     * @param string $name Partner name
     * @return string Generated partner ID
     */
    private function generatePartnerId(string $name): string
    {
        $base = preg_replace('/[^A-Za-z0-9]/', '', $name);
        $base = strtoupper(substr($base, 0, 8));

        $counter = 1;
        $partnerId = $base;

        while ($this->db->fetchOne('SELECT COUNT(*) FROM edi_trading_partners WHERE partner_id = ?', [$partnerId]) > 0) {
            $partnerId = $base . $counter;
            $counter++;
        }

        return $partnerId;
    }

    /**
     * Generate unique document ID
     *
     * @return string Generated document ID
     */
    private function generateDocumentId(): string
    {
        return 'EDI' . date('YmdHis') . rand(100, 999);
    }

    /**
     * Parse EDI document content
     *
     * @param string $content Raw EDI content
     * @param string $standard EDI standard
     * @return array Parsed document data
     * @throws EDIException
     */
    private function parseEDIDocument(string $content, string $standard): array
    {
        switch ($standard) {
            case self::STANDARD_X12:
                return $this->parseX12Document($content);
            case self::STANDARD_EDIFACT:
                return $this->parseEDIFACTDocument($content);
            case self::STANDARD_XML:
                return $this->parseXMLDocument($content);
            case self::STANDARD_JSON:
                return json_decode($content, true) ?? [];
            default:
                throw new EDIException("Unsupported EDI standard: {$standard}");
        }
    }

    /**
     * Parse X12 EDI document
     *
     * @param string $content X12 content
     * @return array Parsed data
     */
    private function parseX12Document(string $content): array
    {
        // Basic X12 parsing - in production, use a proper EDI parser
        $segments = explode('~', trim($content));
        $parsed = [];

        foreach ($segments as $segment) {
            if (empty($segment)) continue;

            $elements = explode('*', $segment);
            $segmentId = array_shift($elements);

            switch ($segmentId) {
                case 'ISA':
                    $parsed['interchange'] = [
                        'sender_id' => $elements[5] ?? '',
                        'receiver_id' => $elements[7] ?? '',
                        'date' => $elements[9] ?? '',
                        'time' => $elements[10] ?? ''
                    ];
                    break;
                case 'GS':
                    $parsed['functional_group'] = [
                        'sender_code' => $elements[1] ?? '',
                        'receiver_code' => $elements[2] ?? '',
                        'date' => $elements[4] ?? ''
                    ];
                    break;
                case 'ST':
                    $parsed['transaction_type'] = $elements[0] ?? '';
                    $parsed['transaction_id'] = $elements[1] ?? '';
                    break;
                case 'BEG':
                    $parsed['po_number'] = $elements[2] ?? '';
                    $parsed['date'] = $elements[4] ?? '';
                    break;
                case 'PO1':
                    $parsed['items'][] = [
                        'line_number' => $elements[0] ?? '',
                        'quantity' => $elements[1] ?? '',
                        'uom' => $elements[2] ?? '',
                        'unit_price' => $elements[3] ?? '',
                        'item_number' => $elements[6] ?? '',
                        'description' => $elements[7] ?? ''
                    ];
                    break;
            }
        }

        return $parsed;
    }

    /**
     * Parse EDIFACT document (placeholder)
     *
     * @param string $content EDIFACT content
     * @return array Parsed data
     */
    private function parseEDIFACTDocument(string $content): array
    {
        // EDIFACT parsing implementation would go here
        return ['raw_content' => $content, 'parsed' => false];
    }

    /**
     * Parse XML document
     *
     * @param string $content XML content
     * @return array Parsed data
     */
    private function parseXMLDocument(string $content): array
    {
        $xml = simplexml_load_string($content);
        return json_decode(json_encode($xml), true);
    }

    /**
     * Validate EDI document structure
     *
     * @param array $data Parsed document data
     * @param string $documentType Expected document type
     * @throws EDIException
     */
    private function validateEDIDocument(array $data, string $documentType): void
    {
        // Basic validation - expand based on document type requirements
        if (empty($data)) {
            throw new EDIException('Empty or invalid EDI document');
        }
    }

    /**
     * Process document by type
     *
     * @param EDIDocument $document The EDI document
     * @param array $parsedData Parsed document data
     */
    private function processDocumentByType(EDIDocument $document, array $parsedData): void
    {
        switch ($document->getDocumentType()) {
            case self::DOC_850:
                $this->processPurchaseOrder($document, $parsedData);
                break;
            case self::DOC_810:
                $this->processInvoice($document, $parsedData);
                break;
            default:
                // For other document types, just mark as received
                $this->updateDocumentStatus($document->getDocumentId(), 'RECEIVED');
                break;
        }
    }

    /**
     * Generate EDI content
     *
     * @param string $documentType Document type
     * @param array $data Document data
     * @param string $standard EDI standard
     * @param TradingPartner $partner Trading partner
     * @return string Generated EDI content
     */
    private function generateEDIContent(string $documentType, array $data, string $standard, TradingPartner $partner): string
    {
        switch ($standard) {
            case self::STANDARD_X12:
                return $this->generateX12Content($documentType, $data, $partner);
            case self::STANDARD_XML:
                return $this->generateXMLContent($documentType, $data);
            case self::STANDARD_JSON:
                return json_encode($data);
            default:
                throw new EDIException("Unsupported EDI standard for generation: {$standard}");
        }
    }

    /**
     * Generate X12 EDI content
     *
     * @param string $documentType Document type
     * @param array $data Document data
     * @param TradingPartner $partner Trading partner
     * @return string X12 content
     */
    private function generateX12Content(string $documentType, array $data, TradingPartner $partner): string
    {
        $segments = [];

        // ISA Interchange Control Header
        $segments[] = sprintf(
            'ISA*00*          *00*          *ZZ*%s*ZZ*%s*%s*%s*U*00401*%s*0*P*>~',
            str_pad($partner->getSenderId(), 15),
            str_pad($partner->getReceiverId(), 15),
            date('ymd'),
            date('Hi'),
            rand(100000000, 999999999)
        );

        // GS Functional Group Header
        $segments[] = sprintf(
            'GS*PO*%s*%s*%s*%s*%s*X*004010~',
            $partner->getSenderId(),
            $partner->getReceiverId(),
            date('Ymd'),
            date('Hi'),
            rand(100000000, 999999999)
        );

        // ST Transaction Set Header
        $segments[] = "ST*{$documentType}*0001~";

        // Document-specific segments
        switch ($documentType) {
            case self::DOC_997:
                $segments[] = 'AK1*PO*0001~';
                $segments[] = 'AK9*A*1*1*1~';
                break;
        }

        // SE Transaction Set Trailer
        $segments[] = 'SE*' . (count($segments) - 2) . '*0001~';

        // GE Functional Group Trailer
        $segments[] = 'GE*1*' . rand(100000000, 999999999) . '~';

        // IEA Interchange Control Trailer
        $segments[] = 'IEA*1*' . rand(100000000, 999999999) . '~';

        return implode('', $segments);
    }

    /**
     * Generate XML content
     *
     * @param string $documentType Document type
     * @param array $data Document data
     * @return string XML content
     */
    private function generateXMLContent(string $documentType, array $data): string
    {
        $xml = new \SimpleXMLElement('<edi-document/>');
        $xml->addAttribute('type', $documentType);
        $xml->addAttribute('version', '1.0');

        $this->arrayToXml($data, $xml);

        return $xml->asXML();
    }

    /**
     * Convert array to XML
     *
     * @param array $data Array data
     * @param \SimpleXMLElement $xml XML element
     */
    private function arrayToXml(array $data, \SimpleXMLElement $xml): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $child = $xml->addChild($key);
                $this->arrayToXml($value, $child);
            } else {
                $xml->addChild($key, htmlspecialchars((string)$value));
            }
        }
    }

    /**
     * Update document status
     *
     * @param string $documentId Document ID
     * @param string $status New status
     * @param string|null $errorMessage Error message if applicable
     */
    private function updateDocumentStatus(string $documentId, string $status, ?string $errorMessage = null): void
    {
        $updateData = [
            'status' => $status,
            'error_message' => $errorMessage,
            'processed_at' => date('Y-m-d H:i:s')
        ];

        $this->db->update('edi_documents', $updateData, ['document_id' => $documentId]);
    }
}