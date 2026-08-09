import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Inbox, Loader2, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { listSetup as listAcademicSetup } from '@/features/academic/api';
import {
    DIFFICULTIES, QUESTION_TYPES, createQuestion, deleteQuestion, listQuestions, updateQuestion,
    type Question, type QuestionOption, type QuestionType,
} from './api';

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
const labelCls = 'mb-1.5 block text-[13px] font-medium text-fg';

/** The reusable question library. */
export function QuestionsPanel() {
    const qc = useQueryClient();
    const toast = useToast();

    const [filters, setFilters] = useState({ search: '', subject_id: '', type: '', difficulty: '' });
    const [editing, setEditing] = useState<Question | null>(null);
    const [creating, setCreating] = useState(false);
    const [deleting, setDeleting] = useState<Question | null>(null);

    const { data: subjects = [] } = useQuery({ queryKey: ['setup', 'subjects'], queryFn: () => listAcademicSetup('subjects') });

    const key = ['questions', filters];
    const { data, isLoading } = useQuery({
        queryKey: key,
        queryFn: () => listQuestions({
            search: filters.search || undefined,
            subject_id: filters.subject_id || undefined,
            type: filters.type || undefined,
            difficulty: filters.difficulty || undefined,
        }),
    });

    const rows = data?.data ?? [];
    const invalidate = () => qc.invalidateQueries({ queryKey: ['questions'] });

    const remove = useMutation({
        mutationFn: (id: number) => deleteQuestion(id),
        onSuccess: () => { invalidate(); setDeleting(null); toast.success('Question removed'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Card>
            <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">Question bank</h3>
                    <p className="text-[12.5px] text-muted">Reusable questions, filed by subject and type. Papers are assembled from here.</p>
                </div>
                <Button onClick={() => setCreating(true)}><Plus size={16} /> Add question</Button>
            </div>

            <div className="flex flex-wrap gap-2 border-t border-border px-5 py-3">
                <div className="relative min-w-[200px] flex-1">
                    <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-faint" />
                    <input value={filters.search} onChange={(e) => setFilters({ ...filters, search: e.target.value })}
                        placeholder="Search question text" className={cn(inputCls, 'py-2 pl-9')} />
                </div>
                <select value={filters.subject_id} onChange={(e) => setFilters({ ...filters, subject_id: e.target.value })} className={cn(inputCls, 'w-auto py-2')}>
                    <option value="">All subjects</option>
                    {subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
                <select value={filters.type} onChange={(e) => setFilters({ ...filters, type: e.target.value })} className={cn(inputCls, 'w-auto py-2')}>
                    <option value="">All types</option>
                    {QUESTION_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                </select>
                <select value={filters.difficulty} onChange={(e) => setFilters({ ...filters, difficulty: e.target.value })} className={cn(inputCls, 'w-auto py-2')}>
                    <option value="">Any difficulty</option>
                    {DIFFICULTIES.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                </select>
            </div>

            <div className="overflow-x-auto border-t border-border">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted"><Loader2 size={18} className="animate-spin" /> Loading…</div>
                ) : rows.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">No questions found</p>
                        <p className="text-[13px] text-muted">Add one, or clear the filters.</p>
                    </div>
                ) : (
                    <table className="w-full min-w-[720px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Question</th>
                                <th className="px-5 py-2.5 font-semibold">Subject</th>
                                <th className="px-5 py-2.5 font-semibold">Type</th>
                                <th className="px-5 py-2.5 font-semibold">Difficulty</th>
                                <th className="px-5 py-2.5 font-semibold">Marks</th>
                                <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((q) => (
                                <tr key={q.id} className="border-b border-border last:border-0">
                                    <td className="max-w-md px-5 py-3">
                                        <div className="truncate font-medium text-fg">{q.body}</div>
                                        {q.type === 'mcq' && <div className="text-[11.5px] text-faint">{q.options.length} option(s)</div>}
                                    </td>
                                    <td className="px-5 py-3 text-muted">{q.subject_name}</td>
                                    <td className="px-5 py-3 text-muted">{QUESTION_TYPES.find((t) => t.value === q.type)?.label ?? q.type}</td>
                                    <td className="px-5 py-3">
                                        <Badge tone={q.difficulty === 'hard' ? 'warning' : q.difficulty === 'easy' ? 'success' : 'neutral'}>{q.difficulty}</Badge>
                                    </td>
                                    <td className="tnum px-5 py-3 text-muted">{q.marks}</td>
                                    <td className="px-5 py-3">
                                        <div className="flex justify-end gap-1">
                                            <button onClick={() => setEditing(q)} aria-label={`Edit question`}
                                                className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-brand-600"><Pencil size={16} /></button>
                                            <button onClick={() => setDeleting(q)} aria-label={`Remove question`}
                                                className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500"><Trash2 size={16} /></button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            {(creating || editing) && (
                <QuestionForm
                    question={editing}
                    subjects={subjects.map((s) => ({ id: s.id, name: s.name }))}
                    onClose={() => { setCreating(false); setEditing(null); }}
                    onSaved={() => { invalidate(); setCreating(false); setEditing(null); }}
                />
            )}

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Remove question"
                message="Remove this question from the bank? Papers already built keep their own copy of the marks."
            />
        </Card>
    );
}

function QuestionForm({ question, subjects, onClose, onSaved }: {
    question: Question | null;
    subjects: { id: number; name: string }[];
    onClose: () => void;
    onSaved: () => void;
}) {
    const toast = useToast();
    const [form, setForm] = useState({
        subject_id: question?.subject_id ?? 0,
        type: (question?.type ?? 'short') as QuestionType,
        difficulty: question?.difficulty ?? 'medium',
        marks: question?.marks ?? 5,
        body: question?.body ?? '',
        answer: question?.answer ?? '',
    });
    const [options, setOptions] = useState<QuestionOption[]>(
        question?.options?.length ? question.options : [{ text: '', is_correct: true }, { text: '' }],
    );
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const save = useMutation({
        mutationFn: () => {
            const payload = {
                ...form,
                subject_id: Number(form.subject_id),
                marks: Number(form.marks),
                options: form.type === 'mcq' ? options.filter((o) => o.text.trim() !== '') : undefined,
            } as Partial<Question>;
            return question ? updateQuestion(question.id, payload) : createQuestion(payload);
        },
        onSuccess: () => { toast.success(question ? 'Question updated' : 'Question added'); onSaved(); },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not save the question');
        },
    });

    const err = (k: string) => errors[k] && <p className="mt-1.5 text-[12px] text-rose-500">{errors[k][0]}</p>;

    return (
        <Modal
            open
            onClose={onClose}
            title={question ? 'Edit question' : 'Add question'}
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
                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <label className={labelCls}>Subject *</label>
                        <select value={form.subject_id} onChange={(e) => setForm({ ...form, subject_id: Number(e.target.value) })} className={inputCls}>
                            <option value={0}>Select subject</option>
                            {subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                        {err('subject_id')}
                    </div>
                    <div>
                        <label className={labelCls}>Type *</label>
                        <select value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value as QuestionType })} className={inputCls}>
                            {QUESTION_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                        </select>
                    </div>
                </div>

                <div>
                    <label className={labelCls}>Question *</label>
                    <textarea value={form.body} onChange={(e) => setForm({ ...form, body: e.target.value })} rows={3} className={inputCls} />
                    {err('body')}
                </div>

                {form.type === 'mcq' && (
                    <div>
                        <label className={labelCls}>Options — tick the correct one</label>
                        <div className="space-y-2">
                            {options.map((o, i) => (
                                <div key={i} className="flex items-center gap-2">
                                    <input type="radio" name="correct" checked={!!o.is_correct}
                                        onChange={() => setOptions(options.map((x, xi) => ({ ...x, is_correct: xi === i })))}
                                        className="h-4 w-4 border-border-strong text-brand-600 focus:ring-brand-500" />
                                    <input value={o.text} onChange={(e) => setOptions(options.map((x, xi) => (xi === i ? { ...x, text: e.target.value } : x)))}
                                        placeholder={`Option ${i + 1}`} className={inputCls} />
                                    {options.length > 2 && (
                                        <button onClick={() => setOptions(options.filter((_, xi) => xi !== i))} aria-label="Remove option"
                                            className="rounded-lg p-1.5 text-faint hover:text-rose-500"><Trash2 size={15} /></button>
                                    )}
                                </div>
                            ))}
                        </div>
                        <Button variant="outline" className="mt-2" onClick={() => setOptions([...options, { text: '' }])}>
                            <Plus size={15} /> Add option
                        </Button>
                    </div>
                )}

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <label className={labelCls}>Difficulty</label>
                        <select value={form.difficulty} onChange={(e) => setForm({ ...form, difficulty: e.target.value as 'easy' | 'medium' | 'hard' })} className={inputCls}>
                            {DIFFICULTIES.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
                        </select>
                    </div>
                    <div>
                        <label className={labelCls}>Marks</label>
                        <input type="number" value={form.marks} onChange={(e) => setForm({ ...form, marks: Number(e.target.value) })} className={inputCls} />
                        {err('marks')}
                    </div>
                </div>

                {form.type !== 'mcq' && (
                    <div>
                        <label className={labelCls}>Model answer</label>
                        <textarea value={form.answer ?? ''} onChange={(e) => setForm({ ...form, answer: e.target.value })} rows={2} className={inputCls} />
                    </div>
                )}
            </div>
        </Modal>
    );
}
