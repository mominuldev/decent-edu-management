import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, ArrowRight, CheckCircle2, Info, OctagonAlert } from 'lucide-react';
import { Card } from '@/components/ui';
import { useAuth } from '@/features/auth/AuthProvider';
import { cn, num } from '@/lib/cn';
import { dashboardSummary, type AttentionItem, type AttentionSeverity } from './api';

const severityStyle: Record<AttentionSeverity, { icon: typeof Info; stripe: string; chip: string }> = {
    critical: {
        icon: OctagonAlert,
        stripe: 'bg-rose-500',
        chip: 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300',
    },
    warning: {
        icon: AlertTriangle,
        stripe: 'bg-amber-500',
        chip: 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300',
    },
    info: {
        icon: Info,
        stripe: 'bg-brand-500',
        chip: 'bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300',
    },
};

function Row({ item }: { item: AttentionItem }) {
    const style = severityStyle[item.severity];
    const Icon = style.icon;

    return (
        <Link
            to={item.link}
            className="group relative flex items-center gap-3.5 py-3 pl-5 pr-4 transition-colors hover:bg-surface-2/60"
        >
            <span className={cn('absolute inset-y-0 left-0 w-1', style.stripe)} aria-hidden="true" />
            <span className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-xl', style.chip)}>
                <Icon size={17} strokeWidth={2.1} />
            </span>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2">
                    <span className="tnum text-[15px] font-bold text-fg">{num(item.count)}</span>
                    <span className="text-[13.5px] font-medium text-fg">{item.title}</span>
                </div>
                <p className="mt-0.5 truncate text-[12.5px] text-muted">{item.detail}</p>
            </div>
            <ArrowRight size={16} className="shrink-0 text-faint transition-transform group-hover:translate-x-0.5 group-hover:text-brand-600" />
        </Link>
    );
}

/**
 * The unfinished work for this branch, each row linking straight to the screen that clears
 * it. Rendered above the KPI cards: numbers describe the branch, this says what to do next.
 * Hidden entirely when nothing is outstanding rather than showing an empty shell.
 */
export function AttentionPanel() {
    const { session } = useAuth();
    const branchId = session?.active_branch?.id;

    const { data, isLoading, isError } = useQuery({
        queryKey: ['dashboard-summary', branchId],
        queryFn: dashboardSummary,
        enabled: !!branchId,
    });

    // Stay silent while loading and on failure — a broken side panel shouldn't shout at anyone.
    if (isLoading || isError || !data) return null;

    if (data.attention.length === 0) {
        return (
            <Card className="flex items-center gap-3 px-5 py-4">
                <span className="grid h-9 w-9 place-items-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                    <CheckCircle2 size={18} strokeWidth={2.1} />
                </span>
                <div>
                    <p className="text-[13.5px] font-medium text-fg">Nothing needs attention</p>
                    <p className="text-[12.5px] text-muted">Attendance, results and fees are all up to date.</p>
                </div>
            </Card>
        );
    }

    return (
        <Card className="overflow-hidden">
            <div className="flex items-baseline justify-between px-5 py-3.5">
                <h3 className="text-[15px] font-semibold text-fg">Needs attention</h3>
                <span className="text-[12.5px] text-muted">
                    {data.attention.length} item{data.attention.length === 1 ? '' : 's'}
                </span>
            </div>
            <div className="divide-y divide-border border-t border-border">
                {data.attention.map((item) => <Row key={item.key} item={item} />)}
            </div>
        </Card>
    );
}
