'use client';

import React, { useEffect, useState } from 'react';
import { Download, Printer } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { apiRequest, downloadAuthorizedFile, formatCurrency } from '@/services/api';

type ReportTab = 'monthly' | 'pending' | 'electricity' | 'rooms' | 'tenants';

export default function ReportsPage() {
  const now = new Date();
  const [tab, setTab] = useState<ReportTab>('monthly');
  const [month, setMonth] = useState(now.getMonth() + 1);
  const [year, setYear] = useState(now.getFullYear());
  const [data, setData] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(true);

  async function load() {
    setLoading(true);
    try {
      const qs = `?month=${month}&year=${year}`;
      const res = await apiRequest<Record<string, unknown>>(`/reports/${tab}${qs}`);
      setData(res);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tab, month, year]);

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4 no-print">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Financial &amp; Occupancy Reports</h2>
            <p className="text-sm text-slate-500">
              Export to Excel (.xlsx), CSV, PDF or print directly
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <input type="number" min={1} max={12} value={month} onChange={(e) => setMonth(Number(e.target.value))} className="w-20 rounded-xl border px-3 py-2 text-sm bg-white" />
            <input type="number" min={2020} max={2100} value={year} onChange={(e) => setYear(Number(e.target.value))} className="w-24 rounded-xl border px-3 py-2 text-sm bg-white" />
            <button
              type="button"
              onClick={() => downloadAuthorizedFile(`/reports/export/excel?type=${tab}&month=${month}&year=${year}`, `report-${tab}.xlsx`)}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-600 text-white text-xs font-semibold"
            >
              <Download className="w-3.5 h-3.5" /> Excel
            </button>
            <button
              type="button"
              onClick={() => downloadAuthorizedFile(`/reports/export/csv?type=${tab}&month=${month}&year=${year}`, `report-${tab}.csv`)}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold"
            >
              <Download className="w-3.5 h-3.5" /> CSV
            </button>
            <button
              type="button"
              onClick={() => downloadAuthorizedFile(`/reports/export/pdf?type=${tab}&month=${month}&year=${year}`, `report-${tab}.pdf`)}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold"
            >
              <Download className="w-3.5 h-3.5" /> PDF
            </button>
            <button
              type="button"
              onClick={() => window.print()}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold"
            >
              <Printer className="w-3.5 h-3.5" /> Print
            </button>
          </div>
        </div>

        <div className="flex flex-wrap gap-2 no-print">
          {(
            [
              ['monthly', 'Monthly Income & Collection'],
              ['pending', 'Pending Dues'],
              ['electricity', 'Electricity & Readings'],
              ['rooms', 'Room Occupancy & Payments'],
              ['tenants', 'Tenant Payments & Advance'],
            ] as [ReportTab, string][]
          ).map(([key, label]) => (
            <button
              key={key}
              type="button"
              onClick={() => setTab(key)}
              className={`px-4 py-2 rounded-xl text-sm font-semibold transition ${
                tab === key ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700'
              }`}
            >
              {label}
            </button>
          ))}
        </div>

        {loading || !data ? (
          <div className="h-48 bg-white rounded-2xl border animate-pulse" />
        ) : (
          <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            {tab === 'monthly' && (
              <>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                  <div className="p-4 rounded-xl bg-slate-50">
                    <p className="text-xs text-slate-500">Rent Collected</p>
                    <p className="text-lg font-bold">{formatCurrency((data.summary as Record<string, number>)?.rent_collected)}</p>
                  </div>
                  <div className="p-4 rounded-xl bg-slate-50">
                    <p className="text-xs text-slate-500">Electricity Collected</p>
                    <p className="text-lg font-bold">{formatCurrency((data.summary as Record<string, number>)?.electricity_collected)}</p>
                  </div>
                  <div className="p-4 rounded-xl bg-slate-50">
                    <p className="text-xs text-slate-500">Total Cash Received</p>
                    <p className="text-lg font-bold text-emerald-600">{formatCurrency((data.summary as Record<string, number>)?.total_cash_received)}</p>
                  </div>
                  <div className="p-4 rounded-xl bg-slate-50">
                    <p className="text-xs text-slate-500">Remaining Balance</p>
                    <p className="text-lg font-bold text-rose-600">{formatCurrency((data.summary as Record<string, number>)?.total_remaining)}</p>
                  </div>
                </div>
                <div className="overflow-x-auto">
                  <table className="w-full text-sm text-left">
                    <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                      <tr>
                        <th className="px-4 py-3">Bill</th>
                        <th className="px-4 py-3">Room</th>
                        <th className="px-4 py-3">Tenant</th>
                        <th className="px-4 py-3 text-right">Rent</th>
                        <th className="px-4 py-3 text-right">Elec</th>
                        <th className="px-4 py-3 text-right">Paid</th>
                        <th className="px-4 py-3 text-right">Remaining</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y">
                      {((data.bills as Array<Record<string, unknown>>) || []).map((b) => (
                        <tr key={String(b.id)}>
                          <td className="px-4 py-2.5 font-mono text-xs">{String(b.bill_number)}</td>
                          <td className="px-4 py-2.5">Room {(b.room as Record<string, string>)?.room_number}</td>
                          <td className="px-4 py-2.5">{(b.tenant as Record<string, string>)?.full_name}</td>
                          <td className="px-4 py-2.5 text-right">{formatCurrency(b.rent_amount as number)}</td>
                          <td className="px-4 py-2.5 text-right">{formatCurrency(b.electricity_amount as number)}</td>
                          <td className="px-4 py-2.5 text-right text-emerald-600">{formatCurrency(b.total_paid as number)}</td>
                          <td className="px-4 py-2.5 text-right font-semibold text-rose-600">{formatCurrency(b.remaining_balance as number)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </>
            )}

            {tab === 'pending' && (
              <div className="overflow-x-auto">
                <p className="text-sm font-semibold mb-3">
                  Total Pending Dues: <span className="text-rose-600">{formatCurrency(data.total_pending as number)}</span>
                </p>
                <table className="w-full text-sm text-left">
                  <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Bill</th>
                      <th className="px-4 py-3">Room</th>
                      <th className="px-4 py-3">Tenant</th>
                      <th className="px-4 py-3">Period</th>
                      <th className="px-4 py-3 text-right">Pending</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y">
                    {((data.items as Array<Record<string, unknown>>) || []).map((b) => (
                      <tr key={String(b.id)}>
                        <td className="px-4 py-2.5 font-mono text-xs">{String(b.bill_number)}</td>
                        <td className="px-4 py-2.5">Room {(b.room as Record<string, string>)?.room_number}</td>
                        <td className="px-4 py-2.5">{(b.tenant as Record<string, string>)?.full_name}</td>
                        <td className="px-4 py-2.5">{String(b.billing_month)}/{String(b.billing_year)}</td>
                        <td className="px-4 py-2.5 text-right font-bold text-rose-600">{formatCurrency(b.remaining_balance as number)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            {tab === 'electricity' && (
              <div className="overflow-x-auto">
                <p className="text-sm font-semibold mb-3">
                  Total Units: {String(data.total_units)} kWh • Total Charges: {formatCurrency(data.total_charges as number)}
                </p>
                <table className="w-full text-sm text-left">
                  <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Date</th>
                      <th className="px-4 py-3">Room</th>
                      <th className="px-4 py-3 text-right">Prev → Curr</th>
                      <th className="px-4 py-3 text-right">Units</th>
                      <th className="px-4 py-3 text-right">Amount</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y">
                    {((data.readings as Array<Record<string, unknown>>) || []).map((r) => (
                      <tr key={String(r.id)}>
                        <td className="px-4 py-2.5">{String(r.reading_date).slice(0, 10)}</td>
                        <td className="px-4 py-2.5">Room {(r.room as Record<string, string>)?.room_number}</td>
                        <td className="px-4 py-2.5 text-right">{String(r.previous_reading)} → {String(r.current_reading)}</td>
                        <td className="px-4 py-2.5 text-right">{String(r.units_consumed)}</td>
                        <td className="px-4 py-2.5 text-right font-semibold">{formatCurrency(r.total_amount as number)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            {tab === 'rooms' && (
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Room</th>
                    <th className="px-4 py-3">Status</th>
                    <th className="px-4 py-3">Current Tenant</th>
                    <th className="px-4 py-3 text-right">Billed</th>
                    <th className="px-4 py-3 text-right">Collected</th>
                    <th className="px-4 py-3 text-right">Pending</th>
                  </tr>
                </thead>
                <tbody className="divide-y">
                  {((data.rooms as Array<Record<string, unknown>>) || []).map((r) => (
                    <tr key={String(r.room_id)}>
                      <td className="px-4 py-2.5 font-semibold">Room {String(r.room_number)}</td>
                      <td className="px-4 py-2.5 capitalize">{String(r.status)}</td>
                      <td className="px-4 py-2.5">{String(r.current_tenant || '-')}</td>
                      <td className="px-4 py-2.5 text-right">{formatCurrency(r.total_billed as number)}</td>
                      <td className="px-4 py-2.5 text-right text-emerald-600">{formatCurrency(r.total_collected as number)}</td>
                      <td className="px-4 py-2.5 text-right text-rose-600">{formatCurrency(r.pending_dues as number)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}

            {tab === 'tenants' && (
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Tenant</th>
                    <th className="px-4 py-3">Mobile</th>
                    <th className="px-4 py-3">Current Room</th>
                    <th className="px-4 py-3 text-right">Total Paid</th>
                    <th className="px-4 py-3 text-right">Pending</th>
                    <th className="px-4 py-3 text-right">Advance</th>
                  </tr>
                </thead>
                <tbody className="divide-y">
                  {((data.tenants as Array<Record<string, unknown>>) || []).map((t) => (
                    <tr key={String(t.tenant_id)}>
                      <td className="px-4 py-2.5 font-semibold">{String(t.full_name)}</td>
                      <td className="px-4 py-2.5">{String(t.mobile)}</td>
                      <td className="px-4 py-2.5">{t.current_room ? `Room ${t.current_room}` : 'Moved Out'}</td>
                      <td className="px-4 py-2.5 text-right text-emerald-600">{formatCurrency(t.total_paid as number)}</td>
                      <td className="px-4 py-2.5 text-right text-rose-600">{formatCurrency(t.pending_dues as number)}</td>
                      <td className="px-4 py-2.5 text-right font-semibold text-indigo-600">{formatCurrency(t.advance_balance as number)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        )}
      </div>
    </AppShell>
  );
}
