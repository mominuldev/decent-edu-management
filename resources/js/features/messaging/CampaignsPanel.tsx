import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Inbox, Loader2, Megaphone, Plus, Send, Trash2 } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn, money } from '@/lib/cn';
import {
    createCampaign, deleteCampaign, estimateCampaign, listCampaigns, sendCampaign,
    type Campaign, type CampaignEstimate,
} from './api';

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
const labelCls = 'mb-1.5 block text-[13px] font-medium text-fg';

const statusTone: Record<string, 'neutral' | 'brand' | 'success' | 'warning'> = {
    draft: 'neutral', scheduled: 'brand', sending: 'warning', sent: 'success', failed: 'warning',
};

/**
 * Bulk marketing sends. Separate from the transactional Send tab because the money and the
 * consent rules are different — the estimate step exists so nobody discovers the cost of a
 * 2,000-contact campaign by spending it.
 */
export function CampaignsPanel() {
    const qc = useQueryClient();
    const toast = useToast();

    const [creating, setCreating] = useState(false);
    const [sending, setSending] = useState<Campaign | null>(null);
    const [estimate, setEstimate] = useState<CampaignEstimate | null>(null);
    const [deleting, setDeleting] = useState<Campaign | null>(null);

    const { data: campaigns = [], isLoading } = useQuery({ queryKey: ['campaigns'], queryFn: listCampaigns });
    const invalidate = () => qc.invalidateQueries({ queryKey: ['campaigns'] });

    const openSend = useMutation({
        mutationFn: (c: Campaign) => estimateCampaign(c.id),
        onSuccess: (e) => setEstimate(e),
        onError: (e) => { setSending(null); toast.error(toApiError(e).message); },
    });

    const send = useMutation({
        mutationFn: (id: number) => sendCampaign(id),
        onSuccess: (c) => {
            invalidate();
            setSending(null);
            setEstimate(null);
            toast.success(`Queued to ${c.recipient_count} recipient(s)`);
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const remove = useMutation({
        mutationFn: (id: number) => deleteCampaign(id),
        onSuccess: () => { invalidate(); setDeleting(null); toast.success('Campaign removed'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Card>
            <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">Marketing campaigns</h3>
                    <p className="max-w-2xl text-[12.5px] text-muted">
                        Bulk SMS to your contacts. Use <code className="rounded bg-surface-2 px-1">{'{name}'}</code> in
                        the message and each recipient gets their own name. The audience is worked out when you send,
                        not when you draft.
                    </p>
                </div>
                <Button onClick={() => setCreating(true)}><Plus size={16} /> New campaign</Button>
            </div>

            <div className="overflow-x-auto border-t border-border">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Loading…
                    </div>
                ) : campaigns.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">No campaigns yet</p>
                        <p className="text-[13px] text-muted">Draft one, check the estimate, then send.</p>
                    </div>
                ) : (
                    <table className="w-full min-w-[720px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Campaign</th>
                                <th className="px-5 py-2.5 font-semibold">Audience</th>
                                <th className="px-5 py-2.5 font-semibold">Status</th>
                                <th className="px-5 py-2.5 font-semibold">Sent to</th>
                                <th className="px-5 py-2.5 font-semibold">Cost</th>
                                <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {campaigns.map((c) => (
                                <tr key={c.id} className="border-b border-border last:border-0">
                                    <td className="px-5 py-3">
                                        <div className="flex items-center gap-2">
                                            <Megaphone size={14} className="shrink-0 text-faint" />
                                            <div className="min-w-0">
                                                <div className="font-medium text-fg">{c.name}</div>
                                                <div className="truncate text-[11.5px] text-faint">{c.body}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-5 py-3 text-muted">
                                        {c.audience_type === 'all' ? 'All contacts'
                                            : c.audience_type === 'type' ? `Type: ${c.audience_filter.type ?? '—'}`
                                                : `${c.audience_filter.phones?.length ?? 0} number(s)`}
                                    </td>
                                    <td className="px-5 py-3"><Badge tone={statusTone[c.status] ?? 'neutral'}>{c.status}</Badge></td>
                                    <td className="tnum px-5 py-3 text-muted">{c.recipient_count || '—'}</td>
                                    <td className="tnum px-5 py-3 text-muted">{c.estimated_cost ? money(c.estimated_cost) : '—'}</td>
                                    <td className="px-5 py-3">
                                        <div className="flex items-center justify-end gap-1.5">
                                            {c.editable && (
                                                <>
                                                    <Button variant="outline" onClick={() => { setSending(c); openSend.mutate(c); }}>
                                                        <Send size={15} /> Send
                                                    </Button>
                                                    <button onClick={() => setDeleting(c)} aria-label={`Remove ${c.name}`}
                                                        className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500">
                                                        <Trash2 size={16} />
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            {creating && <CampaignForm onClose={() => setCreating(false)} onSaved={() => { invalidate(); setCreating(false); }} />}

            {sending && (
                <Modal
                    open
                    onClose={() => { setSending(null); setEstimate(null); }}
                    title={`Send “${sending.name}”`}
                    footer={
                        <>
                            <Button variant="outline" onClick={() => { setSending(null); setEstimate(null); }} disabled={send.isPending}>Cancel</Button>
                            <Button onClick={() => send.mutate(sending.id)} disabled={send.isPending || !estimate?.affordable}>
                                {send.isPending ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />} Send now
                            </Button>
                        </>
                    }
                >
                    {!estimate ? (
                        <div className="flex items-center justify-center gap-2 py-8 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Working out the audience…
                        </div>
                    ) : (
                        <div className="space-y-4">
                            <div className="grid grid-cols-3 gap-3 text-center">
                                <div className="rounded-xl bg-surface-2 px-3 py-3">
                                    <div className="tnum text-[20px] font-bold text-fg">{estimate.recipient_count}</div>
                                    <div className="text-[12px] text-muted">recipients</div>
                                </div>
                                <div className="rounded-xl bg-surface-2 px-3 py-3">
                                    <div className="tnum text-[20px] font-bold text-fg">{money(estimate.estimated_cost)}</div>
                                    <div className="text-[12px] text-muted">cost</div>
                                </div>
                                <div className="rounded-xl bg-surface-2 px-3 py-3">
                                    <div className={cn('tnum text-[20px] font-bold', estimate.affordable ? 'text-fg' : 'text-rose-500')}>
                                        {money(estimate.balance)}
                                    </div>
                                    <div className="text-[12px] text-muted">balance</div>
                                </div>
                            </div>

                            {!estimate.affordable && (
                                <div className="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-[13px] text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-300">
                                    <AlertTriangle size={15} className="mt-0.5 shrink-0" />
                                    <span>
                                        The balance will not cover this campaign. Top up on the Balance tab —
                                        a campaign is never sent halfway.
                                    </span>
                                </div>
                            )}

                            <p className="text-[12.5px] text-muted">
                                Once sent, this campaign can no longer be edited or removed.
                            </p>
                        </div>
                    )}
                </Modal>
            )}

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Remove campaign"
                message={`Remove the draft “${deleting?.name}”?`}
            />
        </Card>
    );
}

function CampaignForm({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
    const toast = useToast();
    const [form, setForm] = useState({
        name: '', body: '', audience_type: 'all' as 'all' | 'type' | 'custom', contact_type: 'guardian',
    });
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const save = useMutation({
        mutationFn: () => createCampaign({
            name: form.name,
            body: form.body,
            audience_type: form.audience_type,
            audience_filter: form.audience_type === 'type' ? { type: form.contact_type } : {},
        }),
        onSuccess: () => { toast.success('Campaign saved as a draft'); onSaved(); },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not save the campaign');
        },
    });

    const err = (k: string) => errors[k] && <p className="mt-1.5 text-[12px] text-rose-500">{errors[k][0]}</p>;

    return (
        <Modal
            open
            onClose={onClose}
            title="New campaign"
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={save.isPending}>Cancel</Button>
                    <Button onClick={() => { setErrors({}); save.mutate(); }} disabled={save.isPending}>
                        {save.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Save draft
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <div>
                    <label className={labelCls}>Name *</label>
                    <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })}
                        placeholder="e.g. Admission 2027 open" className={inputCls} />
                    {err('name')}
                </div>
                <div>
                    <label className={labelCls}>Message *</label>
                    <textarea value={form.body} onChange={(e) => setForm({ ...form, body: e.target.value })} rows={4}
                        placeholder="Hello {name}, admissions for 2027 are now open." className={inputCls} />
                    <p className="mt-1 text-[11.5px] text-faint">{form.body.length} characters · {'{name}'} is replaced per recipient</p>
                    {err('body')}
                </div>
                <div>
                    <label className={labelCls}>Audience</label>
                    <select value={form.audience_type} onChange={(e) => setForm({ ...form, audience_type: e.target.value as 'all' | 'type' })} className={inputCls}>
                        <option value="all">All active contacts</option>
                        <option value="type">One contact type</option>
                    </select>
                </div>
                {form.audience_type === 'type' && (
                    <div>
                        <label className={labelCls}>Contact type</label>
                        <select value={form.contact_type} onChange={(e) => setForm({ ...form, contact_type: e.target.value })} className={inputCls}>
                            <option value="guardian">Guardians</option>
                            <option value="student">Students</option>
                            <option value="employee">Employees</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                )}
            </div>
        </Modal>
    );
}
