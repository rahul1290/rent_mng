export interface User {
  id: number;
  name: string;
  email: string | null;
  mobile: string;
  is_active: boolean;
  settings?: Record<string, unknown>;
}

export interface Property {
  id: number;
  owner_id: number;
  name: string;
  address?: string | null;
  city?: string | null;
  state?: string | null;
  postal_code?: string | null;
  default_electricity_rate: number;
  default_billing_day: number;
  notes?: string | null;
  is_active: boolean;
  rooms_count?: number;
  occupied_rooms_count?: number;
  vacant_rooms_count?: number;
  electricity_rates?: ElectricityRate[];
}

export interface ElectricityMeter {
  id: number;
  property_id: number;
  room_id: number | null;
  meter_number: string;
  meter_type: string;
  installation_date?: string | null;
  initial_reading: number;
  status: string;
  default_rate?: number | null;
  last_approved_reading?: number;
  current_rate?: number;
  property?: Property;
  room?: Room;
}

export interface Room {
  id: number;
  property_id: number;
  room_number: string;
  floor_number?: string | null;
  description?: string | null;
  monthly_rent: number;
  default_electricity_rate?: number | null;
  status: 'occupied' | 'vacant' | 'maintenance' | 'archived';
  is_archived: boolean;
  property?: Property;
  active_tenancy?: Tenancy | null;
  active_meter?: ElectricityMeter | null;
  created_at?: string;
}

export interface Tenant {
  id: number;
  full_name: string;
  mobile: string;
  alternate_mobile?: string | null;
  email?: string | null;
  permanent_address?: string | null;
  masked_aadhaar?: string | null;
  has_aadhaar?: boolean;
  emergency_contact_name?: string | null;
  emergency_contact_mobile?: string | null;
  remarks?: string | null;
  is_active: boolean;
  current_room?: {
    tenancy_id: number;
    room_id: number;
    room_number: string;
    floor_number?: string | null;
    monthly_rent: number;
    move_in_date?: string | null;
  } | null;
  pending_dues?: number;
  advance_balance?: number;
  created_at?: string;
}

export interface TenantDocument {
  id: number;
  tenant_id: number;
  document_type: string;
  title?: string | null;
  original_filename: string;
  mime_type?: string | null;
  file_size: number;
  download_url: string;
  created_at?: string;
}

export interface Tenancy {
  id: number;
  property_id: number;
  room_id: number;
  tenant_id: number;
  move_in_date: string;
  move_out_date?: string | null;
  monthly_rent: number;
  security_deposit: number;
  opening_meter_reading: number;
  closing_meter_reading?: number | null;
  proration_enabled: boolean;
  status: 'active' | 'moved_out' | 'cancelled';
  remarks?: string | null;
  property?: Property;
  room?: Room;
  tenant?: Tenant;
}

export interface MeterReading {
  id: number;
  meter_id: number;
  room_id: number;
  tenancy_id?: number | null;
  billing_month: number;
  billing_year: number;
  reading_date: string;
  reading_type: string;
  previous_reading: number;
  current_reading: number;
  units_consumed: number;
  rate_per_unit: number;
  total_amount: number;
  maintenance_amount?: number;
  status: string;
  is_high_consumption: boolean;
  has_paid_bill?: boolean;
  remarks?: string | null;
  meter?: ElectricityMeter;
  room?: Room;
  tenancy?: Tenancy;
}

export interface ElectricityRate {
  id: number;
  property_id?: number | null;
  room_id?: number | null;
  rate_per_unit: number;
  effective_from: string;
  effective_to?: string | null;
  billing_month?: number | null;
  billing_year?: number | null;
  notes?: string | null;
  property?: { id: number; name: string } | null;
  room?: { id: number; room_number: string } | null;
}

export interface BillItem {
  id: number;
  bill_id: number;
  item_type: string;
  description: string;
  quantity: number;
  unit_rate: number;
  amount: number;
  paid_amount: number;
}

export interface MonthlyBill {
  id: number;
  property_id: number;
  room_id: number;
  tenant_id: number;
  tenancy_id: number;
  bill_number: string;
  billing_month: number;
  billing_year: number;
  period_start: string;
  period_end: string;
  rent_amount: number;
  electricity_previous_reading?: number | null;
  electricity_current_reading?: number | null;
  electricity_units: number;
  electricity_rate: number;
  electricity_amount: number;
  other_charges: number;
  previous_outstanding: number;
  advance_adjusted: number;
  credits_amount: number;
  total_payable: number;
  rent_paid: number;
  electricity_paid: number;
  other_paid: number;
  total_paid: number;
  remaining_balance: number;
  status: 'draft' | 'finalized' | 'partially_paid' | 'paid' | 'cancelled';
  generated_at?: string | null;
  finalized_at?: string | null;
  notes?: string | null;
  room?: Room;
  tenant?: Tenant;
  property?: Property;
  items?: BillItem[];
}

export interface Payment {
  id: number;
  room_id: number;
  tenant_id: number;
  tenancy_id?: number | null;
  monthly_bill_id?: number | null;
  receipt_number: string;
  billing_month?: number | null;
  billing_year?: number | null;
  payment_date: string;
  amount: number;
  category: string;
  payment_mode: string;
  transaction_reference?: string | null;
  remarks?: string | null;
  is_reversed: boolean;
  room?: Room;
  tenant?: Tenant;
  monthly_bill?: MonthlyBill | null;
  allocations?: { id: number; component: string; amount: number }[];
}

export interface AdvanceTransaction {
  id: number;
  tenant_id: number;
  tenancy_id?: number | null;
  monthly_bill_id?: number | null;
  payment_id?: number | null;
  transaction_type: string;
  direction: 'credit' | 'debit';
  amount: number;
  balance_after: number;
  transaction_date: string;
  payment_mode?: string | null;
  reference?: string | null;
  remarks?: string | null;
  tenant?: { id: number; full_name: string; mobile: string };
  monthly_bill?: { id: number; bill_number: string };
}

export interface DashboardSummary {
  filters: {
    month: number;
    year: number;
    property_id: number | null;
    period_label: string;
  };
  property_overview: {
    total_properties: number;
    total_rooms: number;
    occupied_rooms: number;
    vacant_rooms: number;
    active_tenants: number;
  };
  rent_overview: {
    total_expected_rent: number;
    total_rent_collected: number;
    total_rent_pending: number;
    partially_paid_rent: number;
  };
  electricity_overview: {
    total_units_consumed: number;
    total_electricity_charges: number;
    electricity_amount_collected: number;
    electricity_amount_pending: number;
    rooms_missing_meter_readings_count: number;
    rooms_missing_meter_readings: Array<{
      room_id: number;
      room_number: string;
      tenant_name: string | null;
      meter_id: number;
      meter_number: string;
    }>;
  };
  financial_overview: {
    total_monthly_collection: number;
    total_outstanding_amount: number;
    total_tenant_advance_balance: number;
    total_refundable_advance: number;
  };
  monthly_income_summary: Array<{
    month: number;
    year: number;
    label: string;
    expected_total: number;
    rent_collected: number;
    electricity_collected: number;
    total_collected: number;
  }>;
  room_wise_status: Array<{
    room_id: number;
    room_number: string;
    floor_number?: string | null;
    property_name?: string | null;
    tenant_id?: number | null;
    tenant_name?: string | null;
    tenancy_id?: number | null;
    bill_id?: number | null;
    bill_status: string;
    rent: number;
    electricity: number;
    rent_paid: number;
    electricity_paid: number;
    remaining_balance: number;
    rent_status: string;
    electricity_status: string;
  }>;
}
