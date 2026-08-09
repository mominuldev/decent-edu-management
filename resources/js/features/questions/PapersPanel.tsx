import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FileText, Inbox, Loader2, Plus, Printer, Trash2, Wand2 } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { listSetup as listAcademicSetup } from '@/features/academic/api';
import {
    DIFFICULTIES, autoFillPaper, createPaper, deletePaper, getPaper, listPapers,
    type Difficulty, type PaperSummary,
} from './api';

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
const labelCls = 'mb-1.5 block text-[13px] font-medium text-fg';

/** Papers assembled from the bank. */
export function PapersPanel() {
    const qc = useQueryClient();
    const toast = useToast();

    const [creating, setCreating] = useState(false);
    const [open, setOpen] = useState<number | null>(null);
    const [deleting, setDeleting] = useState<PaperSummary | null>(null);

    const { data: papers = [], isLoading } = useQuery({ queryKey: ['papers'], queryFn: listPapers });
    const invalidate = () => qc.invalidateQueries({ queryKey: ['papers'] });

    const remove = useMutation({
        mutationFn: (id: number) => deletePaper(id),
        onSuccess: () => { invalidate(); setDeleting(null); toast.success('Paper removed'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Card>
            <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">Question papers</h3>
                    <p className="text-[12.5px] text-muted">
                        Each paper keeps its own copy of the marks it awards, so editing a question later never
                        changes a paper you have already printed.
                    </p>
                </div>
                <Button onClick={() => setCreating(true)}><Plus size={16} /> New paper</Button>
            </div>

            <div className="overflow-x-auto border-t border-border">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted"><Loader2 size={18} className="animate-spin" /> Loading…</div>
                ) : papers.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">No papers yet</p>
                        <p className="text-[13px] text-muted">Create one, then fill it from the bank.</p>
                    </div>
                ) : (
                    <table className="w-full min-w-[680px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Paper</th>
                                <th className="px-5 py-2.5 font-semibold">Subject</th>
                                <th className="px-5 py-2.5 font-semibold">Questions</th>
                                <th className="px-5 py-2.5 font-semibold">Total marks</th>
                                <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {papers.map((p) => (
                                <tr key={p.id} className="border-b border-border last:border-0">
                                    <td className="px-5 py-3">
                                        <div className="flex items-center gap-2">
                                            <FileText size={14} className="shrink-0 text-faint" />
                                            <div>
                                                <div className="font-medium text-fg">{p.title}</div>
                                                {p.duration_minutes && <div className="text-[11.5px] text-faint">{p.duration_minutes} minutes</div>}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-5 py-3 text-muted">{p.subject_name}</td>
                                    <td className="tnum px-5 py-3 text-muted">{p.question_count}</td>
                                    <td className="px-5 py-3"><Badge tone="brand">{p.total_marks}</Badge></td>
                                    <td className="px-5 py-3">
                                        <div className="flex items-center justify-end gap-1.5">
                                            <Button variant="outline" onClick={() => setOpen(p.id)}>Open</Button>
                                            <button onClick={() => setDeleting(p)} aria-label={`Remove ${p.title}`}
                                                className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500"><Trash2 size={16} /></button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            {creating && <PaperForm onClose={() => setCreating(false)} onSaved={() => { invalidate(); setCreating(false); }} />}
            {open !== null && <PaperDetail id={open} onClose={() => setOpen(null)} onChanged={invalidate} />}

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Remove paper"
                message={`Remove "${deleting?.title}"? The questions stay in the bank.`}
            />
        </Card>
    );
}

function PaperForm({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
    const toast = useToast();
    const { data: subjects = [] } = useQuery({ queryKey: ['setup', 'subjects'], queryFn: () => listAcademicSetup('subjects') });
    const [form, setForm] = useState({ title: '', subject_id: 0, duration_minutes: 120, instructions: '' });
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const save = useMutation({
        mutationFn: () => createPaper({
            title: form.title,
            subject_id: Number(form.subject_id),
            duration_minutes: form.duration_minutes || undefined,
            instructions: form.instructions || undefined,
        }),
        onSuccess: () => { toast.success('Paper created'); onSaved(); },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not create the paper');
        },
    });

    return (
        <Modal open onClose={onClose} title="New paper" footer={
            <>
                <Button variant="outline" onClick={onClose} disabled={save.isPending}>Cancel</Button>
                <Button onClick={() => { setErrors({}); save.mutate(); }} disabled={save.isPending}>
                    {save.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Create
                </Button>
            </>
        }>
            <div className="space-y-4">
                <div>
                    <label className={labelCls}>Title *</label>
                    <input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })}
                        placeholder="e.g. Half Yearly — Bangla" className={inputCls} />
                    {errors.title && <p className="mt-1.5 text-[12px] text-rose-500">{errors.title[0]}</p>}
                </div>
                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <label className={labelCls}>Subject *</label>
                        <select value={form.subject_id} onChange={(e) => setForm({ ...form, subject_id: Number(e.target.value) })} className={inputCls}>
                            <option value={0}>Select subject</option>
                            {subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                        {errors.subject_id && <p className="mt-1.5 text-[12px] text-rose-500">{errors.subject_id[0]}</p>}
                    </div>
                    <div>
                        <label className={labelCls}>Duration (minutes)</label>
                        <input type="number" value={form.duration_minutes} onChange={(e) => setForm({ ...form, duration_minutes: Number(e.target.value) })} className={inputCls} />
                    </div>
                </div>
                <div>
                    <label className={labelCls}>Instructions</label>
                    <textarea value={form.instructions} onChange={(e) => setForm({ ...form, instructions: e.target.value })} rows={2} className={inputCls} />
                </div>
            </div>
        </Modal>
    );
}

function PaperDetail({ id, onClose, onChanged }: { id: number; onClose: () => void; onChanged: () => void }) {
    const toast = useToast();
    const qc = useQueryClient();
    const [target, setTarget] = useState(100);
    const [difficulty, setDifficulty] = useState<Difficulty | ''>('');

    const { data: paper, isLoading } = useQuery({ queryKey: ['paper', id], queryFn: () => getPaper(id) });

    const fill = useMutation({
        mutationFn: () => autoFillPaper(id, { target_marks: target, difficulty: difficulty || undefined }),
        onSuccess: (p) => {
            qc.setQueryData(['paper', id], p);
            onChanged();
            toast.success(`${p.items.length} question(s) selected, ${p.total_marks} marks`);
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Modal open onClose={onClose} title={paper?.title ?? 'Paper'} footer={
            <>
                <Button variant="outline" onClick={onClose}>Close</Button>
                <Button variant="outline" onClick={() => window.print()} disabled={!paper?.items.length}>
                    <Printer size={16} /> Print
                </Button>
            </>
        }>
            {isLoading || !paper ? (
                <div className="flex items-center justify-center gap-2 py-12 text-muted"><Loader2 size={18} className="animate-spin" /> Loading…</div>
            ) : (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-end gap-2 rounded-xl bg-surface-2 p-3">
                        <div>
                            <label className={labelCls}>Fill to</label>
                            <input type="number" value={target} onChange={(e) => setTarget(Number(e.target.value))} className={cn(inputCls, 'w-28')} />
                        </div>
                        <div>
                            <label className={labelCls}>Difficulty</label>
                            <select value={difficulty} onChange={(e) => setDifficulty(e.target.value as Difficulty | '')} className={cn(inputCls, 'w-auto')}>
                                <option value="">Any</option>
                                {DIFFICULTIES.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                            </select>
                        </div>
                        <Button onClick={() => fill.mutate()} disabled={fill.isPending}>
                            {fill.isPending ? <Loader2 size={16} className="animate-spin" /> : <Wand2 size={16} />} Auto-fill
                        </Button>
                        <span className="ml-auto text-[13px] text-muted">
                            <span className="tnum font-semibold text-fg">{paper.total_marks}</span> marks ·{' '}
                            <span className="tnum font-semibold text-fg">{paper.items.length}</span> question(s)
                        </span>
                    </div>

                    <p className="text-[12px] text-muted">
                        Auto-fill draws at random from the bank and stops before overshooting the target, so two
                        papers built the same way are not identical.
                    </p>

                    {paper.items.length === 0 ? (
                        <p className="py-8 text-center text-[13.5px] text-muted">No questions on this paper yet.</p>
                    ) : (
                        <ol className="max-h-72 space-y-2 overflow-y-auto rounded-xl border border-border p-3">
                            {paper.items.map((item, i) => (
                                <li key={item.question_id} className="flex gap-2.5 border-b border-border pb-2 text-[13px] last:border-0 last:pb-0">
                                    <span className="tnum shrink-0 font-semibold text-muted">{i + 1}.</span>
                                    <span className="flex-1 text-fg">{item.body}</span>
                                    <span className="tnum shrink-0 text-muted">{item.marks}</span>
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            )}
        </Modal>
    );
}
