import React from 'react';

interface StatusBadgeProps {
  status: string;
}

const LABELS: Record<string, string> = {
  paid: 'Paid',
  partially_paid: 'Partially Paid',
  pending: 'Pending',
  finalized: 'Pending',
  not_generated: 'Not Generated',
  draft: 'Draft',
  vacant: 'Vacant',
  occupied: 'Occupied',
  maintenance: 'Maintenance',
  archived: 'Archived',
  active: 'Active',
  moved_out: 'Moved Out',
  cancelled: 'Cancelled',
};

const STYLES: Record<string, string> = {
  paid: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  occupied: 'bg-indigo-50 text-indigo-700 border-indigo-200',
  partially_paid: 'bg-amber-50 text-amber-700 border-amber-200',
  pending: 'bg-rose-50 text-rose-700 border-rose-200',
  finalized: 'bg-rose-50 text-rose-700 border-rose-200',
  maintenance: 'bg-amber-50 text-amber-700 border-amber-200',
  not_generated: 'bg-slate-100 text-slate-600 border-slate-200',
  draft: 'bg-slate-100 text-slate-600 border-slate-200',
  vacant: 'bg-slate-100 text-slate-600 border-slate-200',
  moved_out: 'bg-slate-100 text-slate-600 border-slate-200',
  archived: 'bg-slate-100 text-slate-500 border-slate-200',
  cancelled: 'bg-slate-100 text-slate-500 border-slate-200',
};

export function StatusBadge({ status }: StatusBadgeProps) {
  const key = (status || '').toLowerCase();
  const label = LABELS[key] || status;
  const cls = STYLES[key] || 'bg-slate-100 text-slate-600 border-slate-200';

  return (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ${cls}`}>
      {label}
    </span>
  );
}
