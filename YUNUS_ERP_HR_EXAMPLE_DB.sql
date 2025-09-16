
--
-- Database: `YUNUS_ERP_HR_CENTRAL`
--

-- --------------------------------------------------------

--
-- Table structure for table `adres`
--

CREATE TABLE `adres` (
  `adresid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `adres_tipi` varchar(20) DEFAULT NULL,
  `ulke` varchar(50) DEFAULT NULL,
  `sehir` varchar(50) DEFAULT NULL,
  `ilce` varchar(50) DEFAULT NULL,
  `mahalle` varchar(50) DEFAULT NULL,
  `posta_kodu` varchar(10) DEFAULT NULL,
  `acik_adres` text DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `askerlik`
--

CREATE TABLE `askerlik` (
  `askerlikid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `askerlik_durumu` varchar(30) DEFAULT NULL,
  `tecil_tarihi` date DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `demirbas`
--

CREATE TABLE `demirbas` (
  `demirbasid` int(11) NOT NULL,
  `ad` varchar(100) DEFAULT NULL,
  `marka` varchar(50) DEFAULT NULL,
  `model` varchar(50) DEFAULT NULL,
  `seri_no` varchar(50) DEFAULT NULL,
  `alis_tarihi` date DEFAULT NULL,
  `durum` varchar(20) DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departman`
--

CREATE TABLE `departman` (
  `departmanid` int(11) NOT NULL,
  `ad` varchar(100) NOT NULL,
  `aciklama` text DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`)),
  `departman_kodu` varchar(20) DEFAULT NULL COMMENT 'Departman Kod Adı',
  `ticaret_sicil_no` varchar(50) DEFAULT NULL COMMENT 'Ticaret Sicil Numarası',
  `vergi_no` varchar(20) DEFAULT NULL COMMENT 'Vergi Numarası',
  `mersis` varchar(30) DEFAULT NULL COMMENT 'MERSİS Numarası',
  `kayitli_adres` text DEFAULT NULL COMMENT 'Kayıtlı Adres',
  `ticaret_sicil_odasi` varchar(200) DEFAULT NULL COMMENT 'Ticaret Sicil Odası',
  `vergi_dairesi` varchar(200) DEFAULT NULL COMMENT 'Vergi Dairesi',
  `kurucu_ortaklar` text DEFAULT NULL COMMENT 'Kurucu ve Ortaklar Bilgisi',
  `imza_sirkuleri` text DEFAULT NULL COMMENT 'İmza Sirküleri',
  `notlar` text DEFAULT NULL COMMENT 'Notlar'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dil`
--

CREATE TABLE `dil` (
  `dilid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `dil` varchar(50) DEFAULT NULL,
  `seviye` varchar(20) DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `iletisim`
--

CREATE TABLE `iletisim` (
  `iletisimid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `kisisel_mail` varchar(150) DEFAULT NULL,
  `kisisel_cep_no` varchar(64) DEFAULT NULL,
  `sirket_mail` varchar(150) DEFAULT NULL,
  `sirket_cep_no` varchar(64) DEFAULT NULL,
  `sirket_hatti_var_mi` tinyint(1) DEFAULT NULL,
  `sigortalilik_durumu` varchar(30) DEFAULT NULL,
  `iban_hesap_no` varchar(34) DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `isgecmisi`
--

CREATE TABLE `isgecmisi` (
  `isgecmisid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `ilk_ise_giris_tarihi` date DEFAULT NULL,
  `son_is_giris_tarihi` date DEFAULT NULL,
  `son_is_cikis_tarihi` date DEFAULT NULL,
  `example_company_ise_giris_tarihi` date DEFAULT NULL,
  `example_company_isten_cikis_tarihi` date DEFAULT NULL,
  `kidem_suresi` varchar(20) DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `izin`
--

CREATE TABLE `izin` (
  `izinhareketid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `izin_yili` int(11) DEFAULT year(curdate()),
  `izin_tipi` varchar(50) DEFAULT NULL,
  `baslangic` date DEFAULT NULL,
  `bitis` date DEFAULT NULL,
  `onaylanma_tarihi` datetime DEFAULT NULL,
  `red_tarihi` datetime DEFAULT NULL,
  `red_nedeni` text DEFAULT NULL,
  `toplam_gun` int(11) DEFAULT NULL,
  `aciklama` text DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kredi_karti`
--

CREATE TABLE `kredi_karti` (
  `id` int(11) NOT NULL,
  `personelid` int(11) NOT NULL,
  `kart_adi` varchar(255) NOT NULL COMMENT 'Card holder name as shown on card',
  `kart_numarasi` text NOT NULL COMMENT 'Encrypted card number',
  `son_kullanma_ay` varchar(2) NOT NULL COMMENT 'Expiry month (01-12)',
  `son_kullanma_yil` varchar(4) NOT NULL COMMENT 'Expiry year (YYYY)',
  `kart_tipi` enum('Visa','MasterCard','Troy','Diğer') NOT NULL DEFAULT 'Visa',
  `banka_adi` varchar(255) DEFAULT NULL COMMENT 'Bank name',
  `kart_sahibi` varchar(255) NOT NULL COMMENT 'Card owner name',
  `aktif` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Card status (1=active, 0=inactive)',
  `aciklama` text DEFAULT NULL COMMENT 'Additional notes',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Encrypted credit card information for personnel';

-- --------------------------------------------------------

--
-- Table structure for table `kullanici`
--

CREATE TABLE `kullanici` (
  `kullanici_id` int(11) NOT NULL,
  `kullanici_adi` varchar(50) NOT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `rol` text DEFAULT NULL,
  `google_2fa_secret` varchar(32) DEFAULT NULL,
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pasaport`
--

CREATE TABLE `pasaport` (
  `pasaportid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `pasaport_no` varchar(50) DEFAULT NULL,
  `duzenleme_tarihi` date DEFAULT NULL,
  `gecerlilik_tarihi` date DEFAULT NULL,
  `veren_makam` varchar(100) DEFAULT NULL,
  `seyahat_programi_no` varchar(30) DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `personel`
--

CREATE TABLE `personel` (
  `personelid` int(11) NOT NULL,
  `associated_user_id` int(11) DEFAULT NULL,
  `tc_kimlik_no` varchar(100) DEFAULT NULL,
  `sicil_no` varchar(100) DEFAULT NULL,
  `ad` varchar(100) DEFAULT NULL,
  `soyad` varchar(100) DEFAULT NULL,
  `cinsiyet` varchar(100) DEFAULT NULL,
  `dogum_tarihi` date DEFAULT NULL,
  `medeni_durum` varchar(100) DEFAULT NULL,
  `kan_grubu` varchar(100) DEFAULT NULL,
  `engellilik_durumu` varchar(100) DEFAULT NULL,
  `mevcut_calisma_durumu` varchar(100) DEFAULT NULL,
  `createdat` timestamp NOT NULL DEFAULT current_timestamp(),
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`)),
  `bank_accounts` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Personnel bank account information including IBAN numbers, bank names and notes' CHECK (json_valid(`bank_accounts`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sertifika`
--

CREATE TABLE `sertifika` (
  `sertifikaid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `ad` varchar(100) DEFAULT NULL,
  `kurum` varchar(100) DEFAULT NULL,
  `verilis_tarihi` date DEFAULT NULL,
  `bitis_tarihi` date DEFAULT NULL,
  `dosya_yolu` varchar(255) DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tokens`
--

CREATE TABLE `tokens` (
  `id` int(11) NOT NULL,
  `token` varchar(255) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `tool_name` varchar(50) NOT NULL DEFAULT 'ERP',
  `is_used` tinyint(1) DEFAULT 0,
  `expires_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `used_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_audit_log`
--

CREATE TABLE `user_audit_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `table_name` varchar(100) DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci COMMENT='Comprehensive audit log for all system operations including leave management';

-- --------------------------------------------------------

--
-- Table structure for table `user_personnel_mapping`
--

CREATE TABLE `user_personnel_mapping` (
  `mapping_id` int(11) NOT NULL,
  `kullanici_id` int(11) NOT NULL,
  `personelid` int(11) NOT NULL,
  `mapped_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `mapped_by` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `notes` text DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `yanhak`
--

CREATE TABLE `yanhak` (
  `yanhakid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `ad` varchar(100) DEFAULT NULL,
  `aciklama` text DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `zimmet`
--

CREATE TABLE `zimmet` (
  `zimmetid` int(11) NOT NULL,
  `personelid` int(11) DEFAULT NULL,
  `demirbasid` int(11) DEFAULT NULL,
  `zimmet_tarihi` date DEFAULT NULL,
  `iade_tarihi` date DEFAULT NULL,
  `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`freeentry`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- --------------------------------------------------------

--
-- Indexes for table `adres`
--
ALTER TABLE `adres`
  ADD PRIMARY KEY (`adresid`),
  ADD KEY `personelid` (`personelid`);

--
-- Indexes for table `askerlik`
--
ALTER TABLE `askerlik`
  ADD PRIMARY KEY (`askerlikid`),
  ADD KEY `personelid` (`personelid`);

--
-- Indexes for table `departman`
--
ALTER TABLE `departman`
  ADD PRIMARY KEY (`departmanid`),
  ADD UNIQUE KEY `ad` (`ad`),
  ADD KEY `idx_departman_kodu` (`departman_kodu`),
  ADD KEY `idx_vergi_no` (`vergi_no`),
  ADD KEY `idx_ticaret_sicil_no` (`ticaret_sicil_no`);

--
-- Indexes for table `dil`
--
ALTER TABLE `dil`
  ADD PRIMARY KEY (`dilid`),
  ADD KEY `personelid` (`personelid`);

--
-- Indexes for table `iletisim`
--
ALTER TABLE `iletisim`
  ADD PRIMARY KEY (`iletisimid`),
  ADD KEY `personelid` (`personelid`);

--
-- Indexes for table `isgecmisi`
--
ALTER TABLE `isgecmisi`
  ADD PRIMARY KEY (`isgecmisid`),
  ADD KEY `personelid` (`personelid`);

--
-- Indexes for table `izin`
--
ALTER TABLE `izin`
  ADD KEY `idx_izin_personel_yil` (`personelid`,`izin_yili`);

--
-- Indexes for table `kredi_karti`
--
ALTER TABLE `kredi_karti`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_personelid` (`personelid`),
  ADD KEY `idx_aktif` (`aktif`);

--
-- Indexes for table `kullanici`
--
ALTER TABLE `kullanici`
  ADD PRIMARY KEY (`kullanici_id`);

--
-- Indexes for table `personel`
--
ALTER TABLE `personel`
  ADD PRIMARY KEY (`personelid`),
  ADD KEY `fk_personel_user` (`associated_user_id`);

--
-- Indexes for table `user_personnel_mapping`
--
ALTER TABLE `user_personnel_mapping`
  ADD PRIMARY KEY (`mapping_id`),
  ADD UNIQUE KEY `unique_user_personnel` (`kullanici_id`,`personelid`),
  ADD KEY `fk_mapping_kullanici` (`kullanici_id`),
  ADD KEY `fk_mapping_personel` (`personelid`);

-- Form Version Logs Table
-- Stores comprehensive form action history with before/after values

CREATE TABLE IF NOT EXISTS form_version_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action_type ENUM('CREATE', 'UPDATE', 'DELETE', 'VIEW', 'SUBMIT', 'CANCEL') NOT NULL,
    page_name VARCHAR(255) NOT NULL,
    form_name VARCHAR(255) NOT NULL,
    record_id INT NULL,
    field_name VARCHAR(255) NULL,
    old_value TEXT NULL,
    new_value TEXT NULL,
    old_values_json JSON NULL,
    new_values_json JSON NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent TEXT NULL,
    session_id VARCHAR(255) NULL,
    timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    additional_data JSON NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_action_type (action_type),
    INDEX idx_page_name (page_name),
    INDEX idx_form_name (form_name),
    INDEX idx_record_id (record_id),
    INDEX idx_timestamp (timestamp),
    INDEX idx_user_action (user_id, action_type),
    INDEX idx_page_action (page_name, action_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `help`
--

CREATE TABLE `help` (
  `help_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` longtext NOT NULL,
  `keywords` text DEFAULT NULL,
  `required_permissions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`required_permissions`)),
  `category` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `display_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Indexes for table `zimmet`
--
ALTER TABLE `zimmet`
  ADD PRIMARY KEY (`zimmetid`),
  ADD KEY `personelid` (`personelid`),
  ADD KEY `demirbasid` (`demirbasid`);

--
-- Indexes for table `help`
--
ALTER TABLE `help`
  ADD PRIMARY KEY (`help_id`),
  ADD KEY `idx_help_category` (`category`),
  ADD KEY `idx_help_active` (`is_active`),
  ADD KEY `idx_help_permissions` (`required_permissions`(255)),
  ADD KEY `idx_help_display_order` (`display_order`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `adres`
--
ALTER TABLE `adres`
  MODIFY `adresid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `help`
--
ALTER TABLE `help`
  MODIFY `help_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `askerlik`
--
ALTER TABLE `askerlik`
  MODIFY `askerlikid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `dil`
--
ALTER TABLE `dil`
  MODIFY `dilid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `isgecmisi`
--
ALTER TABLE `isgecmisi`
  MODIFY `isgecmisid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `kredi_karti`
--
ALTER TABLE `kredi_karti`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `kullanici`
--
ALTER TABLE `kullanici`
  MODIFY `kullanici_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `personel`
--
ALTER TABLE `personel`
  MODIFY `personelid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `user_personnel_mapping`
--
ALTER TABLE `user_personnel_mapping`
  MODIFY `mapping_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `zimmet`
--
ALTER TABLE `zimmet`
  MODIFY `zimmetid` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `kredi_karti`
--
ALTER TABLE `kredi_karti`
  ADD CONSTRAINT `fk_kredi_karti_personel` FOREIGN KEY (`personelid`) REFERENCES `personel` (`personelid`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `personel`
--
ALTER TABLE `personel`
  ADD CONSTRAINT `fk_personel_user` FOREIGN KEY (`associated_user_id`) REFERENCES `kullanici` (`kullanici_id`) ON DELETE SET NULL;
-- Add it back with auto-increment ALTER TABLE demirbas MODIFY demirbasid INT AUTO_INCREMENT PRIMARY KEY;

--
-- Constraints for table `user_personnel_mapping`
--
ALTER TABLE `user_personnel_mapping`
  ADD CONSTRAINT `fk_mapping_kullanici` FOREIGN KEY (`kullanici_id`) REFERENCES `kullanici` (`kullanici_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_mapping_personel` FOREIGN KEY (`personelid`) REFERENCES `personel` (`personelid`) ON DELETE CASCADE;

--
-- Indexes for table `user_audit_log` - Performance optimization for log queries
--
ALTER TABLE `user_audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_audit_log_user_id` (`user_id`),
  ADD KEY `idx_user_audit_log_action` (`action`),
  ADD KEY `idx_user_audit_log_table_name` (`table_name`),
  ADD KEY `idx_user_audit_log_record_id` (`record_id`),
  ADD KEY `idx_user_audit_log_created_at` (`created_at`),
  ADD KEY `idx_user_audit_log_user_action` (`user_id`, `action`),
  ADD KEY `idx_user_audit_log_action_created` (`action`, `created_at`),
  ADD KEY `idx_user_audit_log_table_record` (`table_name`, `record_id`),
  ADD KEY `idx_user_audit_log_date_range` (`created_at`, `user_id`, `action`),
  ADD KEY `idx_user_audit_log_leave_operations` (`action`, `table_name`, `created_at`) COMMENT 'Specialized index for leave-related operations',
  ADD KEY `idx_user_audit_log_leave_actions` (`action`(50), `created_at`) COMMENT 'Optimized index for leave action filtering';
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
