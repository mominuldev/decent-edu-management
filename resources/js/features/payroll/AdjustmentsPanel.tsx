import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Inbox, Loader2, Lock, Plus, Trash2 } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn, money } from '@/lib/cn';
import { listPeople } from '@/features/hr/api';
import {
    ADJUSTMENT_TYPES, MONTHS, createAdjustment, deleteAdjustment, listAdjustments,
    type AdjustmentType, type PayrollAdjustment,
} from './api';

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

export function AdjustmentsPanel() {
    const qc = useQueryClient();
    const toast = useToast();
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<PayrollAdjustment | null>(null);

    const { data, isLoading } = useQuery({ queryKey: ['payroll-adjustments'], queryFn: () => listAdjustments() });
    const rows = data?.data ?? [];

    const invalidate = () => qc.invalidateQueries({ queryKey: ['payroll-adjustments'] });

    const remove = useMutation({
        mutationFn: (id: number) => deleteAdjustment(id),
        onSuccess: () => { invalidate(); setDeleting(null); toast.success('Adjustment removed'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <>
            <Card>
                <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                    <div>
                        <h3 className="text-[15px] font-semibold text-fg">Adjustments</h3>
                        <p className="text-[12.5px] text-muted">
                            One-off bonuses, allowances, deductions and advances. Each is folded into that month’s
                            run when it is generated, and can’t be edited afterwards.
                        </p>
                    </div>
                    <Button onClick={() => setAdding(true)}><Plus size={16} /> Add adjustment</Button>
                </div>

                <div className="overflow-x-auto border-t border-border">
                    {isLoading ? (
                        <div className="flex items-center justify-center gap-2 py-16 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Loading…
                        </div>
                    ) : rows.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                            <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                            <p className="text-[14px] font-medium text-fg">No adjustments yet</p>
                            <p className="text-[13px] text-muted">Add a bonus, deduction or advance for a specific month.</p>
                        </div>
                    ) : (
                        <table className="w-full min-w-[700px] text-left text-[13.5px]">
                            <thead>
                                <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">Employee</th>
                                    <th className="px-5 py-2.5 font-semibold">Period</th>
                                    <th className="px-5 py-2.5 font-semibold">Type</th>
                                    <th className="px-5 py-2.5 font-semibold">Label</th>
                                    <th className="px-5 py-2.5 font-semibold">Amount</th>
                                    <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((a) => (
                                    <tr key={a.id} className="border-b border-border last:border-0 hover:bg-surface-2/50">
                                        <td className="px-5 py-3">
                                            <div className="font-medium text-fg">{a.employee_name}</div>
                                            <div className="text-[11.5px] text-faint">{a.employee_uid}</div>
                                        </td>
                                        <td className="px-5 py-3 text-muted">{MONTHS[a.month - 1]} {a.year}</td>
                                        <td className="px-5 py-3">
                                            <Badge tone={a.is_credit ? 'success' : 'warning'}>
                                                {ADJUSTMENT_TYPES.find((t) => t.value === a.type)?.label ?? a.type}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3 text-muted">{a.label}</td>
                                        <td className={cn('tnum px-5 py-3 font-medium', a.is_credit ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500')}>
                                            {a.is_credit ? '+' : '−'}{money(a.amount)}
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="flex items-center justify-end gap-1.5">
                                                {a.applied_run_id ? (
                                                    <span className="inline-flex items-center gap-1 text-[12px] text-faint" title="Already applied to a payroll run">
                                                        <Lock size={13} /> Applied
                                                    </span>
                                                ) : (
                                                    <button
                                                        onClick={() => setDeleting(a)}
                                                        className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500"
                                                        aria-label={`Remove ${a.label}`}
                                                    >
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
            </Card>

            {adding && <AdjustmentForm onClose={() => setAdding(false)} onSaved={() => { invalidate(); setAdding(false); }} />}

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Remove adjustment"
                message={`Remove "${deleting?.label}" for ${deleting?.employee_name}?`}
            />
        </>
    );
}

function AdjustmentForm({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
    const toast = useToast();
    const now = new Date();

    const [form, setForm] = useState({
        employee_id: '', year: now.getFullYear(), month: now.getMonth() + 1,
        type: 'bonus' as AdjustmentType, label: '', amount: '', note: '',
    });
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    // Adjustments apply to anyone on payroll, so both resources are offered in one list.
    const { data: teachers } = useQuery({ queryKey: ['adj-teachers'], queryFn: () => listPeople('teacher', { per_page: 200 }) });
    const { data: staff } = useQuery({ queryKey: ['adj-staff'], queryFn: () => listPeople('staff', { per_page: 200 }) });
    const people = [...(teachers?.data ?? []), ...(staff?.data ?? [])].sort((a, b) => a.name.localeCompare(b.name));

    const save = useMutation({
        mutationFn: () => createAdjustment({
            employee_id: Number(form.employee_id),
            year: form.year,
            month: form.month,
            type: form.type,
            label: form.label,
            amount: Number(form.amount),
            note: form.note || undefined,
        }),
        onSuccess: () => { toast.success('Adjustment added'); onSaved(); },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not save adjustment');
        },
    });

    const set = (k: string, v: unknown) => setForm((f) => ({ ...f, [k]: v }));
    const err = (k: string) => errors[k] && <p className="mt-1.5 text-[12px] text-rose-500">{errors[k][0]}</p>;

    return (
        <Modal
            open
            onClose={onClose}
            title="Add adjustment"
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={save.isPending}>Cancel</Button>
                    <Button onClick={() => { setErrors({}); save.mutate(); }} disabled={save.isPending}>
                        {save.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Add
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <div>
                    <label className="mb-1.5 block text-[13px] font-medium text-fg">Employee *</label>
                    <select value={form.employee_id} onChange={(e) => set('employee_id', e.target.value)} className={inputCls}>
                        <option value="">Select employee</option>
                        {people.map((p) => (
                            <option key={p.id} value={p.id}>{p.name} · {p.employee_uid}</option>
                        ))}
                    </select>
                    {err('employee_id')}
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <label className="mb-1.5 block text-[13px] font-medium text-fg">Month *</label>
                        <select value={form.month} onChange={(e) => set('month', Number(e.target.value))} className={inputCls}>
                            {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                        </select>
                    </div>
                    <div>
                        <label className="mb-1.5 block text-[13px] font-medium text-fg">Year *</label>
                        <input type="number" value={form.year} onChange={(e) => set('year', Number(e.target.value))} className={inputCls} />
                        {err('year')}
                    </div>
                </div>

                <div>
                    <label className="mb-1.5 block text-[13px] font-medium text-fg">Type *</label>
                    <select value={form.type} onChange={(e) => set('type', e.target.value as AdjustmentType)} className={inputCls}>
                        {ADJUSTMENT_TYPES.map((t) => (
                            <option key={t.value} value={t.value}>{t.label} ({t.credit ? 'adds to pay' : 'reduces pay'})</option>
                        ))}
                    </select>
                </div>

                <div>
                    <label className="mb-1.5 block text-[13px] font-medium text-fg">Label *</label>
                    <input
                        value={form.label}
                        onChange={(e) => set('label', e.target.value)}
                        placeholder="e.g. Eid bonus"
                        className={inputCls}
                    />
                    {err('label')}
                </div>

                <div>
                    <label className="mb-1.5 block text-[13px] font-medium text-fg">Amount *</label>
                    <input type="number" value={form.amount} onChange={(e) => set('amount', e.target.value)} className={inputCls} />
                    {err('amount')}
                </div>

                <div>
                    <label className="mb-1.5 block text-[13px] font-medium text-fg">Note</label>
                    <textarea value={form.note} onChange={(e) => set('note', e.target.value)} rows={2} className={inputCls} />
                </div>
            </div>
        </Modal>
    );
}
