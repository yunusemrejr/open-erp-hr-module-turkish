-- Example structure for inserting help content (no sensitive data)

INSERT INTO `help` (
    `help_id`,
    `title`,
    `content`,
    `keywords`,
    `required_permissions`,
    `category`,
    `is_active`,
    `created_at`,
    `updated_at`,
    `created_by`,
    `updated_by`,
    `display_order`
) VALUES (
    NULL, '', '', '', '', '', 1, NOW(), NOW(), NULL, NULL, 0
);
