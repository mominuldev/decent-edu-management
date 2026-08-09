import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Inbox, Loader2, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn, money } from '@/lib/cn';
import {
    createCashbookEntry, listCashbook, removeCashbookEntry, restoreCashbookEntry,
    type CashbookKind, type CashbookRow,
} from './api';

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
const labelCls = 'mb-1.5 block text-[13px] font-medium text-fg';

const copy = {
    expense: {
        title: 'Expenses',
        singular: 'expense',
        blurb: 'Day-to-day bills and purchases. Each one posts to the ledger as a payment voucher.',
        titleLabel: 'Purpose',
        titlePlaceholder: 'e.g. Stationery for the office',
    },
    fund: {
        title: 'Funds',
        singular: 'fund entry',
        blurb: 'Donations, grants and other money in. Each one posts to the ledger as a receipt.',
        titleLabel: 'Source',
        titlePlaceholder: 'e.g. Alumni donation',
    },
} as const;

/**
 * A light front for the voucher engine. Everything recorded here is an ordinary voucher —
 * accountants still see it in the ledger — but the form asks five plain questions instead of
 * a debit/credit grid.
 */
export function CashbookPanel({ kind }: { kind: CashbookKind }) {
    const c = copy[kind];
    const qc = useQueryClient();
    const toast = useToast();

    const [showRemoved, setShowRemoved] = useState(false);
    const [range, setRange] = useState({ from: '', to: '' });
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState<CashbookRow | null>(null);

    const key = ['cashbook', kind, showRemoved, range.from, range.to];
    const { data, isLoading } = useQuery({
        queryKey: key,
        queryFn: () => listCashbook(kind, {
            show_removed: showRemoved || undefined,
            from: range.from || undefined,
            to: range.to || undefined,
        }),
    });

    const rows = data?.data ?? [];
    const total = data?.meta?.total_amount ?? 0;
    const invalidate = () => qc.invalidateQueries({ queryKey: ['cashbook', kind] });

    const remove = useMutation({
        mutationFn: (id: number) => removeCashbookEntry(kind, id),
        onSuccess: () => { invalidate(); setRemoving(null); toast.success(`${c.title.replace(/s$/, '')} removed`); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const restore = useMutation({
        mutationFn: (id: number) => restoreCashbookEntry(kind, id),
        onSuccess: () => { invalidate(); toast.success('Restored'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Card>
            <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">{c.title}</h3>
                    <p className="text-[12.5px] text-muted">{c.blurb}</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })}
                        aria-label="From date" className={cn(inputCls, 'w-auto py-2')} />
                    <input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })}
                        aria-label="To date" className={cn(inputCls, 'w-auto py-2')} />
                    <label className="flex cursor-pointer select-none items-center gap-1.5 text-[12.5px] text-muted">
                        <input type="checkbox" checked={showRemoved} onChange={(e) => setShowRemoved(e.target.checked)}
                            className="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-500" />
                        Show removed
                    </label>
                    <Button onClick={() => setAdding(true)}><Plus size={16} /> Add {c.singular}</Button>
                </div>
            </div>

            <div className="overflow-x-auto border-t border-border">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Loading…
                    </div>
                ) : rows.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">No {c.title.toLowerCase()} recorded</p>
                        <p className="text-[13px] text-muted">Add your first {c.singular} to get started.</p>
                    </div>
                ) : (
                    <table className="w-full min-w-[720px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Date</th>
                                <th className="px-5 py-2.5 font-semibold">{c.titleLabel}</th>
                                {kind === 'fund' && <th className="px-5 py-2.5 font-semibold">Contributor</th>}
                                <th className="px-5 py-2.5 font-semibold">Method</th>
                                <th className="px-5 py-2.5 font-semibold">Voucher</th>
                                <th className="px-5 py-2.5 font-semibold">Amount</th>
                                <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className={cn('border-b border-border last:border-0', r.removed && 'opacity-55')}>
                                    <td className="tnum px-5 py-3 text-muted">{r.date}</td>
                                    <td className="px-5 py-3">
                                        <div className="font-medium text-fg">{r.title}</div>
                                        {r.note && <div className="text-[11.5px] text-faint">{r.note}</div>}
                                    </td>
                                    {kind === 'fund' && <td className="px-5 py-3 text-muted">{r.contributor ?? '—'}</td>}
                                    <td className="px-5 py-3">
                                        <Badge tone="neutral">{r.payment_method === 'cash' ? 'Cash' : 'Bank'}</Badge>
                                    </td>
                                    <td className="px-5 py-3 font-mono text-[12px] text-faint">{r.voucher_no}</td>
                                    <td className="tnum px-5 py-3 font-semibold text-fg">{money(r.amount)}</td>
                                    <td className="px-5 py-3">
                                        <div className="flex justify-end">
                                            {r.removed ? (
                                                <button onClick={() => restore.mutate(r.id)} aria-label={`Restore ${r.title}`}
                                                    className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-brand-600">
                                                    <RotateCcw size={16} />
                                                </button>
                                            ) : (
                                                <button onClick={() => setRemoving(r)} aria-label={`Remove ${r.title}`}
                                                    className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500">
                                                    <Trash2 size={16} />
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            {rows.length > 0 && (
                <div className="flex items-center justify-end gap-2 border-t border-border px-5 py-3 text-[13px]">
                    <span className="text-muted">Total for this view</span>
                    <span className="tnum text-[15px] font-bold text-fg">{money(total)}</span>
                </div>
            )}

            {adding && (
                <CashbookForm
                    kind={kind}
                    onClose={() => setAdding(false)}
                    onSaved={() => { invalidate(); setAdding(false); }}
                />
            )}

            <ConfirmDialog
                open={!!removing}
                onClose={() => setRemoving(null)}
                onConfirm={() => removing && remove.mutate(removing.id)}
                busy={remove.isPending}
                title={`Remove ${c.singular}`}
                message={`Remove "${removing?.title}"? It stays in the ledger history and can be restored — the accounts are not reversed.`}
            />
        </Card>
    );
}

function CashbookForm({ kind, onClose, onSaved }: { kind: CashbookKind; onClose: () => void; onSaved: () => void }) {
    const c = copy[kind];
    const toast = useToast();
    const [form, setForm] = useState({
        title: '', amount: '', date: new Date().toISOString().slice(0, 10),
        payment_method: 'cash' as 'cash' | 'bank', note: '', contributor: '',
    });
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const save = useMutation({
        mutationFn: () => createCashbookEntry(kind, {
            title: form.title,
            amount: Number(form.amount),
            date: form.date,
            payment_method: form.payment_method,
            note: form.note || undefined,
            contributor: kind === 'fund' ? (form.contributor || undefined) : undefined,
        }),
        onSuccess: () => { toast.success(`${c.title.replace(/s$/, '')} recorded`); onSaved(); },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not save');
        },
    });

    const err = (k: string) => errors[k] && <p className="mt-1.5 text-[12px] text-rose-500">{errors[k][0]}</p>;

    return (
        <Modal
            open
            onClose={onClose}
            title={`Add ${c.singular}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={save.isPending}>Cancel</Button>
                    <Button onClick={() => { setErrors({}); save.mutate(); }} disabled={save.isPending}>
                        {save.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Save
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <div>
                    <label className={labelCls}>{c.titleLabel} *</label>
                    <input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })}
                        placeholder={c.titlePlaceholder} className={inputCls} />
                    {err('title')}
                </div>
                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <label className={labelCls}>Amount *</label>
                        <input type="number" value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} className={inputCls} />
                        {err('amount')}
                    </div>
                    <div>
                        <label className={labelCls}>Date *</label>
                        <input type="date" value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} className={inputCls} />
                        {err('date')}
                    </div>
                </div>
                <div>
                    <label className={labelCls}>Paid by *</label>
                    <select value={form.payment_method} onChange={(e) => setForm({ ...form, payment_method: e.target.value as 'cash' | 'bank' })} className={inputCls}>
                        <option value="cash">Cash</option>
                        <option value="bank">Bank</option>
                    </select>
                </div>
                {kind === 'fund' && (
                    <div>
                        <label className={labelCls}>Contributor</label>
                        <input value={form.contributor} onChange={(e) => setForm({ ...form, contributor: e.target.value })}
                            placeholder="Who gave it" className={inputCls} />
                    </div>
                )}
                <div>
                    <label className={labelCls}>Note</label>
                    <textarea value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} rows={2} className={inputCls} />
                </div>
            </div>
        </Modal>
    );
}
