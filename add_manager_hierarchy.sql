-- Add manager hierarchy structure to personel table

ALTER TABLE `personel` 
  ADD COLUMN `manager_id` int(11) DEFAULT NULL COMMENT 'ID of the assigned manager from the same personnel directory',
  ADD INDEX `idx_manager_id` (`manager_id`);

ALTER TABLE `personel` 
  ADD CONSTRAINT `fk_personel_manager` 
  FOREIGN KEY (`manager_id`) REFERENCES `personel` (`personelid`) 
  ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `personel` 
  ADD CONSTRAINT `chk_no_self_manager` 
  CHECK (`manager_id` != `personelid`);

CREATE INDEX `idx_personel_hierarchy` ON `personel` (`manager_id`, `personelid`);

ALTER TABLE `personel` 
  MODIFY COLUMN `manager_id` int(11) DEFAULT NULL COMMENT 'ID of the assigned manager from the same personnel directory.';
