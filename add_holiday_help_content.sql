-- Table: help
-- Structure only, no data inserted

-- Example structure (adjust types as per your schema)
CREATE TABLE IF NOT EXISTS `help` (
  `help_id` INT PRIMARY KEY,
  `title` VARCHAR(255),
  `content` TEXT,
  `keywords` TEXT,
  `required_permissions` TEXT,
  `category` VARCHAR(100),
  `is_active` TINYINT(1),
  `created_at` DATETIME,
  `updated_at` DATETIME,
  `created_by` INT,
  `updated_by` INT,
  `display_order` INT
);
