import { useSearchParams } from 'react-router-dom';
import { cn } from '@/lib/cn';
import { QuestionsPanel } from './QuestionsPanel';
import { PapersPanel } from './PapersPanel';
import { PrintSettingsPanel } from './PrintSettingsPanel';

const tabs = [
    { key: 'bank', label: 'Question Bank' },
    { key: 'papers', label: 'Papers' },
    { key: 'print', label: 'Print Settings' },
];

export default function QuestionsPage() {
    const [params, setParams] = useSearchParams();
    const active = tabs.some((t) => t.key === params.get('tab')) ? params.get('tab')! : 'bank';

    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">Question Bank</h1>
                <p className="mt-1 max-w-2xl text-[14px] text-muted">
                    A reusable library of questions, the papers assembled from it, and how printed documents look.
                </p>
            </div>

            <div className="flex flex-wrap gap-1.5 border-b border-border">
                {tabs.map((t) => (
                    <button
                        key={t.key}
                        onClick={() => setParams(t.key === 'bank' ? {} : { tab: t.key })}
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

            {active === 'bank' && <QuestionsPanel />}
            {active === 'papers' && <PapersPanel />}
            {active === 'print' && <PrintSettingsPanel />}
        </div>
    );
}
