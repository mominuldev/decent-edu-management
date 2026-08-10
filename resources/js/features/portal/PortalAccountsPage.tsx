import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { KeyRound, Loader2, Plus, Search, ShieldOff, Users } from 'lucide-react';
import { api, toApiError } from '@/lib/api';
import { Badge, Button, Card } from '@/components/ui';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { listStudents } from '@/features/students/api';
import { cn } from '@/lib/cn';

type PortalUserType = 'student' | 'guardian';

interface PortalAccount {
    id: number;
    student_id: number;
    student_name: string | null;
    student_uid: string | null;
    portal_user_id: number;
    type: PortalUserType | null;
    name: string | null;
    /** What they actually type to sign in. Not an email — most of them have none. */
    username: string | null;
    email: string | null;
    phone: string | null;
    relation: string;
    status: boolean;
    last_login_at: string | null;
    created_at: string;
}

interface IssuedCredentials {
    username: string | null;
    password: string | null;
    message: string;
}

const base = '/api/v1/portal-accounts';

const filters: Array<{ value: '' | PortalUserType; label: string }> = [
    { value: '', label: 'Everyone' },
    { value: 'guardian', label: 'Guardians' },
    { value: 'student', label: 'Students' },
];

async function listAccounts(q: string, type: string): Promise<PortalAccount[]> {
    const { data } = await api.get(base, {
        params: { ...(q ? { q } : {}), ...(type ? { type } : {}) },
    });
    return data.data as PortalAccount[];
}

const inputClass =
    'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

/**
 * Issuing student and guardian logins — rows in `portal_users`, not staff accounts.
 *
 * The temporary password is shown once, in a panel the admin has to dismiss; there is no way to
 * read it back, which is what makes "it will not be shown again" true rather than a formality.
 * The username is shown alongside it because it is the half of the credential the family will
 * still need tomorrow.
 */
export default function PortalAccountsPage() {
    const qc = useQueryClient();
    const { showToast } = useToast();

    const [search, setSearch] = useState('');
    const [type, setType] = useState<'' | PortalUserType>('');
    const [creating, setCreating] = useState(false);
    const [revoking, setRevoking] = useState<PortalAccount | null>(null);
    const [issued, setIssued] = useState<IssuedCredentials | null>(null);

    const { data: accounts = [], isLoading } = useQuery({
        queryKey: ['portal-accounts', search, type],
        queryFn: () => listAccounts(search, type),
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
            setIssued({
                username: account.username,
                password: data.data.temporary_password,
                message: data.message,
            });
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
                            Student and guardian access to results, attendance and fees for one child
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-1 rounded-xl border border-border-strong bg-surface p-1">
                            {filters.map((f) => (
                                <button
                                    key={f.value}
                                    onClick={() => setType(f.value)}
                                    className={cn(
                                        'rounded-lg px-2.5 py-1.5 text-[12.5px] font-medium transition-colors',
                                        type === f.value ? 'bg-brand-600 text-white' : 'text-muted hover:text-fg',
                                    )}
                                >
                                    {f.label}
                                </button>
                            ))}
                        </div>
                        <div className="flex items-center gap-2 rounded-xl border border-border-strong bg-surface px-3 py-2">
                            <Search size={15} className="text-faint" />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search name, username or student"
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
                            <p className="text-[13px] text-muted">Issue one and hand over the username and temporary password.</p>
                        </div>
                    ) : (
                        <table className="w-full min-w-[860px] text-left text-[13.5px]">
                            <thead>
                                <tr className="border-b border-border text-[11px] uppercase tracking-wide text-faint">
                                    <th className="px-5 py-2.5 font-semibold">Login</th>
                                    <th className="px-5 py-2.5 font-semibold">Student</th>
                                    <th className="px-5 py-2.5 font-semibold">Relation</th>
                                    <th className="px-5 py-2.5 font-semibold">Status</th>
                                    <th className="px-5 py-2.5 font-semibold">Last sign-in</th>
                                    <th className="px-5 py-2.5" />
                                </tr>
                            </thead>
                            <tbody>
                                {accounts.map((a) => (
                                    <tr key={a.id} className="border-b border-border last:border-0">
                                        <td className="px-5 py-3">
                                            <div className="flex items-center gap-2">
                                                <span className="font-medium text-fg">{a.name}</span>
                                                {a.type && (
                                                    <Badge tone={a.type === 'student' ? 'sky' : 'neutral'} size="sm">
                                                        {a.type === 'student' ? 'Student' : 'Guardian'}
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="font-mono text-[11.5px] text-faint">{a.username}</div>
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
                                        <td className="px-5 py-3 text-muted">
                                            {a.last_login_at ? new Date(a.last_login_at).toLocaleDateString() : 'Never'}
                                        </td>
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
                            <span className="text-muted">Username</span>
                            <span className="font-mono font-medium text-fg">{issued?.username}</span>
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
                            This is the only time the password is shown. They will be asked to change it at first sign-in.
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

const emptyForm = { student_id: 0, name: '', username: '', email: '', phone: '', relation: 'father' };

function IssueDialog({
    open, onClose, onIssued,
}: {
    open: boolean;
    onClose: () => void;
    onIssued: (payload: IssuedCredentials) => void;
}) {
    const qc = useQueryClient();
    const { showToast } = useToast();
    const [form, setForm] = useState(emptyForm);

    const { data: students } = useQuery({
        queryKey: ['students', 'portal-picker'],
        queryFn: () => listStudents({ per_page: 200 }),
        enabled: open,
    });

    const isStudentLogin = form.relation === 'self';
    const chosen = students?.data.find((s) => s.id === form.student_id);

    const create = useMutation({
        mutationFn: () => api.post(base, {
            ...form,
            username: form.username.trim() || null,
            email: form.email.trim() || null,
            phone: form.phone.trim() || null,
        }).then((r) => r.data),
        onSuccess: (data) => {
            qc.invalidateQueries({ queryKey: ['portal-accounts'] });
            onIssued({
                username: data.data.username,
                password: data.data.temporary_password,
                message: data.message,
            });
            setForm(emptyForm);
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    // Neither email nor username is required: leave both blank and the server derives a username
    // from the student's UID or the guardian's phone number.
    const ready = form.student_id > 0 && form.name.trim() !== '';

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

                <div className="grid gap-3.5 sm:grid-cols-2">
                    <Field label="Relation">
                        <select
                            value={form.relation}
                            onChange={(e) => setForm((f) => ({ ...f, relation: e.target.value }))}
                            className={inputClass}
                        >
                            <option value="father">Father</option>
                            <option value="mother">Mother</option>
                            <option value="guardian">Guardian</option>
                            <option value="self">The student themselves</option>
                        </select>
                    </Field>
                    <Field label={isStudentLogin ? 'Student name' : 'Guardian name'}>
                        <input value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} className={inputClass} />
                    </Field>
                </div>

                <Field label="Username (optional)">
                    <input
                        value={form.username}
                        onChange={(e) => setForm((f) => ({ ...f, username: e.target.value }))}
                        className={inputClass}
                        placeholder={isStudentLogin ? (chosen?.student_uid ?? 'the student UID') : 'their mobile number'}
                    />
                    <p className="mt-1 text-[12px] text-faint">
                        {isStudentLogin
                            ? 'Left blank, the student signs in with their UID.'
                            : 'Left blank, the guardian signs in with their mobile number.'}
                    </p>
                </Field>

                <div className="grid gap-3.5 sm:grid-cols-2">
                    <Field label="Mobile (optional)">
                        <input value={form.phone} onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))} className={inputClass} />
                    </Field>
                    <Field label="Email (optional)">
                        <input
                            type="email"
                            value={form.email}
                            onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))}
                            className={inputClass}
                        />
                    </Field>
                </div>

                <p className="text-[12px] text-faint">
                    A username or email already in use links this child to that existing login rather than
                    creating a second one — which is how a guardian with three children signs in once.
                </p>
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
