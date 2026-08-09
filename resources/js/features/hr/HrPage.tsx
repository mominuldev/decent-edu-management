import { Link } from 'react-router-dom';
import { ArrowRight, GraduationCap, Users } from 'lucide-react';
import { Card } from '@/components/ui';
import { SetupResourcesPanel } from './SetupResourcesPanel';

const shortcuts = [
    {
        to: '/hr/teachers',
        icon: GraduationCap,
        title: 'Teachers',
        blurb: 'Teaching staff, their departments and subject load.',
    },
    {
        to: '/hr/staff',
        icon: Users,
        title: 'Staff',
        blurb: 'Office, support and administrative roles.',
    },
];

/**
 * HR setup: the designation and department lists that Teachers and Staff records point at.
 * The people themselves live on their own pages — this is the reference data behind them.
 */
export default function HrPage() {
    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">HR Setup</h1>
                <p className="mt-1 text-[14px] text-muted">
                    Designations and departments for this branch. Every teacher and staff record is
                    filed against one of these.
                </p>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                {shortcuts.map((s) => (
                    <Link key={s.to} to={s.to} className="group">
                        <Card className="flex items-center gap-3.5 px-5 py-4 transition-colors hover:border-brand-400">
                            <span className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
                                <s.icon size={19} strokeWidth={2.1} />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-[14px] font-semibold text-fg">{s.title}</p>
                                <p className="truncate text-[12.5px] text-muted">{s.blurb}</p>
                            </div>
                            <ArrowRight size={16} className="shrink-0 text-faint transition-transform group-hover:translate-x-0.5 group-hover:text-brand-600" />
                        </Card>
                    </Link>
                ))}
            </div>

            <SetupResourcesPanel />
        </div>
    );
}
