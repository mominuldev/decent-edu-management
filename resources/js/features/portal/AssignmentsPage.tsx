import { useQuery } from '@tanstack/react-query';
import { BookOpen, CheckCircle2, Clock, AlertCircle } from 'lucide-react';
import { Card, CardHeader, Badge } from '@/components/ui';
import { EmptyState, Skeleton } from '@/components/data';
import { portalAssignments, type PortalAssignment } from '@/features/assignments/api';

/**
 * Homework, as a family sees it.
 *
 * The status shown is this student's own — the endpoint returns exactly one submission per
 * assignment and never the class's, so there is nothing here to filter down.
 */
export default function PortalAssignmentsPage() {
    const { data = [], isLoading } = useQuery({
        queryKey: ['portal', 'assignments'],
        queryFn: () => portalAssignments(),
    });

    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[24px] font-bold tracking-tight text-fg">Homework</h1>
                <p className="mt-1 text-[14px] text-muted">What has been set, and what is still to do.</p>
            </div>

            <Card>
                <CardHeader title="Assignments" subtitle="Most recent first" />
                {isLoading ? (
                    <div className="space-y-3 px-5 pb-5">
                        {[0, 1, 2].map((i) => <Skeleton key={i} className="h-20" />)}
                    </div>
                ) : data.length === 0 ? (
                    <EmptyState
                        icon={<BookOpen size={24} />}
                        title="No homework yet"
                        description="Anything your teachers set will appear here."
                    />
                ) : (
                    <ul className="space-y-3 px-5 pb-5">
                        {data.map((a) => <Row key={a.id} assignment={a} />)}
                    </ul>
                )}
            </Card>
        </div>
    );
}

function Row({ assignment: a }: { assignment: PortalAssignment }) {
    const status = a.submission.status;

    const badge = status === 'marked'
        ? <Badge tone="success"><CheckCircle2 size={12} /> Marked{a.submission.marks ? ` · ${a.submission.marks}` : ''}</Badge>
        : status === 'submitted'
            ? <Badge tone="brand"><CheckCircle2 size={12} /> Handed in</Badge>
            : a.is_overdue
                ? <Badge tone="danger"><AlertCircle size={12} /> Overdue</Badge>
                : <Badge tone="warning"><Clock size={12} /> To do</Badge>;

    return (
        <li className="rounded-xl border border-border bg-surface-2/40 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <div className="text-[14px] font-semibold text-fg">{a.title}</div>
                    <div className="mt-0.5 text-[12.5px] text-faint">
                        {a.subject}{a.teacher ? ` · ${a.teacher}` : ''}
                        {a.due_at && <> · due {new Date(a.due_at).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })}</>}
                    </div>
                </div>
                {badge}
            </div>

            {a.description && <p className="mt-2 whitespace-pre-line text-[13px] text-muted">{a.description}</p>}

            {a.submission.remarks && (
                <p className="mt-2 rounded-lg bg-surface px-3 py-2 text-[12.5px] text-muted">
                    <span className="font-medium text-fg">Teacher’s note:</span> {a.submission.remarks}
                </p>
            )}
        </li>
    );
}
