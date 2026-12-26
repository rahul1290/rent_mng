'use client';

import React, { useEffect, useState } from 'react';
import { AlertTriangle, Edit, Gauge, Plus, RefreshCw } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { apiRequest, formatCurrency } from '@/services/api';
import type { ElectricityMeter, MeterReading, Room } from '@/types';

interface MeterReadingsResponse {
  meter: ElectricityMeter;
  suggested_previous_reading: number;
  applicable_rate: number;
  readings: MeterReading[];
}

export default function MeterReadingsPage() {
  const now = new Date();
  const [meters, setMeters] = useState<ElectricityMeter[]>([]);
  const [rooms, setRooms] = useState<Room[]>([]);
  const [selectedMeterId, setSelectedMeterId] = useState<string>('');
  const [detail, setDetail] = useState<MeterReadingsResponse | null>(null);
  const [missingRooms, setMissingRooms] = useState<Room[]>([]);
  const [month, setMonth] = useState(now.getMonth() + 1);
  const [year, setYear] = useState(now.getFullYear());
  const [loadingMeters, setLoadingMeters] = useState(true);
  const [error, setError] = useState('');

  const [readingDate, setReadingDate] = useState(now.toISOString().slice(0, 10));
  const [previousReading, setPreviousReading] = useState('');
  const [currentReading, setCurrentReading] = useState('');
  const [ratePerUnit, setRatePerUnit] = useState('');
  const [maintenanceAmount, setMaintenanceAmount] = useState('0');
  const [remarks, setRemarks] = useState('');
  const [message, setMessage] = useState('');

  const [editReading, setEditReading] = useState<MeterReading | null>(null);
  const [editMonth, setEditMonth] = useState(month);
  const [editYear, setEditYear] = useState(year);
  const [editReadingDate, setEditReadingDate] = useState('');
  const [editPrev, setEditPrev] = useState('');
  const [editCurr, setEditCurr] = useState('');
  const [editRate, setEditRate] = useState('');
  const [editMaint, setEditMaint] = useState('0');
  const [editRemarks, setEditRemarks] = useState('');
  const [preview, setPreview] = useState<{
    previous_reading: number;
    current_reading: number;
    units_consumed: number;
    rate_per_unit: number;
    total_amount: number;
    maintenance_amount: number;
    grand_total: number;
    is_high_consumption: boolean;
  } | null>(null);

  const [eventModalOpen, setEventModalOpen] = useState(false);
  const [eventType, setEventType] = useState<'replaced' | 'reset'>('replaced');
  const [newMeterNumber, setNewMeterNumber] = useState('');
  const [finalOldReading, setFinalOldReading] = useState('');
  const [initialNewReading, setInitialNewReading] = useState('0');
  const [eventReason, setEventReason] = useState('');

  const [addMeterOpen, setAddMeterOpen] = useState(false);
  const [addMeterRoomId, setAddMeterRoomId] = useState('');
  const [addMeterNumber, setAddMeterNumber] = useState('');
  const [addMeterInitial, setAddMeterInitial] = useState('0');

  async function loadMeters() {
    setLoadingMeters(true);
    try {
      const [mData, missData, rData] = await Promise.all([
        apiRequest<ElectricityMeter[]>('/meters'),
        apiRequest<Room[]>(`/meters/missing-readings?month=${month}&year=${year}`),
        apiRequest<Room[]>('/rooms'),
      ]);
      const active = mData.filter((m) => m.status === 'active');
      setMeters(active);
      setMissingRooms(missData);
      setRooms(rData);
      if (active.length > 0 && (!selectedMeterId || !active.some((m) => String(m.id) === selectedMeterId))) {
        setSelectedMeterId(String(active[0].id));
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load meters');
    } finally {
      setLoadingMeters(false);
    }
  }

  async function loadMeterDetail(id: string) {
    if (!id) return;
    try {
      const res = await apiRequest<MeterReadingsResponse>(
        `/meters/${id}/readings?reading_date=${readingDate}&month=${month}&year=${year}`
      );
      setDetail(res);
      setPreviousReading(String(res.suggested_previous_reading));
      setRatePerUnit(String(res.applicable_rate));
      setPreview(null);
      setCurrentReading('');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load meter readings');
    }
  }

  useEffect(() => {
    loadMeters();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [month, year]);

  useEffect(() => {
    if (selectedMeterId) {
      loadMeterDetail(selectedMeterId);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedMeterId, month, year, readingDate]);

  async function handlePreview() {
    if (!selectedMeterId || !currentReading) return;
    setError('');
    try {
      const p = await apiRequest<typeof preview>(`/meters/${selectedMeterId}/readings/preview`, {
        method: 'POST',
        body: JSON.stringify({
          previous_reading: previousReading !== '' ? Number(previousReading) : undefined,
          current_reading: Number(currentReading),
          reading_date: readingDate,
          billing_month: month,
          billing_year: year,
          rate_per_unit: ratePerUnit !== '' ? Number(ratePerUnit) : undefined,
          maintenance_amount: maintenanceAmount !== '' ? Number(maintenanceAmount) : 0,
        }),
      });
      setPreview(p);
    } catch (err) {
      setPreview(null);
      setError(err instanceof Error ? err.message : 'Invalid reading');
    }
  }

  async function handleSaveReading(e: React.FormEvent) {
    e.preventDefault();
    if (!selectedMeterId || !currentReading) return;
    setError('');
    setMessage('');
    try {
      await apiRequest(`/meters/${selectedMeterId}/readings`, {
        method: 'POST',
        body: JSON.stringify({
          reading_date: readingDate,
          billing_month: month,
          billing_year: year,
          previous_reading: previousReading !== '' ? Number(previousReading) : undefined,
          current_reading: Number(currentReading),
          rate_per_unit: ratePerUnit !== '' ? Number(ratePerUnit) : undefined,
          maintenance_amount: maintenanceAmount !== '' ? Number(maintenanceAmount) : 0,
          remarks: remarks || null,
        }),
      });
      setRemarks('');
      setMaintenanceAmount('0');
      setMessage('Meter reading saved.');
      await loadMeterDetail(selectedMeterId);
      await loadMeters();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to save reading');
    }
  }

  function openEditReading(r: MeterReading) {
    setEditReading(r);
    setEditMonth(r.billing_month);
    setEditYear(r.billing_year);
    setEditReadingDate(r.reading_date?.slice(0, 10) || '');
    setEditPrev(String(r.previous_reading));
    setEditCurr(String(r.current_reading));
    setEditRate(String(r.rate_per_unit));
    setEditMaint(String(r.maintenance_amount ?? 0));
    setEditRemarks(r.remarks || '');
  }

  async function handleUpdateReading(e: React.FormEvent) {
    e.preventDefault();
    if (!editReading) return;
    setError('');
    setMessage('');
    try {
      const res = await apiRequest<{ reading: MeterReading; synced_bill?: { bill_number: string; total_payable: number } | null }>(
        `/meters/readings/${editReading.id}`,
        {
          method: 'PUT',
          body: JSON.stringify({
            reading_date: editReadingDate,
            billing_month: Number(editMonth),
            billing_year: Number(editYear),
            previous_reading: Number(editPrev),
            current_reading: Number(editCurr),
            rate_per_unit: Number(editRate),
            maintenance_amount: Number(editMaint || 0),
            remarks: editRemarks || null,
          }),
        }
      );
      setEditReading(null);
      setMessage(
        res.synced_bill
          ? `Meter reading updated and bill ${res.synced_bill.bill_number} recalculated (${formatCurrency(res.synced_bill.total_payable)}).`
          : 'Meter reading updated successfully.'
      );
      await loadMeterDetail(selectedMeterId);
      await loadMeters();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to update meter reading');
    }
  }

  async function handleMeterEvent(e: React.FormEvent) {
    e.preventDefault();
    if (!selectedMeterId) return;
    setError('');
    try {
      await apiRequest(`/meters/${selectedMeterId}/events`, {
        method: 'POST',
        body: JSON.stringify({
          event_type: eventType,
          event_date: readingDate,
          new_meter_number: eventType === 'replaced' ? newMeterNumber : undefined,
          final_old_reading: finalOldReading ? Number(finalOldReading) : undefined,
          initial_new_reading: Number(initialNewReading || 0),
          reason: eventReason,
        }),
      });
      setEventModalOpen(false);
      setSelectedMeterId('');
      await loadMeters();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to record meter event');
    }
  }

  async function handleAddMeter(e: React.FormEvent) {
    e.preventDefault();
    const room = rooms.find((r) => String(r.id) === addMeterRoomId);
    if (!room) return;
    setError('');
    try {
      const created = await apiRequest<ElectricityMeter>('/meters', {
        method: 'POST',
        body: JSON.stringify({
          property_id: room.property_id,
          room_id: room.id,
          meter_number: addMeterNumber.trim(),
          initial_reading: Number(addMeterInitial || 0),
        }),
      });
      setAddMeterOpen(false);
      setAddMeterNumber('');
      setAddMeterInitial('0');
      setSelectedMeterId(String(created.id));
      await loadMeters();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to add meter');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Electricity Meter Readings</h2>
            <p className="text-sm text-slate-500">
              Automatic previous reading lookup, slab rate adjustment, maintenance amount &amp; history
            </p>
          </div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setAddMeterOpen(true)}
              className="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
            >
              <Plus className="w-4 h-4" /> Add Meter
            </button>
            {selectedMeterId && (
              <button
                type="button"
                onClick={() => setEventModalOpen(true)}
                className="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50"
              >
                <RefreshCw className="w-4 h-4" /> Meter Replace / Reset
              </button>
            )}
          </div>
        </div>

        {missingRooms.length > 0 && (
          <div className="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-sm flex items-start gap-3">
            <AlertTriangle className="w-5 h-5 shrink-0 mt-0.5 text-amber-600" />
            <div>
              <p className="font-semibold">
                {missingRooms.length} occupied room(s) missing meter reading for {month}/{year}:
              </p>
              <p className="text-xs mt-1">
                {missingRooms.map((r) => `Room ${r.room_number}`).join(', ')}
              </p>
            </div>
          </div>
        )}

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}
        {message && (
          <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
            {message}
          </div>
        )}

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form
            onSubmit={handleSaveReading}
            className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4 lg:col-span-1"
          >
            <div className="flex items-center gap-2 font-semibold text-slate-900">
              <Gauge className="w-5 h-5 text-indigo-600" />
              Record Monthly Reading
            </div>

            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Room / Meter *</label>
              <select
                required
                value={selectedMeterId}
                onChange={(e) => setSelectedMeterId(e.target.value)}
                disabled={loadingMeters}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="">
                  {loadingMeters
                    ? 'Loading room meters...'
                    : meters.length === 0
                    ? 'No meters found — click Add Meter'
                    : 'Select room meter...'}
                </option>
                {meters.map((m) => (
                  <option key={m.id} value={m.id}>
                    Room {m.room?.room_number || '-'} ({m.meter_number})
                    {m.room?.active_tenancy?.tenant?.full_name
                      ? ` - ${m.room.active_tenancy.tenant.full_name}`
                      : ''}
                  </option>
                ))}
              </select>
            </div>

            {detail && (
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                <div className="flex justify-between">
                  <span className="text-slate-500">Current Tenant</span>
                  <span className="font-semibold text-slate-800">
                    {detail.meter.room?.active_tenancy?.tenant?.full_name || 'Vacant'}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Previous Approved Reading</span>
                  <span className="font-semibold text-slate-900">{detail.suggested_previous_reading}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Property Rate ({month}/{year})</span>
                  <span className="font-semibold text-indigo-600">
                    {formatCurrency(detail.applicable_rate)}/unit
                  </span>
                </div>
              </div>
            )}

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Month *</label>
                <input
                  type="number"
                  min={1}
                  max={12}
                  value={month}
                  onChange={(e) => setMonth(Number(e.target.value))}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Year *</label>
                <input
                  type="number"
                  min={2020}
                  max={2100}
                  value={year}
                  onChange={(e) => setYear(Number(e.target.value))}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </div>

            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Reading Date *</label>
              <input
                type="date"
                required
                value={readingDate}
                onChange={(e) => setReadingDate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Previous Reading *</label>
                <input
                  type="number"
                  step="0.01"
                  required
                  value={previousReading}
                  onChange={(e) => setPreviousReading(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Current Reading *</label>
                <input
                  type="number"
                  step="0.01"
                  required
                  value={currentReading}
                  onChange={(e) => setCurrentReading(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </div>
            <button
              type="button"
              onClick={handlePreview}
              className="w-full py-2 rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 text-xs font-semibold"
            >
              Preview Units &amp; Charges
            </button>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Rate / Unit (₹) *</label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  required
                  value={ratePerUnit}
                  onChange={(e) => setRatePerUnit(e.target.value)}
                  placeholder="8 or 8.5"
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Maintenance (₹)</label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={maintenanceAmount}
                  onChange={(e) => setMaintenanceAmount(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </div>

            {preview && (
              <div className="p-3 rounded-xl bg-indigo-50 border border-indigo-200 text-xs space-y-1">
                <div className="flex justify-between">
                  <span>Units Consumed</span>
                  <span className="font-bold">{preview.units_consumed} units</span>
                </div>
                <div className="flex justify-between">
                  <span>Rate Applied</span>
                  <span>{formatCurrency(preview.rate_per_unit)}/unit</span>
                </div>
                <div className="flex justify-between">
                  <span>Electricity Charges</span>
                  <span>{formatCurrency(preview.total_amount)}</span>
                </div>
                <div className="flex justify-between">
                  <span>Maintenance Amount</span>
                  <span>{formatCurrency(preview.maintenance_amount)}</span>
                </div>
                <div className="flex justify-between text-sm font-bold text-indigo-700 pt-1 border-t border-indigo-200">
                  <span>Total (Elec + Maint)</span>
                  <span>{formatCurrency(preview.grand_total)}</span>
                </div>
                {preview.is_high_consumption && (
                  <p className="text-amber-700 font-semibold pt-1">
                    Warning: Unusually high consumption compared to prior months.
                  </p>
                )}
              </div>
            )}

            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
              <input
                type="text"
                value={remarks}
                onChange={(e) => setRemarks(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>

            <button
              type="submit"
              disabled={!selectedMeterId}
              className="w-full py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 inline-flex items-center justify-center gap-2 disabled:opacity-50"
            >
              <Plus className="w-4 h-4" /> Save Meter Reading
            </button>
          </form>

          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
            <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
              Meter Reading History {detail ? `– ${detail.meter.meter_number}` : ''}
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Date / Period</th>
                    <th className="px-4 py-3">Tenant</th>
                    <th className="px-4 py-3 text-right">Prev → Curr</th>
                    <th className="px-4 py-3 text-right">Units @ Rate</th>
                    <th className="px-4 py-3 text-right">Elec Amt</th>
                    <th className="px-4 py-3 text-right">Maint</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {!detail || detail.readings.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="px-4 py-8 text-center text-slate-500">
                        No readings recorded for this meter yet.
                      </td>
                    </tr>
                  ) : (
                    detail.readings.map((r) => (
                      <tr key={r.id}>
                        <td className="px-4 py-3">
                          <span className="block">{r.reading_date?.slice(0, 10)}</span>
                          <span className="text-xs text-slate-400">{r.billing_month}/{r.billing_year} • {r.reading_type}</span>
                        </td>
                        <td className="px-4 py-3">{r.tenancy?.tenant?.full_name || '-'}</td>
                        <td className="px-4 py-3 text-right">{r.previous_reading} → {r.current_reading}</td>
                        <td className="px-4 py-3 text-right">
                          {r.units_consumed} @ {formatCurrency(r.rate_per_unit)}
                        </td>
                        <td className="px-4 py-3 text-right font-semibold">{formatCurrency(r.total_amount)}</td>
                        <td className="px-4 py-3 text-right text-slate-600">{formatCurrency(r.maintenance_amount ?? 0)}</td>
                        <td className="px-4 py-3 text-right whitespace-nowrap">
                          {r.has_paid_bill ? (
                            <span className="text-[11px] font-medium px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700">
                              Paid
                            </span>
                          ) : (
                            <button
                              type="button"
                              onClick={() => openEditReading(r)}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-medium hover:bg-slate-200"
                            >
                              <Edit className="w-3.5 h-3.5" /> Edit
                            </button>
                          )}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <Modal open={addMeterOpen} onClose={() => setAddMeterOpen(false)} title="Assign Electricity Meter to Room">
        <form onSubmit={handleAddMeter} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Room *</label>
            <select
              required
              value={addMeterRoomId}
              onChange={(e) => {
                setAddMeterRoomId(e.target.value);
                const rm = rooms.find((item) => String(item.id) === e.target.value);
                if (rm && !addMeterNumber) {
                  setAddMeterNumber(`MTR-${rm.property_id}-${rm.room_number}`);
                }
              }}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              <option value="">Select room...</option>
              {rooms.map((r) => (
                <option key={r.id} value={r.id}>
                  Room {r.room_number} ({r.property?.name || 'Property'})
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Meter Number *</label>
            <input
              type="text"
              required
              placeholder="e.g. MTR-101"
              value={addMeterNumber}
              onChange={(e) => setAddMeterNumber(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Initial Meter Reading</label>
            <input
              type="number"
              step="0.01"
              value={addMeterInitial}
              onChange={(e) => setAddMeterInitial(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setAddMeterOpen(false)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Save Meter
            </button>
          </div>
        </form>
      </Modal>

      <Modal open={eventModalOpen} onClose={() => setEventModalOpen(false)} title="Meter Replacement / Reset">
        <form onSubmit={handleMeterEvent} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Event Type</label>
            <select
              value={eventType}
              onChange={(e) => setEventType(e.target.value as 'replaced' | 'reset')}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              <option value="replaced">Meter Replaced</option>
              <option value="reset">Meter Reset</option>
            </select>
          </div>
          {eventType === 'replaced' && (
            <>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">New Meter Number *</label>
                <input
                  type="text"
                  required
                  value={newMeterNumber}
                  onChange={(e) => setNewMeterNumber(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Final Reading on Old Meter</label>
                <input
                  type="number"
                  step="0.01"
                  value={finalOldReading}
                  onChange={(e) => setFinalOldReading(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </>
          )}
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Initial / Reset Reading</label>
            <input
              type="number"
              step="0.01"
              value={initialNewReading}
              onChange={(e) => setInitialNewReading(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Reason *</label>
            <input
              type="text"
              required
              value={eventReason}
              onChange={(e) => setEventReason(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setEventModalOpen(false)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Record Event
            </button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(editReading)} onClose={() => setEditReading(null)} title={`Edit Meter Reading (${editMonth}/${editYear})`}>
        <form onSubmit={handleUpdateReading} className="space-y-4">
          <div className="grid grid-cols-3 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Month *</label>
              <input
                type="number"
                min={1}
                max={12}
                required
                value={editMonth}
                onChange={(e) => setEditMonth(Number(e.target.value))}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Year *</label>
              <input
                type="number"
                min={2020}
                max={2100}
                required
                value={editYear}
                onChange={(e) => setEditYear(Number(e.target.value))}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Reading Date *</label>
              <input
                type="date"
                required
                value={editReadingDate}
                onChange={(e) => setEditReadingDate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Previous Reading *</label>
              <input
                type="number"
                step="0.01"
                required
                value={editPrev}
                onChange={(e) => setEditPrev(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Current Reading *</label>
              <input
                type="number"
                step="0.01"
                required
                value={editCurr}
                onChange={(e) => setEditCurr(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Rate / Unit (₹) *</label>
              <input
                type="number"
                step="0.01"
                min="0"
                required
                value={editRate}
                onChange={(e) => setEditRate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Maintenance (₹)</label>
              <input
                type="number"
                step="0.01"
                min="0"
                value={editMaint}
                onChange={(e) => setEditMaint(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
            <input
              type="text"
              value={editRemarks}
              onChange={(e) => setEditRemarks(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
            <div className="flex justify-between">
              <span>Recalculated Units</span>
              <span className="font-semibold">
                {Math.max(0, (Number(editCurr || 0) - Number(editPrev || 0))).toFixed(2)} units
              </span>
            </div>
            <div className="flex justify-between font-bold text-indigo-700">
              <span>New Elec + Maint</span>
              <span>
                {formatCurrency(
                  Math.max(0, Number(editCurr || 0) - Number(editPrev || 0)) * Number(editRate || 0) +
                    Number(editMaint || 0)
                )}
              </span>
            </div>
            <p className="text-[11px] text-slate-500 pt-1">
              If an unpaid bill already exists for this month, it will automatically be recalculated.
            </p>
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setEditReading(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Update Meter Reading
            </button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
