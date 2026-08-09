import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Dices, Loader2, Play, Plus, Save, Trash2 } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { listSetup as listAcademicSetup } from '@/features/academic/api';
import {
    getMeritList, listExamPapers, listYears, runSelection, saveExamPapers,
    type SelectionResult,
} from './api';

const inputCls = 'rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

interface DraftPaper { subject_id: number; total_marks: number; weight_percent: number }

const methodCopy: Record<string, string> = {
    examination: 'Applicants are ranked by their weighted entrance marks.',
    lottery: 'Applicants are drawn at random. The seed is saved so the draw can be reproduced.',
    fcfs: 'Applicants are ranked by the order they applied.',
};

/**
 * Entrance papers, then the ranking run and its merit list. Papers only matter for the
 * examination method, so that half of the screen hides for lottery and first-come drives.
 */
export function SelectionPanel() {
    const toast = useToast();
    const qc = useQueryClient();

    const { data: years = [] } = useQuery({ queryKey: ['admission-years'], queryFn: listYears });
    const { data: subjects = [] } = useQuery({ queryKey: ['setup', 'subjects'], queryFn: () => listAcademicSetup('subjects') });

    const [yearId, setYearId] = useState(0);
    const [papers, setPapers] = useState<DraftPaper[]>([]);
    const [confirming, setConfirming] = useState(false);
    const [result, setResult] = useState<SelectionResult | null>(null);

    const drive = years.find((y) => y.id === yearId);
    const method = (drive as unknown as { selection_method?: string } | undefined)?.selection_method ?? 'examination';
    const byExam = method === 'examination';

    const { data: paperData } = useQuery({
        queryKey: ['admission-papers', yearId],
        queryFn: () => listExamPapers(yearId),
        enabled: yearId > 0 && byExam,
    });

    const { data: merit = [], isLoading: meritLoading } = useQuery({
        queryKey: ['admission-merit', yearId],
        queryFn: () => getMeritList(yearId),
        enabled: yearId > 0,
    });

    useEffect(() => {
        if (!paperData) return;
        setPapers(paperData.papers.map((p) => ({
            subject_id: p.subject_id,
            total_marks: p.total_marks,
            weight_percent: p.weight_percent,
        })));
    }, [paperData]);

    const totalWeight = papers.reduce((s, p) => s + (Number(p.weight_percent) || 0), 0);
    const weightOk = Math.abs(totalWeight - 100) < 0.01;

    const savePapers = useMutation({
        mutationFn: () => saveExamPapers(yearId, papers.map((p) => ({
            subject_id: p.subject_id,
            total_marks: Number(p.total_marks),
            weight_percent: Number(p.weight_percent),
        }))),
        onSuccess: () => { qc.invalidateQueries({ queryKey: ['admission-papers', yearId] }); toast.success('Entrance papers saved'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const select = useMutation({
        mutationFn: (seed?: number) => runSelection(yearId, seed),
        onSuccess: (r) => {
            setResult(r);
            setConfirming(false);
            qc.invalidateQueries({ queryKey: ['admission-merit', yearId] });
            qc.invalidateQueries({ queryKey: ['admission-stats'] });
            toast.success(`${r.selected} selected, ${r.waiting} waiting`);
        },
        onError: (e) => { setConfirming(false); toast.error(toApiError(e).message); },
    });

    const update = (i: number, patch: Partial<DraftPaper>) =>
        setPapers(papers.map((p, pi) => (pi === i ? { ...p, ...patch } : p)));

    return (
        <div className="space-y-4">
            <Card>
                <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                    <div>
                        <h3 className="text-[15px] font-semibold text-fg">Selection</h3>
                        <p className="text-[12.5px] text-muted">
                            {drive ? methodCopy[method] : 'Pick a drive to configure and run its selection.'}
                        </p>
                    </div>
                    <select value={yearId} onChange={(e) => { setYearId(Number(e.target.value)); setResult(null); }} className={inputCls}>
                        <option value={0}>Select drive</option>
                        {years.map((y) => <option key={y.id} value={y.id}>{y.title}</option>)}
                    </select>
                </div>

                {yearId > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-4">
                        <div className="flex flex-wrap items-center gap-x-5 gap-y-1 text-[13px]">
                            <Badge tone="brand">{method}</Badge>
                            {result && (
                                <>
                                    <span className="text-muted"><span className="tnum font-semibold text-fg">{result.selected}</span> selected</span>
                                    <span className="text-muted"><span className="tnum font-semibold text-fg">{result.waiting}</span> waiting</span>
                                    {result.seed && <span className="font-mono text-[11.5px] text-faint">seed {result.seed}</span>}
                                </>
                            )}
                        </div>
                        <Button onClick={() => setConfirming(true)} disabled={select.isPending || (byExam && !weightOk)}>
                            {select.isPending ? <Loader2 size={16} className="animate-spin" /> : method === 'lottery' ? <Dices size={16} /> : <Play size={16} />}
                            Run selection
                        </Button>
                    </div>
                )}
            </Card>

            {yearId > 0 && byExam && (
                <Card>
                    <div className="flex items-center justify-between px-5 py-4">
                        <div>
                            <h3 className="text-[15px] font-semibold text-fg">Entrance papers</h3>
                            <p className="text-[12.5px] text-muted">
                                Each paper carries a share of the score, so papers on different scales combine fairly.
                                Weights must total exactly 100%.
                            </p>
                        </div>
                    </div>

                    <div className="space-y-2 border-t border-border p-5">
                        {papers.map((p, i) => (
                            <div key={i} className="flex flex-wrap items-center gap-2">
                                <select value={p.subject_id} onChange={(e) => update(i, { subject_id: Number(e.target.value) })} className={cn(inputCls, 'min-w-[180px] flex-1')}>
                                    <option value={0}>Select subject</option>
                                    {subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                                <div className="flex items-center gap-1.5">
                                    <input type="number" value={p.total_marks} onChange={(e) => update(i, { total_marks: Number(e.target.value) })} className={cn(inputCls, 'w-24 tabular-nums')} />
                                    <span className="text-[12.5px] text-muted">marks</span>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <input type="number" value={p.weight_percent} onChange={(e) => update(i, { weight_percent: Number(e.target.value) })} className={cn(inputCls, 'w-20 tabular-nums')} />
                                    <span className="text-[12.5px] text-muted">%</span>
                                </div>
                                <button onClick={() => setPapers(papers.filter((_, pi) => pi !== i))} aria-label="Remove paper"
                                    className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500">
                                    <Trash2 size={16} />
                                </button>
                            </div>
                        ))}

                        <Button variant="outline" onClick={() => setPapers([...papers, { subject_id: 0, total_marks: 100, weight_percent: 0 }])}>
                            <Plus size={16} /> Add paper
                        </Button>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-4">
                        <p className={cn('text-[13px]', weightOk || papers.length === 0 ? 'text-muted' : 'text-rose-500')}>
                            Weights total <span className="tnum font-semibold">{Math.round(totalWeight * 100) / 100}%</span>
                            {!weightOk && papers.length > 0 && ' — must be exactly 100% before selection can run'}
                        </p>
                        <Button onClick={() => savePapers.mutate()} disabled={savePapers.isPending || (papers.length > 0 && !weightOk)}>
                            {savePapers.isPending ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />} Save papers
                        </Button>
                    </div>
                </Card>
            )}

            {yearId > 0 && (
                <Card>
                    <div className="px-5 py-4">
                        <h3 className="text-[15px] font-semibold text-fg">Merit list</h3>
                        <p className="text-[12.5px] text-muted">Ranked result of the last run.</p>
                    </div>
                    <div className="overflow-x-auto border-t border-border">
                        {meritLoading ? (
                            <div className="flex items-center justify-center gap-2 py-12 text-muted">
                                <Loader2 size={18} className="animate-spin" /> Loading…
                            </div>
                        ) : merit.length === 0 ? (
                            <div className="py-12 text-center text-[13.5px] text-muted">
                                Nothing ranked yet — run the selection to produce a merit list.
                            </div>
                        ) : (
                            <table className="w-full min-w-[560px] text-left text-[13.5px]">
                                <thead>
                                    <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                        <th className="px-5 py-2.5 font-semibold">Rank</th>
                                        <th className="px-5 py-2.5 font-semibold">Application</th>
                                        <th className="px-5 py-2.5 font-semibold">Applicant</th>
                                        <th className="px-5 py-2.5 font-semibold">Quota</th>
                                        <th className="px-5 py-2.5 font-semibold">Score</th>
                                        <th className="px-5 py-2.5 font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {merit.map((r) => (
                                        <tr key={r.application_no} className="border-b border-border last:border-0">
                                            <td className="tnum px-5 py-2.5 font-semibold text-fg">{r.rank}</td>
                                            <td className="px-5 py-2.5 font-mono text-[12.5px] text-muted">{r.application_no}</td>
                                            <td className="px-5 py-2.5 text-fg">{r.name}</td>
                                            <td className="px-5 py-2.5 text-muted">{r.quota ?? '—'}</td>
                                            <td className="tnum px-5 py-2.5 text-muted">{r.score ?? '—'}</td>
                                            <td className="px-5 py-2.5">
                                                <Badge tone={r.status === 'admitted' ? 'brand' : r.status === 'selected' ? 'success' : 'warning'}>
                                                    {r.status}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </Card>
            )}

            <ConfirmDialog
                open={confirming}
                onClose={() => setConfirming(false)}
                onConfirm={() => select.mutate(undefined)}
                busy={select.isPending}
                title="Run selection"
                message={
                    `This ranks every pending applicant and overwrites the current selected/waiting statuses for `
                    + `${drive?.title ?? 'this drive'}. Applicants already admitted keep their place. `
                    + (method === 'lottery' ? 'A new random draw will be made and its seed saved.' : '')
                }
            />
        </div>
    );
}
