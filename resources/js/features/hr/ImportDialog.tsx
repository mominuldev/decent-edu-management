import { useRef, useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Download, FileSpreadsheet, Loader2, Upload } from 'lucide-react';
import { Button } from '@/components/ui';
import { Modal } from '@/components/Modal';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { importPeople, importSampleUrl, type EmployeeType, type ImportResult } from './api';

/**
 * Bulk import from a spreadsheet. Rows are independent server-side, so the result is a
 * report rather than a pass/fail: whatever landed is kept, and every rejected row comes
 * back with its line number so the file can be corrected and re-sent.
 */
export function ImportDialog({
    type, onClose, onImported,
}: {
    type: EmployeeType;
    onClose: () => void;
    onImported: () => void;
}) {
    const label = type === 'teacher' ? 'teachers' : 'staff';
    const inputRef = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<File | null>(null);
    const [dragging, setDragging] = useState(false);
    const [result, setResult] = useState<ImportResult | null>(null);
    const [error, setError] = useState<string | null>(null);

    const run = useMutation({
        mutationFn: () => importPeople(type, file!),
        onSuccess: (r) => {
            setResult(r);
            setError(null);
            if (r.summary.created_count > 0) onImported();
        },
        onError: (e) => { setError(toApiError(e).message); setResult(null); },
    });

    const pick = (f: File | null) => { setFile(f); setResult(null); setError(null); };

    return (
        <Modal
            open
            onClose={onClose}
            title={`Import ${label}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={run.isPending}>
                        {result ? 'Done' : 'Cancel'}
                    </Button>
                    <Button onClick={() => run.mutate()} disabled={!file || run.isPending}>
                        {run.isPending ? <Loader2 size={16} className="animate-spin" /> : <Upload size={16} />}
                        Import
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <p className="text-[13.5px] text-muted">
                    Upload a CSV or Excel file. Designation and department are matched by name, so use the
                    same spelling as your setup lists. Maximum 500 rows and 5 MB per file.
                </p>

                <a
                    href={importSampleUrl(type)}
                    className="inline-flex items-center gap-1.5 text-[13px] font-medium text-brand-600 hover:underline dark:text-brand-300"
                >
                    <Download size={15} /> Download sample file
                </a>

                <div
                    onDragOver={(e) => { e.preventDefault(); setDragging(true); }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={(e) => { e.preventDefault(); setDragging(false); pick(e.dataTransfer.files?.[0] ?? null); }}
                    onClick={() => inputRef.current?.click()}
                    className={cn(
                        'flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed px-4 py-8 text-center transition-colors',
                        dragging ? 'border-brand-500 bg-brand-50/50 dark:bg-brand-500/5' : 'border-border-strong hover:border-brand-400',
                    )}
                >
                    <FileSpreadsheet size={22} className="text-faint" />
                    <p className="text-[13.5px] font-medium text-fg">
                        {file ? file.name : 'Drop a file here, or click to browse'}
                    </p>
                    <p className="text-[12px] text-faint">.csv, .xlsx or .xls</p>
                    <input
                        ref={inputRef}
                        type="file"
                        accept=".csv,.xlsx,.xls"
                        className="hidden"
                        onChange={(e) => pick(e.target.files?.[0] ?? null)}
                    />
                </div>

                {error && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-[13px] text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-300">
                        {error}
                    </div>
                )}

                {result && (
                    <div className="space-y-3">
                        <div className="flex flex-wrap gap-x-5 gap-y-1 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[13px]">
                            <span className="text-muted">
                                <span className="tnum font-semibold text-emerald-600 dark:text-emerald-400">{result.summary.created_count}</span> imported
                            </span>
                            <span className="text-muted">
                                <span className="tnum font-semibold text-rose-500">{result.summary.failed_count}</span> skipped
                            </span>
                            <span className="text-faint">of {result.summary.total} rows</span>
                        </div>

                        {result.failed.length > 0 && (
                            <div className="max-h-56 overflow-y-auto rounded-xl border border-border">
                                <table className="w-full text-left text-[12.5px]">
                                    <thead className="sticky top-0 bg-surface-2 text-[11px] uppercase tracking-wide text-faint">
                                        <tr>
                                            <th className="px-3 py-2 font-semibold">Line</th>
                                            <th className="px-3 py-2 font-semibold">Row</th>
                                            <th className="px-3 py-2 font-semibold">Why it was skipped</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {result.failed.map((f) => (
                                            <tr key={f.line} className="border-t border-border align-top">
                                                <td className="tnum px-3 py-2 text-muted">{f.line}</td>
                                                <td className="px-3 py-2 text-fg">{f.name || f.employee_uid || '—'}</td>
                                                <td className="px-3 py-2 text-rose-600 dark:text-rose-300">{f.errors.join(' ')}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </Modal>
    );
}
