import { AlertTriangle, CheckCircle2, Clock, ShieldAlert, XCircle } from 'lucide-react';

const STATUS_MAP = {
    connected: { cls: 'bg-emerald-50 text-emerald-800 border-emerald-200', icon: CheckCircle2, label: 'Connected' },
    active: { cls: 'bg-emerald-50 text-emerald-800 border-emerald-200', icon: CheckCircle2, label: 'Active' },
    success: { cls: 'bg-emerald-50 text-emerald-800 border-emerald-200', icon: CheckCircle2, label: 'Success' },
    completed: { cls: 'bg-emerald-50 text-emerald-800 border-emerald-200', icon: CheckCircle2, label: 'Completed' },
    approved: { cls: 'bg-emerald-50 text-emerald-800 border-emerald-200', icon: CheckCircle2, label: 'Approved' },
    pending: { cls: 'bg-amber-50 text-amber-800 border-amber-200', icon: Clock, label: 'Pending' },
    suspended: { cls: 'bg-amber-50 text-amber-800 border-amber-200', icon: AlertTriangle, label: 'Suspended' },
    on_hold: { cls: 'bg-amber-50 text-amber-800 border-amber-200', icon: Clock, label: 'On Hold' },
    warning: { cls: 'bg-amber-50 text-amber-800 border-amber-200', icon: AlertTriangle, label: 'Warning' },
    disconnected: { cls: 'bg-slate-100 text-slate-700 border-slate-300', icon: XCircle, label: 'Disconnected' },
    inactive: { cls: 'bg-slate-100 text-slate-700 border-slate-300', icon: XCircle, label: 'Inactive' },
    archived: { cls: 'bg-slate-100 text-slate-700 border-slate-300', icon: XCircle, label: 'Archived' },
    cancelled: { cls: 'bg-slate-100 text-slate-600 border-slate-300', icon: XCircle, label: 'Cancelled' },
    revoked: { cls: 'bg-rose-50 text-rose-800 border-rose-200', icon: XCircle, label: 'Revoked' },
    rejected: { cls: 'bg-rose-50 text-rose-800 border-rose-200', icon: XCircle, label: 'Rejected' },
    error: { cls: 'bg-rose-50 text-rose-800 border-rose-200', icon: ShieldAlert, label: 'Error' },
    failure: { cls: 'bg-rose-50 text-rose-800 border-rose-200', icon: ShieldAlert, label: 'Failed' },
    failed: { cls: 'bg-rose-50 text-rose-800 border-rose-200', icon: ShieldAlert, label: 'Failed' },
    critical: { cls: 'bg-rose-100 text-rose-900 border-rose-300', icon: ShieldAlert, label: 'Critical' },
    info: { cls: 'bg-sky-50 text-sky-800 border-sky-200', icon: CheckCircle2, label: 'Info' },
};

export default function StatusBadge({ status, label }) {
    const key = String(status || '').toLowerCase();
    const meta = STATUS_MAP[key] || {
        cls: 'bg-slate-100 text-slate-700 border-slate-200',
        icon: Clock,
        label: status || 'Unknown',
    };
    const Icon = meta.icon;

    return (
        <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ${meta.cls}`}>
            <Icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            <span>{label || meta.label}</span>
        </span>
    );
}
