import { Link } from '@inertiajs/react';
import ModalDialog from '@/Components/ModalDialog';
import StatusBadge from '@/Components/StatusBadge';
import { formatDateTime } from '@/Components/AppLayout';

export default function ActivityLogModal({ log, onClose }) {
    return (
        <ModalDialog
            open={Boolean(log)}
            onClose={onClose}
            title={log ? `Activity Log #${log.id}` : 'Activity Log Details'}
            description={log ? `${log.event} • ${formatDateTime(log.created_at)}` : ''}
            maxWidth="max-w-xl"
        >
            {log && (
                <div className="space-y-4 text-xs">
                    <div className="flex flex-wrap items-center gap-2">
                        <span
                            className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${
                                log.source === 'wordpress'
                                    ? 'border-indigo-200 bg-indigo-50 text-indigo-800'
                                    : 'border-zinc-200 bg-zinc-100 text-zinc-700'
                            }`}
                        >
                            {log.source === 'wordpress' ? 'WordPress Site' : 'Central Platform'}
                        </span>
                        <StatusBadge status={log.severity || 'info'} />
                        <StatusBadge status={log.status} />
                    </div>

                    <div className="grid gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-3.5 sm:grid-cols-2">
                        <div>
                            <span className="block text-[11px] font-semibold tracking-wide text-zinc-400 uppercase">Website</span>
                            <span className="mt-0.5 block font-medium text-zinc-900">
                                {log.website ? (
                                    <Link href={`/websites/${log.website.id}`} className="text-sky-700 hover:underline">
                                        {log.website.name}
                                    </Link>
                                ) : (
                                    '—'
                                )}
                            </span>
                        </div>
                        <div>
                            <span className="block text-[11px] font-semibold tracking-wide text-zinc-400 uppercase">IP Address</span>
                            <span className="mt-0.5 block font-mono text-zinc-800">{log.ip_address || '—'}</span>
                        </div>
                        <div>
                            <span className="block text-[11px] font-semibold tracking-wide text-zinc-400 uppercase">Actor / WP User</span>
                            <span className="mt-0.5 block font-medium text-zinc-900">
                                {log.actor ? `${log.actor.name} (${log.actor.email})` : log.metadata?.wp_actor_email || 'System'}
                            </span>
                        </div>
                        <div>
                            <span className="block text-[11px] font-semibold tracking-wide text-zinc-400 uppercase">Category</span>
                            <span className="mt-0.5 block font-mono text-zinc-800">{log.category || '—'}</span>
                        </div>
                        {log.target_user && (
                            <div className="sm:col-span-2">
                                <span className="block text-[11px] font-semibold tracking-wide text-zinc-400 uppercase">Target Employee</span>
                                <span className="mt-0.5 block font-medium text-zinc-900">
                                    {log.target_user.name} ({log.target_user.email})
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="space-y-1.5">
                        <span className="block text-[11px] font-semibold tracking-wide text-zinc-500 uppercase">Full Message</span>
                        <div className="rounded-xl border border-zinc-200 bg-white p-3.5 text-sm leading-relaxed break-words whitespace-pre-wrap text-zinc-900">
                            {log.message}
                        </div>
                    </div>

                    {log.metadata && Object.keys(log.metadata).length > 0 && (
                        <div className="space-y-1.5">
                            <span className="block text-[11px] font-semibold tracking-wide text-zinc-500 uppercase">Event Metadata</span>
                            <pre className="max-h-44 overflow-auto rounded-xl bg-zinc-950 p-3 font-mono text-[11px] text-zinc-100">
                                {JSON.stringify(log.metadata, null, 2)}
                            </pre>
                        </div>
                    )}

                    <div className="flex justify-end pt-1">
                        <button
                            type="button"
                            autoFocus
                            onClick={onClose}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                        >
                            Close
                        </button>
                    </div>
                </div>
            )}
        </ModalDialog>
    );
}
