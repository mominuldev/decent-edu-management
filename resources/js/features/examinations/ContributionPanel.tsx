import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Loader2, Plus, Save, Trash2 } from 'lucide-react';
import { Card, Button } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { getContribution, listSetup, saveContribution } from './api';

const inputCls = 'rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

interface DraftGroup {
    label: string;
    weight_percent: number;
    exam_ids: number[];
}

/**
 * How earlier exams feed into a combined one. Each group pools its exams and claims a share
 * of the final subject mark; whatever the groups leave unclaimed is carried by this exam's
 * own papers. The own-share readout updates as you type, because that number is the one
 * people get wrong.
 */
export function ContributionPanel() {
    const toast = useToast();
    const qc = useQueryClient();

    const { data: exams = [] } = useQuery({ queryKey: ['exam-setup', 'exams'], queryFn: () => listSetup('exams') });
    const [examId, setExamId] = useState(0);
    const [groups, setGroups] = useState<DraftGroup[]>([]);

    const { data, isLoading } = useQuery({
        queryKey: ['exam-contribution', examId],
        queryFn: () => getContribution(examId),
        enabled: examId > 0,
    });

    useEffect(() => {
        if (!data) return;
        setGroups(data.groups.map((g) => ({
            label: g.label,
            weight_percent: g.weight_percent,
            exam_ids: g.exams.map((e) => e.id),
        })));
    }, [data]);

    const claimed = groups.reduce((sum, g) => sum + (Number(g.weight_percent) || 0), 0);
    const own = Math.round((100 - claimed) * 100) / 100;
    const overCommitted = claimed > 100;

    const save = useMutation({
        mutationFn: () => saveContribution(examId, groups.map((g) => ({
            label: g.label,
            weight_percent: Number(g.weight_percent),
            exam_ids: g.exam_ids,
        }))),
        onSuccess: () => {
            qc.invalidateQueries({ queryKey: ['exam-contribution', examId] });
            toast.success('Contribution saved');
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const update = (i: number, patch: Partial<DraftGroup>) =>
        setGroups(groups.map((g, gi) => (gi === i ? { ...g, ...patch } : g)));

    const contributorOptions = exams.filter((e) => e.id !== examId);
    const invalid = groups.some((g) => !g.label.trim() || g.exam_ids.length === 0 || Number(g.weight_percent) <= 0);

    return (
        <Card>
            <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">Contribution</h3>
                    <p className="max-w-2xl text-[12.5px] text-muted">
                        Blend earlier exams into this one. Each group pools its exams — total obtained over total
                        marks — and takes the share you give it. Whatever the groups do not take stays with this
                        exam’s own papers.
                    </p>
                </div>
                <select value={examId} onChange={(e) => setExamId(Number(e.target.value))} className={inputCls}>
                    <option value={0}>Select combined exam</option>
                    {exams.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}
                </select>
            </div>

            {examId === 0 ? (
                <div className="border-t border-border py-16 text-center text-[14px] font-medium text-fg">
                    Choose the exam that other exams feed into
                </div>
            ) : isLoading ? (
                <div className="flex items-center justify-center gap-2 border-t border-border py-16 text-muted">
                    <Loader2 size={18} className="animate-spin" /> Loading…
                </div>
            ) : (
                <>
                    <div className="space-y-3 border-t border-border p-5">
                        {groups.length === 0 && (
                            <p className="text-[13px] text-muted">
                                No contributing exams yet — this exam counts on its own papers alone.
                            </p>
                        )}

                        {groups.map((g, i) => (
                            <div key={i} className="rounded-xl border border-border p-3.5">
                                <div className="mb-3 flex items-center gap-2">
                                    <input
                                        value={g.label}
                                        onChange={(e) => update(i, { label: e.target.value })}
                                        placeholder="Group name, e.g. Term exams"
                                        className={cn(inputCls, 'flex-1')}
                                    />
                                    <div className="flex items-center gap-1.5">
                                        <input
                                            type="number"
                                            value={g.weight_percent}
                                            onChange={(e) => update(i, { weight_percent: Number(e.target.value) })}
                                            className={cn(inputCls, 'w-20 tabular-nums')}
                                        />
                                        <span className="text-[13px] text-muted">%</span>
                                    </div>
                                    <button
                                        onClick={() => setGroups(groups.filter((_, gi) => gi !== i))}
                                        className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500"
                                        aria-label={`Remove ${g.label || 'group'}`}
                                    >
                                        <Trash2 size={16} />
                                    </button>
                                </div>

                                <div className="flex flex-wrap gap-1.5">
                                    {contributorOptions.map((e) => (
                                        <button
                                            key={e.id}
                                            onClick={() => update(i, {
                                                exam_ids: g.exam_ids.includes(e.id)
                                                    ? g.exam_ids.filter((x) => x !== e.id)
                                                    : [...g.exam_ids, e.id],
                                            })}
                                            className={cn(
                                                'rounded-lg border px-2.5 py-1 text-[12.5px] transition-colors',
                                                g.exam_ids.includes(e.id)
                                                    ? 'border-brand-500 bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300'
                                                    : 'border-border-strong text-muted hover:border-brand-400',
                                            )}
                                        >
                                            {e.name}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        ))}

                        <Button
                            variant="outline"
                            onClick={() => setGroups([...groups, { label: '', weight_percent: 0, exam_ids: [] }])}
                        >
                            <Plus size={16} /> Add group
                        </Button>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-4">
                        <p className={cn('text-[13px]', overCommitted ? 'text-rose-500' : 'text-muted')}>
                            {overCommitted ? (
                                <>Groups claim <span className="tnum font-semibold">{claimed}%</span> — that cannot exceed 100%.</>
                            ) : (
                                <>
                                    <span className="tnum font-semibold text-fg">{own}%</span> own papers ·{' '}
                                    <span className="tnum font-semibold text-fg">{claimed}%</span> from groups
                                </>
                            )}
                        </p>
                        <Button onClick={() => save.mutate()} disabled={save.isPending || overCommitted || invalid}>
                            {save.isPending ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />} Save
                        </Button>
                    </div>
                </>
            )}
        </Card>
    );
}
