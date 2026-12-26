'use client';

import React, { useEffect, useState } from 'react';
import { Edit, Plus, Trash2, Zap } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { apiRequest, formatCurrency } from '@/services/api';
import type { ElectricityRate, Property, Room } from '@/types';

export default function ElectricityRatesPage() {
  const [rates, setRates] = useState<ElectricityRate[]>([]);
  const [properties, setProperties] = useState<Property[]>([]);
  const [rooms, setRooms] = useState<Room[]>([]);
  const [propertyId, setPropertyId] = useState('');
  const [roomId, setRoomId] = useState('');
  const [ratePerUnit, setRatePerUnit] = useState('8.5');
  const [effectiveFrom, setEffectiveFrom] = useState(new Date().toISOString().slice(0, 10));
  const [effectiveTo, setEffectiveTo] = useState('');
  const [notes, setNotes] = useState('');
  const [editingRateId, setEditingRateId] = useState<number | null>(null);
  const [error, setError] = useState('');

  async function load() {
    try {
      const [rateData, propData, roomData] = await Promise.all([
        apiRequest<ElectricityRate[]>('/electricity-rates'),
        apiRequest<Property[]>('/properties'),
        apiRequest<Room[]>('/rooms'),
      ]);
      setRates(rateData);
      setProperties(propData);
      setRooms(roomData);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load rates');
    }
  }

  useEffect(() => {
    load();
  }, []);

  function startEdit(r: ElectricityRate) {
    setEditingRateId(r.id);
    setPropertyId(r.property_id ? String(r.property_id) : '');
    setRoomId(r.room_id ? String(r.room_id) : '');
    setRatePerUnit(String(r.rate_per_unit));
    setEffectiveFrom(r.effective_from?.slice(0, 10) || '');
    setEffectiveTo(r.effective_to ? r.effective_to.slice(0, 10) : '');
    setNotes(r.notes || '');
  }

  function resetForm() {
    setEditingRateId(null);
    setPropertyId('');
    setRoomId('');
    setRatePerUnit('8.5');
    setEffectiveFrom(new Date().toISOString().slice(0, 10));
    setEffectiveTo('');
    setNotes('');
  }

  async function handleSave(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    try {
      const url = editingRateId ? `/electricity-rates/${editingRateId}` : '/electricity-rates';
      await apiRequest(url, {
        method: editingRateId ? 'PUT' : 'POST',
        body: JSON.stringify({
          property_id: propertyId ? Number(propertyId) : null,
          room_id: roomId ? Number(roomId) : null,
          rate_per_unit: Number(ratePerUnit),
          effective_from: effectiveFrom,
          effective_to: effectiveTo || null,
          notes: notes || null,
        }),
      });
      resetForm();
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to save tariff');
    }
  }

  async function handleDelete(id: number) {
    if (!confirm('Delete this electricity rate entry? Historical bills keep their snapshot rate.')) return;
    setError('');
    try {
      await apiRequest(`/electricity-rates/${id}`, { method: 'DELETE' });
      if (editingRateId === id) resetForm();
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to delete tariff');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div>
          <h2 className="text-xl font-bold text-slate-900">Electricity Rate Management</h2>
          <p className="text-sm text-slate-500">
            Configure effective-dated per-unit tariffs without altering historical bills
          </p>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form onSubmit={handleSave} className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <div className="flex items-center justify-between font-semibold text-slate-900">
              <span className="inline-flex items-center gap-2">
                <Zap className="w-5 h-5 text-amber-500" /> {editingRateId ? 'Edit Tariff Revision' : 'Add Tariff Revision'}
              </span>
              {editingRateId && (
                <button type="button" onClick={resetForm} className="text-xs text-slate-500 hover:text-slate-800">
                  Cancel Edit
                </button>
              )}
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Property (Optional)</label>
              <select
                value={propertyId}
                onChange={(e) => setPropertyId(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="">All Owner Properties</option>
                {properties.map((p) => (
                  <option key={p.id} value={p.id}>{p.name}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Room Override (Optional)</label>
              <select
                value={roomId}
                onChange={(e) => setRoomId(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="">All Rooms</option>
                {rooms.map((r) => (
                  <option key={r.id} value={r.id}>Room {r.room_number}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Rate per Unit (₹) *</label>
              <input
                type="number"
                step="0.01"
                required
                value={ratePerUnit}
                onChange={(e) => setRatePerUnit(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Effective From *</label>
                <input
                  type="date"
                  required
                  value={effectiveFrom}
                  onChange={(e) => setEffectiveFrom(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Effective To</label>
                <input
                  type="date"
                  value={effectiveTo}
                  onChange={(e) => setEffectiveTo(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Notes</label>
              <input
                type="text"
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <button
              type="submit"
              className="w-full py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 inline-flex items-center justify-center gap-2"
            >
              <Plus className="w-4 h-4" /> {editingRateId ? 'Update Tariff' : 'Save Tariff'}
            </button>
          </form>

          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
            <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
              Historical &amp; Active Tariff Records
            </div>
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-4 py-3">Scope</th>
                  <th className="px-4 py-3">Rate / Unit</th>
                  <th className="px-4 py-3">Effective From</th>
                  <th className="px-4 py-3">Effective To</th>
                  <th className="px-4 py-3">Notes</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {rates.map((r) => (
                  <tr key={r.id}>
                    <td className="px-4 py-3 font-medium">
                      {r.room ? `Room ${r.room.room_number}` : r.property ? r.property.name : 'Default All'}
                    </td>
                    <td className="px-4 py-3 font-bold text-indigo-600">{formatCurrency(r.rate_per_unit)}</td>
                    <td className="px-4 py-3">{r.effective_from?.slice(0, 10)}</td>
                    <td className="px-4 py-3">{r.effective_to ? r.effective_to.slice(0, 10) : 'Ongoing'}</td>
                    <td className="px-4 py-3 text-slate-500">{r.notes || '-'}</td>
                    <td className="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => startEdit(r)}
                        title="Edit Tariff"
                        className="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200"
                      >
                        <Edit className="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDelete(r.id)}
                        title="Delete Tariff"
                        className="p-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </AppShell>
  );
}
