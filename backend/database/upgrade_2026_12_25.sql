-- Rental Manager Database Upgrade Script (2026-12-25)
-- Run this in phpMyAdmin or MySQL CLI on your live server if you cannot run `php artisan migrate --force`

ALTER TABLE `meter_readings`
  ADD COLUMN `maintenance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `total_amount`;

ALTER TABLE `electricity_rates`
  ADD COLUMN `billing_month` TINYINT UNSIGNED NULL AFTER `effective_to`,
  ADD COLUMN `billing_year` SMALLINT UNSIGNED NULL AFTER `billing_month`,
  ADD INDEX `idx_rates_prop_month` (`property_id`, `billing_year`, `billing_month`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_25_000001_add_maintenance_and_monthly_rate_fields', COALESCE(MAX(`batch`), 1) + 1
FROM `migrations`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_25_000001_add_maintenance_and_monthly_rate_fields'
);
