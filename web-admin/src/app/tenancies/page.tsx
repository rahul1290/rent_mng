'use client';

import React, { useEffect, useState } from 'react';
import { Edit, LogOut, UserPlus } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { StatusBadge } from '@/components/StatusBadge';
import { apiRequest, formatCurrency } from '@/services/api';
import type { Room, Tenancy, Tenant } from '@/types';

export default function TenanciesPage() {
  const [tenancies, setTenancies] = useState<Tenancy[]>([]);
  const [rooms, setRooms] = useState<Room[]>([]);
  const [tenants, setTenants] = useState<Tenant[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [moveInOpen, setMoveInOpen] = useState(false);
  const [roomId, setRoomId] = useState('');
  const [tenantId, setTenantId] = useState('');
  const [moveInDate, setMoveInDate] = useState(new Date().toISOString().slice(0, 10));
  const [monthlyRent, setMonthlyRent] = useState('');
  const [openingReading, setOpeningReading] = useState('');
  const [securityDeposit, setSecurityDeposit] = useState('0');
  const [proration, setProration] = useState(false);

  const [moveOutTarget, setMoveOutTarget] = useState<Tenancy | null>(null);
  const [moveOutDate, setMoveOutDate] = useState(new Date().toISOString().slice(0, 10));
  const [closingReading, setClosingReading] = useState('');
  const [moveOutRemarks, setMoveOutRemarks] = useState('');

  const [editTarget, setEditTarget] = useState<Tenancy | null>(null);
  const [editMoveInDate, setEditMoveInDate] = useState('');
  const [editMoveOutDate, setEditMoveOutDate] = useState('');
  const [editRent, setEditRent] = useState('');
  const [editDeposit, setEditDeposit] = useState('0');
  const [editOpenReading, setEditOpenReading] = useState('');
  const [editCloseReading, setEditCloseReading] = useState('');
  const [editProration, setEditProration] = useState(false);
  const [editRemarks, setEditRemarks] = useState('');

  async function load() {
    setLoading(true);
    try {
      const [tenData, roomData, tenantData] = await Promise.all([
        apiRequest<Tenancy[]>('/tenancies'),
        apiRequest<Room[]>('/rooms'),
        apiRequest<Tenant[]>('/tenants'),
      ]);
      setTenancies(tenData);
      setRooms(roomData);
      setTenants(tenantData);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load tenancies');
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
  }, []);

  const vacantRooms = rooms.filter((r) => r.status === 'vacant' && !r.is_archived);

  function handleSelectRoom(id: string) {
    setRoomId(id);
    const r = rooms.find((item) => String(item.id) === id);
    if (r) {
      setMonthlyRent(String(r.monthly_rent));
    }
  }

  async function handleMoveIn(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    try {
      await apiRequest('/tenancies', {
        method: 'POST',
        body: JSON.stringify({
          room_id: Number(roomId),
          tenant_id: Number(tenantId),
          move_in_date: moveInDate,
          monthly_rent: monthlyRent ? Number(monthlyRent) : undefined,
          opening_meter_reading: openingReading ? Number(openingReading) : undefined,
          security_deposit: Number(securityDeposit || 0),
          proration_enabled: proration,
        }),
      });
      setMoveInOpen(false);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to assign tenant');
    }
  }

  async function handleMoveOut(e: React.FormEvent) {
    e.preventDefault();
    if (!moveOutTarget) return;
    setError('');
    try {
      await apiRequest(`/tenancies/${moveOutTarget.id}/move-out`, {
        method: 'POST',
        body: JSON.stringify({
          move_out_date: moveOutDate,
          closing_meter_reading: closingReading ? Number(closingReading) : undefined,
          remarks: moveOutRemarks || null,
        }),
      });
      setMoveOutTarget(null);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to complete move-out');
    }
  }

  function openEditTenancy(t: Tenancy) {
    setEditTarget(t);
    setEditMoveInDate(t.move_in_date?.slice(0, 10) || '');
    setEditMoveOutDate(t.move_out_date ? t.move_out_date.slice(0, 10) : '');
    setEditRent(String(t.monthly_rent));
    setEditDeposit(String(t.security_deposit ?? 0));
    setEditOpenReading(String(t.opening_meter_reading ?? 0));
    setEditCloseReading(t.closing_meter_reading !== null && t.closing_meter_reading !== undefined ? String(t.closing_meter_reading) : '');
    setEditProration(Boolean(t.proration_enabled));
    setEditRemarks(t.remarks || '');
  }

  async function handleEditTenancy(e: React.FormEvent) {
    e.preventDefault();
    if (!editTarget) return;
    setError('');
    try {
      await apiRequest(`/tenancies/${editTarget.id}`, {
        method: 'PUT',
        body: JSON.stringify({
          move_in_date: editMoveInDate,
          move_out_date: editMoveOutDate || null,
          monthly_rent: Number(editRent),
          security_deposit: Number(editDeposit || 0),
          opening_meter_reading: editOpenReading !== '' ? Number(editOpenReading) : undefined,
          closing_meter_reading: editCloseReading !== '' ? Number(editCloseReading) : null,
          proration_enabled: editProration,
          remarks: editRemarks || null,
        }),
      });
      setEditTarget(null);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to update tenancy');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Tenancy Management</h2>
            <p className="text-sm text-slate-500">
              Assign tenants to vacant rooms, capture opening/closing readings, and preserve occupancy history
            </p>
          </div>
          <button
            type="button"
            onClick={() => setMoveInOpen(true)}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <UserPlus className="w-4 h-4" /> Assign Tenant (Move-In)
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
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-6 py-3">Room</th>
                  <th className="px-6 py-3">Tenant</th>
                  <th className="px-6 py-3">Move-In</th>
                  <th className="px-6 py-3">Move-Out</th>
                  <th className="px-6 py-3 text-right">Rent</th>
                  <th className="px-6 py-3 text-right">Meter (Open → Close)</th>
                  <th className="px-6 py-3">Status</th>
                  <th className="px-6 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={8} className="px-6 py-8 text-center text-slate-500">Loading tenancies...</td>
                  </tr>
                ) : tenancies.length === 0 ? (
                  <tr>
                    <td colSpan={8} className="px-6 py-8 text-center text-slate-500">No tenancies recorded.</td>
                  </tr>
                ) : (
                  tenancies.map((t) => (
                    <tr key={t.id} className="hover:bg-slate-50/70">
                      <td className="px-6 py-3.5 font-semibold">Room {t.room?.room_number}</td>
                      <td className="px-6 py-3.5">
                        <p className="font-medium text-slate-900">{t.tenant?.full_name}</p>
                        <p className="text-xs text-slate-500">{t.tenant?.mobile}</p>
                      </td>
                      <td className="px-6 py-3.5">{t.move_in_date?.slice(0, 10)}</td>
                      <td className="px-6 py-3.5">{t.move_out_date ? t.move_out_date.slice(0, 10) : '-'}</td>
                      <td className="px-6 py-3.5 text-right font-semibold">{formatCurrency(t.monthly_rent)}</td>
                      <td className="px-6 py-3.5 text-right">
                        {t.opening_meter_reading} → {t.closing_meter_reading ?? '-'}
                      </td>
                      <td className="px-6 py-3.5"><StatusBadge status={t.status} /></td>
                      <td className="px-6 py-3.5 text-right space-x-1.5 whitespace-nowrap">
                        <button
                          type="button"
                          onClick={() => openEditTenancy(t)}
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200"
                        >
                          <Edit className="w-3.5 h-3.5" /> Edit
                        </button>
                        {t.status === 'active' && (
                          <button
                            type="button"
                            onClick={() => {
                              setMoveOutTarget(t);
                              setClosingReading('');
                              setMoveOutRemarks('');
                            }}
                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 text-xs font-semibold hover:bg-amber-100"
                          >
                            <LogOut className="w-3.5 h-3.5" /> Move Out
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

      {/* Move-in Modal */}
      <Modal open={moveInOpen} onClose={() => setMoveInOpen(false)} title="Assign Tenant to Room (Move-In)">
        <form onSubmit={handleMoveIn} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Vacant Room *</label>
            <select
              required
              value={roomId}
              onChange={(e) => handleSelectRoom(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              <option value="">Select vacant room...</option>
              {vacantRooms.map((r) => (
                <option key={r.id} value={r.id}>
                  Room {r.room_number} ({formatCurrency(r.monthly_rent)}/mo)
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Tenant *</label>
            <select
              required
              value={tenantId}
              onChange={(e) => setTenantId(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              <option value="">Select tenant...</option>
              {tenants.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.full_name} ({t.mobile})
                </option>
              ))}
            </select>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Move-In Date *</label>
              <input
                type="date"
                required
                value={moveInDate}
                onChange={(e) => setMoveInDate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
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
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Opening Meter Reading</label>
              <input
                type="number"
                step="0.01"
                placeholder="Auto from last reading"
                value={openingReading}
                onChange={(e) => setOpeningReading(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Security Deposit (₹)</label>
              <input
                type="number"
                step="0.01"
                value={securityDeposit}
                onChange={(e) => setSecurityDeposit(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input
              type="checkbox"
              checked={proration}
              onChange={(e) => setProration(e.target.checked)}
              className="rounded border-slate-300"
            />
            Enable rent proration for mid-month move-in/move-out
          </label>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setMoveInOpen(false)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Confirm Move-In
            </button>
          </div>
        </form>
      </Modal>

      {/* Move-out Modal */}
      <Modal
        open={Boolean(moveOutTarget)}
        onClose={() => setMoveOutTarget(null)}
        title={`Move Out – Room ${moveOutTarget?.room?.room_number}`}
      >
        <form onSubmit={handleMoveOut} className="space-y-4">
          <p className="text-sm text-slate-600">
            Closing tenancy for <strong>{moveOutTarget?.tenant?.full_name}</strong>. Historical bills, payments, and advance balances are preserved.
          </p>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Move-Out Date *</label>
              <input
                type="date"
                required
                value={moveOutDate}
                onChange={(e) => setMoveOutDate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Final Closing Meter Reading</label>
              <input
                type="number"
                step="0.01"
                value={closingReading}
                onChange={(e) => setClosingReading(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
            <input
              type="text"
              value={moveOutRemarks}
              onChange={(e) => setMoveOutRemarks(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setMoveOutTarget(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-amber-600 text-white text-sm font-semibold">
              Complete Move-Out
            </button>
          </div>
        </form>
      </Modal>

      {/* Edit Tenancy Modal */}
      <Modal
        open={Boolean(editTarget)}
        onClose={() => setEditTarget(null)}
        title={`Edit Tenancy – Room ${editTarget?.room?.room_number} (${editTarget?.tenant?.full_name})`}
      >
        <form onSubmit={handleEditTenancy} className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Move-In Date *</label>
              <input
                type="date"
                required
                value={editMoveInDate}
                onChange={(e) => setEditMoveInDate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Move-Out Date</label>
              <input
                type="date"
                value={editMoveOutDate}
                onChange={(e) => setEditMoveOutDate(e.target.value)}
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
                value={editRent}
                onChange={(e) => setEditRent(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Security Deposit (₹)</label>
              <input
                type="number"
                step="0.01"
                value={editDeposit}
                onChange={(e) => setEditDeposit(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Opening Meter Reading</label>
              <input
                type="number"
                step="0.01"
                value={editOpenReading}
                onChange={(e) => setEditOpenReading(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Closing Meter Reading</label>
              <input
                type="number"
                step="0.01"
                value={editCloseReading}
                onChange={(e) => setEditCloseReading(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input
              type="checkbox"
              checked={editProration}
              onChange={(e) => setEditProration(e.target.checked)}
              className="rounded border-slate-300"
            />
            Enable rent proration
          </label>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
            <input
              type="text"
              value={editRemarks}
              onChange={(e) => setEditRemarks(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setEditTarget(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Save Changes
            </button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
