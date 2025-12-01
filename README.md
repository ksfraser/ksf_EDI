# EDI (Electronic Data Interchange) Module for FrontAccounting

Comprehensive electronic data interchange capabilities for automated B2B communications and seamless integration with trading partners.

## Features

- **Multiple EDI Standards**: Support for ANSI X12, EDIFACT, XML, and JSON formats
- **Trading Partner Management**: Configure and manage EDI trading partners with flexible settings
- **Automated Document Processing**: Automatic processing of purchase orders, invoices, acknowledgments, and shipments
- **Comprehensive Document Types**: Support for 850 (PO), 855 (PO Ack), 856 (ASN), 810 (Invoice), 820 (Payment), 846 (Inventory), 997 (FA)
- **Real-time Processing**: Event-driven architecture for immediate document processing
- **Error Handling & Recovery**: Robust error detection, logging, and recovery mechanisms
- **Audit Trail**: Complete audit trail of all EDI transactions and communications
- **Batch Processing**: Efficient batch processing for high-volume EDI operations
- **Communication Protocols**: Support for AS2, FTP, SFTP, and API-based communications
- **Security**: Encrypted communications and secure document storage

## Architecture

### Core Components

- **EDIService.php**: Main EDI processing service with comprehensive business logic
- **Entities.php**: Entity classes (TradingPartner, EDIDocument)
- **Events.php**: PSR-14 compatible event classes for extensibility
- **EDIException.php**: Custom exception hierarchy for error handling

### Key Services

```php
// EDI Service initialization
$ediService = new EDIService($db, $events, $logger, $inventory, $sales, $purchasing);

// Trading partner management
$partner = $ediService->createTradingPartner([
    'name' => 'ABC Manufacturing',
    'edi_standard' => EDIService::STANDARD_X12,
    'sender_id' => 'ABCMFG',
    'receiver_id' => 'OURCO',
    'contact_email' => 'edi@abcmfg.com'
]);

// Document processing
$document = $ediService->processIncomingDocument(
    $rawEdiContent,
    'ABCMFG',
    EDIService::DOC_850,
    EDIService::STANDARD_X12
);
```

## Requirements

- FrontAccounting 2.4+
- PHP 8.0+
- PSR-14 Event Dispatcher
- Doctrine DBAL
- PSR-3 Logger
- OpenSSL for encryption (recommended)

## Installation

1. Ensure the module directory is in `modules/EDI/`
2. The module will auto-register through FA's module system
3. Required database tables are created automatically during first use

## Database Schema

### edi_trading_partners
```sql
CREATE TABLE edi_trading_partners (
    partner_id VARCHAR(20) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    edi_standard ENUM('X12', 'EDIFACT', 'XML', 'JSON') NOT NULL,
    sender_id VARCHAR(50),
    receiver_id VARCHAR(50),
    contact_email VARCHAR(100),
    contact_phone VARCHAR(20),
    address TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

### edi_documents
```sql
CREATE TABLE edi_documents (
    document_id VARCHAR(30) PRIMARY KEY,
    partner_id VARCHAR(20) NOT NULL,
    document_type VARCHAR(10) NOT NULL,
    direction ENUM('INBOUND', 'OUTBOUND') NOT NULL,
    standard ENUM('X12', 'EDIFACT', 'XML', 'JSON') NOT NULL,
    raw_content LONGTEXT NOT NULL,
    parsed_data JSON,
    status ENUM('RECEIVED', 'PROCESSING', 'PROCESSED', 'ERROR') DEFAULT 'RECEIVED',
    received_at TIMESTAMP NULL,
    processed_at TIMESTAMP NULL,
    error_message TEXT,
    FOREIGN KEY (partner_id) REFERENCES edi_trading_partners(partner_id)
);
```

## Usage Examples

### Setting Up Trading Partners

```php
use FA\Modules\EDI\EDIService;

$ediService = new EDIService($db, $events, $logger, $inventory, $sales, $purchasing);

// Create a new trading partner
$partnerData = [
    'name' => 'Global Distributors Inc.',
    'edi_standard' => EDIService::STANDARD_X12,
    'sender_id' => 'GLOBAL001',
    'receiver_id' => 'OURCOMPANY',
    'contact_email' => 'edi@globaldist.com',
    'contact_phone' => '+1-555-0123',
    'address' => '123 Business St, Commerce City, ST 12345',
    'is_active' => true,
    'notes' => 'Primary distributor for electronics components'
];

try {
    $partner = $ediService->createTradingPartner($partnerData);
    echo "Trading partner created: " . $partner->getPartnerId();
} catch (EDIException $e) {
    echo "Error creating partner: " . $e->getMessage();
}
```

### Processing Inbound EDI Documents

```php
// Process an incoming purchase order (850)
$ediContent = "ISA*00*          *00*          *ZZ*GLOBAL001  *ZZ*OURCOMPANY *200101*1200*U*00401*000000001*0*P*>~GS*PO*GLOBAL001*OURCOMPANY*20200101*120000*1*X*004010~ST*850*0001~BEG*00*NE*PO12345**20200101~PO1*1*100*EA*10.00**VN*WIDGET001*Widget Description~CTT*1~SE*6*0001~GE*1*1~IEA*1*000000001~";

try {
    $document = $ediService->processIncomingDocument(
        $ediContent,
        'GLOBAL001',
        EDIService::DOC_850,
        EDIService::STANDARD_X12
    );

    echo "Document processed: " . $document->getDocumentId();
    echo "Status: " . $document->getStatus();

} catch (EDIException $e) {
    echo "Processing error: " . $e->getMessage();
}
```

### Generating Outbound EDI Documents

```php
// Generate an invoice (810)
$invoiceData = [
    'invoice_number' => 'INV2025001',
    'date' => '2025-01-15',
    'customer_id' => 'GLOBAL001',
    'items' => [
        [
            'item_number' => 'WIDGET001',
            'description' => 'Premium Widget',
            'quantity' => 50,
            'unit_price' => 15.00,
            'line_total' => 750.00
        ]
    ],
    'total_amount' => 750.00
];

try {
    $document = $ediService->generateOutboundDocument(
        'GLOBAL001',
        EDIService::DOC_810,
        $invoiceData,
        EDIService::STANDARD_X12
    );

    echo "Invoice generated: " . $document->getDocumentId();
    echo "EDI Content:\n" . $document->getRawContent();

} catch (EDIException $e) {
    echo "Generation error: " . $e->getMessage();
}
```

### Generating Functional Acknowledgments

```php
// Generate 997 acknowledgment for received document
try {
    $acknowledgment = $ediService->generateAcknowledgment($receivedDocument);
    echo "Acknowledgment generated: " . $acknowledgment->getDocumentId();
} catch (EDIException $e) {
    echo "Acknowledgment error: " . $e->getMessage();
}
```

### Retrieving and Filtering EDI Documents

```php
// Get all documents for a partner
$documents = $ediService->getEDIDocuments([
    'partner_id' => 'GLOBAL001',
    'status' => 'PROCESSED',
    'from_date' => '2025-01-01',
    'to_date' => '2025-01-31'
]);

foreach ($documents as $doc) {
    echo "Document: {$doc->getDocumentId()} - {$doc->getDocumentType()} - {$doc->getStatus()}\n";
}

// Get processing statistics
$stats = $ediService->getEDIStatistics([
    'partner_id' => 'GLOBAL001',
    'from_date' => '2025-01-01',
    'to_date' => '2025-01-31'
]);

echo "Total Documents: {$stats['total_documents']}\n";
echo "Processed: {$stats['processed']}\n";
echo "Errors: {$stats['errors']}\n";
echo "Success Rate: {$stats['success_rate']}%\n";
```

## EDI Standards Support

### ANSI X12
- **850**: Purchase Order
- **855**: Purchase Order Acknowledgment
- **856**: Advance Ship Notice (ASN)
- **810**: Invoice
- **820**: Payment Order/Remittance Advice
- **846**: Inventory Inquiry/Advice
- **997**: Functional Acknowledgment

### EDIFACT
- **ORDERS**: Purchase Order
- **ORDRSP**: Order Response
- **DESADV**: Despatch Advice
- **INVOIC**: Invoice
- **PAYMUL**: Multiple Payment Order

### XML/JSON
- Custom XML schemas
- RESTful JSON APIs
- Webhook integrations

## Event-Driven Architecture

### Available Events

```php
// Listen for EDI events
$events->addListener(TradingPartnerCreatedEvent::class, function($event) {
    $partner = $event->getTradingPartner();
    // Send welcome email, setup communications, etc.
});

$events->addListener(EDIDocumentReceivedEvent::class, function($event) {
    $document = $event->getEDIDocument();
    // Log receipt, validate business rules, etc.
});

$events->addListener(EDIDocumentProcessedEvent::class, function($event) {
    $document = $event->getEDIDocument();
    $relatedEntity = $event->getRelatedEntity();
    // Update business systems, send notifications, etc.
});

$events->addListener(EDIDocumentErrorEvent::class, function($event) {
    $document = $event->getEDIDocument();
    $error = $event->getErrorMessage();
    // Alert administrators, retry logic, etc.
});
```

## Communication Protocols

### AS2 (Applicability Statement 2)
- Secure EDI over HTTP/S
- Digital signatures and encryption
- Message disposition notifications (MDN)
- Certificate-based authentication

### FTP/SFTP
- Traditional file transfer protocols
- Secure encrypted connections
- Automated file pickup/delivery
- Directory monitoring

### API Integration
- RESTful webhooks
- Real-time document push/pull
- OAuth 2.0 authentication
- Rate limiting and throttling

## Security Features

### Encryption
- AES-256 encryption for stored documents
- TLS 1.3 for data in transit
- PGP encryption for sensitive data

### Authentication
- API key authentication
- OAuth 2.0 for web integrations
- Certificate-based AS2 authentication
- IP whitelisting

### Audit Trail
- Complete transaction logging
- Non-repudiation for legal compliance
- Tamper-evident document storage
- Regulatory reporting capabilities

## Error Handling and Recovery

### Automatic Retry Logic
```php
// Configure retry policies
$config = [
    'max_retries' => 3,
    'retry_delay' => 300, // 5 minutes
    'backoff_multiplier' => 2
];
```

### Error Classification
- **Temporary Errors**: Network issues, service unavailable
- **Permanent Errors**: Invalid data, authentication failures
- **Business Errors**: Invalid business rules, insufficient inventory

### Recovery Procedures
- Automatic reprocessing of failed documents
- Manual intervention workflows
- Error notification and alerting
- Business rule validation

## Batch Processing

### High-Volume Processing
```php
// Process multiple documents efficiently
$batchProcessor = new EDIBatchProcessor($ediService);
$results = $batchProcessor->processBatch($documentList, [
    'parallel_processing' => true,
    'max_concurrent' => 5,
    'error_threshold' => 10 // Stop if >10% errors
]);
```

### Performance Optimization
- Database connection pooling
- Memory-efficient document parsing
- Parallel processing capabilities
- Caching for frequently accessed data

## Integration Points

### FrontAccounting Modules
- **Inventory**: Stock level updates from EDI documents
- **Sales**: Automated order processing and invoicing
- **Purchasing**: Purchase order management and tracking
- **General Ledger**: Automated posting of EDI transactions

### External Systems
- **ERP Systems**: SAP, Oracle, Microsoft Dynamics
- **eCommerce Platforms**: Shopify, WooCommerce, Magento
- **Marketplaces**: Amazon, eBay, Walmart
- **Logistics**: FedEx, UPS, DHL tracking integration

## Monitoring and Analytics

### Real-time Dashboards
- Document processing rates
- Error rates by partner/type
- Processing latency metrics
- Volume trends and forecasting

### Reporting
- Partner performance reports
- Document type analytics
- Error trend analysis
- Compliance reporting

## Configuration

### EDI Settings
```php
$config['edi'] = [
    'default_standard' => 'X12',
    'auto_process' => true,
    'batch_size' => 100,
    'retry_attempts' => 3,
    'encryption_enabled' => true,
    'audit_retention_days' => 2555, // 7 years
    'notification_email' => 'edi-admin@company.com'
];
```

### Partner-Specific Settings
```php
$partnerConfig = [
    'communication_method' => 'AS2',
    'endpoint_url' => 'https://partner.com/edi',
    'certificate_path' => '/path/to/certificate.pem',
    'encryption_required' => true,
    'acknowledgment_required' => true
];
```

## Testing and Validation

### EDI Document Validation
```php
// Validate EDI document structure
$validator = new EDIValidator();
$isValid = $validator->validateDocument($ediContent, EDIService::STANDARD_X12);

if (!$isValid) {
    $errors = $validator->getValidationErrors();
    foreach ($errors as $error) {
        echo "Validation error: {$error['message']}\n";
    }
}
```

### Test Environments
- Development sandbox
- UAT (User Acceptance Testing)
- Production with fail-safe rollback
- Partner-specific test credentials

## Compliance and Standards

### Regulatory Compliance
- SOX (Sarbanes-Oxley) audit trails
- GDPR data protection
- HIPAA for healthcare EDI
- Industry-specific regulations

### EDI Standards Compliance
- ANSI X12 version 4010/5010
- EDIFACT D96A/D01B/D02B
- RosettaNet for high-tech
- VICS EDI for retail

## Future Enhancements

- **AI-Powered Processing**: Machine learning for document classification and error correction
- **Blockchain Integration**: Immutable audit trails and smart contract automation
- **IoT Integration**: Real-time sensor data EDI for supply chain visibility
- **Advanced Analytics**: Predictive analytics for demand forecasting and anomaly detection
- **Multi-Enterprise Integration**: Complex multi-party transaction processing
- **Mobile EDI**: Mobile applications for field technicians and drivers
- **Voice-Activated EDI**: Natural language processing for EDI document creation
- **Quantum-Safe Encryption**: Future-proof cryptographic security

## Troubleshooting

### Common Issues

1. **Document Parsing Errors**
   - Check EDI standard compliance
   - Validate segment delimiters
   - Review document structure

2. **Communication Failures**
   - Verify network connectivity
   - Check authentication credentials
   - Review firewall settings

3. **Processing Timeouts**
   - Increase PHP execution time
   - Optimize database queries
   - Implement batch processing

4. **Data Mapping Issues**
   - Review field mappings
   - Check data type conversions
   - Validate business rules

### Debug Logging
```php
// Enable detailed logging
$logger = new Logger('edi');
$logger->pushHandler(new StreamHandler('logs/edi.log', Logger::DEBUG));

// Log all EDI operations
$ediService->setLogger($logger);
```

## Support and Resources

### Documentation
- EDI standards specifications
- Implementation guides
- API documentation
- Troubleshooting guides

### Community Support
- FrontAccounting community forums
- EDI standards organizations
- Integration partner networks

## License

GPL-3.0 - Same as FrontAccounting core