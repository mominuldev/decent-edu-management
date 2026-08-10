import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Loader2, Save } from 'lucide-react';
import { Card, Button } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { Checkbox, FormGrid, Input, Select } from '@/components/form';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import {
    createPerson, getPerson, listDesignations, listHrSections, updatePerson,
    type CreateEmployeeRequest, type EmployeeType,
} from './api';
import { EMPLOYMENT_TYPE_OPTIONS, EMPLOYEE_STATUS_OPTIONS, GENDER_OPTIONS } from './types';

type FormState = Record<string, unknown>;

const blank: FormState = {
    employee_uid: '', name: '', name_bn: '', designation_id: '', hr_section_id: '',
    sex: 'male', religion: '', blood_group: '', dob: '', mobile: '', email: '', nid: '',
    present_address: '', permanent_address: '', joining_date: '', leaving_date: '',
    employment_type: 'permanent', status: 'active', monthly_salary: '',
    education: '', is_department_head: false,
    // Issuing a login is opt-in per person and never returns a password — the server sends an
    // invitation and the employee sets their own.
    create_login: false, login_email: '', login_role: 'Teacher',
};

/** Strip empty strings so optional fields arrive as absent rather than as ''. */
function toPayload(form: FormState, type: EmployeeType, isEdit: boolean): Partial<CreateEmployeeRequest> {
    const out: Record<string, unknown> = {};

    for (const [k, v] of Object.entries(form)) {
        if (v === '' || v === null) continue;
        if (!isEdit && (k === 'status' || k === 'leaving_date')) continue;
        if (type === 'staff' && (k === 'education' || k === 'is_department_head')) continue;
        // Only send the login fields when one is actually being asked for.
        if ((k === 'login_email' || k === 'login_role') && !form.create_login) continue;
        out[k] = k === 'designation_id' || k === 'hr_section_id' ? Number(v) : v;
    }

    return out as Partial<CreateEmployeeRequest>;
}

export function PersonFormPage({ type }: { type: EmployeeType }) {
    const { id } = useParams<{ id: string }>();
    const isEdit = !!id;

    const navigate = useNavigate();
    const toast = useToast();
    const qc = useQueryClient();

    const noun = type === 'teacher' ? 'teacher' : 'staff member';
    const listRoute = type === 'teacher' ? '/hr/teachers' : '/hr/staff';

    const [form, setForm] = useState<FormState>(blank);
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const { data: designations = [] } = useQuery({ queryKey: ['hr-designations'], queryFn: listDesignations });
    const { data: sections = [] } = useQuery({ queryKey: ['hr-sections'], queryFn: listHrSections });

    const { data: existing, isLoading } = useQuery({
        queryKey: ['hr-person', type, id],
        queryFn: () => getPerson(type, Number(id)),
        enabled: isEdit,
    });

    useEffect(() => {
        if (!existing) return;
        setForm({
            ...blank,
            ...Object.fromEntries(
                Object.keys(blank).map((k) => {
                    const v = (existing as unknown as Record<string, unknown>)[k];
                    return [k, v ?? blank[k]];
                }),
            ),
            designation_id: existing.designation?.id ?? '',
            hr_section_id: existing.hr_section?.id ?? '',
            // The API sends ISO timestamps; date inputs want YYYY-MM-DD.
            dob: existing.dob?.slice(0, 10) ?? '',
            joining_date: existing.joining_date?.slice(0, 10) ?? '',
            leaving_date: existing.leaving_date?.slice(0, 10) ?? '',
        });
    }, [existing]);

    const save = useMutation({
        mutationFn: () => {
            const payload = toPayload(form, type, isEdit);
            return isEdit
                ? updatePerson(type, Number(id), payload)
                : createPerson(type, payload as CreateEmployeeRequest);
        },
        onSuccess: () => {
            qc.invalidateQueries({ queryKey: ['hr-people', type] });
            toast.success(isEdit ? 'Changes saved' : `${noun[0].toUpperCase()}${noun.slice(1)} added`);
            navigate(listRoute);
        },
        onError: (e) => {
            const a = toApiError(e);
            setErrors(a.errors ?? {});
            toast.error(a.message || 'Could not save');
        },
    });

    // Only matters on edit; a new person cannot already have one.
    const hasLogin = !!existing?.has_login;

    const set = (k: string, v: unknown) => setForm((f) => ({ ...f, [k]: v }));

    const inputCls = (field: string) => cn(
        'w-full rounded-xl border bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none placeholder:text-faint focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25',
        errors[field] ? 'border-rose-400' : 'border-border-strong',
    );

    const Field = ({ name, label, children }: { name: string; label: string; children: React.ReactNode }) => (
        <div>
            <label className="mb-1.5 block text-[13px] font-medium text-fg">{label}</label>
            {children}
            {errors[name] && <p className="mt-1.5 text-[12px] text-rose-500">{errors[name][0]}</p>}
        </div>
    );

    const text = (name: string, label: string, opts: { type?: string; placeholder?: string } = {}) => (
        <Field name={name} label={label}>
            <input
                type={opts.type ?? 'text'}
                value={String(form[name] ?? '')}
                onChange={(e) => set(name, e.target.value)}
                placeholder={opts.placeholder}
                className={inputCls(name)}
            />
        </Field>
    );

    const select = (name: string, label: string, options: readonly { value: string; label: string }[], placeholder?: string) => (
        <Field name={name} label={label}>
            <select value={String(form[name] ?? '')} onChange={(e) => set(name, e.target.value)} className={inputCls(name)}>
                {placeholder && <option value="">{placeholder}</option>}
                {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
        </Field>
    );

    if (isEdit && isLoading) {
        return (
            <div className="flex items-center justify-center gap-2 py-24 text-muted">
                <Loader2 size={18} className="animate-spin" /> Loading…
            </div>
        );
    }

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <button
                        onClick={() => navigate(listRoute)}
                        className="mb-2 inline-flex items-center gap-1.5 text-[13px] font-medium text-muted hover:text-fg"
                    >
                        <ArrowLeft size={15} /> Back to {type === 'teacher' ? 'teachers' : 'staff'}
                    </button>
                    <h1 className="text-[26px] font-bold tracking-tight text-fg">
                        {isEdit ? `Edit ${noun}` : `Add ${noun}`}
                    </h1>
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" onClick={() => navigate(listRoute)} disabled={save.isPending}>Cancel</Button>
                    <Button onClick={() => { setErrors({}); save.mutate(); }} disabled={save.isPending}>
                        {save.isPending ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
                        {isEdit ? 'Save changes' : `Add ${noun}`}
                    </Button>
                </div>
            </div>

            <Card className="p-5">
                <h2 className="mb-4 text-[11px] font-semibold uppercase tracking-wide text-faint">Identity</h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {text('employee_uid', 'Employee ID *', { placeholder: type === 'teacher' ? 'T-001' : 'S-001' })}
                    {text('name', 'Full name *')}
                    {text('name_bn', 'Name (বাংলা)')}
                    {select('sex', 'Gender *', GENDER_OPTIONS)}
                    {text('dob', 'Date of birth', { type: 'date' })}
                    {text('blood_group', 'Blood group', { placeholder: 'e.g. O+' })}
                    {text('religion', 'Religion')}
                    {text('nid', 'National ID')}
                </div>
            </Card>

            <Card className="p-5">
                <h2 className="mb-4 text-[11px] font-semibold uppercase tracking-wide text-faint">Contact</h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {text('mobile', 'Mobile', { placeholder: '01XXXXXXXXX' })}
                    {text('email', 'Email', { type: 'email' })}
                    {text('present_address', 'Present address')}
                    {text('permanent_address', 'Permanent address')}
                </div>
            </Card>

            <Card className="p-5">
                <h2 className="mb-4 text-[11px] font-semibold uppercase tracking-wide text-faint">Employment</h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field name="designation_id" label="Designation *">
                        <select
                            value={String(form.designation_id ?? '')}
                            onChange={(e) => set('designation_id', e.target.value)}
                            className={inputCls('designation_id')}
                        >
                            <option value="">Select designation</option>
                            {designations.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                        </select>
                    </Field>

                    <Field name="hr_section_id" label="Department">
                        <select
                            value={String(form.hr_section_id ?? '')}
                            onChange={(e) => set('hr_section_id', e.target.value)}
                            className={inputCls('hr_section_id')}
                        >
                            <option value="">No department</option>
                            {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                    </Field>

                    {text('joining_date', 'Joining date *', { type: 'date' })}
                    {select('employment_type', 'Employment type', EMPLOYMENT_TYPE_OPTIONS)}
                    {text('monthly_salary', 'Monthly salary', { type: 'number', placeholder: '25000' })}

                    {isEdit && select('status', 'Status', EMPLOYEE_STATUS_OPTIONS)}
                    {isEdit && text('leaving_date', 'Leaving date', { type: 'date' })}

                    {type === 'teacher' && text('education', 'Highest education', { placeholder: 'e.g. M.Sc in Physics' })}
                </div>

                {type === 'teacher' && (
                    <label className="mt-4 flex cursor-pointer select-none items-center gap-2.5 text-[13.5px] text-fg">
                        <input
                            type="checkbox"
                            checked={!!form.is_department_head}
                            onChange={(e) => set('is_department_head', e.target.checked)}
                            className="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-500"
                        />
                        Head of department
                    </label>
                )}
            </Card>

            <LoginCard form={form} set={set} isEdit={isEdit} hasLogin={hasLogin} />

            {type === 'teacher' && isEdit && (
                <Card className="px-5 py-4">
                    <p className="text-[13px] text-muted">
                        Subject and class assignments are managed from the teacher’s row in Academic → Class Config.
                    </p>
                </Card>
            )}
        </div>
    );
}

/**
 * Opt-in login issuance for this employee.
 *
 * Deliberately not a password field. The server creates the account and emails an invitation, so
 * nothing reusable is ever returned in a response body, written to a log, or read aloud across an
 * office. Hidden once the person already has a login — issuing a second is meaningless, and the
 * server ignores the request anyway.
 */
function LoginCard({
    form, set, isEdit, hasLogin,
}: {
    form: FormState;
    set: (k: string, v: unknown) => void;
    isEdit: boolean;
    hasLogin: boolean;
}) {
    if (isEdit && hasLogin) {
        return (
            <Card className="px-5 py-4">
                <p className="text-[13px] text-muted">
                    This person already has a login. Manage it from{' '}
                    <span className="font-medium text-fg">Users &amp; Roles</span>.
                </p>
            </Card>
        );
    }

    const wants = !!form.create_login;

    return (
        <Card className="p-5">
            <h3 className="text-[15px] font-semibold text-fg">Login</h3>
            <Checkbox
                className="mt-3"
                checked={wants}
                onChange={(e) => set('create_login', e.target.checked)}
                label="Give this person a login"
                hint={<>They receive an invitation by email and set their own password. Once signed in they see their
                    own timetable, classes and outstanding registers under <strong>My Work</strong>.</>}
            />

            {wants && (
                <FormGrid className="mt-4">
                    <Input
                        label="Login email"
                        required
                        type="email"
                        value={String(form.login_email ?? '')}
                        onChange={(e) => set('login_email', e.target.value)}
                        placeholder="teacher@school.edu.bd"
                    />
                    <Select
                        label="Role"
                        required
                        value={String(form.login_role ?? 'Teacher')}
                        onChange={(e) => set('login_role', e.target.value)}
                    >
                        <option value="Teacher">Teacher</option>
                        <option value="Accountant">Accountant</option>
                        <option value="Exam Controller">Exam Controller</option>
                        <option value="Admin">Admin</option>
                    </Select>
                </FormGrid>
            )}
        </Card>
    );
}
