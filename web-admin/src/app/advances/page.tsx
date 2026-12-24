'use client';

import React, { useEffect, useState } from 'react';
import { Wallet } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { Modal } from '@/components/Modal';
import { apiRequest, formatCurrency } from '@/services/api';
import type { AdvanceTransaction, MonthlyBill } from '@/types';

interface AdvanceOverview {
  total_advance_balance: number;
  tenants: Array<{
    tenant_id: number;
    full_name: string;
    mobile: string;
    current_room: string | null;
    advance_balance: number;
  }>;
  recent_transactions: AdvanceTransaction[];
}

export default function AdvancesPage() {
  const [data, setData] = useState<AdvanceOverview | null>(null);
  const [openBills, setOpenBills] = useState<MonthlyBill[]>([]);
  const [error, setError] = useState('');

  const [refundTarget, setRefundTarget] = useState<{ tenant_id: number; full_name: string; advance_balance: number } | null>(null);
  const [refundAmount, setRefundAmount] = useState('');
  const [refundMode, setRefundMode] = useState<'cash' | 'upi' | 'bank_transfer'>('cash');
  const [refundRemarks, setRefundRemarks] = useState('');

  const [adjustTarget, setAdjustTarget] = useState<{ tenant_id: number; full_name: string; advance_balance: number } | null>(null);
  const [adjustBillId, setAdjustBillId] = useState('');
  const [adjustAmount, setAdjustAmount] = useState('');

  async function load() {
    try {
      const [adv, bills] = await Promise.all([
        apiRequest<AdvanceOverview>('/advances'),
        apiRequest<MonthlyBill[]>('/bills'),
      ]);
      setData(adv);
      setOpenBills(bills.filter((b) => ['finalized', 'partially_paid'].includes(b.status) && b.remaining_balance > 0));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load advances');
    }
  }

  useEffect(() => {
    load();
  }, []);

  async function handleRefund(e: React.FormEvent) {
    e.preventDefault();
    if (!refundTarget) return;
    setError('');
    try {
      await apiRequest('/advance/refund', {
        method: 'POST',
        body: JSON.stringify({
          tenant_id: refundTarget.tenant_id,
          amount: Number(refundAmount),
          payment_mode: refundMode,
          remarks: refundRemarks || 'Advance refund settlement',
        }),
      });
      setRefundTarget(null);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Refund failed');
    }
  }

  async function handleAdjust(e: React.FormEvent) {
    e.preventDefault();
    if (!adjustTarget) return;
    setError('');
    try {
      await apiRequest('/advance/adjust', {
        method: 'POST',
        body: JSON.stringify({
          tenant_id: adjustTarget.tenant_id,
          monthly_bill_id: Number(adjustBillId),
          amount: Number(adjustAmount),
        }),
      });
      setAdjustTarget(null);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Adjustment failed');
    }
  }

  return (
    <AppShell>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Advance Management</h2>
            <p className="text-sm text-slate-500">
              Track tenant advance balances, manual bill adjustments, and explicit move-out refunds
            </p>
          </div>
          <div className="bg-indigo-50 border border-indigo-200 px-4 py-2.5 rounded-xl flex items-center gap-2">
            <Wallet className="w-5 h-5 text-indigo-600" />
            <span className="text-xs font-medium text-indigo-700">Total Held Advance:</span>
            <span className="text-base font-bold text-indigo-900">
              {formatCurrency(data?.total_advance_balance)}
            </span>
          </div>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {error}
          </div>
        )}

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
              Tenant Advance Balances
            </div>
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-4 py-3">Tenant</th>
                  <th className="px-4 py-3">Room</th>
                  <th className="px-4 py-3 text-right">Balance</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data?.tenants.map((t) => (
                  <tr key={t.tenant_id}>
                    <td className="px-4 py-3 font-medium">
                      {t.full_name}
                      <span className="block text-xs text-slate-400">{t.mobile}</span>
                    </td>
                    <td className="px-4 py-3">{t.current_room ? `Room ${t.current_room}` : 'Former / Unassigned'}</td>
                    <td className="px-4 py-3 text-right font-bold text-indigo-600">
                      {formatCurrency(t.advance_balance)}
                    </td>
                    <td className="px-4 py-3 text-right space-x-1.5">
                      {t.advance_balance > 0 && (
                        <>
                          <button
                            type="button"
                            onClick={() => {
                              setAdjustTarget(t);
                              setAdjustBillId('');
                              setAdjustAmount(String(t.advance_balance));
                            }}
                            className="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold"
                          >
                            Adjust Bill
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              setRefundTarget(t);
                              setRefundAmount(String(t.advance_balance));
                            }}
                            className="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-700 text-xs font-semibold"
                          >
                            Refund
                          </button>
                        </>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 font-semibold text-slate-800">
              Advance Transaction Ledger
            </div>
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th className="px-4 py-3">Date</th>
                  <th className="px-4 py-3">Tenant</th>
                  <th className="px-4 py-3">Type</th>
                  <th className="px-4 py-3 text-right">Amount</th>
                  <th className="px-4 py-3 text-right">Balance</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data?.recent_transactions.map((tx) => (
                  <tr key={tx.id}>
                    <td className="px-4 py-3">{tx.transaction_date?.slice(0, 10)}</td>
                    <td className="px-4 py-3">{tx.tenant?.full_name}</td>
                    <td className="px-4 py-3 capitalize">{tx.transaction_type}</td>
                    <td className={`px-4 py-3 text-right font-semibold ${tx.direction === 'credit' ? 'text-emerald-600' : 'text-rose-600'}`}>
                      {tx.direction === 'credit' ? '+' : '-'}{formatCurrency(tx.amount)}
                    </td>
                    <td className="px-4 py-3 text-right font-bold">{formatCurrency(tx.balance_after)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <Modal open={Boolean(refundTarget)} onClose={() => setRefundTarget(null)} title={`Refund Advance – ${refundTarget?.full_name}`}>
        <form onSubmit={handleRefund} className="space-y-4">
          <p className="text-sm text-slate-600">
            Available balance: <strong>{formatCurrency(refundTarget?.advance_balance)}</strong>
          </p>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Refund Amount (₹) *</label>
              <input type="number" step="0.01" required value={refundAmount} onChange={(e) => setRefundAmount(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Mode</label>
              <select value={refundMode} onChange={(e) => setRefundMode(e.target.value as typeof refundMode)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                <option value="cash">Cash</option>
                <option value="upi">UPI</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </div>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Remarks</label>
            <input type="text" value={refundRemarks} onChange={(e) => setRefundRemarks(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setRefundTarget(null)} className="px-4 py-2 rounded-xl border text-sm">Cancel</button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-amber-600 text-white text-sm font-semibold">Confirm Refund</button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(adjustTarget)} onClose={() => setAdjustTarget(null)} title={`Adjust Advance – ${adjustTarget?.full_name}`}>
        <form onSubmit={handleAdjust} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Select Open Bill *</label>
            <select required value={adjustBillId} onChange={(e) => setAdjustBillId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
              <option value="">Choose bill...</option>
              {openBills
                .filter((b) => b.tenant_id === adjustTarget?.tenant_id)
                .map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.bill_number} (Due {formatCurrency(b.remaining_balance)})
                  </option>
                ))}
            </select>
          </div>
          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1">Amount to Apply (₹) *</label>
            <input type="number" step="0.01" required value={adjustAmount} onChange={(e) => setAdjustAmount(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setAdjustTarget(null)} className="px-4 py-2 rounded-xl border text-sm">Cancel</button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Apply Advance</button>
          </div>
        </form>
      </Modal>
    </AppShell>
  );
}
