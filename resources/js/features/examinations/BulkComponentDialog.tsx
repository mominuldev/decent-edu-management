import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Loader2 } from 'lucide-react';
import { Button } from '@/components/ui';
import { Modal } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { bulkUpdateMarkConfigs, listSetup, markConfigOptions, type BulkUpdateResult } from './api';

const inputCls = 'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';
const labelCls = 'mb-1.5 block text-[13px] font-medium text-fg';

/**
 * Renames a component across a whole exam, or changes its marks, in every subject and class
 * at once. The server skips what it cannot safely touch and says why — that report is the
 * point of the screen, so it stays visible after the run rather than closing on success.
 */
export function BulkComponentDialog({ onClose }: { onClose: () => void }) {
    const toast = useToast();
    const qc = useQueryClient();

    const { data: exams = [] } = useQuery({ queryKey: ['exam-setup', 'exams'], queryFn: () => listSetup('exams') });
    const { data: options } = useQuery({ queryKey: ['mark-config-options'], queryFn: markConfigOptions });

    const [form, setForm] = useState({
        exam_id: 0, short_code_id: 0, new_short_code_id: 0, total_marks: '', pass_mark: '',
    });
    const [result, setResult] = useState<BulkUpdateResult | null>(null);

    const run = useMutation({
        mutationFn: () => bulkUpdateMarkConfigs({
            exam_id: form.exam_id,
            short_code_id: form.short_code_id,
            new_short_code_id: form.new_short_code_id || undefined,
            total_marks: form.total_marks === '' ? undefined : Number(form.total_marks),
            pass_mark: form.pass_mark === '' ? undefined : Number(form.pass_mark),
        }),
        onSuccess: (r) => {
            setResult(r);
            qc.invalidateQueries({ queryKey: ['mark-configs'] });
            toast.success(`${r.updated} component(s) updated`);
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const hasChange = form.new_short_code_id > 0 || form.total_marks !== '' || form.pass_mark !== '';
    const ready = form.exam_id > 0 && form.short_code_id > 0 && hasChange;

    return (
        <Modal
            open
            onClose={onClose}
            title="Bulk edit components"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>{result ? 'Done' : 'Cancel'}</Button>
                    <Button onClick={() => run.mutate()} disabled={!ready || run.isPending}>
                        {run.isPending ? <Loader2 size={16} className="animate-spin" /> : null} Apply
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <p className="text-[13px] text-muted">
                    Pick a component used across an exam and change its label and/or marks everywhere at once.
                    Empty fields are left as they are.
                </p>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <label className={labelCls}>Exam *</label>
                        <select value={form.exam_id} onChange={(e) => setForm({ ...form, exam_id: Number(e.target.value) })} className={inputCls}>
                            <option value={0}>Select exam</option>
                            {exams.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}
                        </select>
                    </div>
                    <div>
                        <label className={labelCls}>Component to change *</label>
                        <select value={form.short_code_id} onChange={(e) => setForm({ ...form, short_code_id: Number(e.target.value) })} className={inputCls}>
                            <option value={0}>Select component</option>
                            {options?.short_codes.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                    </div>
                </div>

                <div className="grid grid-cols-3 gap-4 rounded-xl bg-surface-2 p-3">
                    <div>
                        <label className={labelCls}>Rename to</label>
                        <select value={form.new_short_code_id} onChange={(e) => setForm({ ...form, new_short_code_id: Number(e.target.value) })} className={inputCls}>
                            <option value={0}>Keep as is</option>
                            {options?.short_codes.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                    </div>
                    <div>
                        <label className={labelCls}>New total</label>
                        <input type="number" value={form.total_marks} onChange={(e) => setForm({ ...form, total_marks: e.target.value })} placeholder="Unchanged" className={inputCls} />
                    </div>
                    <div>
                        <label className={labelCls}>New pass mark</label>
                        <input type="number" value={form.pass_mark} onChange={(e) => setForm({ ...form, pass_mark: e.target.value })} placeholder="Unchanged" className={inputCls} />
                    </div>
                </div>

                {result && (
                    <div className="space-y-3">
                        <div className="flex flex-wrap gap-x-5 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[13px]">
                            <span className="text-muted">
                                <span className="tnum font-semibold text-emerald-600 dark:text-emerald-400">{result.updated}</span> updated
                            </span>
                            <span className="text-muted">
                                <span className="tnum font-semibold text-amber-600 dark:text-amber-400">{result.skipped.length}</span> skipped
                            </span>
                        </div>

                        {result.skipped.length > 0 && (
                            <div className="max-h-48 overflow-y-auto rounded-xl border border-border">
                                {result.skipped.map((s) => (
                                    <div key={s.id} className="flex items-start gap-2.5 border-b border-border px-3.5 py-2.5 text-[12.5px] last:border-0">
                                        <AlertTriangle size={14} className="mt-0.5 shrink-0 text-amber-500" />
                                        <div>
                                            <div className="font-medium text-fg">{s.where}</div>
                                            <div className="text-muted">{s.reason}</div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </Modal>
    );
}
