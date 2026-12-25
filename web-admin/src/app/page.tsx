'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import {
  Building2,
  DoorClosed,
  Gauge,
  IndianRupee,
  Plus,
  Users,
  Wallet,
  Zap,
  AlertTriangle,
  FileText,
} from 'lucide-react';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from 'recharts';
import { AppShell } from '@/components/AppShell';
import { StatCard } from '@/components/StatCard';
import { StatusBadge } from '@/components/StatusBadge';
import { apiRequest, formatCurrency } from '@/services/api';
import type { DashboardSummary, Property } from '@/types';

const MONTHS = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

export default function DashboardPage() {
  const now = new Date();
  const [month, setMonth] = useState<number>(now.getMonth() + 1);
  const [year, setYear] = useState<number>(now.getFullYear());
  const [propertyId, setPropertyId] = useState<string>('');
  const [properties, setProperties] = useState<Property[]>([]);
  const [summary, setSummary] = useState<DashboardSummary | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string>('');

  useEffect(() => {
    apiRequest<Property[]>('/properties').then(setProperties).catch(() => {});
  }, []);

  useEffect(() => {
    setLoading(true);
    setError('');
    const params = new URLSearchParams({
      month: String(month),
      year: String(year),
    });
    if (propertyId) params.set('property_id', propertyId);

    apiRequest<DashboardSummary>(`/dashboard?${params.toString()}`)
      .then(setSummary)
      .catch((err) => setError(err instanceof Error ? err.message : 'Failed to load dashboard'))
      .finally(() => setLoading(false));
  }, [month, year, propertyId]);

  return (
    <AppShell>
      <div className="space-y-6">
        {/* Filters & Quick Actions */}
        <div className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4 shadow-sm">
          <div className="flex flex-wrap items-center gap-3">
            <select
              value={month}
              onChange={(e) => setMonth(Number(e.target.value))}
              className="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              {MONTHS.map((m, idx) => (
                <option key={m} value={idx + 1}>
                  {m}
                </option>
              ))}
            </select>
            <select
              value={year}
              onChange={(e) => setYear(Number(e.target.value))}
              className="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              {[2024, 2025, 2026, 2027].map((y) => (
                <option key={y} value={y}>
                  {y}
                </option>
              ))}
            </select>
            {properties.length > 0 && (
              <select
                value={propertyId}
                onChange={(e) => setPropertyId(e.target.value)}
                className="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="">All Properties</option>
                {properties.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.name}
                  </option>
                ))}
              </select>
            )}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Link
              href="/rooms?action=add"
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <Plus className="w-3.5 h-3.5" /> Add Room
            </Link>
            <Link
              href="/tenants?action=add"
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <Plus className="w-3.5 h-3.5" /> Add Tenant
            </Link>
            <Link
              href="/meter-readings"
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
            >
              <Gauge className="w-3.5 h-3.5" /> Enter Meter Reading
            </Link>
            <Link
              href="/bills"
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
            >
              <FileText className="w-3.5 h-3.5" /> Generate Bills
            </Link>
            <Link
              href="/payments?action=add"
              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 text-xs font-semibold text-white hover:bg-indigo-700"
            >
              <IndianRupee className="w-3.5 h-3.5" /> Record Payment
            </Link>
          </div>
        </div>

        {error && (
          <div className="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}

        {loading || !summary ? (
          <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
            {[1, 2, 3, 4].map((n) => (
              <div key={n} className="h-28 bg-white rounded-xl border border-slate-200 animate-pulse" />
            ))}
          </div>
        ) : (
          <>
            {/* Property Overview */}
            <section className="space-y-3">
              <h2 className="text-sm font-semibold text-slate-500 uppercase tracking-wider">
                Property Overview ({summary.filters.period_label})
              </h2>
              <div className="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <StatCard
                  title="Total Rooms"
                  value={summary.property_overview.total_rooms}
                  subtitle={`${summary.property_overview.total_properties} Property`}
                  icon={<DoorClosed className="w-5 h-5" />}
                />
                <StatCard
                  title="Occupied Rooms"
                  value={summary.property_overview.occupied_rooms}
                  accent="emerald"
                  icon={<Users className="w-5 h-5" />}
                />
                <StatCard
                  title="Vacant Rooms"
                  value={summary.property_overview.vacant_rooms}
                  accent="slate"
                  icon={<Building2 className="w-5 h-5" />}
                />
                <StatCard
                  title="Active Tenants"
                  value={summary.property_overview.active_tenants}
                  accent="indigo"
                  icon={<Users className="w-5 h-5" />}
                />
                <StatCard
                  title="Monthly Collection"
                  value={formatCurrency(summary.financial_overview.total_monthly_collection)}
                  accent="emerald"
                  icon={<IndianRupee className="w-5 h-5" />}
                />
              </div>
            </section>

            {/* Rent, Electricity & Financial Overview */}
            <section className="grid grid-cols-1 lg:grid-cols-3 gap-6">
              <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
                <div className="flex items-center justify-between">
                  <h3 className="font-semibold text-slate-800">Monthly Rent Overview</h3>
                  <IndianRupee className="w-4 h-4 text-indigo-600" />
                </div>
                <div className="space-y-2 text-sm">
                  <div className="flex justify-between">
                    <span className="text-slate-500">Expected Rent</span>
                    <span className="font-semibold">{formatCurrency(summary.rent_overview.total_expected_rent)}</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Rent Collected</span>
                    <span className="font-semibold text-emerald-600">
                      {formatCurrency(summary.rent_overview.total_rent_collected)}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Rent Pending</span>
                    <span className="font-semibold text-rose-600">
                      {formatCurrency(summary.rent_overview.total_rent_pending)}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Partially Paid Rent</span>
                    <span className="font-semibold text-amber-600">
                      {formatCurrency(summary.rent_overview.partially_paid_rent)}
                    </span>
                  </div>
                </div>
              </div>

              <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
                <div className="flex items-center justify-between">
                  <h3 className="font-semibold text-slate-800">Electricity Overview</h3>
                  <Zap className="w-4 h-4 text-amber-500" />
                </div>
                <div className="space-y-2 text-sm">
                  <div className="flex justify-between">
                    <span className="text-slate-500">Units Consumed</span>
                    <span className="font-semibold">{summary.electricity_overview.total_units_consumed} kWh</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Total Charges</span>
                    <span className="font-semibold">
                      {formatCurrency(summary.electricity_overview.total_electricity_charges)}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Collected</span>
                    <span className="font-semibold text-emerald-600">
                      {formatCurrency(summary.electricity_overview.electricity_amount_collected)}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Pending</span>
                    <span className="font-semibold text-rose-600">
                      {formatCurrency(summary.electricity_overview.electricity_amount_pending)}
                    </span>
                  </div>
                </div>
              </div>

              <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
                <div className="flex items-center justify-between">
                  <h3 className="font-semibold text-slate-800">Financial Balances</h3>
                  <Wallet className="w-4 h-4 text-purple-600" />
                </div>
                <div className="space-y-2 text-sm">
                  <div className="flex justify-between">
                    <span className="text-slate-500">Total Outstanding Dues</span>
                    <span className="font-semibold text-rose-600">
                      {formatCurrency(summary.financial_overview.total_outstanding_amount)}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Tenant Advance Balance</span>
                    <span className="font-semibold text-indigo-600">
                      {formatCurrency(summary.financial_overview.total_tenant_advance_balance)}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Refundable Advance</span>
                    <span className="font-semibold">
                      {formatCurrency(summary.financial_overview.total_refundable_advance)}
                    </span>
                  </div>
                  <div className="flex justify-between items-center pt-1">
                    <span className="text-slate-500">Missing Meter Readings</span>
                    <span className="inline-flex items-center gap-1 font-semibold text-amber-600">
                      {summary.electricity_overview.rooms_missing_meter_readings_count > 0 && (
                        <AlertTriangle className="w-3.5 h-3.5" />
                      )}
                      {summary.electricity_overview.rooms_missing_meter_readings_count} Room(s)
                    </span>
                  </div>
                </div>
              </div>
            </section>

            {/* Income Chart */}
            <section className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
              <h3 className="font-semibold text-slate-800 mb-4">6-Month Income Summary</h3>
              <div className="h-72">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={summary.monthly_income_summary}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                    <XAxis dataKey="label" tick={{ fontSize: 12 }} />
                    <YAxis tick={{ fontSize: 12 }} />
                    <Tooltip />
                    <Legend />
                    <Bar dataKey="rent_collected" name="Rent Collected" fill="#4f46e5" radius={[6, 6, 0, 0]} />
                    <Bar
                      dataKey="electricity_collected"
                      name="Electricity Collected"
                      fill="#10b981"
                      radius={[6, 6, 0, 0]}
                    />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            </section>

            {/* Room-wise Payment Status */}
            <section className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
              <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 className="font-semibold text-slate-800">Room-wise Payment Status</h3>
                <span className="text-xs text-slate-500">{summary.filters.period_label}</span>
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-sm text-left">
                  <thead className="bg-slate-50 text-slate-600 text-xs uppercase">
                    <tr>
                      <th className="px-6 py-3">Room</th>
                      <th className="px-6 py-3">Tenant</th>
                      <th className="px-6 py-3 text-right">Rent</th>
                      <th className="px-6 py-3 text-right">Electricity</th>
                      <th className="px-6 py-3">Rent Status</th>
                      <th className="px-6 py-3">Electricity Status</th>
                      <th className="px-6 py-3 text-right">Balance</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {summary.room_wise_status.length === 0 ? (
                      <tr>
                        <td colSpan={7} className="px-6 py-8 text-center text-slate-500">
                          No rooms configured yet. Add your first room to get started.
                        </td>
                      </tr>
                    ) : (
                      summary.room_wise_status.map((row) => (
                        <tr key={row.room_id} className="hover:bg-slate-50/70">
                          <td className="px-6 py-3.5 font-semibold text-slate-900">
                            <Link href={`/rooms/detail?id=${row.room_id}`} className="text-indigo-600 hover:underline">
                              Room {row.room_number}
                            </Link>
                          </td>
                          <td className="px-6 py-3.5 text-slate-700">
                            {row.tenant_name ? (
                              <Link href={`/tenants/detail?id=${row.tenant_id}`} className="hover:underline">
                                {row.tenant_name}
                              </Link>
                            ) : (
                              <span className="text-slate-400">Vacant</span>
                            )}
                          </td>
                          <td className="px-6 py-3.5 text-right font-medium">{formatCurrency(row.rent)}</td>
                          <td className="px-6 py-3.5 text-right font-medium">{formatCurrency(row.electricity)}</td>
                          <td className="px-6 py-3.5">
                            <StatusBadge status={row.rent_status} />
                          </td>
                          <td className="px-6 py-3.5">
                            <StatusBadge status={row.electricity_status} />
                          </td>
                          <td className="px-6 py-3.5 text-right font-semibold text-slate-900">
                            {formatCurrency(row.remaining_balance)}
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </section>
          </>
        )}
      </div>
    </AppShell>
  );
}
