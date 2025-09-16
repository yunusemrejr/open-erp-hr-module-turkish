-- Company Profile System - MySQL Table Creation Scripts
-- Database: YUNUS_ERP_HR_CENTRAL

-- Company Profile Table
CREATE TABLE `company_profile` (
  `company_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Unique company identifier',
  `company_name` varchar(255) NOT NULL COMMENT 'Full company name',
  `short_name` varchar(100) DEFAULT NULL COMMENT 'Short/abbreviated company name',
  `trade_registry_number` varchar(50) DEFAULT NULL COMMENT 'Ticaret Sicil Numarası',
  `tax_number` varchar(20) DEFAULT NULL COMMENT 'Vergi Numarası',
  `mersis_number` varchar(30) DEFAULT NULL COMMENT 'MERSİS Numarası',
  `tax_office` varchar(200) DEFAULT NULL COMMENT 'Vergi Dairesi',
  `chamber_of_commerce` varchar(200) DEFAULT NULL COMMENT 'Ticaret Sicil Odası',
  `registered_address` text DEFAULT NULL COMMENT 'Kayıtlı Adres',
  `founders_partners` text DEFAULT NULL COMMENT 'Kurucu ve Ortaklar Bilgisi',
  `signature_circular` text DEFAULT NULL COMMENT 'İmza Sirküleri',
  `notes` text DEFAULT NULL COMMENT 'Additional notes',
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Whether company is active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int(11) DEFAULT NULL COMMENT 'User who created this record',
  `updated_by` int(11) DEFAULT NULL COMMENT 'User who last updated this record',
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Extended JSON data field',
  PRIMARY KEY (`company_id`),
  UNIQUE KEY `unique_company_name` (`company_name`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci COMMENT='Company profile information for example_company companies';

-- Company Documents Table
CREATE TABLE `company_documents` (
  `document_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Unique document identifier',
  `company_id` int(11) NOT NULL COMMENT 'Reference to company_profile.company_id',
  `document_type` varchar(50) NOT NULL COMMENT 'Type: signature_circular, articles_of_association, tax_certificate, etc.',
  `document_name` varchar(255) NOT NULL COMMENT 'Display name for the document',
  `file_name` varchar(255) NOT NULL COMMENT 'Actual filename in uploads/ directory',
  `file_path` varchar(500) NOT NULL COMMENT 'Full path to file in uploads/ directory',
  `file_size` int(11) DEFAULT NULL COMMENT 'File size in bytes',
  `mime_type` varchar(100) DEFAULT NULL COMMENT 'MIME type of the file',
  `upload_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `uploaded_by` int(11) DEFAULT NULL COMMENT 'User who uploaded the document',
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Whether document is active/accessible',
  `version` int(11) NOT NULL DEFAULT 1 COMMENT 'Document version number',
  `description` text DEFAULT NULL COMMENT 'Document description',
  `valid_until` date DEFAULT NULL COMMENT 'Document validity expiration date',
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Extended JSON data field',
  PRIMARY KEY (`document_id`),
  KEY `idx_company_id` (`company_id`),
  KEY `idx_document_type` (`document_type`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_uploaded_by` (`uploaded_by`),
  KEY `idx_version` (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci COMMENT='Company document references and metadata';

-- Foreign key constraints
ALTER TABLE `company_documents`
  ADD CONSTRAINT `fk_company_documents_company` FOREIGN KEY (`company_id`) REFERENCES `company_profile` (`company_id`) ON DELETE CASCADE ON UPDATE CASCADE;
