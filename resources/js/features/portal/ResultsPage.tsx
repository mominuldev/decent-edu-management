import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Inbox, Loader2 } from 'lucide-react';
import { Badge, Card } from '@/components/ui';
import { Modal } from '@/components/Modal';
import { formatDate } from '@/lib/format';
import { getResult, listResults } from './api';
import { useActiveStudent } from './useActiveStudent';

export default function PortalResultsPage() {
    const [studentId] = useActiveStudent();
    const [openExam, setOpenExam] = useState<number | null>(null);

    const { data: results = [], isLoading } = useQuery({
        queryKey: ['portal-results', studentId],
        queryFn: () => listResults(studentId),
    });

    const { data: detail } = useQuery({
        queryKey: ['portal-result', openExam, studentId],
        queryFn: () => getResult(openExam!, studentId),
        enabled: !!openExam,
    });

    return (
        <Card>
            <div className="px-5 pb-1 pt-5">
                <h1 className="text-[16px] font-semibold text-fg">Results</h1>
                <p className="text-[12.5px] text-muted">
                    Published results only — a grade appears here once the exam controller releases it
                </p>
            </div>

            <div className="mt-4 overflow-x-auto border-t border-border">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-16 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Loading…
                    </div>
                ) : results.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                        <p className="text-[14px] font-medium text-fg">No published results yet</p>
                        <p className="text-[13px] text-muted">They will appear here as soon as each exam is released.</p>
                    </div>
                ) : (
                    <table className="w-full min-w-[600px] text-left text-[13.5px]">
                        <thead>
                            <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                <th className="px-5 py-2.5 font-semibold">Exam</th>
                                <th className="px-5 py-2.5 font-semibold">Marks</th>
                                <th className="px-5 py-2.5 font-semibold">GPA</th>
                                <th className="px-5 py-2.5 font-semibold">Position</th>
                                <th className="px-5 py-2.5 font-semibold">Outcome</th>
                                <th className="px-5 py-2.5 font-semibold">Published</th>
                            </tr>
                        </thead>
                        <tbody>
                            {results.map((r) => (
                                <tr
                                    key={r.exam_id}
                                    onClick={() => setOpenExam(r.exam_id)}
                                    className="cursor-pointer border-b border-border last:border-0 hover:bg-surface-2/50"
                                >
                                    <td className="px-5 py-3 font-medium text-fg">{r.exam_name}</td>
                                    <td className="tnum px-5 py-3 text-muted">
                                        {r.total_obtained.toFixed(0)} / {r.total_marks.toFixed(0)}
                                    </td>
                                    <td className="tnum px-5 py-3 font-semibold text-fg">{r.gpa.toFixed(2)}</td>
                                    <td className="tnum px-5 py-3 text-muted">{r.class_position ?? '—'}</td>
                                    <td className="px-5 py-3">
                                        <Badge tone={r.is_pass ? 'success' : 'danger'} size="sm">
                                            {r.is_pass ? 'Passed' : `Failed in ${r.failed_subjects_count}`}
                                        </Badge>
                                    </td>
                                    <td className="px-5 py-3 text-muted">{formatDate(r.published_at)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            <Modal open={!!openExam} onClose={() => setOpenExam(null)} title={detail?.exam_name ?? 'Result'} width="max-w-2xl">
                {!detail ? (
                    <div className="flex items-center justify-center py-8"><Loader2 size={18} className="animate-spin" /></div>
                ) : (
                    <div className="space-y-4">
                        <div className="flex flex-wrap gap-5 rounded-xl bg-surface-2 px-4 py-3">
                            <Summary label="GPA" value={detail.gpa.toFixed(2)} />
                            <Summary label="Marks" value={`${detail.total_obtained.toFixed(0)} / ${detail.total_marks.toFixed(0)}`} />
                            <Summary label="Position" value={detail.class_position ? String(detail.class_position) : '—'} />
                            <Summary label="Outcome" value={detail.is_pass ? 'Passed' : 'Failed'} />
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-[13px]">
                                <thead>
                                    <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                        <th className="py-2 font-semibold">Subject</th>
                                        <th className="py-2 font-semibold">Marks</th>
                                        <th className="py-2 font-semibold">Grade</th>
                                        <th className="py-2 font-semibold">GP</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {detail.subjects.map((s, i) => (
                                        <tr key={i} className="border-b border-border last:border-0">
                                            <td className="py-2 font-medium text-fg">{s.subject}</td>
                                            <td className="tnum py-2 text-muted">
                                                {s.is_absent
                                                    ? <span className="text-rose-600 dark:text-rose-400">Absent</span>
                                                    : `${s.obtained_marks.toFixed(0)} / ${s.total_marks.toFixed(0)}`}
                                            </td>
                                            <td className={`py-2 font-medium ${s.is_pass ? 'text-fg' : 'text-rose-600 dark:text-rose-400'}`}>
                                                {s.grade ?? '—'}
                                            </td>
                                            <td className="tnum py-2 text-muted">{s.grade_point.toFixed(2)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </Modal>
        </Card>
    );
}

function Summary({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <div className="text-[11px] font-semibold uppercase tracking-wide text-faint">{label}</div>
            <div className="tnum text-[17px] font-bold text-fg">{value}</div>
        </div>
    );
}
