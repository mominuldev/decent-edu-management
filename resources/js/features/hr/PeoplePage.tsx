import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { GraduationCap, Inbox, Loader2, Pencil, Plus, Search, Trash2, Upload, Users } from 'lucide-react';
import { Card, Button, Badge } from '@/components/ui';
import { ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { useAuth } from '@/features/auth/AuthProvider';
import { toApiError } from '@/lib/api';
import { money } from '@/lib/cn';
import { deletePerson, listPeople, type Employee, type EmployeeType } from './api';
import { ImportDialog } from './ImportDialog';
import { EMPLOYEE_STATUS_OPTIONS } from './types';

const copy = {
    teacher: {
        title: 'Teachers',
        singular: 'teacher',
        blurb: 'Teaching staff for this branch — their department, subjects and employment details.',
        icon: GraduationCap,
        route: '/hr/teachers',
    },
    staff: {
        title: 'Staff',
        singular: 'staff member',
        blurb: 'Non-teaching staff for this branch — office, support and administrative roles.',
        icon: Users,
        route: '/hr/staff',
    },
} as const;

const statusTone: Record<string, 'success' | 'neutral' | 'warning'> = {
    active: 'success', resigned: 'neutral', terminated: 'warning', retired: 'neutral',
};

/**
 * List for one of the two employee resources. Teachers and Staff share this component
 * because they are the same record shape; only the columns and wording differ.
 */
export function PeoplePage({ type }: { type: EmployeeType }) {
    const c = copy[type];
    const Icon = c.icon;
    const navigate = useNavigate();
    const qc = useQueryClient();
    const toast = useToast();
    const { session } = useAuth();
    const branchId = session?.active_branch?.id;

    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('active');
    const [page, setPage] = useState(1);
    const [importing, setImporting] = useState(false);
    const [deleting, setDeleting] = useState<Employee | null>(null);

    const key = ['hr-people', type, branchId, search, status, page];

    const { data, isLoading } = useQuery({
        queryKey: key,
        queryFn: () => listPeople(type, {
            search: search || undefined,
            status,
            page,
            per_page: 25,
        }),
    });

    const rows = data?.data ?? [];
    const pagination = data?.meta?.pagination;

    const invalidate = () => qc.invalidateQueries({ queryKey: ['hr-people', type] });

    const del = useMutation({
        mutationFn: (id: number) => deletePerson(type, id),
        onSuccess: () => {
            invalidate();
            setDeleting(null);
            toast.success(`${c.title.replace(/s$/, '')} removed`);
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    const selectCls = 'rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-[26px] font-bold tracking-tight text-fg">{c.title}</h1>
                    <p className="mt-1 text-[14px] text-muted">{c.blurb}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => setImporting(true)}>
                        <Upload size={16} /> Import
                    </Button>
                    <Button onClick={() => navigate(`${c.route}/new`)}>
                        <Plus size={16} /> Add {c.singular}
                    </Button>
                </div>
            </div>

            <Card>
                <div className="flex flex-wrap items-center gap-2 px-5 py-4">
                    <div className="relative min-w-[220px] flex-1">
                        <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-faint" />
                        <input
                            value={search}
                            onChange={(e) => { setSearch(e.target.value); setPage(1); }}
                            placeholder="Search by name, ID or mobile"
                            className="w-full rounded-xl border border-border-strong bg-surface py-2 pl-9 pr-3 text-[13.5px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                        />
                    </div>
                    <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className={selectCls}>
                        <option value="all">All statuses</option>
                        {EMPLOYEE_STATUS_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                    </select>
                </div>

                <div className="overflow-x-auto border-t border-border">
                    {isLoading ? (
                        <div className="flex items-center justify-center gap-2 py-16 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Loading…
                        </div>
                    ) : rows.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                            <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                            <p className="text-[14px] font-medium text-fg">No {c.title.toLowerCase()} found</p>
                            <p className="text-[13px] text-muted">
                                {search || status !== 'active'
                                    ? 'Try clearing the search or status filter.'
                                    : `Add your first ${c.singular} to get started.`}
                            </p>
                        </div>
                    ) : (
                        <table className="w-full min-w-[720px] text-left text-[13.5px]">
                            <thead>
                                <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">{c.title.replace(/s$/, '')}</th>
                                    <th className="px-5 py-2.5 font-semibold">ID</th>
                                    <th className="px-5 py-2.5 font-semibold">Designation</th>
                                    <th className="px-5 py-2.5 font-semibold">Department</th>
                                    {type === 'teacher' && <th className="px-5 py-2.5 font-semibold">Subjects</th>}
                                    <th className="px-5 py-2.5 font-semibold">Salary</th>
                                    <th className="px-5 py-2.5 font-semibold">Status</th>
                                    <th className="px-5 py-2.5 text-right font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((e) => (
                                    <tr key={e.id} className="border-b border-border last:border-0 hover:bg-surface-2/50">
                                        <td className="px-5 py-3">
                                            <div className="flex items-center gap-2.5">
                                                <span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-surface-2 text-faint">
                                                    <Icon size={15} />
                                                </span>
                                                <div className="min-w-0">
                                                    <div className="truncate font-medium text-fg">{e.name}</div>
                                                    {e.name_bn && <div className="truncate text-[12px] text-faint">{e.name_bn}</div>}
                                                </div>
                                                {e.is_department_head && <Badge tone="brand">Head</Badge>}
                                            </div>
                                        </td>
                                        <td className="px-5 py-3 font-mono text-[12.5px] text-muted">{e.employee_uid}</td>
                                        <td className="px-5 py-3 text-muted">{e.designation?.name ?? '—'}</td>
                                        <td className="px-5 py-3 text-muted">{e.hr_section?.name ?? '—'}</td>
                                        {type === 'teacher' && (
                                            <td className="tnum px-5 py-3 text-muted">{e.subject_teachers?.length ?? 0}</td>
                                        )}
                                        <td className="tnum px-5 py-3 text-muted">
                                            {e.monthly_salary ? money(Number(e.monthly_salary)) : '—'}
                                        </td>
                                        <td className="px-5 py-3">
                                            <Badge tone={statusTone[e.status] ?? 'neutral'}>
                                                {EMPLOYEE_STATUS_OPTIONS.find((o) => o.value === e.status)?.label ?? e.status}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="flex justify-end gap-1">
                                                <Link
                                                    to={`${c.route}/${e.id}/edit`}
                                                    className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-brand-600"
                                                    aria-label={`Edit ${e.name}`}
                                                >
                                                    <Pencil size={16} />
                                                </Link>
                                                <button
                                                    onClick={() => setDeleting(e)}
                                                    className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-500"
                                                    aria-label={`Remove ${e.name}`}
                                                >
                                                    <Trash2 size={16} />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>

                {pagination && pagination.last_page > 1 && (
                    <div className="flex items-center justify-between border-t border-border px-5 py-3 text-[13px]">
                        <span className="text-muted">
                            Page {pagination.current_page} of {pagination.last_page} · {pagination.total} total
                        </span>
                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => setPage((p) => Math.max(1, p - 1))} disabled={page <= 1}>
                                Previous
                            </Button>
                            <Button variant="outline" onClick={() => setPage((p) => p + 1)} disabled={page >= pagination.last_page}>
                                Next
                            </Button>
                        </div>
                    </div>
                )}
            </Card>

            {importing && (
                <ImportDialog type={type} onClose={() => setImporting(false)} onImported={invalidate} />
            )}

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && del.mutate(deleting.id)}
                busy={del.isPending}
                title={`Remove ${c.singular}`}
                message={`Remove "${deleting?.name}" from ${c.title.toLowerCase()}? Their record is archived, not erased, and can be restored by an administrator.`}
            />
        </div>
    );
}
