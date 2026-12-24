# Rental Manager – System Architecture & Implementation Plan

## 1. Overview
**Rental Manager** is a centralized, production-oriented room rental management system built for a house owner managing multiple rooms, tenants, electricity meter readings, monthly rent & electricity bills, partial/split payments, advance balances, WhatsApp notifications, PDF receipts, and financial reports.

The system follows a **monolithic REST API + dual frontend** architecture:
- **Backend (`backend/`)**: PHP 7.4+ / Laravel 8 REST API + MySQL (MariaDB), using Laravel Sanctum for token-based authentication, Service Layer for centralized financial/business logic, Form Requests for validation, API Resources for consistent JSON responses, DomPDF for PDF receipts/reports, and CSV/Excel exports.
- **Web Admin (`web-admin/`)**: Next.js (TypeScript) + Tailwind CSS responsive admin dashboard with Recharts financial visualizations.
- **Mobile App (`mobile-app/`)**: Flutter (Dart) Material Design 3 Android application using Riverpod state management, `dio` for REST API calls, and `flutter_secure_storage` for token persistence.

---

## 2. Project Directory Structure

```text
rentsoft/ (rental-manager)
├── backend/                     # Laravel 8 REST API (PHP 7.4 compatible)
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/ # Auth, Dashboard, Property, Room, Tenant, Tenancy, Meter, Bill, Payment, Advance, Report, WhatsApp
│   │   │   ├── Middleware/      # Owner scoping, JSON response headers
│   │   │   ├── Requests/        # FormRequest validation classes
│   │   │   └── Resources/       # API JSON transformers (including Aadhaar masking)
│   │   ├── Models/              # Eloquent models with strict relationships
│   │   └── Services/            # Centralized business & financial logic
│   │       ├── AuditService.php
│   │       ├── TenancyService.php
│   │       ├── ElectricityService.php
│   │       ├── BillingService.php
│   │       ├── PaymentService.php
│   │       ├── AdvanceService.php
│   │       ├── DashboardService.php
│   │       ├── ReportService.php
│   │       ├── WhatsAppService.php
│   │       └── DocumentService.php
│   ├── database/
│   │   ├── migrations/          # 18+ normalized tables with FKs, indexes, constraints
│   │   └── seeders/             # Realistic sample data (owner, property, rooms, tenants, tenancies, readings, bills, payments)
│   ├── routes/api.php
│   ├── storage/app/private/     # Private tenant KYC documents & meter photos
│   └── tests/Feature/           # Comprehensive financial & workflow integration tests
├── mobile-app/                  # Flutter Android Application (Material 3 + Riverpod)
│   ├── lib/
│   │   ├── core/                # Config, API client, secure storage, theme, formatters
│   │   ├── models/              # Immutable Dart models
│   │   ├── providers/           # Riverpod providers & controllers
│   │   ├── screens/             # Dashboard, Rooms, Tenants, Tenancies, Meters, Bills, Payments, Advances, Reports, Settings
│   │   └── widgets/             # Reusable UI components & status badges
│   └── test/                    # Flutter widget & model tests
├── web-admin/                   # Next.js TypeScript + Tailwind CSS Web Dashboard
│   ├── src/
│   │   ├── app/                 # App Router pages for all modules
│   │   ├── components/          # Sidebar, Header, Cards, Tables, Modals, Charts, StatusBadge
│   │   ├── services/            # Typed API client & module services
│   │   └── types/               # TypeScript interfaces matching Laravel API Resources
│   └── public/
├── docs/
│   ├── ARCHITECTURE.md          # System architecture & business rules
│   ├── DATABASE_ER_DIAGRAM.md   # Full ER diagram & schema notes
│   └── API_SPEC.md              # Complete REST API endpoint documentation
└── README.md                    # Installation, configuration & deployment guide
```

---

## 3. Core Architectural Principles

1. **Centralized Financial Logic**: All billing, proration, electricity unit & tariff calculations, payment component allocations (rent vs electricity vs other), previous outstanding carry-forward, and advance ledger updates execute exclusively in Laravel Service classes inside `DB::transaction(...)`. Neither Flutter nor Next.js performs authoritative financial math.
2. **Immutable Financial & Occupancy History**:
   - Rooms with historical records are archived, never hard-deleted.
   - Tenancies separate historical occupants from the room itself (`Pankaj` -> `Amit` scenario).
   - Finalized bills are never silently edited; corrections use `bill_adjustments` with an audit trail.
   - Payments are never deleted; corrections use reversal payments.
   - Meter readings preserve physical continuity across tenant changes and store rate snapshots.
3. **PHP 7.4 Compatibility**: Backend code avoids PHP 8.0+ only features (`match`, named args, union types, `str_contains`, constructor promotion, attributes, enums) and targets `^7.4 || ^8.0`.
4. **Multi-Owner & Multi-Property Ready**: Every table scopes data via `owner_id` / `property_id` so the initial single-owner experience scales seamlessly to multiple owners and properties.
5. **Sensitive Document & PII Security**:
   - Full Aadhaar numbers are encrypted at rest (`Crypt::encryptString`), with only `aadhaar_last4` stored in plaintext for masked display (`XXXX-XXXX-1234`).
   - KYC documents (Aadhaar front/back, other IDs, photos) are stored on the private `local` disk (`storage/app/private/tenant-documents`) and served exclusively via authenticated, owner-authorized download routes.
6. **WhatsApp Integration Architecture**:
   - Implemented behind `WhatsAppService` with `WhatsAppLinkDriver` (active click-to-chat `https://wa.me/...` pre-filled messages) and a ready `WhatsAppCloudDriver` interface for future Meta WhatsApp Business Cloud API integration.

---

## 4. Phased Implementation Plan

| Phase | Scope | Verification Criteria |
|---|---|---|
| **Phase 1** | Workspace structure, Architecture & ER docs, Laravel 8 setup, MySQL migrations, Sanctum auth, Owner profile & password reset | Migrations run cleanly; auth login/logout/profile/reset tests pass |
| **Phase 2** | Properties, Rooms CRUD & archive, Tenants CRUD & Aadhaar masking, Private document upload/download, Tenancy move-in/move-out & overlap prevention | Room/Tenant/Tenancy feature tests pass including move-out & re-assign |
| **Phase 3** | Electricity meters, Meter events (replacement/reset), Historical electricity rates, Monthly/opening/closing readings, High-usage flagging, Tenant-change electricity split | Meter & reading tests pass; Pankaj->Amit split verified |
| **Phase 4** | Monthly bill preview/generate/finalize, Proration, Bill adjustments, Payment collection & component allocations, Advance ledger (receive/adjust/refund), PDF receipts | All 21 required financial scenarios tested & passing |
| **Phase 5** | Next.js Web Admin (Auth, Dashboard, Properties, Rooms, Tenants, Tenancies, Meters, Rates, Bills, Payments, Advances, Reports, Settings) | TypeScript build (`npm run build`) succeeds; end-to-end API flows verified |
| **Phase 6** | Flutter Android App (Auth, 5-tab bottom nav, Quick actions, Rooms, Tenants, Tenancies, Meters, Bills, Payments, Advances, Reports, WhatsApp launch) | `flutter analyze` & widget tests pass |
| **Phase 7** | Reporting module (12 reports, PDF/Excel/CSV exports, print view), Sample seed data, Security audit, Full test suite, Deployment docs | Complete backend test suite + web build + Flutter checks pass |
