'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { Archive, Edit, Eye, Plus, Search } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { StatusBadge } from '@/components/StatusBadge';
import { apiRequest, formatCurrency } from '@/services/api';
import type { Property, Room } from '@/types';

export default function RoomsPage() {
  const [rooms, setRooms] = useState<Room[]>([]);
  const [properties, setProperties] = useState<Property[]>([]);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Room | null>(null);
  const [propertyId, setPropertyId] = useState('');
  const [roomNumber, setRoomNumber] = useState('');
  const [floorNumber, setFloorNumber] = useState('');
  const [monthlyRent, setMonthlyRent] = useState('5000');
  const [elecRate, setElecRate] = useState('8');
  const [meterNumber, setMeterNumber] = useState('');
  const [initialReading, setInitialReading] = useState('0');
  const [description, setDescription] = useState('');

  async function load() {
    setLoading(true);
    try {
      const params = new URLSearchParams();
      if (search) params.set('search', search);
      if (statusFilter) params.set('status', statusFilter);
      const [roomsData, propsData] = await Promise.all([
        apiRequest<Room[]>(`/rooms?${params.toString()}`),
        apiRequest<Property[]>('/properties'),
      ]);
      setRooms(roomsData);
      setProperties(propsData);
      if (!propertyId && propsData.length > 0) {
        setPropertyId(String(propsData[0].id));
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load rooms');
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [statusFilter]);

  function openCreate() {
    setEditing(null);
    setRoomNumber('');
    setFloorNumber('');
    setMonthlyRent('5000');
    setElecRate('8');
    setMeterNumber('');
    setInitialReading('0');
    setDescription('');
    setModalOpen(true);
  }

  function openEdit(r: Room) {
    setEditing(r);
    setPropertyId(String(r.property_id));
    setRoomNumber(r.room_number);
    setFloorNumber(r.floor_number || '');
    setMonthlyRent(String(r.monthly_rent));
    setElecRate(String(r.default_electricity_rate ?? 8));
    setMeterNumber(r.active_meter?.meter_number || '');
    setInitialReading(String(r.active_meter?.initial_reading ?? 0));
    setDescription(r.description || '');
    setModalOpen(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    try {
      if (editing) {
        await apiRequest(`/rooms/${editing.id}`, {
          method: 'PUT',
          body: JSON.stringify({
            room_number: roomNumber,
            floor_number: floorNumber || null,
            monthly_rent: Number(monthlyRent),
            default_electricity_rate: Number(elecRate),
            meter_number: meterNumber || null,
            initial_reading: initialReading !== '' ? Number(initialReading) : undefined,
            description: description || null,
          }),
        });
      } else {
        await apiRequest('/rooms', {
          method: 'POST',
          body: JSON.stringify({
            property_id: Number(propertyId),
            room_number: roomNumber,
            floor_number: floorNumber || null,
            monthly_rent: Number(monthlyRent),
            default_electricity_rate: Number(elecRate),
            meter_number: meterNumber || null,
            initial_reading: Number(initialReading || 0),
            description: description || null,
          }),
        });
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to save room');
    }
  }

  async function handleArchive(r: Room) {
    if (!confirm(`Archive Room ${r.room_number}? Financial history will be preserved.`)) return;
    setError('');
    try {
      await apiRequest(`/rooms/${r.id}/archive`, { method: 'POST' });
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to archive room');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Room Management</h2>
            <p className="text-sm text-slate-500">Add, edit, archive rooms and view historical tenancies</p>
          </div>
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Plus className="w-4 h-4" /> Add Room
          </button>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center shadow-sm">
          <div className="relative flex-1 min-w-[200px]">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-3" />
            <input
              type="text"
              placeholder="Search room number, floor, or current tenant..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => e.key === 'Enter' && load()}
              className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 text-sm"
            />
          </div>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
          >
            <option value="">All Active Statuses</option>
            <option value="occupied">Occupied</option>
            <option value="vacant">Vacant</option>
            <option value="maintenance">Maintenance</option>
            <option value="archived">Archived</option>
          </select>
          <button
            type="button"
            onClick={load}
            className="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-medium hover:bg-slate-200"
          >
            Search
          </button>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}

        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase">
                <tr>
                  <th className="px-6 py-3">Room</th>
                  <th className="px-6 py-3">Property</th>
                  <th className="px-6 py-3">Current Tenant</th>
                  <th className="px-6 py-3">Meter No</th>
                  <th className="px-6 py-3 text-right">Monthly Rent</th>
                  <th className="px-6 py-3">Status</th>
                  <th className="px-6 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={7} className="px-6 py-8 text-center text-slate-500">Loading rooms...</td>
                  </tr>
                ) : rooms.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="px-6 py-8 text-center text-slate-500">No rooms found.</td>
                  </tr>
                ) : (
                  rooms.map((r) => (
                    <tr key={r.id} className="hover:bg-slate-50/70">
                      <td className="px-6 py-3.5 font-semibold text-slate-900">
                        Room {r.room_number}
                        {r.floor_number && (
                          <span className="block text-xs font-normal text-slate-500">Floor {r.floor_number}</span>
                        )}
                      </td>
                      <td className="px-6 py-3.5 text-slate-600">{r.property?.name || '-'}</td>
                      <td className="px-6 py-3.5">
                        {r.active_tenancy?.tenant ? (
                          <div>
                            <p className="font-medium text-slate-900">{r.active_tenancy.tenant.full_name}</p>
                            <p className="text-xs text-slate-500">{r.active_tenancy.tenant.mobile}</p>
                          </div>
                        ) : (
                          <span className="text-slate-400">Vacant</span>
                        )}
                      </td>
                      <td className="px-6 py-3.5 text-slate-600">{r.active_meter?.meter_number || 'Not Assigned'}</td>
                      <td className="px-6 py-3.5 text-right font-semibold">{formatCurrency(r.monthly_rent)}</td>
                      <td className="px-6 py-3.5">
                        <StatusBadge status={r.status} />
                      </td>
                      <td className="px-6 py-3.5 text-right space-x-2">
                        <Link
                          href={`/rooms/detail?id=${r.id}`}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-medium hover:bg-indigo-100"
                        >
                          <Eye className="w-3.5 h-3.5" /> History
                        </Link>
                        <button
                          type="button"
                          onClick={() => openEdit(r)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-medium hover:bg-slate-200"
                        >
                          <Edit className="w-3.5 h-3.5" /> Edit
                        </button>
                        {!r.is_archived && r.status !== 'occupied' && (
                          <button
                            type="button"
                            onClick={() => handleArchive(r)}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 text-xs font-medium hover:bg-rose-100"
                          >
                            <Archive className="w-3.5 h-3.5" /> Archive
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

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'Edit Room' : 'Add New Room'}>
        <form onSubmit={handleSubmit} className="space-y-4">
          {!editing && (
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Property *</label>
              <select
                required
                value={propertyId}
                onChange={(e) => setPropertyId(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                {properties.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.name}
                  </option>
                ))}
              </select>
            </div>
          )}
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Room Number *</label>
              <input
                type="text"
                required
                value={roomNumber}
                onChange={(e) => setRoomNumber(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Floor</label>
              <input
                type="text"
                value={floorNumber}
                onChange={(e) => setFloorNumber(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Monthly Rent (₹) *</label>
              <input
                type="number"
                step="0.01"
                required
                value={monthlyRent}
                onChange={(e) => setMonthlyRent(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Electricity Rate (₹/unit)</label>
              <input
                type="number"
                step="0.01"
                value={elecRate}
                onChange={(e) => setElecRate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Meter Number</label>
              <input
                type="text"
                placeholder="Auto-generated if blank"
                value={meterNumber}
                onChange={(e) => setMeterNumber(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Initial Meter Reading</label>
              <input
                type="number"
                step="0.01"
                value={initialReading}
                onChange={(e) => setInitialReading(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Description</label>
            <textarea
              rows={2}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={() => setModalOpen(false)}
              className="px-4 py-2 rounded-xl border border-slate-200 text-sm"
            >
              Cancel
            </button>
            <button
              type="submit"
              className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
            >
              Save Room
            </button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
