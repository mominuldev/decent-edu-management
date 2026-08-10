import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { BookOpen, Plus, Loader2, Trash2, Users } from 'lucide-react';
import { Card, CardHeader, Badge, Button } from '@/components/ui';
import { Input, Select, Textarea, FormGrid, Field } from '@/components/form';
import { EmptyState, Table, Th, Td, Tr, TableSkeleton } from '@/components/data';
import { Modal, ConfirmDialog } from '@/components/Modal';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { myClasses } from '@/features/teacher/api';
import {
    listAssignments, createAssignment, deleteAssignment, getAssignment, recordSubmissions,
    type Assignment,
} from './api';

/**
 * Homework a teacher has set, and what has come back.
 *
 * The class/subject pickers are driven by `me/classes` — the teacher's own assignments — so the
 * form cannot offer a combination the server would refuse. Built on the shared primitives from W7,
 * which is why it is responsive without any per-field breakpoints here.
 */
export default function AssignmentsPage() {
    const toast = useToast();
    const qc = useQueryClient();
    const [creating, setCreating] = useState(false);
    const [openId, setOpenId] = useState<number | null>(null);
    const [deleting, setDeleting] = useState<Assignment | null>(null);

    const { data: assignments = [], isLoading } = useQuery({
        queryKey: ['assignments', 'mine'],
        queryFn: () => listAssignments({ mine: true }),
    });

    const remove = useMutation({
        mutationFn: (id: number) => deleteAssignment(id),
        onSuccess: () => {
            toast.success('Assignment deleted.');
            qc.invalidateQueries({ queryKey: ['assignments'] });
            setDeleting(null);
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-[26px] font-bold tracking-tight text-fg">Homework</h1>
                    <p className="mt-1 text-[14px] text-muted">Work you have set, and what has come back.</p>
                </div>
                <Button onClick={() => setCreating(true)}><Plus size={16} /> Set homework</Button>
            </div>

            <Card>
                <CardHeader title="My assignments" subtitle="Newest due date first" />
                {isLoading ? (
                    <TableSkeleton rows={4} cols={5} />
                ) : assignments.length === 0 ? (
                    <EmptyState
                        icon={<BookOpen size={24} />}
                        title="No homework set yet"
                        description="Work you set here appears in the guardian portal as soon as you publish it."
                        action={{ label: 'Set homework', onClick: () => setCreating(true) }}
                    />
                ) : (
                    <Table minWidth={720}>
                        <thead>
                            <tr className="border-y border-border">
                                <Th>Title</Th><Th>Class</Th><Th>Subject</Th><Th>Due</Th><Th>Handed in</Th><Th />
                            </tr>
                        </thead>
                        <tbody>
                            {assignments.map((a) => (
                                <Tr key={a.id}>
                                    <Td className="font-medium text-fg">
                                        <button onClick={() => setOpenId(a.id)} className="text-left hover:underline">
                                            {a.title}
                                        </button>
                                        {a.status === 'draft' && <Badge tone="neutral" className="ml-2">Draft</Badge>}
                                    </Td>
                                    <Td className="text-muted">{a.class}</Td>
                                    <Td className="text-muted">{a.subject}</Td>
                                    <Td className="text-muted">{a.due_at ? new Date(a.due_at).toLocaleDateString() : '—'}</Td>
                                    <Td className="tnum text-muted">{a.submitted_count ?? 0}</Td>
                                    <Td>
                                        <button
                                            onClick={() => setDeleting(a)}
                                            aria-label={`Delete ${a.title}`}
                                            className="rounded-lg p-1.5 text-faint hover:bg-surface-2 hover:text-rose-600"
                                        >
                                            <Trash2 size={16} />
                                        </button>
                                    </Td>
                                </Tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            {creating && <AssignmentForm onClose={() => setCreating(false)} />}
            {openId !== null && <SubmissionsDialog id={openId} onClose={() => setOpenId(null)} />}

            <ConfirmDialog
                open={!!deleting}
                onClose={() => setDeleting(null)}
                onConfirm={() => deleting && remove.mutate(deleting.id)}
                busy={remove.isPending}
                title="Delete assignment"
                message={`"${deleting?.title}" will disappear from the guardian portal. Continue?`}
            />
        </div>
    );
}

function AssignmentForm({ onClose }: { onClose: () => void }) {
    const toast = useToast();
    const qc = useQueryClient();
    const { data: classes = [] } = useQuery({ queryKey: ['me', 'classes'], queryFn: myClasses });

    const [classConfigId, setClassConfigId] = useState<number | ''>('');
    const [subjectId, setSubjectId] = useState<number | ''>('');
    const [title, setTitle] = useState('');
    const [description, setDescription] = useState('');
    const [dueAt, setDueAt] = useState('');
    const [publish, setPublish] = useState(true);
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    // Only the subjects the teacher teaches in the chosen class — so the form cannot offer a
    // combination the server's ownership check would refuse.
    const subjects = classes.find((c) => c.class_config_id === classConfigId)?.subjects ?? [];

    const save = useMutation({
        mutationFn: () => createAssignment({
            class_config_id: Number(classConfigId),
            subject_id: Number(subjectId),
            title,
            description: description || null,
            due_at: dueAt,
            status: publish ? 'published' : 'draft',
        }),
        onSuccess: () => {
            toast.success(publish ? 'Homework published.' : 'Draft saved.');
            qc.invalidateQueries({ queryKey: ['assignments'] });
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
            open
            onClose={onClose}
            title="Set homework"
            footer={<>
                <Button variant="outline" onClick={onClose} disabled={save.isPending}>Cancel</Button>
                <Button onClick={() => save.mutate()} disabled={save.isPending}>
                    {save.isPending && <Loader2 size={16} className="animate-spin" />}
                    {publish ? 'Publish' : 'Save draft'}
                </Button>
            </>}
        >
            <div className="space-y-4">
                <FormGrid>
                    <Select
                        label="Class" required
                        value={String(classConfigId)}
                        error={errors.class_config_id}
                        onChange={(e) => { setClassConfigId(Number(e.target.value) || ''); setSubjectId(''); }}
                    >
                        <option value="">Choose a class</option>
                        {classes.map((c) => <option key={c.class_config_id} value={c.class_config_id}>{c.class}</option>)}
                    </Select>
                    <Select
                        label="Subject" required
                        value={String(subjectId)}
                        error={errors.subject_id}
                        disabled={!classConfigId}
                        hint={!classConfigId ? 'Choose a class first.' : undefined}
                        onChange={(e) => setSubjectId(Number(e.target.value) || '')}
                    >
                        <option value="">Choose a subject</option>
                        {subjects.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </Select>
                </FormGrid>

                <Input
                    label="Title" required value={title} error={errors.title}
                    onChange={(e) => setTitle(e.target.value)}
                    placeholder="e.g. Algebra exercises 1–10"
                />
                <Textarea
                    label="Instructions" value={description} error={errors.description}
                    onChange={(e) => setDescription(e.target.value)}
                    hint="Shown to students and guardians in the portal."
                />
                <Input
                    label="Due" required type="datetime-local" value={dueAt} error={errors.due_at}
                    onChange={(e) => setDueAt(e.target.value)}
                />

                <Field label="Visibility">
                    <Select
                        value={publish ? 'published' : 'draft'}
                        onChange={(e) => setPublish(e.target.value === 'published')}
                    >
                        <option value="published">Publish now — families see it immediately</option>
                        <option value="draft">Save as draft — nobody sees it yet</option>
                    </Select>
                </Field>
            </div>
        </Modal>
    );
}

function SubmissionsDialog({ id, onClose }: { id: number; onClose: () => void }) {
    const toast = useToast();
    const qc = useQueryClient();
    const { data, isLoading } = useQuery({ queryKey: ['assignment', id], queryFn: () => getAssignment(id) });
    const [rows, setRows] = useState<Record<number, { status: string; marks: string }>>({});

    const value = (studentId: number, status: string, marks: string | null) =>
        rows[studentId] ?? { status, marks: marks ?? '' };

    const save = useMutation({
        mutationFn: () => recordSubmissions(
            id,
            Object.entries(rows).map(([studentId, r]) => ({
                student_id: Number(studentId),
                status: r.status,
                marks: r.marks === '' ? null : Number(r.marks),
            })),
        ),
        onSuccess: () => {
            toast.success('Submissions recorded.');
            qc.invalidateQueries({ queryKey: ['assignment', id] });
            qc.invalidateQueries({ queryKey: ['assignments'] });
            onClose();
        },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Modal
            open onClose={onClose} title={data?.title ?? 'Submissions'}
            footer={<>
                <Button variant="outline" onClick={onClose}>Close</Button>
                <Button onClick={() => save.mutate()} disabled={save.isPending || Object.keys(rows).length === 0}>
                    {save.isPending && <Loader2 size={16} className="animate-spin" />} Save
                </Button>
            </>}
        >
            {isLoading ? (
                <TableSkeleton rows={5} cols={3} />
            ) : (data?.submissions.length ?? 0) === 0 ? (
                <EmptyState icon={<Users size={22} />} title="Nobody is enrolled in this class yet" />
            ) : (
                <Table minWidth={420}>
                    <thead>
                        <tr className="border-y border-border"><Th>Student</Th><Th>Status</Th><Th>Marks</Th></tr>
                    </thead>
                    <tbody>
                        {data!.submissions.map((s) => {
                            const v = value(s.student_id, s.status, s.marks);
                            return (
                                <Tr key={s.id}>
                                    <Td className="font-medium text-fg">{s.student}</Td>
                                    <Td>
                                        <Select
                                            aria-label={`Status for ${s.student}`}
                                            value={v.status}
                                            onChange={(e) => setRows((r) => ({ ...r, [s.student_id]: { ...v, status: e.target.value } }))}
                                        >
                                            <option value="pending">Not handed in</option>
                                            <option value="submitted">Handed in</option>
                                            <option value="marked">Marked</option>
                                        </Select>
                                    </Td>
                                    <Td>
                                        <Input
                                            aria-label={`Marks for ${s.student}`}
                                            type="number" min={0} value={v.marks}
                                            onChange={(e) => setRows((r) => ({ ...r, [s.student_id]: { ...v, marks: e.target.value } }))}
                                        />
                                    </Td>
                                </Tr>
                            );
                        })}
                    </tbody>
                </Table>
            )}
        </Modal>
    );
}
