import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarCheck, Inbox, Loader2, RefreshCw } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { listClassConfigs } from '@/features/academic/api';
import { computeAttendanceMarks, listMarkConfigs, listSetup } from './api';

const selectCls = 'rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

/**
 * Attendance-derived components: the marks are computed from the register rather than typed
 * in. Recomputing is safe and expected — extend the period or fix a wrongly-marked day, then
 * run it again.
 */
export function AttendanceMarksPanel() {
    const toast = useToast();
    const qc = useQueryClient();

    const { data: classConfigs = [] } = useQuery({ queryKey: ['class-configs'], queryFn: listClassConfigs });
    const { data: exams = [] } = useQuery({ queryKey: ['exam-setup', 'exams'], queryFn: () => listSetup('exams') });

    const [classConfigId, setClassConfigId] = useState(0);
    const [examId, setExamId] = useState(0);
    const ready = classConfigId > 0 && examId > 0;

    const key = ['mark-configs', classConfigId, examId];
    const { data: rows = [], isLoading } = useQuery({
        queryKey: key,
        queryFn: () => listMarkConfigs({ class_config_id: classConfigId, exam_id: examId }),
        enabled: ready,
    });

    const attendanceRows = rows.filter((r) => r.source === 'attendance');

    const compute = useMutation({
        mutationFn: (id: number) => computeAttendanceMarks(id),
        onSuccess: (r) => {
            qc.invalidateQueries({ queryKey: key });
            toast.success(
                `Computed for ${r.students} student(s)`
                + (r.skipped_no_attendance > 0 ? `; ${r.skipped_no_attendance} left blank (no attendance recorded)` : ''),
            );
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Card>
            <div className="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
                <div>
                    <h3 className="text-[15px] font-semibold text-fg">Attendance marks</h3>
                    <p className="max-w-2xl text-[12.5px] text-muted">
                        Each student scores their share of days present over the component’s period. Late counts
                        as present; approved leave is excluded rather than counted against them.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <select value={classConfigId} onChange={(e) => setClassConfigId(Number(e.target.value))} className={selectCls}>
                        <option value={0}>Class</option>
                        {classConfigs.map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}
                    </select>
                    <select value={examId} onChange={(e) => setExamId(Number(e.target.value))} className={selectCls}>
                        <option value={0}>Exam</option>
                        {exams.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}
                    </select>
                </div>
            </div>

            <div className="overflow-x-auto border-t border-border">
                {!ready ? (
                    <div className="py-16 text-center text-[14px] font-medium text-fg">Select a class and an exam</div>
                ) : isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Loading…
                    </div>
                ) : attendanceRows.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">No attendance components here</p>
                        <p className="max-w-md text-[13px] text-muted">
                            Add one when creating an exam, from the review step of the exam wizard.
                        </p>
                    </div>
                ) : (
                    <table className="w-full min-w-[620px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Subject</th>
                                <th className="px-5 py-2.5 font-semibold">Component</th>
                                <th className="px-5 py-2.5 font-semibold">Period</th>
                                <th className="px-5 py-2.5 font-semibold">Total</th>
                                <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {attendanceRows.map((r) => (
                                <tr key={r.id} className="border-b border-border last:border-0">
                                    <td className="px-5 py-3 font-medium text-fg">{r.subject_name}</td>
                                    <td className="px-5 py-3">
                                        <Badge tone="brand">
                                            <CalendarCheck size={12} /> {r.short_code_name}
                                        </Badge>
                                    </td>
                                    <td className="px-5 py-3 text-muted">
                                        {r.attendance_from && r.attendance_to
                                            ? `${r.attendance_from} → ${r.attendance_to}`
                                            : <span className="text-rose-500">Period not set</span>}
                                    </td>
                                    <td className="tnum px-5 py-3 text-muted">{r.total_marks}</td>
                                    <td className="px-5 py-3">
                                        <div className="flex justify-end">
                                            <Button
                                                variant="outline"
                                                onClick={() => compute.mutate(r.id)}
                                                disabled={compute.isPending || !r.attendance_from}
                                            >
                                                {compute.isPending ? <Loader2 size={15} className="animate-spin" /> : <RefreshCw size={15} />}
                                                Compute
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
        </Card>
    );
}
