'use client';

import React, { useEffect, useState } from 'react';
import { CheckCircle, Download, Edit, FilePlus, MessageCircle, SlidersHorizontal } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { StatusBadge } from '@/components/StatusBadge';
import { apiRequest, downloadAuthorizedFile, formatCurrency } from '@/services/api';
import type { MonthlyBill } from '@/types';

interface BillPreviewItem {
  tenancy_id: number;
  room_id: number;
  room_number: string;
  tenant_name: string;
  rent_amount: number;
  electricity_units: number;
  electricity_amount: number;
  maintenance_amount?: number;
  previous_outstanding: number;
  advance_adjusted: number;
  total_payable: number;
  already_billed: boolean;
}

export default function MonthlyBillsPage() {
  const now = new Date();
  const [month, setMonth] = useState(now.getMonth() + 1);
  const [year, setYear] = useState(now.getFullYear());
  const [bills, setBills] = useState<MonthlyBill[]>([]);
  const [previews, setPreviews] = useState<BillPreviewItem[]>([]);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [finalizeOnCreate, setFinalizeOnCreate] = useState(true);
  const [autoApplyAdvance, setAutoApplyAdvance] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const [adjustTarget, setAdjustTarget] = useState<MonthlyBill | null>(null);
  const [adjType, setAdjType] = useState<'credit' | 'debit' | 'waiver'>('credit');
  const [adjComponent, setAdjComponent] = useState<'rent' | 'electricity' | 'other'>('rent');
  const [adjAmount, setAdjAmount] = useState('');
  const [adjReason, setAdjReason] = useState('');

  const [editTarget, setEditTarget] = useState<MonthlyBill | null>(null);
  const [editRent, setEditRent] = useState('');
  const [editElec, setEditElec] = useState('');
  const [editOther, setEditOther] = useState('');
  const [editPrevOut, setEditPrevOut] = useState('');
  const [editNotes, setEditNotes] = useState('');

  async function loadBills() {
    try {
      const data = await apiRequest<MonthlyBill[]>(`/bills?month=${month}&year=${year}`);
      setBills(data);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load bills');
    }
  }

  useEffect(() => {
    loadBills();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [month, year]);

  async function handlePreview() {
    setError('');
    try {
      const data = await apiRequest<BillPreviewItem[]>('/bills/preview', {
        method: 'POST',
        body: JSON.stringify({ month, year, auto_apply_advance: autoApplyAdvance }),
      });
      setPreviews(data);
      setPreviewOpen(true);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Preview failed');
    }
  }

  async function handleGenerateAll() {
    const unbilledRoomIds = previews.filter((p) => !p.already_billed).map((p) => p.room_id);
    if (unbilledRoomIds.length === 0) {
      setError('All eligible rooms are already billed for this period.');
      return;
    }
    setError('');
    try {
      await apiRequest('/bills/generate', {
        method: 'POST',
        body: JSON.stringify({
          month,
          year,
          room_ids: unbilledRoomIds,
          finalize: finalizeOnCreate,
          auto_apply_advance: autoApplyAdvance,
        }),
      });
      setPreviewOpen(false);
      setMessage(`Generated bills for ${unbilledRoomIds.length} room(s).`);
      await loadBills();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Bill generation failed');
    }
  }

  async function handleFinalize(id: number) {
    setError('');
    await apiRequest(`/bills/${id}/finalize`, { method: 'POST' });
    await loadBills();
  }

  async function handleWhatsAppReminder(billId: number) {
    const res = await apiRequest<{ whatsapp_url: string }>(`/whatsapp/reminder/${billId}`);
    window.open(res.whatsapp_url, '_blank', 'noopener,noreferrer');
  }

  async function handleAdjustment(e: React.FormEvent) {
    e.preventDefault();
    if (!adjustTarget) return;
    setError('');
    try {
      await apiRequest(`/bills/${adjustTarget.id}/adjustments`, {
        method: 'POST',
        body: JSON.stringify({
          adjustment_type: adjType,
          component: adjComponent,
          amount: Number(adjAmount),
          reason: adjReason,
        }),
      });
      setAdjustTarget(null);
      setAdjAmount('');
      setAdjReason('');
      await loadBills();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Adjustment failed');
    }
  }

  function openEditBill(b: MonthlyBill) {
    setEditTarget(b);
    setEditRent(String(b.rent_amount));
    setEditElec(String(b.electricity_amount));
    setEditOther(String(b.other_charges));
    setEditPrevOut(String(b.previous_outstanding));
    setEditNotes(b.notes || '');
  }

  async function handleEditBill(e: React.FormEvent) {
    e.preventDefault();
    if (!editTarget) return;
    setError('');
    try {
      await apiRequest(`/bills/${editTarget.id}`, {
        method: 'PUT',
        body: JSON.stringify({
          rent_amount: Number(editRent),
          electricity_amount: Number(editElec),
          other_charges: Number(editOther),
          previous_outstanding: Number(editPrevOut),
          notes: editNotes || null,
        }),
      });
      setEditTarget(null);
      setMessage('Bill updated successfully.');
      await loadBills();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to update bill');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Monthly Billing</h2>
            <p className="text-sm text-slate-500">
              Preview, generate, finalize monthly bills, adjust credits/debits, and download PDFs
            </p>
          </div>
          <div className="flex items-center gap-3">
            <input
              type="number"
              min={1}
              max={12}
              value={month}
              onChange={(e) => setMonth(Number(e.target.value))}
              className="w-20 rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            />
            <input
              type="number"
              min={2020}
              max={2100}
              value={year}
              onChange={(e) => setYear(Number(e.target.value))}
              className="w-24 rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
            />
            <button
              type="button"
              onClick={handlePreview}
              className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
            >
              <FilePlus className="w-4 h-4" /> Preview &amp; Generate Bills
            </button>
          </div>
        </div>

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

        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-4 py-3">Bill No</th>
                  <th className="px-4 py-3">Room / Tenant</th>
                  <th className="px-4 py-3 text-right">Rent</th>
                  <th className="px-4 py-3 text-right">Electricity</th>
                  <th className="px-4 py-3 text-right">Maint / Other</th>
                  <th className="px-4 py-3 text-right">Adv Adj</th>
                  <th className="px-4 py-3 text-right">Payable</th>
                  <th className="px-4 py-3 text-right">Paid</th>
                  <th className="px-4 py-3 text-right">Balance</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {bills.length === 0 ? (
                  <tr>
                    <td colSpan={11} className="px-6 py-8 text-center text-slate-500">
                      No bills generated for {month}/{year}. Click &quot;Preview &amp; Generate Bills&quot;.
                    </td>
                  </tr>
                ) : (
                  bills.map((b) => (
                    <tr key={b.id} className="hover:bg-slate-50/70">
                      <td className="px-4 py-3 font-mono text-xs font-semibold">{b.bill_number}</td>
                      <td className="px-4 py-3">
                        <p className="font-semibold text-slate-900">Room {b.room?.room_number}</p>
                        <p className="text-xs text-slate-500">{b.tenant?.full_name}</p>
                      </td>
                      <td className="px-4 py-3 text-right">{formatCurrency(b.rent_amount)}</td>
                      <td className="px-4 py-3 text-right">
                        {formatCurrency(b.electricity_amount)}
                        <span className="block text-[11px] text-slate-400">{b.electricity_units} u</span>
                      </td>
                      <td className="px-4 py-3 text-right text-slate-700">
                        {formatCurrency(b.other_charges)}
                      </td>
                      <td className="px-4 py-3 text-right text-indigo-600">
                        {formatCurrency(b.advance_adjusted)}
                      </td>
                      <td className="px-4 py-3 text-right font-semibold">{formatCurrency(b.total_payable)}</td>
                      <td className="px-4 py-3 text-right text-emerald-600">{formatCurrency(b.total_paid)}</td>
                      <td className="px-4 py-3 text-right font-bold text-rose-600">
                        {formatCurrency(b.remaining_balance)}
                      </td>
                      <td className="px-4 py-3"><StatusBadge status={b.status} /></td>
                      <td className="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                        {b.total_paid <= 0 && b.status !== 'cancelled' && (
                          <button
                            type="button"
                            onClick={() => openEditBill(b)}
                            title="Edit Bill"
                            className="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200"
                          >
                            <Edit className="w-4 h-4" />
                          </button>
                        )}
                        {b.status === 'draft' && (
                          <button
                            type="button"
                            onClick={() => handleFinalize(b.id)}
                            title="Finalize Bill"
                            className="p-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                          >
                            <CheckCircle className="w-4 h-4" />
                          </button>
                        )}
                        {['finalized', 'partially_paid', 'paid'].includes(b.status) && (
                          <button
                            type="button"
                            onClick={() => setAdjustTarget(b)}
                            title="Add Adjustment"
                            className="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200"
                          >
                            <SlidersHorizontal className="w-4 h-4" />
                          </button>
                        )}
                        <button
                          type="button"
                          onClick={() => downloadAuthorizedFile(`/bills/${b.id}/pdf`, `${b.bill_number}.pdf`)}
                          title="Download PDF"
                          className="p-1.5 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100"
                        >
                          <Download className="w-4 h-4" />
                        </button>
                        {b.remaining_balance > 0 && (
                          <button
                            type="button"
                            onClick={() => handleWhatsAppReminder(b.id)}
                            title="Send WhatsApp Reminder"
                            className="p-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                          >
                            <MessageCircle className="w-4 h-4" />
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

      <Modal open={previewOpen} onClose={() => setPreviewOpen(false)} title={`Preview Bills (${month}/${year})`} maxWidth="max-w-4xl">
        <div className="space-y-4">
          <div className="flex flex-wrap gap-6 text-sm">
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={finalizeOnCreate} onChange={(e) => setFinalizeOnCreate(e.target.checked)} />
              Finalize bills immediately
            </label>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={autoApplyAdvance} onChange={(e) => setAutoApplyAdvance(e.target.checked)} />
              Auto-adjust tenant advance balances
            </label>
          </div>
          <div className="overflow-x-auto border rounded-xl">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-3 py-2">Room</th>
                  <th className="px-3 py-2">Tenant</th>
                  <th className="px-3 py-2 text-right">Rent</th>
                  <th className="px-3 py-2 text-right">Electricity</th>
                  <th className="px-3 py-2 text-right">Maint</th>
                  <th className="px-3 py-2 text-right">Prev Due</th>
                  <th className="px-3 py-2 text-right">Adv Adj</th>
                  <th className="px-3 py-2 text-right">Payable</th>
                  <th className="px-3 py-2">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y">
                {previews.map((p) => (
                  <tr key={p.tenancy_id}>
                    <td className="px-3 py-2 font-semibold">Room {p.room_number}</td>
                    <td className="px-3 py-2">{p.tenant_name}</td>
                    <td className="px-3 py-2 text-right">{formatCurrency(p.rent_amount)}</td>
                    <td className="px-3 py-2 text-right">{formatCurrency(p.electricity_amount)}</td>
                    <td className="px-3 py-2 text-right">{formatCurrency(p.maintenance_amount ?? 0)}</td>
                    <td className="px-3 py-2 text-right">{formatCurrency(p.previous_outstanding)}</td>
                    <td className="px-3 py-2 text-right text-indigo-600">{formatCurrency(p.advance_adjusted)}</td>
                    <td className="px-3 py-2 text-right font-bold">{formatCurrency(p.total_payable)}</td>
                    <td className="px-3 py-2 text-xs">
                      {p.already_billed ? 'Already Billed' : 'Ready'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setPreviewOpen(false)} className="px-4 py-2 rounded-xl border text-sm">
              Close
            </button>
            <button type="button" onClick={handleGenerateAll} className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Generate Unbilled Rooms
            </button>
          </div>
        </div>
      </Modal>

      <Modal open={Boolean(adjustTarget)} onClose={() => setAdjustTarget(null)} title={`Adjust Bill – ${adjustTarget?.bill_number}`}>
        <form onSubmit={handleAdjustment} className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Type</label>
              <select
                value={adjType}
                onChange={(e) => setAdjType(e.target.value as 'credit' | 'debit' | 'waiver')}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="credit">Credit (-)</option>
                <option value="waiver">Waiver (-)</option>
                <option value="debit">Debit (+)</option>
              </select>
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Component</label>
              <select
                value={adjComponent}
                onChange={(e) => setAdjComponent(e.target.value as 'rent' | 'electricity' | 'other')}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="rent">Rent</option>
                <option value="electricity">Electricity</option>
                <option value="other">Other</option>
              </select>
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Amount (₹) *</label>
            <input
              type="number"
              step="0.01"
              required
              value={adjAmount}
              onChange={(e) => setAdjAmount(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Audit Reason *</label>
            <input
              type="text"
              required
              value={adjReason}
              onChange={(e) => setAdjReason(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setAdjustTarget(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Record Adjustment
            </button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(editTarget)} onClose={() => setEditTarget(null)} title={`Edit Bill – ${editTarget?.bill_number}`}>
        <form onSubmit={handleEditBill} className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Rent (₹) *</label>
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
              <label className="block text-sm font-medium text-slate-700 mb-1">Electricity (₹) *</label>
              <input
                type="number"
                step="0.01"
                required
                value={editElec}
                onChange={(e) => setEditElec(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Maint / Other (₹) *</label>
              <input
                type="number"
                step="0.01"
                required
                value={editOther}
                onChange={(e) => setEditOther(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Previous Outstanding (₹)</label>
              <input
                type="number"
                step="0.01"
                value={editPrevOut}
                onChange={(e) => setEditPrevOut(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Notes</label>
            <input
              type="text"
              value={editNotes}
              onChange={(e) => setEditNotes(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setEditTarget(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Save Bill Changes
            </button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
