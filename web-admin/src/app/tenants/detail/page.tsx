'use client';

import React, { Suspense, useEffect, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import Link from 'next/link';
import { ArrowLeft, Download, Edit, Trash2, Upload } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { StatusBadge } from '@/components/StatusBadge';
import { apiRequest, downloadAuthorizedFile, formatCurrency } from '@/services/api';
import type { MonthlyBill, Payment, Tenancy, Tenant, TenantDocument } from '@/types';

interface TenantDetail extends Tenant {
  tenancies: Tenancy[];
  documents: TenantDocument[];
  payments: Payment[];
  bills: MonthlyBill[];
}

function TenantDetailContent() {
  const searchParams = useSearchParams();
  const tenantId = searchParams.get('id');
  const [tenant, setTenant] = useState<TenantDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [docType, setDocType] = useState('aadhaar_front');
  const [file, setFile] = useState<File | null>(null);
  const [error, setError] = useState('');

  const [editOpen, setEditOpen] = useState(false);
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
    if (!tenantId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    try {
      const data = await apiRequest<TenantDetail>(`/tenants/${tenantId}`);
      setTenant(data);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load tenant');
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tenantId]);

  function openEditModal() {
    if (!tenant) return;
    setFullName(tenant.full_name);
    setMobile(tenant.mobile);
    setAltMobile(tenant.alternate_mobile || '');
    setEmail(tenant.email || '');
    setAddress(tenant.permanent_address || '');
    setAadhaar('');
    setEmergencyName(tenant.emergency_contact_name || '');
    setEmergencyMobile(tenant.emergency_contact_mobile || '');
    setRemarks(tenant.remarks || '');
    setEditOpen(true);
  }

  async function handleSaveEdit(e: React.FormEvent) {
    e.preventDefault();
    if (!tenant) return;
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
      await apiRequest(`/tenants/${tenant.id}`, {
        method: 'PUT',
        body: JSON.stringify(payload),
      });
      setEditOpen(false);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to update tenant');
    }
  }

  async function handleUpload(e: React.FormEvent) {
    e.preventDefault();
    if (!file || !tenantId) return;
    setError('');
    try {
      const fd = new FormData();
      fd.append('document_type', docType);
      fd.append('file', file);
      await apiRequest(`/tenants/${tenantId}/documents`, {
        method: 'POST',
        body: fd,
      });
      setFile(null);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Upload failed');
    }
  }

  async function handleDeleteDoc(docId: number) {
    if (!confirm('Delete this document permanently?')) return;
    await apiRequest(`/documents/${docId}`, { method: 'DELETE' });
    await load();
  }

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <Link href="/tenants" className="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:underline">
          <ArrowLeft className="w-4 h-4" /> Back to Tenants
        </Link>
        {tenant && (
          <button
            type="button"
            onClick={openEditModal}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Edit className="w-4 h-4" /> Edit Tenant
          </button>
        )}
      </div>

      {error && (
        <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
          {error}
        </div>
      )}

      {loading || !tenant ? (
        <div className="h-40 bg-white rounded-2xl border border-slate-200 animate-pulse" />
      ) : (
        <>
          <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
              <h2 className="text-2xl font-bold text-slate-900">{tenant.full_name}</h2>
              <p className="text-sm text-slate-600 mt-1">Mobile: {tenant.mobile}</p>
              {tenant.alternate_mobile && <p className="text-sm text-slate-600">Alt Mobile: {tenant.alternate_mobile}</p>}
              {tenant.email && <p className="text-sm text-slate-600">Email: {tenant.email}</p>}
              <p className="text-sm text-slate-600">Aadhaar: {tenant.masked_aadhaar || 'Not provided'}</p>
              {tenant.permanent_address && (
                <p className="text-xs text-slate-500 mt-2">{tenant.permanent_address}</p>
              )}
              {(tenant.emergency_contact_name || tenant.emergency_contact_mobile) && (
                <p className="text-xs text-slate-500 mt-1">
                  Emergency: {tenant.emergency_contact_name || '-'} ({tenant.emergency_contact_mobile || '-'})
                </p>
              )}
            </div>
            <div>
              <p className="text-xs uppercase font-semibold text-slate-400">Current Room</p>
              <p className="text-lg font-bold text-slate-900 mt-1">
                {tenant.current_room ? `Room ${tenant.current_room.room_number}` : 'No Active Room'}
              </p>
              {tenant.current_room && (
                <p className="text-xs text-slate-500">
                  Move-in: {tenant.current_room.move_in_date} • Rent: {formatCurrency(tenant.current_room.monthly_rent)}
                </p>
              )}
            </div>
            <div className="flex flex-col justify-center gap-2 md:items-end">
              <div>
                <span className="text-xs text-slate-500 mr-2">Pending Dues:</span>
                <span className="text-lg font-bold text-rose-600">{formatCurrency(tenant.pending_dues)}</span>
              </div>
              <div>
                <span className="text-xs text-slate-500 mr-2">Advance Balance:</span>
                <span className="text-lg font-bold text-indigo-600">{formatCurrency(tenant.advance_balance)}</span>
              </div>
            </div>
          </div>

          <section className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h3 className="font-semibold text-slate-800">Private KYC Documents</h3>
            <form onSubmit={handleUpload} className="flex flex-wrap items-center gap-3">
              <select
                value={docType}
                onChange={(e) => setDocType(e.target.value)}
                className="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="aadhaar_front">Aadhaar Front</option>
                <option value="aadhaar_back">Aadhaar Back</option>
                <option value="profile_photo">Profile Photo</option>
                <option value="other">Other Document</option>
              </select>
              <input
                type="file"
                required
                accept=".jpg,.jpeg,.png,.webp,.pdf"
                onChange={(e) => setFile(e.target.files?.[0] || null)}
                className="text-sm text-slate-600"
              />
              <button
                type="submit"
                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
              >
                <Upload className="w-4 h-4" /> Upload Securely
              </button>
            </form>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              {tenant.documents.length === 0 ? (
                <p className="text-sm text-slate-400">No documents uploaded yet.</p>
              ) : (
                tenant.documents.map((doc) => (
                  <div
                    key={doc.id}
                    className="flex items-center justify-between p-3 rounded-xl border border-slate-200 bg-slate-50"
                  >
                    <div>
                      <p className="text-sm font-semibold text-slate-800">{doc.original_filename}</p>
                      <p className="text-xs text-slate-500 capitalize">
                        {doc.document_type.replace('_', ' ')} • {(doc.file_size / 1024).toFixed(1)} KB
                      </p>
                    </div>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => downloadAuthorizedFile(`/documents/${doc.id}/download`, doc.original_filename)}
                        className="p-2 rounded-lg bg-white border border-slate-200 text-indigo-600 hover:bg-indigo-50"
                      >
                        <Download className="w-4 h-4" />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDeleteDoc(doc.id)}
                        className="p-2 rounded-lg bg-white border border-slate-200 text-rose-600 hover:bg-rose-50"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    </div>
                  </div>
                ))
              )}
            </div>
          </section>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <section className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
              <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
                Room Allocation History
              </div>
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Room</th>
                    <th className="px-4 py-3">Move-in</th>
                    <th className="px-4 py-3">Move-out</th>
                    <th className="px-4 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {tenant.tenancies.map((t) => (
                    <tr key={t.id}>
                      <td className="px-4 py-3 font-medium">Room {t.room?.room_number}</td>
                      <td className="px-4 py-3">{t.move_in_date?.slice(0, 10)}</td>
                      <td className="px-4 py-3">{t.move_out_date ? t.move_out_date.slice(0, 10) : 'Current'}</td>
                      <td className="px-4 py-3"><StatusBadge status={t.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </section>

            <section className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
              <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
                Payment History
              </div>
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Date</th>
                    <th className="px-4 py-3">Receipt</th>
                    <th className="px-4 py-3">Category</th>
                    <th className="px-4 py-3 text-right">Amount</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {tenant.payments.map((p) => (
                    <tr key={p.id}>
                      <td className="px-4 py-3">{p.payment_date?.slice(0, 10)}</td>
                      <td className="px-4 py-3 font-mono text-xs">{p.receipt_number}</td>
                      <td className="px-4 py-3 capitalize">{p.category}</td>
                      <td className="px-4 py-3 text-right font-semibold">{formatCurrency(p.amount)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </section>
          </div>
        </>
      )}

      <Modal open={editOpen} onClose={() => setEditOpen(false)} title={`Edit Tenant – ${tenant?.full_name || ''}`} maxWidth="max-w-xl">
        <form onSubmit={handleSaveEdit} className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Full Name *</label>
              <input type="text" required value={fullName} onChange={(e) => setFullName(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Mobile Number *</label>
              <input type="text" required value={mobile} onChange={(e) => setMobile(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Alternate Mobile</label>
              <input type="text" value={altMobile} onChange={(e) => setAltMobile(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Email</label>
              <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">12-Digit Aadhaar (leave blank to keep existing)</label>
            <input type="text" pattern="\d{12}" maxLength={12} placeholder={tenant?.masked_aadhaar || '123456789012'} value={aadhaar} onChange={(e) => setAadhaar(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Permanent Address</label>
            <textarea rows={2} value={address} onChange={(e) => setAddress(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Emergency Contact Name</label>
              <input type="text" value={emergencyName} onChange={(e) => setEmergencyName(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Emergency Contact Mobile</label>
              <input type="text" value={emergencyMobile} onChange={(e) => setEmergencyMobile(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
            <input type="text" value={remarks} onChange={(e) => setRemarks(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setEditOpen(false)} className="px-4 py-2 rounded-xl border text-sm">Cancel</button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Update Tenant</button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

export default function TenantDetailPage() {
  return (
    <AppShell>
      <Suspense fallback={<div className="h-40 bg-white rounded-2xl border border-slate-200 animate-pulse" />}>
        <TenantDetailContent />
      </Suspense>
    </AppShell>
  );
}
