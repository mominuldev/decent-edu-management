import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Loader2 } from 'lucide-react';
import { Card } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { getPrintSettings, setPrintDesign } from './api';

/**
 * Which shipped layout this branch prints for each kind of document. The designs come from the
 * application, not from the user — this is a choice, not a designer.
 */
export function PrintSettingsPanel() {
    const qc = useQueryClient();
    const toast = useToast();

    const { data: types = [], isLoading } = useQuery({ queryKey: ['print-settings'], queryFn: getPrintSettings });

    const choose = useMutation({
        mutationFn: ({ type, key }: { type: string; key: string }) => setPrintDesign(type, key),
        onSuccess: (d) => { qc.setQueryData(['print-settings'], d); toast.success('Print design updated'); },
        onError: (e) => toast.error(toApiError(e).message),
    });

    return (
        <Card>
            <div className="px-5 py-4">
                <h3 className="text-[15px] font-semibold text-fg">Print settings</h3>
                <p className="max-w-2xl text-[12.5px] text-muted">
                    Choose how each printed document looks. The design applies to every document of that kind this
                    branch prints.
                </p>
            </div>

            {isLoading ? (
                <div className="flex items-center justify-center gap-2 border-t border-border py-16 text-muted">
                    <Loader2 size={18} className="animate-spin" /> Loading…
                </div>
            ) : (
                <div className="divide-y divide-border border-t border-border">
                    {types.map((t) => (
                        <div key={t.type} className="px-5 py-4">
                            <h4 className="mb-2.5 text-[13.5px] font-semibold text-fg">{t.label}</h4>
                            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                {t.designs.map((d) => {
                                    const active = d.key === t.selected;

                                    return (
                                        <button
                                            key={d.key}
                                            onClick={() => choose.mutate({ type: t.type, key: d.key })}
                                            disabled={choose.isPending}
                                            className={cn(
                                                'flex items-start gap-2.5 rounded-xl border p-3 text-left transition-colors',
                                                active
                                                    ? 'border-brand-500 bg-brand-50/50 dark:bg-brand-500/5'
                                                    : 'border-border-strong hover:border-brand-400',
                                            )}
                                        >
                                            <span className={cn(
                                                'mt-0.5 grid h-4 w-4 shrink-0 place-items-center rounded-full border',
                                                active ? 'border-brand-600 bg-brand-600 text-white' : 'border-border-strong',
                                            )}>
                                                {active && <Check size={11} />}
                                            </span>
                                            <span>
                                                <span className="block text-[13px] font-medium capitalize text-fg">
                                                    {d.key.replace('-', ' ')}
                                                </span>
                                                <span className="block text-[12px] text-muted">{d.description}</span>
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </Card>
    );
}
