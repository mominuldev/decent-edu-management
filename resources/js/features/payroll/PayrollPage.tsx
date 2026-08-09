import { useSearchParams } from 'react-router-dom';
import { cn } from '@/lib/cn';
import { RunsPanel } from './RunsPanel';
import { AdjustmentsPanel } from './AdjustmentsPanel';

const tabs = [
    { key: 'runs', label: 'Runs' },
    { key: 'adjustments', label: 'Adjustments' },
];

export default function PayrollPage() {
    // Tab lives in the URL so a link can point straight at Adjustments.
    const [params, setParams] = useSearchParams();
    const active = params.get('tab') === 'adjustments' ? 'adjustments' : 'runs';

    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">Payroll</h1>
                <p className="mt-1 text-[14px] text-muted">
                    Monthly salary runs for this branch. Approving a run posts it to the ledger as a payment
                    voucher, so staff cost lands in your financial reports automatically.
                </p>
            </div>

            <div className="flex flex-wrap gap-1.5 border-b border-border">
                {tabs.map((t) => (
                    <button
                        key={t.key}
                        onClick={() => setParams(t.key === 'runs' ? {} : { tab: t.key })}
                        className={cn(
                            'relative -mb-px rounded-t-lg px-3.5 py-2.5 text-[13.5px] font-medium transition-colors',
                            active === t.key
                                ? 'border-b-2 border-brand-600 text-brand-700 dark:text-brand-300'
                                : 'text-muted hover:text-fg',
                        )}
                    >
                        {t.label}
                    </button>
                ))}
            </div>

            {active === 'runs' ? <RunsPanel /> : <AdjustmentsPanel />}
        </div>
    );
}
