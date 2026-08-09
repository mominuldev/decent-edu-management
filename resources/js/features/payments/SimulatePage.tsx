import { useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Loader2, ShieldAlert, Wallet } from 'lucide-react';
import { Button } from '@/components/ui';
import { toApiError } from '@/lib/api';
import { PROVIDER_LABELS, simulateOutcome, type Provider } from './api';

/**
 * Stands in for the provider's hosted checkout while a branch runs the simulator. Deliberately
 * looks nothing like a real gateway — nobody should be able to mistake a simulated payment for a
 * real one — but it posts to the same public callback route a real provider does.
 */
export default function SimulatePage() {
    const { reference = '' } = useParams();
    const [params] = useSearchParams();
    const navigate = useNavigate();

    const token = params.get('token') ?? '';
    const provider = (params.get('provider') ?? 'sslcommerz') as Provider;
    const amount = params.get('amount');

    const [busy, setBusy] = useState<'succeeded' | 'failed' | null>(null);
    const [error, setError] = useState<string | null>(null);

    async function decide(outcome: 'succeeded' | 'failed') {
        setBusy(outcome);
        setError(null);
        try {
            await simulateOutcome(provider, reference, token, outcome);
            navigate(`/payments/${reference}/result`, { replace: true });
        } catch (e) {
            setError(toApiError(e).message);
            setBusy(null);
        }
    }

    return (
        <div className="grid min-h-screen place-items-center bg-bg px-4 py-10">
            <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-[var(--shadow-card)]">
                <div className="mb-5 flex items-start gap-2.5 rounded-xl bg-amber-50 px-4 py-3 text-[13px] text-amber-900 ring-1 ring-inset ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/25">
                    <ShieldAlert size={16} className="mt-0.5 shrink-0" />
                    <span>
                        <strong className="font-semibold">Simulated checkout.</strong> No money moves. This branch has
                        no {PROVIDER_LABELS[provider]} credentials, so payments run against the built-in simulator.
                    </span>
                </div>

                <div className="mb-6 flex items-center gap-3">
                    <div className="grid h-11 w-11 place-items-center rounded-xl bg-brand-600 text-white">
                        <Wallet size={20} />
                    </div>
                    <div>
                        <div className="text-[15px] font-semibold text-fg">{PROVIDER_LABELS[provider]}</div>
                        <div className="font-mono text-[12px] text-faint">{reference}</div>
                    </div>
                </div>

                {amount && (
                    <div className="mb-6 flex items-baseline justify-between border-y border-border py-4">
                        <span className="text-[13px] text-muted">Amount payable</span>
                        <span className="tnum text-[24px] font-bold text-fg">৳{amount}</span>
                    </div>
                )}

                {error && (
                    <p className="mb-4 rounded-xl bg-rose-50 px-3.5 py-2.5 text-[13px] text-rose-800 ring-1 ring-inset ring-rose-200 dark:bg-rose-500/10 dark:text-rose-200 dark:ring-rose-500/25">
                        {error}
                    </p>
                )}

                <div className="flex flex-col gap-2.5">
                    <Button className="w-full" disabled={!!busy} onClick={() => decide('succeeded')}>
                        {busy === 'succeeded' ? <Loader2 size={15} className="animate-spin" /> : null}
                        Complete payment
                    </Button>
                    <Button variant="outline" className="w-full" disabled={!!busy} onClick={() => decide('failed')}>
                        {busy === 'failed' ? <Loader2 size={15} className="animate-spin" /> : null}
                        Simulate a declined payment
                    </Button>
                </div>
            </div>
        </div>
    );
}
