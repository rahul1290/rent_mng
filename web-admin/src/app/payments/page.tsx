'use client';

import React, { useEffect, useState } from 'react';
import { Download, Edit, IndianRupee, MessageCircle, RotateCcw, Search } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { apiRequest, downloadAuthorizedFile, formatCurrency } from '@/services/api';
import type { MonthlyBill, Payment, Tenant } from '@/types';

export default function PaymentsPage() {
  const [payments, setPayments] = useState<Payment[]>([]);
  const [tenants, setTenants] = useState<Tenant[]>([]);
  const [openBills, setOpenBills] = useState<MonthlyBill[]>([]);
  const [search, setSearch] = useState('');
  const [error, setError] = useState('');
  const [lastWhatsappUrl, setLastWhatsappUrl] = useState('');

  const [tenantId, setTenantId] = useState('');
  const [billId, setBillId] = useState('');
  const [paymentDate, setPaymentDate] = useState(new Date().toISOString().slice(0, 10));
  const [amount, setAmount] = useState('');
  const [category, setCategory] = useState<'both' | 'rent' | 'electricity' | 'advance' | 'other'>('both');
  const [mode, setMode] = useState<'cash' | 'upi' | 'bank_transfer' | 'other'>('upi');
  const [reference, setReference] = useState('');
  const [remarks, setRemarks] = useState('');

  const [reverseTarget, setReverseTarget] = useState<Payment | null>(null);
  const [reverseReason, setReverseReason] = useState('');

  const [editTarget, setEditTarget] = useState<Payment | null>(null);
  const [editAmount, setEditAmount] = useState('');
  const [editDate, setEditDate] = useState('');
  const [editCategory, setEditCategory] = useState<'both' | 'rent' | 'electricity' | 'advance' | 'other'>('both');
  const [editMode, setEditMode] = useState<'cash' | 'upi' | 'bank_transfer' | 'other'>('upi');
  const [editRef, setEditRef] = useState('');
  const [editRemarks, setEditRemarks] = useState('');

  async function load() {
    try {
      const q = search ? `?search=${encodeURIComponent(search)}` : '';
      const [payData, tenData, billData] = await Promise.all([
        apiRequest<Payment[]>(`/payments${q}`),
        apiRequest<Tenant[]>('/tenants'),
        apiRequest<MonthlyBill[]>('/bills'),
      ]);
      setPayments(payData);
      setTenants(tenData);
      setOpenBills(billData.filter((b) => ['finalized', 'partially_paid'].includes(b.status) && b.remaining_balance > 0));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load payments');
    }
  }

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const tenantBills = openBills.filter((b) => String(b.tenant_id) === tenantId);

  async function handleRecordPayment(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setLastWhatsappUrl('');
    try {
      const res = await apiRequest<{
        payment: Payment;
        excess_to_advance: number;
        whatsapp: { whatsapp_url: string };
      }>('/payments', {
        method: 'POST',
        body: JSON.stringify({
          tenant_id: Number(tenantId),
          monthly_bill_id: billId ? Number(billId) : null,
          payment_date: paymentDate,
          amount: Number(amount),
          category,
          payment_mode: mode,
          transaction_reference: reference || null,
          remarks: remarks || null,
        }),
      });
      setAmount('');
      setReference('');
      setRemarks('');
      setLastWhatsappUrl(res.whatsapp.whatsapp_url);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Payment failed');
    }
  }

  async function openWhatsApp(paymentId: number) {
    const res = await apiRequest<{ whatsapp_url: string }>(`/whatsapp/payment/${paymentId}`);
    window.open(res.whatsapp_url, '_blank', 'noopener,noreferrer');
  }

  async function handleReverse(e: React.FormEvent) {
    e.preventDefault();
    if (!reverseTarget) return;
    setError('');
    try {
      await apiRequest(`/payments/${reverseTarget.id}/reverse`, {
        method: 'POST',
        body: JSON.stringify({ reason: reverseReason }),
      });
      setReverseTarget(null);
      setReverseReason('');
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Reversal failed');
    }
  }

  function openEditPayment(p: Payment) {
    setEditTarget(p);
    setEditAmount(String(p.amount));
    setEditDate(p.payment_date?.slice(0, 10) || '');
    setEditCategory((p.category as typeof editCategory) || 'both');
    setEditMode((p.payment_mode as typeof editMode) || 'upi');
    setEditRef(p.transaction_reference || '');
    setEditRemarks(p.remarks || '');
  }

  async function handleEditPayment(e: React.FormEvent) {
    e.preventDefault();
    if (!editTarget) return;
    setError('');
    try {
      await apiRequest(`/payments/${editTarget.id}`, {
        method: 'PUT',
        body: JSON.stringify({
          amount: Number(editAmount),
          payment_date: editDate,
          category: editCategory,
          payment_mode: editMode,
          transaction_reference: editRef || null,
          remarks: editRemarks || null,
        }),
      });
      setEditTarget(null);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to update payment');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div>
          <h2 className="text-xl font-bold text-slate-900">Payment Collection</h2>
          <p className="text-sm text-slate-500">
            Collect rent, electricity, combined, or advance payments with automatic bill allocation &amp; WhatsApp receipts
          </p>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}

        {lastWhatsappUrl && (
          <div className="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-3">
            <span className="text-sm font-medium text-emerald-800">
              Payment recorded! Share the confirmation message directly via WhatsApp:
            </span>
            <a
              href={lastWhatsappUrl}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700"
            >
              <MessageCircle className="w-4 h-4" /> Send WhatsApp Confirmation
            </a>
          </div>
        )}

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Quick Payment Form */}
          <form onSubmit={handleRecordPayment} className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <div className="flex items-center gap-2 font-semibold text-slate-900">
              <IndianRupee className="w-5 h-5 text-indigo-600" /> Record Payment
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Tenant *</label>
              <select
                required
                value={tenantId}
                onChange={(e) => {
                  setTenantId(e.target.value);
                  setBillId('');
                }}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="">Select tenant...</option>
                {tenants.map((t) => (
                  <option key={t.id} value={t.id}>
                    {t.full_name} {t.current_room ? `(Room ${t.current_room.room_number})` : ''}
                  </option>
                ))}
              </select>
            </div>
            {tenantBills.length > 0 && (
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Apply to Bill</label>
                <select
                  value={billId}
                  onChange={(e) => {
                    setBillId(e.target.value);
                    const b = tenantBills.find((x) => String(x.id) === e.target.value);
                    if (b && !amount) setAmount(String(b.remaining_balance));
                  }}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
                >
                  <option value="">Auto (Oldest Unpaid First)</option>
                  {tenantBills.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.bill_number} – Due {formatCurrency(b.remaining_balance)}
                    </option>
                  ))}
                </select>
              </div>
            )}
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Amount (₹) *</label>
                <input
                  type="number"
                  step="0.01"
                  required
                  value={amount}
                  onChange={(e) => setAmount(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Date *</label>
                <input
                  type="date"
                  required
                  value={paymentDate}
                  onChange={(e) => setPaymentDate(e.target.value)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Category *</label>
                <select
                  value={category}
                  onChange={(e) => setCategory(e.target.value as typeof category)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
                >
                  <option value="both">Rent &amp; Electricity</option>
                  <option value="rent">Rent Only</option>
                  <option value="electricity">Electricity Only</option>
                  <option value="advance">Advance Deposit</option>
                  <option value="other">Other Charges</option>
                </select>
              </div>
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1">Mode *</label>
                <select
                  value={mode}
                  onChange={(e) => setMode(e.target.value as typeof mode)}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
                >
                  <option value="upi">UPI</option>
                  <option value="cash">Cash</option>
                  <option value="bank_transfer">Bank Transfer</option>
                  <option value="other">Other</option>
                </select>
              </div>
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Transaction Reference</label>
              <input
                type="text"
                value={reference}
                onChange={(e) => setReference(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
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
            <button
              type="submit"
              className="w-full py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
            >
              Record Payment
            </button>
          </form>

          {/* Payment History */}
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden lg:col-span-2">
            <div className="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
              <span className="font-semibold text-slate-800">Payment History</span>
              <div className="flex gap-2">
                <div className="relative">
                  <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
                  <input
                    type="text"
                    placeholder="Search receipt, room, tenant..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && load()}
                    className="pl-9 pr-3 py-1.5 rounded-xl border border-slate-300 text-sm"
                  />
                </div>
                <button type="button" onClick={load} className="px-3 py-1.5 rounded-xl bg-slate-100 text-xs font-semibold">
                  Filter
                </button>
              </div>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Date / Receipt</th>
                    <th className="px-4 py-3">Tenant / Room</th>
                    <th className="px-4 py-3">Category / Mode</th>
                    <th className="px-4 py-3 text-right">Amount</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {payments.map((p) => (
                    <tr key={p.id} className={p.is_reversed ? 'bg-rose-50/40 text-slate-400' : ''}>
                      <td className="px-4 py-3">
                        <p className="font-medium text-slate-900">{p.payment_date?.slice(0, 10)}</p>
                        <p className="font-mono text-xs text-slate-500">{p.receipt_number}</p>
                      </td>
                      <td className="px-4 py-3">
                        <p className="font-medium">{p.tenant?.full_name}</p>
                        <p className="text-xs text-slate-500">Room {p.room?.room_number}</p>
                      </td>
                      <td className="px-4 py-3 capitalize">
                        {p.category} • {p.payment_mode.replace('_', ' ')}
                      </td>
                      <td className="px-4 py-3 text-right font-bold">{formatCurrency(p.amount)}</td>
                      <td className="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                        <button
                          type="button"
                          onClick={() => downloadAuthorizedFile(`/payments/${p.id}/receipt-pdf`, `${p.receipt_number}.pdf`)}
                          title="Download PDF Receipt"
                          className="p-1.5 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100"
                        >
                          <Download className="w-4 h-4" />
                        </button>
                        {!p.is_reversed && p.amount > 0 && (
                          <>
                            <button
                              type="button"
                              onClick={() => openEditPayment(p)}
                              title="Edit Payment"
                              className="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200"
                            >
                              <Edit className="w-4 h-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => openWhatsApp(p.id)}
                              title="Send WhatsApp Receipt"
                              className="p-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                            >
                              <MessageCircle className="w-4 h-4" />
                            </button>
                            <button
                              type="button"
                              onClick={() => setReverseTarget(p)}
                              title="Reverse Payment"
                              className="p-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100"
                            >
                              <RotateCcw className="w-4 h-4" />
                            </button>
                          </>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <Modal open={Boolean(reverseTarget)} onClose={() => setReverseTarget(null)} title={`Reverse Payment ${reverseTarget?.receipt_number}`}>
        <form onSubmit={handleReverse} className="space-y-4">
          <p className="text-sm text-slate-600">
            Reversing creates an auditable reversal entry and restores unpaid balances on linked bills.
          </p>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Reversal Reason *</label>
            <input
              type="text"
              required
              value={reverseReason}
              onChange={(e) => setReverseReason(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setReverseTarget(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-rose-600 text-white text-sm font-semibold">
              Confirm Reversal
            </button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(editTarget)} onClose={() => setEditTarget(null)} title={`Edit Payment ${editTarget?.receipt_number}`}>
        <form onSubmit={handleEditPayment} className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Amount (₹) *</label>
              <input
                type="number"
                step="0.01"
                required
                value={editAmount}
                onChange={(e) => setEditAmount(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Date *</label>
              <input
                type="date"
                required
                value={editDate}
                onChange={(e) => setEditDate(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Category</label>
              <select
                value={editCategory}
                onChange={(e) => setEditCategory(e.target.value as typeof editCategory)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="both">Rent &amp; Electricity</option>
                <option value="rent">Rent Only</option>
                <option value="electricity">Electricity Only</option>
                <option value="advance">Advance Deposit</option>
                <option value="other">Other Charges</option>
              </select>
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Mode</label>
              <select
                value={editMode}
                onChange={(e) => setEditMode(e.target.value as typeof editMode)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="upi">UPI</option>
                <option value="cash">Cash</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="other">Other</option>
              </select>
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Transaction Reference</label>
            <input
              type="text"
              value={editRef}
              onChange={(e) => setEditRef(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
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
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setEditTarget(null)} className="px-4 py-2 rounded-xl border text-sm">
              Cancel
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              Save Payment Changes
            </button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
