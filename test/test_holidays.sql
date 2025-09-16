-- Test holidays for LeaveCalculator testing
-- Run this script to add test holidays for verification

-- Insert test holidays for 2024
INSERT INTO official_holidays (holiday_name, holiday_date, is_half_day, is_recurring, description, is_active) VALUES
('Test Holiday 1', '2024-01-15', 0, 0, 'Test holiday for Monday', 1),
('Test Holiday 2', '2024-01-20', 0, 0, 'Test holiday for Saturday', 1),
('Test Half Day', '2024-01-25', 1, 0, 'Test half-day holiday', 1),
('Test Recurring', '2024-02-14', 0, 1, 'Test recurring holiday', 1);

-- Insert some holidays for 2023 to test New Year scenario
INSERT INTO official_holidays (holiday_name, holiday_date, is_half_day, is_recurring, description, is_active) VALUES
('New Year 2024', '2024-01-01', 0, 1, 'New Year Day', 1);

-- Verify the holidays were inserted
SELECT * FROM official_holidays WHERE holiday_date >= '2023-12-01' ORDER BY holiday_date;
