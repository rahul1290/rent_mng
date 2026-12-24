# Rental Manager – Complete Room Rental Management System

**Rental Manager** is a centralized, production-oriented room rental management system built with:
- **Backend (`backend/`)**: Laravel 8 (PHP 7.4+ compatible), MySQL / MariaDB, Laravel Sanctum, DomPDF, PhpSpreadsheet
- **Web Admin (`web-admin/`)**: Next.js 14 (TypeScript), Tailwind CSS, Recharts
- **Mobile App (`mobile-app/`)**: Flutter (Dart, Material Design 3, Riverpod, `flutter_secure_storage`, `dio`)

---

## Repository Structure

```text
rentsoft/
├── backend/       # Laravel 8 REST API, Migrations, Seeders, Services & Feature Tests
├── web-admin/     # Next.js TypeScript + Tailwind CSS Web Admin Dashboard
├── mobile-app/    # Flutter Android Mobile Application
├── docs/
│   ├── ARCHITECTURE.md
│   ├── DATABASE_ER_DIAGRAM.md
│   └── API_SPEC.md
└── README.md
```

---

## 1. Backend Setup (`backend/`)

1. Copy environment file and configure MySQL:
   ```bash
   cd backend
   cp .env.example .env
   ```
   Update `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=rental_manager
   DB_USERNAME=root
   DB_PASSWORD=
   ```
2. Install PHP dependencies & generate key:
   ```bash
   composer install
   php artisan key:generate
   ```
3. Create the `rental_manager` MySQL database, run migrations and seed realistic sample data:
   ```bash
   php artisan migrate --seed
   ```
   Default seeded owner login:
   - **Email / Mobile**: `owner@rentalmanager.local` or `9876543210`
   - **Password**: `password123`
4. Start the API server:
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```
5. Run automated tests:
   ```bash
   php artisan test
   ```

---

## 2. Web Admin Setup (`web-admin/`)

1. Configure environment:
   ```bash
   cd web-admin
   cp .env.example .env.local
   ```
   Ensure `NEXT_PUBLIC_API_URL=http://127.0.0.1:8000/api`.
2. Install dependencies & run:
   ```bash
   npm install
   npm run dev
   ```
3. Build for production:
   ```bash
   npm run build
   npm run start
   ```

---

## 3. Flutter Mobile App Setup (`mobile-app/`)

1. Configure API URL (`http://10.0.2.2:8000/api` for Android Emulator, or your LAN IP for physical devices).
2. Install dependencies, analyze, test, and run:
   ```bash
   cd mobile-app
   flutter pub get
   flutter analyze
   flutter test
   flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
   ```

---

## 4. Security, Data Integrity & Backup Strategy

- **Aadhaar Privacy**: Full Aadhaar numbers are encrypted at rest via `Crypt::encryptString` (`aadhaar_encrypted`), and only masked values (`XXXX-XXXX-1234`) are returned in API/UI responses.
- **Private Document Storage**: Tenant KYC documents and meter reading photos are stored on the private `local` disk (`storage/app/private`) and served only through authenticated, owner-scoped download routes (`/api/documents/{id}/download`).
- **Immutable Financial Ledger**: Finalized bills, payments, meter readings, and tenancy history are never hard-deleted. Corrections use `bill_adjustments`, reversal payments, and correction meter readings with `audit_logs`.
- **Database Backups**: Schedule daily `mysqldump` backups of `rental_manager` plus encrypted archival of `backend/storage/app/private/`.

---

## 5. Documentation

- [System Architecture & Implementation Plan](docs/ARCHITECTURE.md)
- [Database ER Diagram & Schema](docs/DATABASE_ER_DIAGRAM.md)
- [REST API Documentation](docs/API_SPEC.md)
