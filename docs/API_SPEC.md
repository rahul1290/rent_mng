# Rental Manager – REST API Documentation

Base URL: `/api`  
Authentication: Bearer Token via Laravel Sanctum (`Authorization: Bearer <token>`)  
Content-Type: `application/json` (except multipart file uploads)

---

## Standard Response Envelope

Success:
```json
{
  "success": true,
  "message": "Operation completed successfully.",
  "data": {}
}
```

Error:
```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {}
}
```

---

## 1. Authentication & Profile
| Method | Endpoint | Description |
|---|---|---|
| `POST` | `/api/login` | Login with `email` or `mobile` + `password` |
| `POST` | `/api/forgot-password` | Request password reset token |
| `POST` | `/api/reset-password` | Reset password using token |
| `POST` | `/api/logout` | Revoke current access token |
| `GET` | `/api/profile` | Get authenticated owner profile |
| `PUT` | `/api/profile` | Update owner name, email, mobile, settings |
| `POST` | `/api/change-password` | Update authenticated owner password |

## 2. Dashboard
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/dashboard?month=1&year=2026&property_id=` | Full property, rent, electricity, financial summary & room-wise payment status |

## 3. Properties & Rooms
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/properties` | List owner properties |
| `POST` | `/api/properties` | Create property |
| `GET` | `/api/properties/{id}` | Property details |
| `PUT` | `/api/properties/{id}` | Update property |
| `GET` | `/api/rooms` | List rooms (filter: `property_id`, `status`, `search`, `include_archived`) |
| `POST` | `/api/rooms` | Create room (optionally auto-create electricity meter) |
| `GET` | `/api/rooms/{id}` | Room details + current tenant + meter |
| `PUT` | `/api/rooms/{id}` | Update room |
| `POST` | `/api/rooms/{id}/archive` | Archive room (preserves financial history) |
| `GET` | `/api/rooms/{id}/history` | Past & current tenancies, bills, payments, readings |

## 4. Tenants & KYC Documents
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/tenants` | Search/list tenants (Aadhaar masked as `XXXX-XXXX-1234`) |
| `POST` | `/api/tenants` | Register tenant |
| `GET` | `/api/tenants/{id}` | Tenant profile, current room, dues, advance balance |
| `PUT` | `/api/tenants/{id}` | Update tenant |
| `GET` | `/api/tenants/{id}/ledger` | Complete tenant financial & occupancy ledger |
| `POST` | `/api/tenants/{id}/documents` | Upload private KYC document / photo |
| `GET` | `/api/tenants/{id}/documents` | List tenant documents |
| `GET` | `/api/documents/{documentId}/download` | Authorized private file download |
| `DELETE` | `/api/documents/{documentId}` | Remove document metadata & file |

## 5. Tenancies (Room Allocations)
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/tenancies` | List tenancies (filter: `status`, `room_id`, `tenant_id`) |
| `POST` | `/api/tenancies` | Assign tenant to vacant room (move-in + opening reading) |
| `GET` | `/api/tenancies/{id}` | Tenancy detail |
| `POST` | `/api/tenancies/{id}/move-out` | Close tenancy, record move-out date & closing meter reading |

## 6. Electricity Meters, Readings & Rates
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/meters` | List electricity meters |
| `POST` | `/api/meters` | Add meter for a room/property |
| `PUT` | `/api/meters/{id}` | Update meter config |
| `POST` | `/api/meters/{id}/events` | Record meter replacement or reset event |
| `GET` | `/api/meters/{id}/readings` | Reading history + suggested previous reading & rate |
| `POST` | `/api/meters/{id}/readings` | Record reading (`regular`, `opening`, `closing`, `correction`) |
| `GET` | `/api/meters/missing-readings?month=&year=` | Occupied rooms missing reading for month |
| `GET` | `/api/electricity-rates` | List tariff history |
| `POST` | `/api/electricity-rates` | Add new effective-dated electricity tariff |

## 7. Monthly Billing
| Method | Endpoint | Description |
|---|---|---|
| `POST` | `/api/bills/preview` | Preview bills for all or selected occupied rooms |
| `POST` | `/api/bills/generate` | Generate draft or finalized monthly bills |
| `GET` | `/api/bills` | List monthly bills (filter: `month`, `year`, `room_id`, `tenant_id`, `status`) |
| `GET` | `/api/bills/{id}` | Bill details with items, allocations, adjustments |
| `PUT` | `/api/bills/{id}` | Edit draft bill (rejected if already finalized) |
| `POST` | `/api/bills/{id}/finalize` | Approve & finalize draft bill |
| `POST` | `/api/bills/{id}/adjustments` | Add credit/debit adjustment with audit reason |
| `GET` | `/api/bills/{id}/pdf` | Download monthly bill PDF |

## 8. Payments & Advance Ledger
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/payments` | List/search payments |
| `POST` | `/api/payments` | Record full/partial/split/excess payment + auto-allocate & excess-to-advance |
| `GET` | `/api/payments/{id}` | Payment receipt details + allocations + WhatsApp link |
| `POST` | `/api/payments/{id}/reverse` | Reverse an erroneous payment with audit trail |
| `GET` | `/api/payments/{id}/receipt-pdf` | Download PDF payment receipt |
| `GET` | `/api/tenants/{id}/advance` | Current advance balance |
| `GET` | `/api/tenants/{id}/advance/history` | Full advance transaction ledger |
| `POST` | `/api/advance/adjust` | Manually apply tenant advance against an unpaid bill |
| `POST` | `/api/advance/refund` | Record explicit advance refund on settlement/move-out |

## 9. WhatsApp & Notifications
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/whatsapp/payment/{paymentId}` | Generate pre-filled WhatsApp click-to-chat URL & message |
| `GET` | `/api/whatsapp/reminder/{billId}` | Generate rent/electricity/pending reminder WhatsApp URL |
| `GET` | `/api/notifications` | View notification log |

## 10. Reports & Exports
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/reports/monthly` | Monthly income, rent & electricity collection summary |
| `GET` | `/api/reports/pending` | Pending dues report |
| `GET` | `/api/reports/electricity` | Monthly electricity consumption & collection report |
| `GET` | `/api/reports/rooms` | Room-wise payment & occupancy report |
| `GET` | `/api/reports/tenants` | Tenant-wise payment & advance balance report |
| `GET` | `/api/reports/tenant/{id}` | Detailed tenant ledger report |
| `GET` | `/api/reports/room/{id}` | Detailed room ledger report |
| `GET` | `/api/reports/meter-readings` | Meter reading history report |
| `GET` | `/api/reports/export/csv` | Export selected report as Excel-compatible CSV |
| `GET` | `/api/reports/export/pdf` | Export selected report as PDF |
