import { useQuery } from '@tanstack/react-query';
import { Loader2 } from 'lucide-react';
import { Badge } from '@/components/ui';
import { Modal } from '@/components/Modal';
import { money } from '@/lib/cn';
import { getRun } from './api';

/** Payslip lines for one run, with the ledger voucher it posted to once approved. */
export function RunDetail({ id, onClose }: { id: number; onClose: () => void }) {
    const { data: run, isLoading } = useQuery({ queryKey: ['payroll-run', id], queryFn: () => getRun(id) });

    return (
        <Modal open onClose={onClose} title={run ? `Payroll — ${run.period_label}` : 'Payroll'}>
            {isLoading || !run ? (
                <div className="flex items-center justify-center gap-2 py-16 text-muted">
                    <Loader2 size={18} className="animate-spin" /> Loading…
                </div>
            ) : (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl bg-surface-2 px-4 py-3 text-[13px]">
                        <Badge tone={run.status === 'draft' ? 'neutral' : run.status === 'paid' ? 'success' : 'brand'}>
                            {run.status.toUpperCase()}
                        </Badge>
                        <span className="text-muted"><span className="tnum font-semibold text-fg">{run.employee_count}</span> employees</span>
                        <span className="text-muted">Gross <span className="tnum font-semibold text-fg">{money(run.total_gross)}</span></span>
                        <span className="text-muted">Deductions <span className="tnum font-semibold text-fg">{money(run.total_deductions)}</span></span>
                        <span className="text-muted">Net <span className="tnum font-semibold text-fg">{money(run.total_net)}</span></span>
                        {run.voucher_no && <span className="ml-auto font-mono text-[12px] text-faint">Voucher {run.voucher_no}</span>}
                    </div>

                    <div className="max-h-[55vh] overflow-auto rounded-xl border border-border">
                        <table className="w-full min-w-[680px] text-left text-[13px]">
                            <thead className="sticky top-0 bg-surface-2 text-[11px] uppercase tracking-wide text-faint">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">Employee</th>
                                    <th className="px-4 py-2.5 font-semibold">Basic</th>
                                    <th className="px-4 py-2.5 font-semibold">Allowances</th>
                                    <th className="px-4 py-2.5 font-semibold">Deductions</th>
                                    <th className="px-4 py-2.5 font-semibold">Net</th>
                                </tr>
                            </thead>
                            <tbody>
                                {run.items.map((i) => (
                                    <tr key={i.id} className="border-t border-border align-top">
                                        <td className="px-4 py-2.5">
                                            <div className="font-medium text-fg">{i.employee_name}</div>
                                            <div className="text-[11.5px] text-faint">
                                                {i.employee_uid}{i.designation ? ` · ${i.designation}` : ''}
                                            </div>
                                        </td>
                                        <td className="tnum px-4 py-2.5 text-muted">{money(i.basic_salary)}</td>
                                        <td className="px-4 py-2.5 text-muted">
                                            <span className="tnum">{money(i.allowance_total)}</span>
                                            {i.allowances.map((a) => (
                                                <div key={a.adjustment_id} className="text-[11.5px] text-faint">
                                                    {a.label} +{money(a.amount)}
                                                </div>
                                            ))}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted">
                                            <span className="tnum">{money(i.deduction_total)}</span>
                                            {i.deductions.map((d) => (
                                                <div key={d.adjustment_id} className="text-[11.5px] text-faint">
                                                    {d.label} −{money(d.amount)}
                                                </div>
                                            ))}
                                        </td>
                                        <td className={`tnum px-4 py-2.5 font-semibold ${i.net_salary < 0 ? 'text-rose-500' : 'text-fg'}`}>
                                            {money(i.net_salary)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {run.items.some((i) => i.net_salary < 0) && (
                        <p className="text-[12.5px] text-amber-600 dark:text-amber-400">
                            A negative net means the month’s advances exceed the salary — the balance stays recoverable
                            against future pay.
                        </p>
                    )}
                </div>
            )}
        </Modal>
    );
}
