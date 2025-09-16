-- Add created_by column to demirbas table for ownership tracking (structure only)
ALTER TABLE `demirbas` ADD COLUMN IF NOT EXISTS `created_by` int(11) DEFAULT NULL AFTER `freeentry`;

-- Add index for created_by column (structure only)
ALTER TABLE `demirbas` ADD INDEX IF NOT EXISTS `idx_created_by` (`created_by`);
