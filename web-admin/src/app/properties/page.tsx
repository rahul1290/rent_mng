'use client';

import React, { useEffect, useState } from 'react';
import { Building2, Plus } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { apiRequest, formatCurrency } from '@/services/api';
import type { Property } from '@/types';

export default function PropertiesPage() {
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

  async function load() {
    setLoading(true);
    try {
      const data = await apiRequest<Property[]>('/properties');
      setProperties(data);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load properties');
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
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

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex items-center justify-between">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Properties</h2>
            <p className="text-sm text-slate-500">Manage buildings and default electricity tariffs</p>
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
            {properties.map((p) => (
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
                  <span>Rate: {formatCurrency(p.default_electricity_rate)}/unit</span>
                </div>
              </div>
            ))}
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
    </AppShell>
  );
}
