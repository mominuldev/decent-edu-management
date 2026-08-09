import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { KeyRound, Loader2, Plus, Search, ShieldOff, Users } from 'lucide-react';
import { api, toApiError } from '@/lib/api';
import { Badge, Button, Card } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { listStudents } from '@/features/students/api';

interface PortalAccount {
    id: number;
    student_id: number;
    student_name: string | null;
    student_uid: string | null;
    user_id: number;
    name: string | null;
    email: string | null;
    phone: string | null;
    relation: string;
    status: boolean;
    last_login_at: string | null;
    created_at: string;
}

const base = '/api/v1/portal-accounts';

async function listAccounts(q: string): Promise<PortalAccount[]> {
    const { data } = await api.get(base, { params: q ? { q } : undefined });
    return data.data as PortalAccount[];
}

const inputClass =
    'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

/**
 * Issuing guardian logins. The temporary password is shown once, in a panel the admin has to
 * dismiss — there is no way to read it back, which is what makes "it will not be shown again"
 * true rather than a formality.
 */
export default function PortalAccountsPage() {
    const qc = useQueryClient();
    const { showToast } = useToast();

    const [search, setSearch] = useState('');
    const [creating, setCreating] = useState(false);
    const [revoking, setRevoking] = useState<PortalAccount | null>(null);
    const [issued, setIssued] = useState<{ email: string; password: string | null; message: string } | null>(null);

    const { data: accounts = [], isLoading } = useQuery({
        queryKey: ['portal-accounts', search],
        queryFn: () => listAccounts(search),
    });

    const revoke = useMutation({
        mutationFn: (id: number) => api.delete(`${base}/${id}`),
        onSuccess: () => {
            showToast('Portal access revoked.', 'success');
            qc.invalidateQueries({ queryKey: ['portal-accounts'] });
            setRevoking(null);
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    const resetPassword = useMutation({
        mutationFn: (account: PortalAccount) =>
            api.post(`${base}/${account.id}/reset-password`).then((r) => ({ account, data: r.data })),
        onSuccess: ({ account, data }) => {
            setIssued({ email: account.email ?? '', password: data.data.temporary_password, message: data.message });
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    return (
        <div className="space-y-5">
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <h1 className="text-[16px] font-semibold text-fg">Portal logins</h1>
                        <p className="text-[12.5px] text-muted">
                            Guardian and student access to results, attendance and fees for one child
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-2 rounded-xl border border-border-strong bg-surface px-3 py-2">
                            <Search size={15} className="text-faint" />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search name, email or student"
                                className="w-48 bg-transparent text-[13.5px] text-fg outline-none placeholder:text-faint"
                            />
                        </div>
                        <Button onClick={() => setCreating(true)}><Plus size={15} /> Issue login</Button>
                    </div>
                </div>

                <div className="overflow-x-auto border-t border-border">
                    {isLoading ? (
                        <div className="flex items-center justify-center gap-2 py-16 text-muted">
                            <Loader2 size={18} className="animate-spin" /> Loading…
                        </div>
                    ) : accounts.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                            <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Users size={22} /></div>
                            <p className="text-[14px] font-medium text-fg">No portal logins yet</p>
                            <p className="text-[13px] text-muted">Issue one and hand the guardian the temporary password.</p>
                        </div>
                    ) : (
                        <table className="w-full min-w-[760px] text-left text-[13.5px]">
                            <thead>
                                <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">Guardian</th>
                                    <th className="px-5 py-2.5 font-semibold">Student</th>
                                    <th className="px-5 py-2.5 font-semibold">Relation</th>
                                    <th className="px-5 py-2.5 font-semibold">Status</th>
                                    <th className="px-5 py-2.5 font-semibold">Issued</th>
                                    <th className="px-5 py-2.5" />
                                </tr>
                            </thead>
                            <tbody>
                                {accounts.map((a) => (
                                    <tr key={a.id} className="border-b border-border last:border-0">
                                        <td className="px-5 py-3">
                                            <div className="font-medium text-fg">{a.name}</div>
                                            <div className="text-[12px] text-faint">{a.email}</div>
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="text-fg">{a.student_name}</div>
                                            <div className="font-mono text-[11.5px] text-faint">{a.student_uid}</div>
                                        </td>
                                        <td className="px-5 py-3 capitalize text-muted">{a.relation}</td>
                                        <td className="px-5 py-3">
                                            <Badge tone={a.status ? 'success' : 'neutral'} size="sm">
                                                {a.status ? 'Active' : 'Revoked'}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3 text-muted">{new Date(a.created_at).toLocaleDateString()}</td>
                                        <td className="px-5 py-3">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={resetPassword.isPending}
                                                    onClick={() => resetPassword.mutate(a)}
                                                >
                                                    <KeyRound size={13} /> Reset password
                                                </Button>
                                                <Button size="sm" variant="ghost" onClick={() => setRevoking(a)}>
                                                    <ShieldOff size={13} /> Revoke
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

            <IssueDialog
                open={creating}
                onClose={() => setCreating(false)}
                onIssued={(payload) => { setCreating(false); setIssued(payload); }}
            />

            <Modal
                open={!!issued}
                onClose={() => setIssued(null)}
                title="Hand these over"
                footer={<Button onClick={() => setIssued(null)}>Done</Button>}
            >
                <div className="space-y-3 text-[13.5px]">
                    <p className="text-muted">{issued?.message}</p>
                    <div className="rounded-xl bg-surface-2 px-4 py-3">
                        <div className="flex justify-between gap-4">
                            <span className="text-muted">Email</span>
                            <span className="font-medium text-fg">{issued?.email}</span>
                        </div>
                        {issued?.password && (
                            <div className="mt-2 flex justify-between gap-4">
                                <span className="text-muted">Temporary password</span>
                                <span className="font-mono font-semibold text-fg">{issued.password}</span>
                            </div>
                        )}
                    </div>
                    {issued?.password && (
                        <p className="text-[12.5px] text-faint">
                            This is the only time it is shown. They will be asked to change it at first sign-in.
                        </p>
                    )}
                </div>
            </Modal>

            <ConfirmDialog
                open={!!revoking}
                onClose={() => setRevoking(null)}
                onConfirm={() => revoking && revoke.mutate(revoking.id)}
                busy={revoke.isPending}
                title="Revoke portal access"
                message={`${revoking?.name} will lose access to ${revoking?.student_name}'s records. If they have no other children linked, the login is deactivated too.`}
            />
        </div>
    );
}

function IssueDialog({
    open, onClose, onIssued,
}: {
    open: boolean;
    onClose: () => void;
    onIssued: (payload: { email: string; password: string | null; message: string }) => void;
}) {
    const qc = useQueryClient();
    const { showToast } = useToast();
    const [form, setForm] = useState({ student_id: 0, name: '', email: '', phone: '', relation: 'father' });

    const { data: students } = useQuery({
        queryKey: ['students', 'portal-picker'],
        queryFn: () => listStudents({ per_page: 200 }),
        enabled: open,
    });

    const create = useMutation({
        mutationFn: () => api.post(base, form).then((r) => r.data),
        onSuccess: (data) => {
            qc.invalidateQueries({ queryKey: ['portal-accounts'] });
            onIssued({ email: form.email, password: data.data.temporary_password, message: data.message });
            setForm({ student_id: 0, name: '', email: '', phone: '', relation: 'father' });
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    const ready = form.student_id > 0 && form.name.trim() !== '' && form.email.trim() !== '';

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="Issue a portal login"
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={create.isPending}>Cancel</Button>
                    <Button disabled={!ready || create.isPending} onClick={() => create.mutate()}>
                        {create.isPending ? <Loader2 size={15} className="animate-spin" /> : null}
                        Issue login
                    </Button>
                </>
            }
        >
            <div className="space-y-3.5">
                <Field label="Student">
                    <select
                        value={form.student_id}
                        onChange={(e) => setForm((f) => ({ ...f, student_id: Number(e.target.value) }))}
                        className={inputClass}
                    >
                        <option value={0}>Choose a student…</option>
                        {students?.data.map((s) => (
                            <option key={s.id} value={s.id}>{s.name} ({s.student_uid})</option>
                        ))}
                    </select>
                </Field>

                <Field label="Guardian name">
                    <input value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} className={inputClass} />
                </Field>

                <Field label="Email (their sign-in)">
                    <input
                        type="email"
                        value={form.email}
                        onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))}
                        className={inputClass}
                    />
                    <p className="mt-1 text-[12px] text-faint">
                        An email already used by another child links the same login rather than creating a second one.
                    </p>
                </Field>

                <div className="grid gap-3.5 sm:grid-cols-2">
                    <Field label="Mobile (optional)">
                        <input value={form.phone} onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))} className={inputClass} />
                    </Field>
                    <Field label="Relation">
                        <select
                            value={form.relation}
                            onChange={(e) => setForm((f) => ({ ...f, relation: e.target.value }))}
                            className={inputClass}
                        >
                            <option value="father">Father</option>
                            <option value="mother">Mother</option>
                            <option value="guardian">Guardian</option>
                            <option value="self">The student</option>
                        </select>
                    </Field>
                </div>
            </div>
        </Modal>
    );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <label className="mb-1.5 block text-[12.5px] font-medium text-muted">{label}</label>
            {children}
        </div>
    );
}
