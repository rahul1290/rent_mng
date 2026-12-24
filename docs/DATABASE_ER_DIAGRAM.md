# Rental Manager – Database ER Diagram & Schema Design

## 1. Entity Relationship Diagram (Mermaid)

```mermaid
erDiagram
    users ||--o{ properties : owns
    users ||--o{ tenants : manages
    users ||--o{ electricity_rates : defines
    users ||--o{ audit_logs : performs

    properties ||--o{ rooms : contains
    properties ||--o{ electricity_meters : has
    properties ||--o{ electricity_rates : configures

    rooms ||--o{ tenancies : "allocated via"
    rooms ||--o{ electricity_meters : "metered by"
    rooms ||--o{ meter_readings : records
    rooms ||--o{ monthly_bills : billed

    tenants ||--o{ tenancies : occupies
    tenants ||--o{ tenant_documents : uploads
    tenants ||--o{ monthly_bills : owes
    tenants ||--o{ payments : makes
    tenants ||--o{ advance_transactions : maintains
    tenants ||--o{ notifications : receives

    tenancies ||--o{ monthly_bills : generates
    tenancies ||--o{ meter_readings : consumes
    tenancies ||--o{ payments : settles
    tenancies ||--o{ advance_transactions : links

    electricity_meters ||--o{ meter_readings : logs
    electricity_meters ||--o{ meter_events : tracks

    monthly_bills ||--o{ bill_items : contains
    monthly_bills ||--o{ payment_allocations : "settled by"
    monthly_bills ||--o{ bill_adjustments : "adjusted by"

    bill_items ||--o{ payment_allocations : receives

    payments ||--o{ payment_allocations : distributes
    payments ||--o{ advance_transactions : "excess creates"
```

---

## 2. Table Specifications (18 Core Tables + Auth Support)

1. **`users`**: Owner accounts (`id`, `name`, `email`, `mobile`, `password`, `is_active`, `settings`). Plus `personal_access_tokens` (Sanctum) & `password_resets`.
2. **`properties`**: Rental buildings (`id`, `owner_id`, `name`, `address`, `city`, `state`, `postal_code`, `default_electricity_rate`, `default_billing_day`, `notes`, `is_active`).
3. **`rooms`**: Individual rentable units (`id`, `property_id`, `room_number`, `floor_number`, `description`, `monthly_rent`, `default_electricity_rate`, `status` [`occupied`, `vacant`, `maintenance`, `archived`], `is_archived`). Unique `(property_id, room_number)`.
4. **`tenants`**: Tenant master records (`id`, `owner_id`, `full_name`, `mobile`, `alternate_mobile`, `email`, `permanent_address`, `aadhaar_encrypted`, `aadhaar_last4`, `emergency_contact_name`, `emergency_contact_mobile`, `profile_photo_path`, `remarks`, `is_active`).
5. **`tenant_documents`**: Private KYC document metadata (`id`, `tenant_id`, `document_type`, `title`, `file_path`, `original_filename`, `mime_type`, `file_size`, `uploaded_by`).
6. **`tenancies`**: Historical and active room allocations (`id`, `owner_id`, `property_id`, `room_id`, `tenant_id`, `move_in_date`, `move_out_date`, `monthly_rent`, `security_deposit`, `opening_meter_reading`, `closing_meter_reading`, `proration_enabled`, `billing_rules`, `status` [`active`, `moved_out`, `cancelled`], `remarks`).
7. **`electricity_meters`**: Physical meter registry (`id`, `property_id`, `room_id`, `meter_number`, `meter_type`, `installation_date`, `initial_reading`, `status`, `default_rate`, `notes`).
8. **`electricity_rates`**: Time-bounded tariff history (`id`, `owner_id`, `property_id`, `room_id`, `rate_per_unit`, `effective_from`, `effective_to`, `notes`).
9. **`meter_readings`**: Meter reading ledger (`id`, `meter_id`, `room_id`, `tenancy_id`, `billing_month`, `billing_year`, `reading_date`, `reading_type` [`regular`, `opening`, `closing`, `correction`, `meter_reset`], `previous_reading`, `current_reading`, `units_consumed`, `rate_per_unit`, `total_amount`, `photo_path`, `status` [`approved`, `superseded`, `voided`], `is_high_consumption`, `correction_of_id`, `correction_reason`, `remarks`, `recorded_by`).
10. **`meter_events`**: Meter installation/replacement/reset history (`id`, `meter_id`, `room_id`, `event_type`, `event_date`, `old_meter_number`, `new_meter_number`, `final_old_reading`, `initial_new_reading`, `reason`, `recorded_by`).
11. **`monthly_bills`**: Monthly bill headers (`id`, `owner_id`, `property_id`, `room_id`, `tenant_id`, `tenancy_id`, `bill_number`, `billing_month`, `billing_year`, `period_start`, `period_end`, `rent_amount`, `electricity_previous_reading`, `electricity_current_reading`, `electricity_units`, `electricity_rate`, `electricity_amount`, `other_charges`, `previous_outstanding`, `advance_adjusted`, `credits_amount`, `total_payable`, `rent_paid`, `electricity_paid`, `other_paid`, `total_paid`, `remaining_balance`, `status` [`draft`, `finalized`, `partially_paid`, `paid`, `cancelled`], `generated_at`, `finalized_at`, `notes`).
12. **`bill_items`**: Component-level breakdown of each monthly bill (`id`, `bill_id`, `item_type`, `description`, `quantity`, `unit_rate`, `amount`, `paid_amount`, `meter_reading_id`).
13. **`payments`**: Immutable payment receipts (`id`, `owner_id`, `property_id`, `room_id`, `tenant_id`, `tenancy_id`, `monthly_bill_id`, `receipt_number`, `billing_month`, `billing_year`, `payment_date`, `amount`, `category` [`rent`, `electricity`, `both`, `advance`, `other`], `payment_mode` [`cash`, `upi`, `bank_transfer`, `other`], `transaction_reference`, `remarks`, `is_reversed`, `reversal_of_id`, `recorded_by`).
14. **`payment_allocations`**: Links each payment to specific bill components (`id`, `payment_id`, `monthly_bill_id`, `bill_item_id`, `component` [`rent`, `electricity`, `other`, `previous_outstanding`], `amount`).
15. **`advance_transactions`**: Tenant advance ledger (`id`, `owner_id`, `tenant_id`, `tenancy_id`, `monthly_bill_id`, `payment_id`, `transaction_type` [`received`, `adjusted`, `refunded`, `transferred`, `reversed`], `direction` [`credit`, `debit`], `amount`, `balance_after`, `transaction_date`, `payment_mode`, `reference`, `remarks`, `created_by`).
16. **`bill_adjustments`**: Post-finalization credits/debits (`id`, `monthly_bill_id`, `adjustment_type`, `component`, `amount`, `reason`, `created_by`).
17. **`notifications`**: WhatsApp & reminder dispatch log (`id`, `owner_id`, `tenant_id`, `channel`, `notification_type`, `recipient`, `message_body`, `action_url`, `status`, `metadata`, `sent_at`).
18. **`audit_logs`**: Full audit trail of sensitive & financial operations (`id`, `owner_id`, `user_id`, `action`, `auditable_type`, `auditable_id`, `old_values`, `new_values`, `reason`, `ip_address`, `user_agent`).

---

## 3. Financial Integrity Guarantees

- **Monetary Precision**: All monetary columns use `DECIMAL(12, 2)`; tariff rates use `DECIMAL(10, 2)`.
- **No Double Counting of Arrears**: `monthly_bills.previous_outstanding` shows carried-forward unpaid balance for statement clarity, while true system outstanding is derived from unpaid `bill_items` (`rent`, `electricity`, `other_charge`, `debit` minus `credit`, `advance_adjustment`, and `payment_allocations`).
- **Atomic Transactions**: Tenancy transitions, bill finalization, payment allocation, and advance ledger updates run inside `DB::transaction()` with row-level locking (`lockForUpdate()`) on tenant bills and advance ledger calculations.
