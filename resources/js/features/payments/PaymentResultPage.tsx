import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Clock, Loader2, XCircle } from 'lucide-react';
import { Button } from '@/components/ui';
import { PROVIDER_LABELS, paymentStatus } from './api';

/**
 * Where a payer lands after the gateway. Public: a guardian may return in a browser that lost the
 * session, and the reference is a random token that reveals only whether the payment worked.
 *
 * Polls while the outcome is still open, because the provider's server-to-server notification and
 * the payer's own redirect race each other — the payer should not be told "failed" merely because
 * they got back first.
 */
export default function PaymentResultPage() {
    const { reference = '' } = useParams();

    const { data, isLoading, isError } = useQuery({
        queryKey: ['payment-status', reference],
        queryFn: () => paymentStatus(reference),
        refetchInterval: (query) => {
            const status = query.state.data?.status;
            return status === 'pending' || status === 'processing' ? 2000 : false;
        },
    });

    const settled = data?.status === 'succeeded';
    const open = data?.status === 'pending' || data?.status === 'processing';

    return (
        <div className="grid min-h-screen place-items-center bg-bg px-4 py-10">
            <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-7 text-center shadow-[var(--shadow-card)]">
                {isLoading ? (
                    <div className="flex items-center justify-center gap-2 py-10 text-muted">
                        <Loader2 size={18} className="animate-spin" /> Checking…
                    </div>
                ) : isError || !data ? (
                    <>
                        <Icon tone="danger"><XCircle size={26} /></Icon>
                        <h1 className="mt-4 text-[18px] font-semibold text-fg">We can’t find this payment</h1>
                        <p className="mt-1.5 text-[13.5px] text-muted">
                            The link may have expired. If you were charged, contact the school office with the
                            reference below and they can look it up.
                        </p>
                        <p className="mt-3 font-mono text-[12px] text-faint">{reference}</p>
                    </>
                ) : settled ? (
                    <>
                        <Icon tone="success"><CheckCircle2 size={26} /></Icon>
                        <h1 className="mt-4 text-[18px] font-semibold text-fg">Payment received</h1>
                        <p className="mt-1.5 text-[13.5px] text-muted">
                            ৳{data.amount.toFixed(2)} paid through {PROVIDER_LABELS[data.provider]}.
                            {data.reconciled
                                ? ' Your receipt is ready in the Fees section.'
                                : ' The office is finalising your receipt.'}
                        </p>
                    </>
                ) : open ? (
                    <>
                        <Icon tone="sky"><Clock size={26} /></Icon>
                        <h1 className="mt-4 text-[18px] font-semibold text-fg">Confirming your payment</h1>
                        <p className="mt-1.5 text-[13.5px] text-muted">
                            This usually takes a few seconds. You can safely leave this page — the payment will still
                            be recorded.
                        </p>
                    </>
                ) : (
                    <>
                        <Icon tone="danger"><XCircle size={26} /></Icon>
                        <h1 className="mt-4 text-[18px] font-semibold text-fg">Payment not completed</h1>
                        <p className="mt-1.5 text-[13.5px] text-muted">
                            Nothing was charged. You can try again from the Fees section.
                        </p>
                    </>
                )}

                <p className="mt-5 font-mono text-[11.5px] text-faint">{reference}</p>

                <Link to="/portal/fees" className="mt-5 inline-block">
                    <Button variant="outline">Back to fees</Button>
                </Link>
            </div>
        </div>
    );
}

function Icon({ tone, children }: { tone: 'success' | 'danger' | 'sky'; children: React.ReactNode }) {
    const tones = {
        success: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400',
        danger: 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400',
        sky: 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400',
    } as const;

    return <div className={`mx-auto grid h-14 w-14 place-items-center rounded-2xl ${tones[tone]}`}>{children}</div>;
}
