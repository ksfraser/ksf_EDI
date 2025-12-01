<?php
/**
 * EDI Module Tests
 *
 * Basic tests for EDI module functionality.
 *
 * @package FA\Modules\EDI
 * @version 1.0.0
 */

namespace FA\Modules\EDI;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * EDIService Test
 */
class EDIServiceTest extends TestCase
{
    /** @var MockObject */
    private $dbal;

    /** @var MockObject */
    private $eventDispatcher;

    /** @var MockObject */
    private $logger;

    /** @var MockObject */
    private $inventoryService;

    /** @var MockObject */
    private $salesService;

    /** @var MockObject */
    private $purchasingService;

    /** @var EDIService */
    private $ediService;

    protected function setUp(): void
    {
        $this->dbal = $this->createMock(\Doctrine\DBAL\Connection::class);
        $this->eventDispatcher = $this->createMock(\Psr\EventDispatcher\EventDispatcherInterface::class);
        $this->logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $this->inventoryService = $this->createMock(\FA\Services\InventoryService::class);
        $this->salesService = $this->createMock(\FA\Services\SalesService::class);
        $this->purchasingService = $this->createMock(\FA\Services\PurchasingService::class);

        $this->ediService = new EDIService(
            $this->dbal,
            $this->eventDispatcher,
            $this->logger,
            $this->inventoryService,
            $this->salesService,
            $this->purchasingService
        );
    }

    public function testCreateTradingPartner()
    {
        $partnerData = [
            'name' => 'Test Partner',
            'edi_standard' => EDIService::STANDARD_X12,
            'sender_id' => 'TEST001',
            'receiver_id' => 'OURCO',
            'contact_email' => 'edi@test.com'
        ];

        $this->dbal->expects($this->once())
            ->method('insert')
            ->with('edi_trading_partners', $this->callback(function($data) {
                return isset($data['partner_id']) && isset($data['created_at']);
            }))
            ->willReturn(1);

        $this->eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TradingPartnerCreatedEvent::class));

        $partner = $this->ediService->createTradingPartner($partnerData);

        $this->assertInstanceOf(TradingPartner::class, $partner);
        $this->assertEquals('Test Partner', $partner->getName());
        $this->assertEquals(EDIService::STANDARD_X12, $partner->getEdiStandard());
        $this->assertTrue($partner->isActive());
    }

    public function testGetTradingPartner()
    {
        $partnerData = [
            'partner_id' => 'TEST001',
            'name' => 'Test Partner',
            'edi_standard' => EDIService::STANDARD_X12,
            'sender_id' => 'TEST001',
            'receiver_id' => 'OURCO',
            'contact_email' => 'edi@test.com',
            'is_active' => true,
            'created_at' => '2025-01-01 00:00:00',
            'updated_at' => '2025-01-01 00:00:00'
        ];

        $this->dbal->expects($this->once())
            ->method('fetchAssociative')
            ->with('SELECT * FROM edi_trading_partners WHERE partner_id = ?', ['TEST001'])
            ->willReturn($partnerData);

        $partner = $this->ediService->getTradingPartner('TEST001');

        $this->assertInstanceOf(TradingPartner::class, $partner);
        $this->assertEquals('TEST001', $partner->getPartnerId());
        $this->assertEquals('Test Partner', $partner->getName());
    }

    public function testTradingPartnerNotFound()
    {
        $this->expectException(TradingPartnerNotFoundException::class);

        $this->dbal->expects($this->once())
            ->method('fetchAssociative')
            ->willReturn(false);

        $this->ediService->getTradingPartner('INVALID');
    }

    public function testProcessIncomingDocument()
    {
        $rawContent = 'ISA*00*...'; // Simplified EDI content
        $partnerId = 'TEST001';
        $documentType = EDIService::DOC_850;

        $partnerData = [
            'partner_id' => $partnerId,
            'name' => 'Test Partner',
            'edi_standard' => EDIService::STANDARD_X12,
            'is_active' => true
        ];

        $this->dbal->expects($this->exactly(2))
            ->method('fetchAssociative')
            ->willReturnOnConsecutiveCalls($partnerData, null);

        $this->dbal->expects($this->once())
            ->method('insert')
            ->with('edi_documents', $this->callback(function($data) {
                return isset($data['document_id']) && $data['status'] === 'RECEIVED';
            }))
            ->willReturn(1);

        $this->eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(EDIDocumentReceivedEvent::class));

        $document = $this->ediService->processIncomingDocument(
            $rawContent,
            $partnerId,
            $documentType,
            EDIService::STANDARD_X12
        );

        $this->assertInstanceOf(EDIDocument::class, $document);
        $this->assertEquals($partnerId, $document->getPartnerId());
        $this->assertEquals($documentType, $document->getDocumentType());
        $this->assertTrue($document->isInbound());
    }

    public function testGenerateOutboundDocument()
    {
        $partnerId = 'TEST001';
        $documentType = EDIService::DOC_810;
        $documentData = ['test' => 'data'];

        $partnerData = [
            'partner_id' => $partnerId,
            'name' => 'Test Partner',
            'edi_standard' => EDIService::STANDARD_X12,
            'is_active' => true
        ];

        $this->dbal->expects($this->once())
            ->method('fetchAssociative')
            ->with('SELECT * FROM edi_trading_partners WHERE partner_id = ?', [$partnerId])
            ->willReturn($partnerData);

        $this->dbal->expects($this->once())
            ->method('insert')
            ->with('edi_documents', $this->callback(function($data) {
                return $data['direction'] === 'OUTBOUND' && $data['status'] === 'GENERATED';
            }))
            ->willReturn(1);

        $this->eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(EDIDocumentGeneratedEvent::class));

        $document = $this->ediService->generateOutboundDocument(
            $partnerId,
            $documentType,
            $documentData,
            EDIService::STANDARD_X12
        );

        $this->assertInstanceOf(EDIDocument::class, $document);
        $this->assertEquals($partnerId, $document->getPartnerId());
        $this->assertEquals($documentType, $document->getDocumentType());
        $this->assertTrue($document->isOutbound());
    }

    public function testGetEDIStatistics()
    {
        $statsData = [
            'total_documents' => 100,
            'processed' => 95,
            'errors' => 5,
            'inbound' => 60,
            'outbound' => 40
        ];

        $this->dbal->expects($this->once())
            ->method('fetchAssociative')
            ->willReturn($statsData);

        $stats = $this->ediService->getEDIStatistics();

        $this->assertIsArray($stats);
        $this->assertEquals(100, $stats['total_documents']);
        $this->assertEquals(95, $stats['processed']);
        $this->assertEquals(5, $stats['errors']);
        $this->assertEquals(95.0, $stats['success_rate']);
    }
}

/**
 * TradingPartner Entity Test
 */
class TradingPartnerTest extends TestCase
{
    public function testTradingPartnerCreation()
    {
        $data = [
            'partner_id' => 'TEST001',
            'name' => 'Test Partner Inc.',
            'edi_standard' => EDIService::STANDARD_X12,
            'sender_id' => 'TEST001',
            'receiver_id' => 'OURCO',
            'contact_email' => 'edi@test.com',
            'contact_phone' => '+1-555-0123',
            'address' => '123 Test St',
            'is_active' => true,
            'notes' => 'Test partner',
            'created_at' => '2025-01-01 00:00:00',
            'updated_at' => '2025-01-01 00:00:00'
        ];

        $partner = new TradingPartner($data);

        $this->assertEquals('TEST001', $partner->getPartnerId());
        $this->assertEquals('Test Partner Inc.', $partner->getName());
        $this->assertEquals(EDIService::STANDARD_X12, $partner->getEdiStandard());
        $this->assertEquals('TEST001', $partner->getSenderId());
        $this->assertEquals('OURCO', $partner->getReceiverId());
        $this->assertEquals('edi@test.com', $partner->getContactEmail());
        $this->assertTrue($partner->isActive());
    }

    public function testTradingPartnerToArray()
    {
        $data = [
            'partner_id' => 'TEST001',
            'name' => 'Test Partner',
            'edi_standard' => EDIService::STANDARD_X12,
            'is_active' => true,
            'created_at' => '2025-01-01 00:00:00',
            'updated_at' => '2025-01-01 00:00:00'
        ];

        $partner = new TradingPartner($data);
        $array = $partner->toArray();

        $this->assertIsArray($array);
        $this->assertEquals('TEST001', $array['partner_id']);
        $this->assertEquals('Test Partner', $array['name']);
        $this->assertTrue($array['is_active']);
    }
}

/**
 * EDIDocument Entity Test
 */
class EDIDocumentTest extends TestCase
{
    public function testEDIDocumentCreation()
    {
        $data = [
            'document_id' => 'EDI20250101001',
            'partner_id' => 'TEST001',
            'document_type' => EDIService::DOC_850,
            'direction' => 'INBOUND',
            'standard' => EDIService::STANDARD_X12,
            'raw_content' => 'ISA*00*...',
            'parsed_data' => '{"test": "data"}',
            'status' => 'PROCESSED',
            'received_at' => '2025-01-01 10:00:00',
            'processed_at' => '2025-01-01 10:05:00',
            'error_message' => null
        ];

        $document = new EDIDocument($data);

        $this->assertEquals('EDI20250101001', $document->getDocumentId());
        $this->assertEquals('TEST001', $document->getPartnerId());
        $this->assertEquals(EDIService::DOC_850, $document->getDocumentType());
        $this->assertEquals('INBOUND', $document->getDirection());
        $this->assertEquals(EDIService::STANDARD_X12, $document->getStandard());
        $this->assertEquals('PROCESSED', $document->getStatus());
        $this->assertTrue($document->isInbound());
        $this->assertTrue($document->isProcessed());
        $this->assertFalse($document->hasError());
    }

    public function testEDIDocumentToArray()
    {
        $data = [
            'document_id' => 'EDI20250101001',
            'partner_id' => 'TEST001',
            'document_type' => EDIService::DOC_850,
            'direction' => 'INBOUND',
            'standard' => EDIService::STANDARD_X12,
            'raw_content' => 'test content',
            'status' => 'RECEIVED',
            'received_at' => '2025-01-01 10:00:00',
            'processed_at' => null,
            'error_message' => null
        ];

        $document = new EDIDocument($data);
        $array = $document->toArray();

        $this->assertIsArray($array);
        $this->assertEquals('EDI20250101001', $array['document_id']);
        $this->assertEquals('TEST001', $array['partner_id']);
        $this->assertEquals('RECEIVED', $array['status']);
    }
}