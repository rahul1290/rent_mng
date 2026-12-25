'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { Edit, Eye, Plus, Search, ShieldCheck } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { apiRequest, formatCurrency } from '@/services/api';
import type { Tenant } from '@/types';

export default function TenantsPage() {
  const [tenants, setTenants] = useState<Tenant[]>([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Tenant | null>(null);

  const [fullName, setFullName] = useState('');
  const [mobile, setMobile] = useState('');
  const [altMobile, setAltMobile] = useState('');
  const [email, setEmail] = useState('');
  const [address, setAddress] = useState('');
  const [aadhaar, setAadhaar] = useState('');
  const [emergencyName, setEmergencyName] = useState('');
  const [emergencyMobile, setEmergencyMobile] = useState('');
  const [remarks, setRemarks] = useState('');

  async function load() {
    setLoading(true);
    try {
      const q = search ? `?search=${encodeURIComponent(search)}` : '';
      const data = await apiRequest<Tenant[]>(`/tenants${q}`);
      setTenants(data);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load tenants');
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
    setFullName('');
    setMobile('');
    setAltMobile('');
    setEmail('');
    setAddress('');
    setAadhaar('');
    setEmergencyName('');
    setEmergencyMobile('');
    setRemarks('');
    setModalOpen(true);
  }

  function openEdit(t: Tenant) {
    setEditing(t);
    setFullName(t.full_name);
    setMobile(t.mobile);
    setAltMobile(t.alternate_mobile || '');
    setEmail(t.email || '');
    setAddress(t.permanent_address || '');
    setAadhaar('');
    setEmergencyName(t.emergency_contact_name || '');
    setEmergencyMobile(t.emergency_contact_mobile || '');
    setRemarks(t.remarks || '');
    setModalOpen(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    try {
      const payload: Record<string, unknown> = {
        full_name: fullName,
        mobile,
        alternate_mobile: altMobile || null,
        email: email || null,
        permanent_address: address || null,
        emergency_contact_name: emergencyName || null,
        emergency_contact_mobile: emergencyMobile || null,
        remarks: remarks || null,
      };
      if (aadhaar.trim()) {
        payload.aadhaar_number = aadhaar.trim();
      }

      if (editing) {
        await apiRequest(`/tenants/${editing.id}`, {
          method: 'PUT',
          body: JSON.stringify(payload),
        });
      } else {
        await apiRequest('/tenants', {
          method: 'POST',
          body: JSON.stringify(payload),
        });
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to save tenant');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Tenant Management</h2>
            <p className="text-sm text-slate-500">
              Tenant profiles, masked Aadhaar KYC, pending dues &amp; advance balances
            </p>
          </div>
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Plus className="w-4 h-4" /> Register Tenant
          </button>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-4 flex gap-3 shadow-sm">
          <div className="relative flex-1">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-3" />
            <input
              type="text"
              placeholder="Search tenant by name, mobile, or email..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => e.key === 'Enter' && load()}
              className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 text-sm"
            />
          </div>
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
                  <th className="px-6 py-3">Tenant</th>
                  <th className="px-6 py-3">Mobile</th>
                  <th className="px-6 py-3">Current Room</th>
                  <th className="px-6 py-3">Aadhaar (Masked)</th>
                  <th className="px-6 py-3 text-right">Pending Dues</th>
                  <th className="px-6 py-3 text-right">Advance</th>
                  <th className="px-6 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={7} className="px-6 py-8 text-center text-slate-500">Loading tenants...</td>
                  </tr>
                ) : tenants.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="px-6 py-8 text-center text-slate-500">No tenants registered yet.</td>
                  </tr>
                ) : (
                  tenants.map((t) => (
                    <tr key={t.id} className="hover:bg-slate-50/70">
                      <td className="px-6 py-3.5 font-semibold text-slate-900">{t.full_name}</td>
                      <td className="px-6 py-3.5 text-slate-600">{t.mobile}</td>
                      <td className="px-6 py-3.5">
                        {t.current_room ? (
                          <span className="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-xs font-medium">
                            Room {t.current_room.room_number}
                          </span>
                        ) : (
                          <span className="text-slate-400 text-xs">Unassigned / Moved Out</span>
                        )}
                      </td>
                      <td className="px-6 py-3.5 text-slate-600">
                        {t.masked_aadhaar ? (
                          <span className="inline-flex items-center gap-1 text-xs">
                            <ShieldCheck className="w-3.5 h-3.5 text-emerald-600" />
                            {t.masked_aadhaar}
                          </span>
                        ) : (
                          <span className="text-slate-400 text-xs">Not provided</span>
                        )}
                      </td>
                      <td className="px-6 py-3.5 text-right font-semibold text-rose-600">
                        {formatCurrency(t.pending_dues)}
                      </td>
                      <td className="px-6 py-3.5 text-right font-semibold text-indigo-600">
                        {formatCurrency(t.advance_balance)}
                      </td>
                      <td className="px-6 py-3.5 text-right space-x-2 whitespace-nowrap">
                        <button
                          type="button"
                          onClick={() => openEdit(t)}
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200"
                        >
                          <Edit className="w-3.5 h-3.5" /> Edit
                        </button>
                        <Link
                          href={`/tenants/detail?id=${t.id}`}
                          className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold hover:bg-indigo-100"
                        >
                          <Eye className="w-3.5 h-3.5" /> Profile &amp; KYC
                        </Link>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? `Edit Tenant – ${editing.full_name}` : 'Register New Tenant'}
        maxWidth="max-w-xl"
      >
        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Full Name *</label>
              <input
                type="text"
                required
                value={fullName}
                onChange={(e) => setFullName(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Mobile Number *</label>
              <input
                type="text"
                required
                value={mobile}
                onChange={(e) => setMobile(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Alternate Mobile</label>
              <input
                type="text"
                value={altMobile}
                onChange={(e) => setAltMobile(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Email</label>
              <input
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">
              12-Digit Aadhaar Number {editing ? '(leave blank to keep existing)' : '(encrypted & masked in UI)'}
            </label>
            <input
              type="text"
              pattern="\d{12}"
              maxLength={12}
              placeholder={editing?.masked_aadhaar || '123456789012'}
              value={aadhaar}
              onChange={(e) => setAadhaar(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Permanent Address</label>
            <textarea
              rows={2}
              value={address}
              onChange={(e) => setAddress(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Emergency Contact Name</label>
              <input
                type="text"
                value={emergencyName}
                onChange={(e) => setEmergencyName(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Emergency Contact Mobile</label>
              <input
                type="text"
                value={emergencyMobile}
                onChange={(e) => setEmergencyMobile(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
            <input
              type="text"
              value={remarks}
              onChange={(e) => setRemarks(e.target.value)}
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
              {editing ? 'Update Tenant' : 'Register Tenant'}
            </button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
