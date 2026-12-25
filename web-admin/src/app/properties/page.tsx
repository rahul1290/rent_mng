'use client';

import React, { useEffect, useState } from 'react';
import { Building2, Plus, Zap } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { apiRequest, formatCurrency } from '@/services/api';
import type { Property } from '@/types';

const MONTHS = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

export default function PropertiesPage() {
  const now = new Date();
  const [properties, setProperties] = useState<Property[]>([]);
  const [loading, setLoading] = useState(true);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Property | null>(null);
  const [error, setError] = useState('');

  const [name, setName] = useState('');
  const [address, setAddress] = useState('');
  const [city, setCity] = useState('');
  const [stateVal, setStateVal] = useState('');
  const [defaultRate, setDefaultRate] = useState('8');

  const [rateProperty, setRateProperty] = useState<Property | null>(null);
  const [rateMonth, setRateMonth] = useState<number>(now.getMonth() + 1);
  const [rateYear, setRateYear] = useState<number>(now.getFullYear());
  const [rateValue, setRateValue] = useState<string>('8');
  const [rateNotes, setRateNotes] = useState<string>('');

  async function load() {
    setLoading(true);
    try {
      const data = await apiRequest<Property[]>('/properties');
      setProperties(data);
      if (rateProperty) {
        const refreshed = data.find((p) => p.id === rateProperty.id) || null;
        setRateProperty(refreshed);
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load properties');
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  function openCreate() {
    setEditing(null);
    setName('');
    setAddress('');
    setCity('');
    setStateVal('');
    setDefaultRate('8');
    setModalOpen(true);
  }

  function openEdit(p: Property) {
    setEditing(p);
    setName(p.name);
    setAddress(p.address || '');
    setCity(p.city || '');
    setStateVal(p.state || '');
    setDefaultRate(String(p.default_electricity_rate));
    setModalOpen(true);
  }

  function openMonthlyRates(p: Property) {
    setRateProperty(p);
    setRateMonth(now.getMonth() + 1);
    setRateYear(now.getFullYear());
    const existing = p.electricity_rates?.find(
      (r) => r.billing_month === now.getMonth() + 1 && r.billing_year === now.getFullYear()
    );
    setRateValue(String(existing ? existing.rate_per_unit : p.default_electricity_rate));
    setRateNotes(existing?.notes || '');
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    try {
      const payload = {
        name,
        address: address || null,
        city: city || null,
        state: stateVal || null,
        default_electricity_rate: Number(defaultRate),
      };
      if (editing) {
        await apiRequest(`/properties/${editing.id}`, {
          method: 'PUT',
          body: JSON.stringify(payload),
        });
      } else {
        await apiRequest('/properties', {
          method: 'POST',
          body: JSON.stringify(payload),
        });
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to save property');
    }
  }

  async function handleSaveMonthlyRate(e: React.FormEvent) {
    e.preventDefault();
    if (!rateProperty) return;
    setError('');
    try {
      await apiRequest(`/properties/${rateProperty.id}/monthly-rate`, {
        method: 'POST',
        body: JSON.stringify({
          billing_month: rateMonth,
          billing_year: rateYear,
          rate_per_unit: Number(rateValue),
          notes: rateNotes || null,
        }),
      });
      setRateNotes('');
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to save monthly electricity rate');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex items-center justify-between">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Properties</h2>
            <p className="text-sm text-slate-500">
              Manage buildings, default tariffs, and month-wise electricity rates (applies to all rooms)
            </p>
          </div>
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Plus className="w-4 h-4" /> Add Property
          </button>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}

        {loading ? (
          <div className="h-40 bg-white rounded-2xl border border-slate-200 animate-pulse" />
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {properties.map((p) => {
              const currMonthRate = p.electricity_rates?.find(
                (r) => r.billing_month === now.getMonth() + 1 && r.billing_year === now.getFullYear()
              );
              return (
                <div key={p.id} className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
                  <div className="flex items-start justify-between">
                    <div className="flex items-center gap-3">
                      <div className="p-2.5 rounded-xl bg-indigo-50 text-indigo-600">
                        <Building2 className="w-5 h-5" />
                      </div>
                      <div>
                        <h3 className="font-bold text-slate-900">{p.name}</h3>
                        <p className="text-xs text-slate-500">
                          {[p.city, p.state].filter(Boolean).join(', ') || 'No city specified'}
                        </p>
                      </div>
                    </div>
                    <button
                      type="button"
                      onClick={() => openEdit(p)}
                      className="text-xs font-semibold text-indigo-600 hover:underline"
                    >
                      Edit
                    </button>
                  </div>
                  {p.address && <p className="text-xs text-slate-600">{p.address}</p>}
                  <div className="pt-2 border-t border-slate-100 flex justify-between text-xs text-slate-600">
                    <span>Rooms: {p.rooms_count ?? 0} ({p.occupied_rooms_count ?? 0} occupied)</span>
                    <span>
                      Rate: {formatCurrency(currMonthRate ? currMonthRate.rate_per_unit : p.default_electricity_rate)}/unit
                    </span>
                  </div>
                  <button
                    type="button"
                    onClick={() => openMonthlyRates(p)}
                    className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold hover:bg-amber-100"
                  >
                    <Zap className="w-3.5 h-3.5" /> Month-wise Electricity Rates
                  </button>
                </div>
              );
            })}
          </div>
        )}
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Edit Property' : 'Add Property'}
      >
        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Property Name *</label>
            <input
              type="text"
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Address</label>
            <textarea
              value={address}
              onChange={(e) => setAddress(e.target.value)}
              rows={2}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">City</label>
              <input
                type="text"
                value={city}
                onChange={(e) => setCity(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">State</label>
              <input
                type="text"
                value={stateVal}
                onChange={(e) => setStateVal(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">
              Default Electricity Rate (₹/unit) *
            </label>
            <input
              type="number"
              step="0.01"
              required
              value={defaultRate}
              onChange={(e) => setDefaultRate(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={() => setModalOpen(false)}
              className="px-4 py-2 rounded-xl border border-slate-200 text-sm font-medium"
            >
              Cancel
            </button>
            <button
              type="submit"
              className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
            >
              Save Property
            </button>
          </div>
        </form>
      </Modal>

      <Modal
        open={Boolean(rateProperty)}
        onClose={() => setRateProperty(null)}
        title={`Monthly Electricity Rates – ${rateProperty?.name || ''}`}
        maxWidth="max-w-2xl"
      >
        <div className="space-y-5">
          <p className="text-xs text-slate-600">
            Set the per-unit electricity rate for a specific month and year. It applies automatically to{' '}
            <strong>all rooms</strong> in this property (while still allowing per-reading slab overrides).
          </p>
          <form onSubmit={handleSaveMonthlyRate} className="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
              <label className="block text-xs font-medium text-slate-700 mb-1">Month *</label>
              <select
                value={rateMonth}
                onChange={(e) => setRateMonth(Number(e.target.value))}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                {MONTHS.map((m, i) => (
                  <option key={m} value={i + 1}>{m}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-medium text-slate-700 mb-1">Year *</label>
              <input
                type="number"
                min={2020}
                max={2100}
                required
                value={rateYear}
                onChange={(e) => setRateYear(Number(e.target.value))}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-xs font-medium text-slate-700 mb-1">Rate (₹/unit) *</label>
              <input
                type="number"
                step="0.01"
                required
                value={rateValue}
                onChange={(e) => setRateValue(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <button
              type="submit"
              className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
            >
              Save Rate
            </button>
          </form>

          <div>
            <label className="block text-xs font-medium text-slate-700 mb-1">Notes (optional, e.g. Slab info)</label>
            <input
              type="text"
              value={rateNotes}
              onChange={(e) => setRateNotes(e.target.value)}
              placeholder="e.g. Commercial slab 8.50/unit"
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>

          <div className="border rounded-xl overflow-hidden">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-4 py-2.5">Month / Year</th>
                  <th className="px-4 py-2.5">Rate / Unit</th>
                  <th className="px-4 py-2.5">Notes</th>
                  <th className="px-4 py-2.5 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {!rateProperty?.electricity_rates || rateProperty.electricity_rates.length === 0 ? (
                  <tr>
                    <td colSpan={4} className="px-4 py-6 text-center text-slate-500 text-xs">
                      No month-wise overrides yet. Using property default ({formatCurrency(rateProperty?.default_electricity_rate)}/unit).
                    </td>
                  </tr>
                ) : (
                  rateProperty.electricity_rates.map((r) => (
                    <tr key={r.id}>
                      <td className="px-4 py-2.5 font-medium">
                        {r.billing_month && r.billing_year
                          ? `${MONTHS[r.billing_month - 1]} ${r.billing_year}`
                          : `${r.effective_from?.slice(0, 10)}`}
                      </td>
                      <td className="px-4 py-2.5 font-bold text-indigo-600">{formatCurrency(r.rate_per_unit)}</td>
                      <td className="px-4 py-2.5 text-xs text-slate-500">{r.notes || '-'}</td>
                      <td className="px-4 py-2.5 text-right">
                        {r.billing_month && r.billing_year && (
                          <button
                            type="button"
                            onClick={() => {
                              setRateMonth(r.billing_month!);
                              setRateYear(r.billing_year!);
                              setRateValue(String(r.rate_per_unit));
                              setRateNotes(r.notes || '');
                            }}
                            className="text-xs font-semibold text-indigo-600 hover:underline"
                          >
                            Edit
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
      </Modal>
    </AppShell>
  );
}
