'use client';

import React, { useEffect, useState } from 'react';
import { useParams } from 'next/navigation';
import Link from 'next/link';
import { ArrowLeft } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiRequest, formatCurrency } from '@/services/api';
import type { MeterReading, MonthlyBill, Payment, Room, Tenancy } from '@/types';

interface RoomHistoryPayload {
  room: Room;
  tenancies: Tenancy[];
  bills: MonthlyBill[];
  payments: Payment[];
  meter_readings: MeterReading[];
}

export default function RoomDetailPage() {
  const params = useParams();
  const roomId = params?.id;
  const [data, setData] = useState<RoomHistoryPayload | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    if (!roomId) return;
    apiRequest<RoomHistoryPayload>(`/rooms/${roomId}/history`)
      .then(setData)
      .finally(() => setLoading(false));
  }, [roomId]);

  return (
    <AppShell>
      <div className="space-y-6">
        <Link href="/rooms" className="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:underline">
          <ArrowLeft className="w-4 h-4" /> Back to Rooms
        </Link>

        {loading || !data ? (
          <div className="h-40 bg-white rounded-2xl border border-slate-200 animate-pulse" />
        ) : (
          <>
            <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-wrap justify-between gap-4">
              <div>
                <h2 className="text-2xl font-bold text-slate-900">Room {data.room.room_number}</h2>
                <p className="text-sm text-slate-500">
                  {data.room.property?.name} • Floor {data.room.floor_number || '-'}
                </p>
              </div>
              <div className="flex items-center gap-4">
                <div className="text-right">
                  <p className="text-xs text-slate-500">Default Rent</p>
                  <p className="text-lg font-bold text-slate-900">{formatCurrency(data.room.monthly_rent)}</p>
                </div>
                <StatusBadge status={data.room.status} />
              </div>
            </div>

            {/* Tenancy History */}
            <section className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
              <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
                Tenancy History (Current &amp; Previous Tenants)
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-sm text-left">
                  <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                    <tr>
                      <th className="px-6 py-3">Tenant</th>
                      <th className="px-6 py-3">Move-in</th>
                      <th className="px-6 py-3">Move-out</th>
                      <th className="px-6 py-3 text-right">Rent</th>
                      <th className="px-6 py-3 text-right">Opening → Closing Meter</th>
                      <th className="px-6 py-3">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.tenancies.map((t) => (
                      <tr key={t.id}>
                        <td className="px-6 py-3 font-medium">
                          <Link href={`/tenants/${t.tenant_id}`} className="text-indigo-600 hover:underline">
                            {t.tenant?.full_name}
                          </Link>
                        </td>
                        <td className="px-6 py-3">{t.move_in_date?.slice(0, 10)}</td>
                        <td className="px-6 py-3">{t.move_out_date ? t.move_out_date.slice(0, 10) : 'Current'}</td>
                        <td className="px-6 py-3 text-right">{formatCurrency(t.monthly_rent)}</td>
                        <td className="px-6 py-3 text-right">
                          {t.opening_meter_reading} → {t.closing_meter_reading ?? '-'}
                        </td>
                        <td className="px-6 py-3">
                          <StatusBadge status={t.status} />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>

            {/* Bills & Meter Readings */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
              <section className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
                  Monthly Bills History
                </div>
                <div className="overflow-x-auto">
                  <table className="w-full text-sm text-left">
                    <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                      <tr>
                        <th className="px-4 py-3">Period</th>
                        <th className="px-4 py-3">Tenant</th>
                        <th className="px-4 py-3 text-right">Total</th>
                        <th className="px-4 py-3 text-right">Due</th>
                        <th className="px-4 py-3">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {data.bills.map((b) => (
                        <tr key={b.id}>
                          <td className="px-4 py-3 font-medium">{b.billing_month}/{b.billing_year}</td>
                          <td className="px-4 py-3">{b.tenant?.full_name}</td>
                          <td className="px-4 py-3 text-right">{formatCurrency(b.total_payable)}</td>
                          <td className="px-4 py-3 text-right">{formatCurrency(b.remaining_balance)}</td>
                          <td className="px-4 py-3"><StatusBadge status={b.status} /></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
                  Electricity Reading History
                </div>
                <div className="overflow-x-auto">
                  <table className="w-full text-sm text-left">
                    <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                      <tr>
                        <th className="px-4 py-3">Date</th>
                        <th className="px-4 py-3">Type</th>
                        <th className="px-4 py-3 text-right">Prev → Curr</th>
                        <th className="px-4 py-3 text-right">Units</th>
                        <th className="px-4 py-3 text-right">Amount</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {data.meter_readings.map((r) => (
                        <tr key={r.id}>
                          <td className="px-4 py-3">{r.reading_date?.slice(0, 10)}</td>
                          <td className="px-4 py-3 capitalize">{r.reading_type}</td>
                          <td className="px-4 py-3 text-right">{r.previous_reading} → {r.current_reading}</td>
                          <td className="px-4 py-3 text-right">{r.units_consumed}</td>
                          <td className="px-4 py-3 text-right">{formatCurrency(r.total_amount)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>
            </div>
          </>
        )}
      </div>
    </AppShell>
  );
}
