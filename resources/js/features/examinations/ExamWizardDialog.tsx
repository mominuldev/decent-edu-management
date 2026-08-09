import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight, Check, Loader2 } from 'lucide-react';
import { Button, Badge } from '@/components/ui';
import { Modal } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn, money } from '@/lib/cn';
import { listSetup as listAcademicSetup, listClassConfigs } from '@/features/academic/api';
import {
    createExamViaWizard, markConfigOptions, previewExamWizard,
    type WizardPayload, type WizardPreview,
} from './api';

const EXAM_TYPES = [
    { value: 'weekly', label: 'Weekly' },
    { value: 'monthly', label: 'Monthly' },
    { value: 'final', label: 'Final' },
    { value: 'grand_final', label: 'Grand Final' },
];

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
const labelCls = 'mb-1.5 block text-[13px] font-medium text-fg';

/**
 * Creates an exam and every mark component in one pass. Step 3 asks the server what it
 * would create and shows that back before anything is written — the counts on the review
 * screen come from the same code that does the work, not from arithmetic done here.
 */
export function ExamWizardDialog({ onClose, onCreated }: { onClose: () => void; onCreated: () => void }) {
    const toast = useToast();
    const qc = useQueryClient();
    const [step, setStep] = useState(1);

    const { data: classConfigs = [] } = useQuery({ queryKey: ['class-configs'], queryFn: listClassConfigs });
    const { data: options } = useQuery({ queryKey: ['mark-config-options'], queryFn: markConfigOptions });
    const { data: years = [] } = useQuery({ queryKey: ['exam-academic-years'], queryFn: () => listAcademicSetup('academic-years') });

    const [form, setForm] = useState({
        name: '', name_bn: '', type: 'monthly',
        class_config_ids: [] as number[], subject_ids: [] as number[],
        short_code_id: 0, total_marks: 100, pass_mark: 33,
    });
    const [withAttendance, setWithAttendance] = useState(false);
    const [attendance, setAttendance] = useState({ short_code_id: 0, subject_id: 0, total_marks: 10, from: '', to: '' });
    const [withFee, setWithFee] = useState(false);
    const [fee, setFee] = useState({ amount: 0, due_date: '', academic_year_id: 0 });
    const [preview, setPreview] = useState<WizardPreview | null>(null);
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const currentYear = useMemo(() => years.find((y) => y.is_current), [years]);

    const payload = (): WizardPayload => ({
        ...form,
        name: form.name,
        name_bn: form.name_bn || undefined,
        attendance: withAttendance
            ? {
                short_code_id: attendance.short_code_id,
                subject_id: attendance.subject_id || undefined,
                total_marks: attendance.total_marks,
                from: attendance.from,
                to: attendance.to,
            }
            : undefined,
        fee: withFee
            ? {
                amount: fee.amount,
                due_date: fee.due_date,
                academic_year_id: fee.academic_year_id || currentYear?.id || 0,
            }
            : undefined,
    });

    const runPreview = useMutation({
        mutationFn: () => previewExamWizard(payload()),
        onSuccess: (p) => { setPreview(p); setErrors({}); setStep(3); },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not build the preview');
        },
    });

    const create = useMutation({
        mutationFn: () => createExamViaWizard(payload()),
        onSuccess: (r) => {
            qc.invalidateQueries({ queryKey: ['exam-setup'] });
            toast.success(
                `Exam created with ${r.components_created} component(s)`
                + (r.fees_created > 0 ? `, ${r.fees_created} student(s) billed` : ''),
            );
            onCreated();
        },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not create the exam');
            setStep(1);
        },
    });

    const toggle = (list: number[], id: number) =>
        list.includes(id) ? list.filter((x) => x !== id) : [...list, id];

    const err = (k: string) => errors[k] && <p className="mt-1.5 text-[12px] text-rose-500">{errors[k][0]}</p>;

    const step1Ready = form.name.trim() !== '' && form.short_code_id > 0 && form.total_marks > 0;
    const step2Ready = form.class_config_ids.length > 0 && form.subject_ids.length > 0;

    return (
        <Modal
            open
            onClose={onClose}
            title="Create exam"
            footer={
                <>
                    {step > 1 && (
                        <Button variant="outline" onClick={() => setStep(step - 1)} disabled={runPreview.isPending || create.isPending}>
                            <ArrowLeft size={16} /> Back
                        </Button>
                    )}
                    <Button variant="outline" onClick={onClose} disabled={create.isPending}>Cancel</Button>
                    {step === 1 && <Button onClick={() => setStep(2)} disabled={!step1Ready}>Next <ArrowRight size={16} /></Button>}
                    {step === 2 && (
                        <Button onClick={() => runPreview.mutate()} disabled={!step2Ready || runPreview.isPending}>
                            {runPreview.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Review
                        </Button>
                    )}
                    {step === 3 && (
                        <Button onClick={() => create.mutate()} disabled={create.isPending}>
                            {create.isPending ? <Loader2 size={16} className="animate-spin" /> : <Check size={16} />} Create exam
                        </Button>
                    )}
                </>
            }
        >
            <ol className="mb-5 flex items-center gap-2 text-[12px]">
                {['Define', 'Scope', 'Review'].map((label, i) => (
                    <li key={label} className="flex items-center gap-2">
                        <span className={cn(
                            'grid h-6 w-6 place-items-center rounded-full text-[11px] font-semibold',
                            step === i + 1 ? 'bg-brand-600 text-white' : step > i + 1 ? 'bg-emerald-500 text-white' : 'bg-surface-2 text-faint',
                        )}>
                            {step > i + 1 ? <Check size={12} /> : i + 1}
                        </span>
                        <span className={cn(step === i + 1 ? 'font-medium text-fg' : 'text-muted')}>{label}</span>
                        {i < 2 && <span className="mx-1 h-px w-6 bg-border" />}
                    </li>
                ))}
            </ol>

            {step === 1 && (
                <div className="space-y-4">
                    <div>
                        <label className={labelCls}>Exam name *</label>
                        <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Half Yearly 2026" className={inputCls} />
                        {err('name')}
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label className={labelCls}>Name (বাংলা)</label>
                            <input value={form.name_bn} onChange={(e) => setForm({ ...form, name_bn: e.target.value })} className={inputCls} />
                        </div>
                        <div>
                            <label className={labelCls}>Type *</label>
                            <select value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })} className={inputCls}>
                                {EXAM_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                            </select>
                        </div>
                    </div>
                    <div className="grid grid-cols-3 gap-4">
                        <div>
                            <label className={labelCls}>Component *</label>
                            <select value={form.short_code_id} onChange={(e) => setForm({ ...form, short_code_id: Number(e.target.value) })} className={inputCls}>
                                <option value={0}>Select</option>
                                {options?.short_codes.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </select>
                            {err('short_code_id')}
                        </div>
                        <div>
                            <label className={labelCls}>Total marks *</label>
                            <input type="number" value={form.total_marks} onChange={(e) => setForm({ ...form, total_marks: Number(e.target.value) })} className={inputCls} />
                            {err('total_marks')}
                        </div>
                        <div>
                            <label className={labelCls}>Pass mark *</label>
                            <input type="number" value={form.pass_mark} onChange={(e) => setForm({ ...form, pass_mark: Number(e.target.value) })} className={inputCls} />
                            {err('pass_mark')}
                        </div>
                    </div>
                    <p className="text-[12.5px] text-muted">
                        This component is created for every subject you pick, in every class you pick. Extra
                        components can be added per class afterwards in Mark Config.
                    </p>
                </div>
            )}

            {step === 2 && (
                <div className="space-y-5">
                    <Picker
                        label={`Classes * (${form.class_config_ids.length} selected)`}
                        items={classConfigs.map((c) => ({ id: c.id, name: c.label }))}
                        selected={form.class_config_ids}
                        onToggle={(id) => setForm({ ...form, class_config_ids: toggle(form.class_config_ids, id) })}
                        onAll={(ids) => setForm({ ...form, class_config_ids: ids })}
                    />
                    <Picker
                        label={`Subjects * (${form.subject_ids.length} selected)`}
                        items={options?.subjects ?? []}
                        selected={form.subject_ids}
                        onToggle={(id) => setForm({ ...form, subject_ids: toggle(form.subject_ids, id) })}
                        onAll={(ids) => setForm({ ...form, subject_ids: ids })}
                    />
                </div>
            )}

            {step === 3 && preview && (
                <div className="space-y-5">
                    <div className="rounded-xl bg-surface-2 px-4 py-3 text-[13px]">
                        <span className="tnum font-semibold text-fg">{preview.component_count}</span> component(s) will be
                        created across <span className="tnum font-semibold text-fg">{preview.classes.length}</span> class(es),
                        covering <span className="tnum font-semibold text-fg">{preview.student_count}</span> student(s).
                    </div>

                    <div className="max-h-48 overflow-y-auto rounded-xl border border-border">
                        {preview.classes.map((c) => (
                            <div key={c.class_config_id} className="flex items-center justify-between border-b border-border px-4 py-2.5 last:border-0">
                                <div>
                                    <div className="text-[13.5px] font-medium text-fg">{c.label}</div>
                                    <div className="text-[11.5px] text-faint">{c.subjects.join(', ')}</div>
                                </div>
                                <div className="text-right text-[12px] text-muted">
                                    <div className="tnum">{c.component_count} components</div>
                                    <div className="tnum text-faint">{c.student_count} students</div>
                                </div>
                            </div>
                        ))}
                    </div>

                    <label className="flex cursor-pointer select-none items-start gap-2.5 text-[13.5px] text-fg">
                        <input type="checkbox" checked={withAttendance} onChange={(e) => setWithAttendance(e.target.checked)}
                            className="mt-0.5 h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-500" />
                        <span>
                            Add an attendance mark head
                            <span className="block text-[12px] text-muted">
                                One extra component per class, scored from each student’s attendance over a period you choose.
                            </span>
                        </span>
                    </label>

                    {withAttendance && (
                        <div className="grid grid-cols-2 gap-3 rounded-xl bg-surface-2 p-3">
                            <div>
                                <label className={labelCls}>Component</label>
                                <select value={attendance.short_code_id} onChange={(e) => setAttendance({ ...attendance, short_code_id: Number(e.target.value) })} className={inputCls}>
                                    <option value={0}>Select</option>
                                    {options?.short_codes.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className={labelCls}>Total marks</label>
                                <input type="number" value={attendance.total_marks} onChange={(e) => setAttendance({ ...attendance, total_marks: Number(e.target.value) })} className={inputCls} />
                            </div>
                            <div>
                                <label className={labelCls}>From</label>
                                <input type="date" value={attendance.from} onChange={(e) => setAttendance({ ...attendance, from: e.target.value })} className={inputCls} />
                            </div>
                            <div>
                                <label className={labelCls}>To</label>
                                <input type="date" value={attendance.to} onChange={(e) => setAttendance({ ...attendance, to: e.target.value })} className={inputCls} />
                            </div>
                        </div>
                    )}

                    <label className="flex cursor-pointer select-none items-start gap-2.5 text-[13.5px] text-fg">
                        <input type="checkbox" checked={withFee} onChange={(e) => setWithFee(e.target.checked)}
                            className="mt-0.5 h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-500" />
                        <span>
                            Charge an exam fee
                            <span className="block text-[12px] text-muted">
                                Billed to all {preview.student_count} enrolled student(s) in scope. Re-running never double-bills.
                            </span>
                        </span>
                    </label>

                    {withFee && (
                        <div className="grid grid-cols-2 gap-3 rounded-xl bg-surface-2 p-3">
                            <div>
                                <label className={labelCls}>Amount</label>
                                <input type="number" value={fee.amount} onChange={(e) => setFee({ ...fee, amount: Number(e.target.value) })} className={inputCls} />
                                {fee.amount > 0 && (
                                    <p className="mt-1 text-[11.5px] text-faint">
                                        Total {money(fee.amount * preview.student_count)} across {preview.student_count} student(s)
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className={labelCls}>Due date</label>
                                <input type="date" value={fee.due_date} onChange={(e) => setFee({ ...fee, due_date: e.target.value })} className={inputCls} />
                            </div>
                            <div className="col-span-2">
                                <label className={labelCls}>Session</label>
                                <select
                                    value={fee.academic_year_id || currentYear?.id || 0}
                                    onChange={(e) => setFee({ ...fee, academic_year_id: Number(e.target.value) })}
                                    className={inputCls}
                                >
                                    {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                                </select>
                            </div>
                        </div>
                    )}

                    {(withAttendance || withFee) && (
                        <p className="text-[12px] text-muted">
                            Adding either option changes what gets created — press Review again to refresh the counts.
                        </p>
                    )}
                </div>
            )}
        </Modal>
    );
}

function Picker({
    label, items, selected, onToggle, onAll,
}: {
    label: string;
    items: { id: number; name: string }[];
    selected: number[];
    onToggle: (id: number) => void;
    onAll: (ids: number[]) => void;
}) {
    const allSelected = items.length > 0 && selected.length === items.length;

    return (
        <div>
            <div className="mb-1.5 flex items-center justify-between">
                <label className="text-[13px] font-medium text-fg">{label}</label>
                <button
                    onClick={() => onAll(allSelected ? [] : items.map((i) => i.id))}
                    className="text-[12px] font-medium text-brand-600 hover:underline dark:text-brand-300"
                >
                    {allSelected ? 'Clear all' : 'Select all'}
                </button>
            </div>
            <div className="max-h-44 overflow-y-auto rounded-xl border border-border-strong p-1.5">
                <div className="flex flex-wrap gap-1.5">
                    {items.map((item) => (
                        <button
                            key={item.id}
                            onClick={() => onToggle(item.id)}
                            className={cn(
                                'rounded-lg border px-2.5 py-1 text-[12.5px] transition-colors',
                                selected.includes(item.id)
                                    ? 'border-brand-500 bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300'
                                    : 'border-border-strong text-muted hover:border-brand-400',
                            )}
                        >
                            {item.name}
                        </button>
                    ))}
                    {items.length === 0 && <Badge tone="neutral">Nothing to choose yet</Badge>}
                </div>
            </div>
        </div>
    );
}
