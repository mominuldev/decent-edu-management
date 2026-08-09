import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { KeyRound, Loader2, ShieldCheck } from 'lucide-react';
import { Badge, Button, Card } from '@/components/ui';
import { useToast } from '@/components/Toast';
import { toApiError } from '@/lib/api';
import {
    humanCredentialLabel, listGateways, PROVIDER_LABELS, saveGateway,
    type GatewayConfig, type Provider,
} from './api';

const inputClass =
    'w-full rounded-xl border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25';

export function GatewaysPanel() {
    const { data = [], isLoading } = useQuery({ queryKey: ['payment-gateways'], queryFn: listGateways });

    if (isLoading) {
        return (
            <Card>
                <div className="flex items-center justify-center gap-2 py-16 text-muted">
                    <Loader2 size={18} className="animate-spin" /> Loading…
                </div>
            </Card>
        );
    }

    return (
        <div className="space-y-4">
            <div className="flex items-start gap-2.5 rounded-2xl border border-border bg-surface-2 px-4 py-3 text-[13px] text-muted">
                <ShieldCheck size={16} className="mt-0.5 shrink-0 text-brand-600 dark:text-brand-400" />
                <span>
                    Credentials are encrypted and never sent back to this screen — a field left blank keeps whatever
                    is already stored. A gateway in <strong className="font-semibold text-fg">sandbox</strong> mode
                    with no credentials runs against the built-in simulator, so you can test the whole flow before a
                    merchant account exists.
                </span>
            </div>

            {data.map((gateway) => <GatewayCard key={gateway.provider} gateway={gateway} />)}
        </div>
    );
}

function GatewayCard({ gateway }: { gateway: GatewayConfig }) {
    const qc = useQueryClient();
    const { showToast } = useToast();

    const [enabled, setEnabled] = useState(gateway.is_enabled);
    const [mode, setMode] = useState(gateway.mode);
    const [credentials, setCredentials] = useState<Record<string, string>>({});

    // Re-sync after a save (or a refetch) so the card reflects what is actually stored.
    useEffect(() => {
        setEnabled(gateway.is_enabled);
        setMode(gateway.mode);
        setCredentials({});
    }, [gateway]);

    const save = useMutation({
        mutationFn: () => saveGateway(gateway.provider as Provider, { is_enabled: enabled, mode, credentials }),
        onSuccess: (result) => {
            showToast(`${PROVIDER_LABELS[gateway.provider]} settings saved.`, 'success');
            qc.setQueryData<GatewayConfig[]>(['payment-gateways'], (prev) =>
                prev?.map((g) => (g.provider === result.provider ? { ...g, ...result } : g)));
            setCredentials({});
        },
        onError: (e) => showToast(toApiError(e).message, 'error'),
    });

    const dirty = enabled !== gateway.is_enabled || mode !== gateway.mode || Object.keys(credentials).length > 0;

    return (
        <Card>
            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div className="flex items-center gap-3">
                    <div className="grid h-10 w-10 place-items-center rounded-xl bg-surface-2 text-muted">
                        <KeyRound size={18} />
                    </div>
                    <div>
                        <h3 className="text-[15px] font-semibold text-fg">{PROVIDER_LABELS[gateway.provider]}</h3>
                        <p className="text-[12.5px] text-muted">
                            {gateway.configured_fields.length > 0
                                ? `${gateway.configured_fields.length} of ${gateway.fields.length} credentials stored`
                                : 'No credentials stored'}
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-2">
                    {gateway.simulated && <Badge tone="warning">Simulator</Badge>}
                    <Badge tone={gateway.is_enabled ? 'success' : 'neutral'}>
                        {gateway.is_enabled ? 'Enabled' : 'Disabled'}
                    </Badge>
                </div>
            </div>

            <div className="space-y-4 border-t border-border px-5 py-5">
                <div className="flex flex-wrap items-center gap-5">
                    <label className="flex items-center gap-2.5 text-[13.5px] text-fg">
                        <input
                            type="checkbox"
                            checked={enabled}
                            onChange={(e) => setEnabled(e.target.checked)}
                            className="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-500/25"
                        />
                        Accept payments through {PROVIDER_LABELS[gateway.provider]}
                    </label>

                    <div className="flex items-center gap-2">
                        <span className="text-[13px] text-muted">Mode</span>
                        <select
                            value={mode}
                            onChange={(e) => setMode(e.target.value as 'sandbox' | 'live')}
                            className="rounded-xl border border-border-strong bg-surface px-3 py-2 text-[13.5px] text-fg outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/25"
                        >
                            <option value="sandbox">Sandbox</option>
                            <option value="live">Live</option>
                        </select>
                    </div>
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    {gateway.fields.map((field) => {
                        const stored = gateway.configured_fields.includes(field);
                        const multiline = field.includes('key') && field.includes('_');

                        return (
                            <div key={field} className={multiline ? 'sm:col-span-2' : undefined}>
                                <label className="mb-1.5 block text-[12.5px] font-medium text-muted">
                                    {humanCredentialLabel(field)}
                                    {stored && <span className="ml-1.5 text-[11px] text-emerald-600 dark:text-emerald-400">stored</span>}
                                </label>
                                {multiline ? (
                                    <textarea
                                        rows={3}
                                        value={credentials[field] ?? ''}
                                        placeholder={stored ? '••••••••  (leave blank to keep)' : 'Paste the PEM key'}
                                        onChange={(e) => setCredentials((c) => ({ ...c, [field]: e.target.value }))}
                                        className={`${inputClass} font-mono text-[12px]`}
                                    />
                                ) : (
                                    <input
                                        type="text"
                                        autoComplete="off"
                                        value={credentials[field] ?? ''}
                                        placeholder={stored ? '••••••••  (leave blank to keep)' : ''}
                                        onChange={(e) => setCredentials((c) => ({ ...c, [field]: e.target.value }))}
                                        className={inputClass}
                                    />
                                )}
                            </div>
                        );
                    })}
                </div>

                <div className="flex justify-end">
                    <Button disabled={!dirty || save.isPending} onClick={() => save.mutate()}>
                        {save.isPending ? <Loader2 size={15} className="animate-spin" /> : null}
                        Save {PROVIDER_LABELS[gateway.provider]}
                    </Button>
                </div>
            </div>
        </Card>
    );
}
