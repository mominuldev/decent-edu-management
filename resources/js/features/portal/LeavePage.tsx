import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { CalendarOff, Loader2, Plus, Trash2 } from 'lucide-react';
import { Card, CardHeader, Badge, Button } from '@/components/ui';
import { Input, Textarea, FormGrid } from '@/components/form';
import { EmptyState, Skeleton } from '@/components/data';
import { Modal } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { listLeaveRequests, createLeaveRequest, withdrawLeaveRequest, type LeaveRequest } from './api';

/**
 * Asking for a child to be away — the portal's first write that is not a payment.
 *
 * No student picker here: the request is about whichever child the session already resolved, the
 * same as every other portal screen.
 */
export default function LeavePage() {
    const toast = useToast();
    const qc = useQueryClient();
    const [asking, setAsking] = useState(false);

    const { data = [], isLoading } = useQuery({
        queryKey: ['portal', 'leave-requests'],
        queryFn: listLeaveRequests,
    });

    const withdraw = useMutation({
        mutationFn: (id: number) => withdrawLeaveRequest(id),
        onSuccess: () => {
            toast.success('Request withdrawn.');
            qc.invalidateQueries({ queryKey: ['portal', 'leave-requests'] });
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-[24px] font-bold tracking-tight text-fg">Leave</h1>
                    <p className="mt-1 text-[14px] text-muted">Ask for time away, and see what the school decided.</p>
                </div>
                <Button onClick={() => setAsking(true)}><Plus size={16} /> Request leave</Button>
            </div>

            <Card>
                <CardHeader title="Requests" subtitle="Most recent first" />
                {isLoading ? (
                    <div className="space-y-3 px-5 pb-5">{[0, 1].map((i) => <Skeleton key={i} className="h-20" />)}</div>
                ) : data.length === 0 ? (
                    <EmptyState
                        icon={<CalendarOff size={24} />}
                        title="No leave requested"
                        description="Requests you make here go straight to the class teacher."
                        action={{ label: 'Request leave', onClick: () => setAsking(true) }}
                    />
                ) : (
                    <ul className="space-y-3 px-5 pb-5">
                        {data.map((r) => (
                            <Row key={r.id} request={r} onWithdraw={() => withdraw.mutate(r.id)} busy={withdraw.isPending} />
                        ))}
                    </ul>
                )}
            </Card>

            {asking && <LeaveForm onClose={() => setAsking(false)} />}
        </div>
    );
}

function Row({ request: r, onWithdraw, busy }: { request: LeaveRequest; onWithdraw: () => void; busy: boolean }) {
    const badge = r.status === 'approved'
        ? <Badge tone="success">Approved</Badge>
        : r.status === 'rejected'
            ? <Badge tone="danger">Not approved</Badge>
            : <Badge tone="warning">Awaiting decision</Badge>;

    const range = new Date(r.from_date).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
        + (r.from_date !== r.to_date
            ? ` – ${new Date(r.to_date).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })}`
            : '');

    return (
        <li className="rounded-xl border border-border bg-surface-2/40 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <div className="text-[14px] font-semibold text-fg">{range}</div>
                    <p className="mt-0.5 text-[13px] text-muted">{r.reason}</p>
                </div>
                <div className="flex items-center gap-2">
                    {badge}
                    {/* Only a request nobody has decided yet can be taken back. */}
                    {r.status === 'pending' && (
                        <button
                            onClick={onWithdraw}
                            disabled={busy}
                            aria-label="Withdraw this request"
                            className="rounded-lg p-1.5 text-faint hover:bg-surface hover:text-rose-600 disabled:opacity-50"
                        >
                            <Trash2 size={16} />
                        </button>
                    )}
                </div>
            </div>

            {r.decision_note && (
                <p className="mt-2 rounded-lg bg-surface px-3 py-2 text-[12.5px] text-muted">
                    <span className="font-medium text-fg">School’s note:</span> {r.decision_note}
                </p>
            )}
        </li>
    );
}

function LeaveForm({ onClose }: { onClose: () => void }) {
    const toast = useToast();
    const qc = useQueryClient();
    const today = new Date().toISOString().slice(0, 10);

    const [from, setFrom] = useState(today);
    const [to, setTo] = useState(today);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const save = useMutation({
        mutationFn: () => createLeaveRequest({ from_date: from, to_date: to, reason }),
        onSuccess: () => {
            toast.success('Request sent to the class teacher.');
            qc.invalidateQueries({ queryKey: ['portal', 'leave-requests'] });
            onClose();
        },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            if (!a.errors) toast.error(a.message);
        },
    });

    return (
        <Modal
            open onClose={onClose} title="Request leave"
            footer={<>
                <Button variant="outline" onClick={onClose} disabled={save.isPending}>Cancel</Button>
                <Button onClick={() => save.mutate()} disabled={save.isPending}>
                    {save.isPending && <Loader2 size={16} className="animate-spin" />} Send request
                </Button>
            </>}
        >
            <div className="space-y-4">
                <FormGrid>
                    <Input
                        label="From" required type="date" value={from} error={errors.from_date}
                        onChange={(e) => {
                            setFrom(e.target.value);
                            // A single-day request is the common case; keep the range valid without
                            // making the parent fix it.
                            if (e.target.value > to) setTo(e.target.value);
                        }}
                    />
                    <Input
                        label="To" required type="date" value={to} min={from} error={errors.to_date}
                        onChange={(e) => setTo(e.target.value)}
                    />
                </FormGrid>

                <Textarea
                    label="Reason" required value={reason} error={errors.reason}
                    onChange={(e) => setReason(e.target.value)}
                    hint="The class teacher sees this."
                    placeholder="e.g. Family wedding out of town."
                />
            </div>
        </Modal>
    );
}
