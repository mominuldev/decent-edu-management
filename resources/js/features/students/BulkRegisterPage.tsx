import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Loader2, Upload, X, Check, AlertCircle, ArrowLeft } from 'lucide-react';
import { Button, Card } from '@/components/ui';
import { toApiError } from '@/lib/api';
import { useToast } from '@/components/Toast';
import { bulkRegister, type BulkRegisterRequest } from './api';
import { getImportBatch, importErrorsUrl, isFinished, progressPercent } from '@/features/imports/api';
import { listSetup, listClassConfigs } from '@/features/academic/api';
import { GENDER_OPTIONS } from './types';

export default function BulkRegisterPage() {
  const navigate = useNavigate();
  const toast = useToast();

  // Fetch setup data
  const { data: academicYears = [] } = useQuery({
    queryKey: ['setup', 'academic-years'],
    queryFn: () => listSetup('academic-years'),
  });

  const { data: classConfigs = [] } = useQuery({
    queryKey: ['class-configs'],
    queryFn: () => listClassConfigs(),
  });

  const [academicYearId, setAcademicYearId] = useState<number>(0);
  const [classConfigId, setClassConfigId] = useState<number>(0);
  const [students, setStudents] = useState<Array<{
    student_uid: string;
    name: string;
    sex: 'male' | 'female' | 'other';
    fathers_name: string;
    mothers_name: string;
    roll: string;
    mobile?: string;
  }>>([
    {
      student_uid: '',
      name: '',
      sex: 'male',
      fathers_name: '',
      mothers_name: '',
      roll: '',
      mobile: '',
    },
  ]);

  // The import runs on the queue, so the page holds a batch id and polls it rather than waiting
  // on one long request. On a `sync` queue the very first response is already `completed`.
  const [batchId, setBatchId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const { data: batch } = useQuery({
    queryKey: ['import-batch', batchId],
    queryFn: () => getImportBatch(batchId!),
    enabled: batchId !== null,
    // Stop asking once it is done; while it runs, a second is frequent enough for a progress bar
    // and cheap enough not to matter.
    refetchInterval: (query) => (isFinished(query.state.data) ? false : 1000),
  });

  const result = isFinished(batch) ? batch : null;

  useEffect(() => {
    if (!result) return;

    if (result.status === 'failed') {
      toast.error(result.error_message || 'The import failed.');
    } else if (result.summary.failed_count === 0) {
      toast.success(`Successfully registered ${result.summary.created_count} students`);
    } else {
      toast.warning(`Registered ${result.summary.created_count} students (${result.summary.failed_count} failed)`);
    }
  }, [result, toast]);

  const bulkMutation = useMutation({
    mutationFn: (payload: BulkRegisterRequest) => bulkRegister(payload),
    onSuccess: (created) => setBatchId(created.id),
    onError: (e) => {
      const err = toApiError(e);
      setError(err.message);
      toast.error(err.message || 'Bulk registration failed');
    },
  });

  const handleSubmit = () => {
    setError(null);
    setBatchId(null);

    if (!academicYearId || !classConfigId) {
      setError('Please select academic year and class');
      return;
    }

    const validStudents = students.filter(
      (s) => s.student_uid && s.name && s.fathers_name && s.mothers_name && s.roll
    );

    if (validStudents.length === 0) {
      setError('Please add at least one student with required fields');
      return;
    }

    bulkMutation.mutate({
      academic_year_id: academicYearId,
      class_config_id: classConfigId,
      students: validStudents,
    });
  };

  const addStudentRow = () => {
    setStudents([
      ...students,
      {
        student_uid: '',
        name: '',
        sex: 'male',
        fathers_name: '',
        mothers_name: '',
        roll: '',
        mobile: '',
      },
    ]);
  };

  const removeStudentRow = (index: number) => {
    setStudents(students.filter((_, i) => i !== index));
  };

  const updateStudent = (
    index: number,
    field: keyof typeof students[0],
    value: string | 'male' | 'female' | 'other'
  ) => {
    const updated = [...students];
    updated[index] = { ...updated[index], [field]: value };
    setStudents(updated);
  };

  const handleDone = () => {
    navigate('/students');
  };

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div className="flex items-center gap-3">
          <Button variant="outline" onClick={() => navigate('/students')}>
            <ArrowLeft size={16} />
            Back
          </Button>
          <div>
            <h1 className="text-[22px] font-bold tracking-tight text-fg">Bulk Register Students</h1>
            <p className="mt-0.5 text-[13.5px] text-muted">
              Register multiple students at once into a class
            </p>
          </div>
        </div>
        {!result && (
          <div className="flex gap-2">
            <Button variant="outline" onClick={() => navigate('/students')}>
              Cancel
            </Button>
            <Button
              onClick={handleSubmit}
              disabled={bulkMutation.isPending || students.length === 0}
            >
              {bulkMutation.isPending && <Loader2 size={16} className="animate-spin" />}
              Register Students
            </Button>
          </div>
        )}
      </div>

      {batchId !== null && !result ? (
        <Card className="p-6">
          <div className="flex items-center gap-3">
            <Loader2 size={18} className="animate-spin text-brand-600" />
            <div className="text-[14px] font-semibold text-fg">Registering students…</div>
          </div>
          <p className="mt-1 text-[13px] text-muted">
            {batch ? `${batch.processed_rows} of ${batch.total_rows} rows processed.` : 'Queued.'} You can leave
            this page open — the import runs on the server.
          </p>
          <div className="mt-4 h-2 overflow-hidden rounded-full bg-surface-2">
            <div
              className="h-full rounded-full bg-brand-600 transition-[width] duration-500"
              style={{ width: `${progressPercent(batch)}%` }}
            />
          </div>
        </Card>
      ) : result ? (
        <div className="space-y-4">
          <div className="flex items-center gap-3 rounded-xl bg-green-50 p-4">
            <Check className="h-5 w-5 text-green-600" />
            <div className="text-sm">
              <span className="font-semibold text-green-900">
                {result.summary.created_count}
              </span>{' '}
              students registered successfully
              {result.summary.failed_count > 0 && (
                <span className="text-green-700">
                  , {result.summary.failed_count} failed
                </span>
              )}
            </div>
          </div>

          {result.failed.length > 0 && (
            <div className="rounded-xl border border-amber-200 bg-amber-50 p-4">
              <div className="mb-2 flex items-center justify-between gap-3">
                <h4 className="text-sm font-semibold text-amber-900">
                  {result.summary.failed_count} row{result.summary.failed_count === 1 ? '' : 's'} rejected
                </h4>
                {/* A plain link, not fetch(): the endpoint streams a file and the session cookie
                    rides along, so the browser can save it without buffering it in JS. */}
                <a
                  href={importErrorsUrl(result.id)}
                  className="text-[13px] font-semibold text-amber-900 underline"
                >
                  Download as CSV
                </a>
              </div>
              <div className="space-y-2">
                {result.failed.slice(0, 20).map((failure, index) => (
                  <div key={index} className="flex items-start gap-2 text-sm">
                    <AlertCircle className="h-4 w-4 text-amber-600 mt-0.5" />
                    <div>
                      <span className="font-medium text-amber-900">{failure.student_uid ?? `Row ${failure.line ?? ''}`}</span>
                      <span className="text-amber-700">: {failure.errors.join('; ')}</span>
                    </div>
                  </div>
                ))}
              </div>
              {result.failed.length > 20 && (
                <p className="mt-2 text-[12px] text-amber-700">
                  Showing the first 20 — download the CSV for all {result.failed.length}.
                </p>
              )}
            </div>
          )}

          <div className="flex justify-end">
            <Button onClick={handleDone}>Done</Button>
          </div>
        </div>
      ) : (
        <div className="space-y-6">
          {error && (
            <div className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-[13px] text-rose-700">
              {error}
            </div>
          )}

          {/* Target Class Selection */}
          <Card className="p-6">
            <h3 className="text-sm font-semibold text-fg mb-4">Target Class</h3>
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-[13px] font-medium text-fg">
                  Academic Year <span className="text-rose-500">*</span>
                </label>
                <select
                  value={academicYearId}
                  onChange={(e) => setAcademicYearId(Number(e.target.value))}
                  className="w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                >
                  <option value="">Select academic year</option>
                  {academicYears.map((year) => (
                    <option key={year.id} value={year.id}>
                      {year.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="mb-1.5 block text-[13px] font-medium text-fg">
                  Class <span className="text-rose-500">*</span>
                </label>
                <select
                  value={classConfigId}
                  onChange={(e) => setClassConfigId(Number(e.target.value))}
                  className="w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                >
                  <option value="">Select class</option>
                  {classConfigs.map((config) => (
                    <option key={config.id} value={config.id}>
                      {config.label}
                    </option>
                  ))}
                </select>
              </div>
            </div>
          </Card>

          {/* Students Table */}
          <Card className="p-6">
            <div className="mb-3 flex items-center justify-between">
              <h3 className="text-sm font-semibold text-fg">Students Data</h3>
              <Button size="sm" onClick={addStudentRow}>
                <Upload size={14} />
                Add Row
              </Button>
            </div>

            <div className="overflow-x-auto rounded-xl border border-border">
              <table className="w-full text-left text-[13px]">
                <thead className="bg-surface-2">
                  <tr className="text-[11px] uppercase tracking-wide text-faint">
                    <th className="px-1 py-2 font-semibold">UID *</th>
                    <th className="px-1 py-2 font-semibold">Name *</th>
                    <th className="px-1 py-2 font-semibold">Gender *</th>
                    <th className="px-1 py-2 font-semibold">Father *</th>
                    <th className="px-1 py-2 font-semibold">Mother *</th>
                    <th className="px-1 py-2 font-semibold">Roll *</th>
                    <th className="px-1 py-2 font-semibold">Mobile</th>
                    <th className="px-1 py-2 font-semibold"></th>
                  </tr>
                </thead>
                <tbody>
                  {students.map((student, index) => (
                    <tr key={index} className="border-t border-border">
                      <td className="px-1 py-2">
                        <input
                          type="text"
                          value={student.student_uid}
                          onChange={(e) => updateStudent(index, 'student_uid', e.target.value)}
                          placeholder="UID"
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="text"
                          value={student.name}
                          onChange={(e) => updateStudent(index, 'name', e.target.value)}
                          placeholder="Name"
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <select
                          value={student.sex}
                          onChange={(e) => updateStudent(index, 'sex', e.target.value as any)}
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        >
                          {GENDER_OPTIONS.map((opt) => (
                            <option key={opt.value} value={opt.value}>
                              {opt.label}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="text"
                          value={student.fathers_name}
                          onChange={(e) => updateStudent(index, 'fathers_name', e.target.value)}
                          placeholder="Father"
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="text"
                          value={student.mothers_name}
                          onChange={(e) => updateStudent(index, 'mothers_name', e.target.value)}
                          placeholder="Mother"
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="text"
                          value={student.roll}
                          onChange={(e) => updateStudent(index, 'roll', e.target.value)}
                          placeholder="Roll"
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="text"
                          value={student.mobile}
                          onChange={(e) => updateStudent(index, 'mobile', e.target.value)}
                          placeholder="Mobile"
                          className="w-full rounded-lg border border-border bg-surface px-2 py-1.5 text-[13px] text-fg outline-none focus:border-brand-500"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => removeStudentRow(index)}
                        >
                          <X size={14} />
                        </Button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {students.length === 0 && (
              <div className="mt-4 text-center text-sm text-muted">
                No students added. Click "Add Row" to start.
              </div>
            )}
          </Card>

          <div className="rounded-lg bg-surface-2 p-3 text-xs text-muted">
            <strong className="text-fg">Tip:</strong> You can also prepare your data in a spreadsheet
            and paste it here. Make sure each student has at least: UID, Name, Gender, Father's Name,
            Mother's Name, and Roll Number.
          </div>

          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => navigate('/students')}>
              Cancel
            </Button>
            <Button
              onClick={handleSubmit}
              disabled={bulkMutation.isPending || students.length === 0}
            >
              {bulkMutation.isPending && <Loader2 size={16} className="animate-spin" />}
              Register Students
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
