import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Inbox, Loader2, Play, Trash2, Wallet } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { money } from '@/lib/cn';
import {
    approveRun, deleteRun, generateRun, listRuns, markRunPaid,
    MONTHS, type PayrollRun, type RunStatus,
} from './api';
import { RunDetail } from './RunDetail';

const statusTone: Record<RunStatus, 'neutral' | 'brand' | 'success'> = {
    draft: 'neutral', approved: 'brand', paid: 'success',
};

export function RunsPanel() {
    const qc = useQueryClient();
    const toast = useToast();
    const now = new Date();

    const [year, setYear] = useState(now.getFullYear());
    const [month, setMonth] = useState(now.getMonth() + 1);
    const [openRun, setOpenRun] = useState<number | null>(null);
    const [deleting, setDeleting] = useState<PayrollRun | null>(null);
    const [approving, setApproving] = useState<PayrollRun | null>(null);

    const { data, isLoading } = useQuery({ queryKey: ['payroll-runs'], queryFn: () => listRuns() });
    const runs = data?.data ?? [];

    const invalidate = () => qc.invalidateQueries({ queryKey: ['payroll-runs'] });

    const generate = useMutation({
        mutationFn: () => generateRun(year, month),
        onSuccess: (run) => {
            invalidate();
            toast.success(
                run.added === 0
                    ? `${run.period_label} is already up to date`
                    : `${run.added} employee(s) added to ${run.period_label}`,
            );
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const approve = useMutation({
        mutationFn: (id: number) => approveRun(id),
        onSuccess: () => { invalidate(); setApproving(null); toast.success('Payroll approved and posted to the ledger'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const pay = useMutation({
        mutationFn: (id: number) => markRunPaid(id),
        onSuccess: () => { invalidate(); toast.success('Marked as paid'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const remove = useMutation({
        mutationFn: (id: number) => deleteRun(id),
        onSuccess: () => { invalidate(); setDeleting(null); toast.success('Draft run deleted'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const selectCls = 'rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
    const years = Array.from({ length: 6 }, (_, i) => now.getFullYear() - 2 + i);

    return (
        <>
            <Card>
                <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                    <div>
                        <h3 className="text-[15px] font-semibold text-fg">Salary runs</h3>
                        <p className="text-[12.5px] text-muted">
                            One run per month. Generating again after new hires tops the run up — nobody is paid twice.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <select value={month} onChange={(e) => setMonth(Number(e.target.value))} className={selectCls}>
                            {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                        </select>
                        <select value={year} onChange={(e) => setYear(Number(e.target.value))} className={selectCls}>
                            {years.map((y) => <option key={y} value={y}>{y}</option>)}
                        </select>
                        <Button onClick={() => generate.mutate()} disabled={generate.isPending}>
                            {generate.isPending ? <Loader2 size={16} className="animate-spin" /> : <Play size={16} />}
                            Generate
                        </Button>
                    </div>
                </div>

                <div className="overflow-x-auto border-t border-border">
                    {isLoading ? (
                        <div className="flex items-center justify-center gap-2 py-16 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Loading…
                        </div>
                    ) : runs.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                            <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                            <p className="text-[14px] font-medium text-fg">No payroll runs yet</p>
                            <p className="text-[13px] text-muted">Pick a month above and generate the first run.</p>
                        </div>
                    ) : (
                        <table className="w-full min-w-[760px] text-left text-[13.5px]">
                            <thead>
                                <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">Period</th>
                                    <th className="px-5 py-2.5 font-semibold">Employees</th>
                                    <th className="px-5 py-2.5 font-semibold">Gross</th>
                                    <th className="px-5 py-2.5 font-semibold">Deductions</th>
                                    <th className="px-5 py-2.5 font-semibold">Net</th>
                                    <th className="px-5 py-2.5 font-semibold">Status</th>
                                    <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {runs.map((r) => (
                                    <tr key={r.id} className="border-b border-border last:border-0 hover:bg-surface-2/50">
                                        <td className="px-5 py-3">
                                            <button onClick={() => setOpenRun(r.id)} className="font-medium text-fg hover:text-brand-600 hover:underline">
                                                {r.period_label}
                                            </button>
                                        </td>
                                        <td className="tnum px-5 py-3 text-muted">{r.employee_count}</td>
                                        <td className="tnum px-5 py-3 text-muted">{money(r.total_gross)}</td>
                                        <td className="tnum px-5 py-3 text-muted">{money(r.total_deductions)}</td>
                                        <td className="tnum px-5 py-3 font-semibold text-fg">{money(r.total_net)}</td>
                                        <td className="px-5 py-3">
                                            <Badge tone={statusTone[r.status]}>{r.status.toUpperCase()}</Badge>
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="flex justify-end gap-1.5">
                                                {r.status === 'draft' && (
                                                    <>
                                                        <Button variant="outline" onClick={() => setApproving(r)}>Approve</Button>
                                                        <button
                                                            onClick={() => setDeleting(r)}
                                                            className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500"
                                                            aria-label={`Delete draft for ${r.period_label}`}
                                                        >
                                                            <Trash2 size={16} />
                                                        </button>
                                                    </>
                                                )}
                                                {r.status === 'approved' && (
                                                    <Button variant="outline" onClick={() => pay.mutate(r.id)} disabled={pay.isPending}>
                                                        <Wallet size={15} /> Mark paid
                                                    </Button>
                                                )}
                                                {r.status === 'paid' && (
                                                    <span className="inline-flex items-center gap-1.5 text-[12.5px] text-emerald-600 dark:text-emerald-400">
                                                        <CheckCircle2 size={15} /> Paid
                                                    </span>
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

            {openRun !== null && <RunDetail id={openRun} onClose={() => setOpenRun(null)} />}

            <ConfirmDialog
                open={!!approving}
                onClose={() => setApproving(null)}
                onConfirm={() => approving && approve.mutate(approving.id)}
                busy={approve.isPending}
                title="Approve payroll"
                message={`Approve ${approving?.period_label}? This posts a payment voucher to the ledger and locks the run — it can no longer be regenerated or deleted.`}
            />

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Delete draft run"
                message={`Delete the draft for ${deleting?.period_label}? Any adjustments it consumed are released and will apply to the next run for that month.`}
            />
        </>
    );
}
