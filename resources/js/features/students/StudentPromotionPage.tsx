import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import { AlertTriangle, ArrowLeft, ArrowRight, Check, GraduationCap, Loader2, RotateCcw } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { listSetup as listAcademicSetup, listClassConfigs } from '@/features/academic/api';
import { applyPromotion, previewPromotion, type PromotionAction, type PromotionPlan } from './api';

const selectCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

const actionTone: Record<PromotionAction, { tone: 'success' | 'brand' | 'warning' | 'neutral'; label: string }> = {
    promote: { tone: 'success', label: 'Promote' },
    repeat: { tone: 'warning', label: 'Repeat' },
    graduate: { tone: 'brand', label: 'Graduate' },
    blocked: { tone: 'neutral', label: 'Skipped' },
};

/**
 * Year rollover, one class at a time. Scope → Review → Confirm.
 *
 * The review step is not decoration: promotion is a once-a-year, hard-to-undo operation, and
 * the plan shown here is produced by the same code that performs it, so what you approve is
 * exactly what runs.
 */
export default function StudentPromotionPage() {
    const navigate = useNavigate();
    const toast = useToast();

    const [step, setStep] = useState(1);
    const [fromYear, setFromYear] = useState(0);
    const [toYear, setToYear] = useState(0);
    const [classConfigId, setClassConfigId] = useState(0);
    const [repeatIds, setRepeatIds] = useState<number[]>([]);
    const [plan, setPlan] = useState<PromotionPlan | null>(null);
    const [done, setDone] = useState<{ promoted: number; repeated: number; graduated: number; blocked: number } | null>(null);

    const { data: years = [] } = useQuery({ queryKey: ['promotion-years'], queryFn: () => listAcademicSetup('academic-years') });
    const { data: classConfigs = [] } = useQuery({ queryKey: ['class-configs'], queryFn: listClassConfigs });

    const payload = useMemo(() => ({
        from_academic_year_id: fromYear,
        to_academic_year_id: toYear,
        class_config_id: classConfigId,
        repeat_student_ids: repeatIds,
    }), [fromYear, toYear, classConfigId, repeatIds]);

    const preview = useMutation({
        mutationFn: () => previewPromotion(payload),
        onSuccess: (p) => { setPlan(p); setStep(2); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const apply = useMutation({
        mutationFn: () => applyPromotion(payload),
        onSuccess: (r) => { setDone(r); setStep(3); toast.success('Rollover complete'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const scopeReady = fromYear > 0 && toYear > 0 && classConfigId > 0 && fromYear !== toYear;

    const toggleRepeat = (id: number) =>
        setRepeatIds((ids) => (ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id]));

    return (
        <div className="space-y-6">
            <div>
                <button onClick={() => navigate('/students')} className="mb-2 inline-flex items-center gap-1.5 text-[13px] font-medium text-muted hover:text-fg">
                    <ArrowLeft size={15} /> Back to students
                </button>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">Promote students</h1>
                <p className="mt-1 max-w-2xl text-[14px] text-muted">
                    Move a class into the next session. Students keep their shift and section; the final class in
                    the ladder graduates instead of moving up.
                </p>
            </div>

            <ol className="flex flex-wrap items-center gap-3 text-[13px]">
                {['Scope', 'Review', 'Confirm'].map((label, i) => (
                    <li key={label} className="flex items-center gap-2">
                        <span className={cn(
                            'grid h-6 w-6 place-items-center rounded-full text-[11px] font-semibold',
                            step === i + 1 ? 'bg-brand-600 text-white' : step > i + 1 ? 'bg-emerald-500 text-white' : 'bg-surface-2 text-faint',
                        )}>
                            {step > i + 1 ? <Check size={12} /> : i + 1}
                        </span>
                        <span className={cn(step === i + 1 ? 'font-medium text-fg' : 'text-muted')}>{label}</span>
                        {i < 2 && <span className="h-px w-8 bg-border" />}
                    </li>
                ))}
            </ol>

            {step === 1 && (
                <Card className="p-5">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label className="mb-1.5 block text-[13px] font-medium text-fg">From session *</label>
                            <select value={fromYear} onChange={(e) => setFromYear(Number(e.target.value))} className={selectCls}>
                                <option value={0}>Select session</option>
                                {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                            </select>
                        </div>
                        <div>
                            <label className="mb-1.5 block text-[13px] font-medium text-fg">To session *</label>
                            <select value={toYear} onChange={(e) => setToYear(Number(e.target.value))} className={selectCls}>
                                <option value={0}>Select session</option>
                                {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                            </select>
                            {fromYear > 0 && fromYear === toYear && (
                                <p className="mt-1.5 text-[12px] text-rose-500">Pick a different session to move into.</p>
                            )}
                        </div>
                        <div>
                            <label className="mb-1.5 block text-[13px] font-medium text-fg">Class *</label>
                            <select value={classConfigId} onChange={(e) => setClassConfigId(Number(e.target.value))} className={selectCls}>
                                <option value={0}>Select class</option>
                                {classConfigs.map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}
                            </select>
                        </div>
                    </div>

                    <div className="mt-5 flex justify-end">
                        <Button onClick={() => preview.mutate()} disabled={!scopeReady || preview.isPending}>
                            {preview.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
                            Review <ArrowRight size={16} />
                        </Button>
                    </div>
                </Card>
            )}

            {step === 2 && plan && (
                <>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <Stat label="Promote" value={plan.summary.promote} tone="text-emerald-600 dark:text-emerald-400" />
                        <Stat label="Repeat" value={plan.summary.repeat} tone="text-amber-600 dark:text-amber-400" />
                        <Stat label="Graduate" value={plan.summary.graduate} tone="text-brand-600 dark:text-brand-300" />
                        <Stat label="Skipped" value={plan.summary.blocked} tone="text-muted" />
                    </div>

                    {plan.summary.blocked > 0 && (
                        <Card className="flex items-start gap-2.5 px-5 py-3.5">
                            <AlertTriangle size={16} className="mt-0.5 shrink-0 text-amber-500" />
                            <p className="text-[13px] text-muted">
                                {plan.summary.blocked} student(s) will be left where they are. They are listed below with
                                the reason — the rest still move, so you can fix these afterwards.
                            </p>
                        </Card>
                    )}

                    <Card>
                        <div className="flex items-center justify-between px-5 py-4">
                            <div>
                                <h3 className="text-[15px] font-semibold text-fg">{plan.summary.total} student(s)</h3>
                                <p className="text-[12.5px] text-muted">Tick a student to hold them back a year instead of promoting them.</p>
                            </div>
                        </div>

                        <div className="overflow-x-auto border-t border-border">
                            <table className="w-full min-w-[720px] text-left text-[13.5px]">
                                <thead>
                                    <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                        <th className="px-5 py-2.5 font-semibold">Hold back</th>
                                        <th className="px-5 py-2.5 font-semibold">Roll</th>
                                        <th className="px-5 py-2.5 font-semibold">Student</th>
                                        <th className="px-5 py-2.5 font-semibold">Moves to</th>
                                        <th className="px-5 py-2.5 font-semibold">Outcome</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {plan.rows.map((r) => (
                                        <tr key={r.student_id} className="border-b border-border last:border-0">
                                            <td className="px-5 py-2.5">
                                                <input
                                                    type="checkbox"
                                                    checked={repeatIds.includes(r.student_id)}
                                                    disabled={r.action === 'blocked'}
                                                    onChange={() => toggleRepeat(r.student_id)}
                                                    aria-label={`Hold back ${r.name}`}
                                                    className="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-500 disabled:opacity-30"
                                                />
                                            </td>
                                            <td className="tnum px-5 py-2.5 text-muted">{r.roll}</td>
                                            <td className="px-5 py-2.5">
                                                <div className="font-medium text-fg">{r.name}</div>
                                                <div className="text-[11.5px] text-faint">{r.student_uid}</div>
                                            </td>
                                            <td className="px-5 py-2.5 text-muted">
                                                {r.action === 'graduate'
                                                    ? <span className="inline-flex items-center gap-1.5"><GraduationCap size={14} /> Graduates</span>
                                                    : r.to_class ?? '—'}
                                            </td>
                                            <td className="px-5 py-2.5">
                                                <Badge tone={actionTone[r.action].tone}>
                                                    {r.action === 'repeat' && <RotateCcw size={12} />}
                                                    {actionTone[r.action].label}
                                                </Badge>
                                                {r.reason && <div className="mt-0.5 text-[11.5px] text-faint">{r.reason}</div>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-4">
                            <Button variant="outline" onClick={() => setStep(1)}><ArrowLeft size={16} /> Back</Button>
                            <div className="flex gap-2">
                                <Button variant="outline" onClick={() => preview.mutate()} disabled={preview.isPending}>
                                    {preview.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Refresh plan
                                </Button>
                                <Button onClick={() => apply.mutate()} disabled={apply.isPending}>
                                    {apply.isPending ? <Loader2 size={16} className="animate-spin" /> : <Check size={16} />}
                                    Confirm rollover
                                </Button>
                            </div>
                        </div>
                    </Card>

                    <p className="text-[12.5px] text-muted">
                        Changing the hold-back ticks changes the plan — press <b>Refresh plan</b> to see the updated
                        outcome before confirming.
                    </p>
                </>
            )}

            {step === 3 && done && (
                <Card className="p-6 text-center">
                    <div className="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <Check size={24} />
                    </div>
                    <h2 className="text-[17px] font-semibold text-fg">Rollover complete</h2>
                    <p className="mt-1 text-[13.5px] text-muted">
                        {done.promoted} promoted · {done.repeated} held back · {done.graduated} graduated
                        {done.blocked > 0 && ` · ${done.blocked} skipped`}
                    </p>
                    <div className="mt-5 flex justify-center gap-2">
                        <Button variant="outline" onClick={() => { setStep(1); setPlan(null); setDone(null); setRepeatIds([]); }}>
                            Roll over another class
                        </Button>
                        <Button onClick={() => navigate('/students')}>Back to students</Button>
                    </div>
                </Card>
            )}
        </div>
    );
}

function Stat({ label, value, tone }: { label: string; value: number; tone: string }) {
    return (
        <Card className="px-4 py-3">
            <div className={cn('tnum font-display text-[24px] font-bold leading-none', tone)}>{value}</div>
            <div className="mt-1 text-[12.5px] text-muted">{label}</div>
        </Card>
    );
}
