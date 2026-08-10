import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Button } from './ui';

/**
 * Table, pagination, empty and loading states.
 *
 * The feature tree holds 84 raw `<table>` elements and **zero** skeletons — 112 files track
 * `isLoading` and then render either a spinner or nothing, so a page that fires several parallel
 * queries reflows repeatedly as each resolves. With a 533 KB bundle that interval used to be long
 * enough to read as a failure; it is shorter now, but undifferentiated blankness is still the wrong
 * thing to show.
 */

/** Horizontal scroll is on the wrapper, so a wide table never widens the page itself. */
export function TableWrap({ className, children }: { className?: string; children: ReactNode }) {
    return <div className={cn('overflow-x-auto', className)}>{children}</div>;
}

export function Table({ minWidth = 640, className, children }: { minWidth?: number; className?: string; children: ReactNode }) {
    return (
        <TableWrap>
            <table className={cn('w-full text-left text-[13.5px]', className)} style={{ minWidth }}>
                {children}
            </table>
        </TableWrap>
    );
}

export function Th({ className, children }: { className?: string; children?: ReactNode }) {
    return <th className={cn('px-5 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-faint', className)}>{children}</th>;
}

export function Td({ className, children }: { className?: string; children?: ReactNode }) {
    return <td className={cn('px-5 py-3', className)}>{children}</td>;
}

export function Tr({ className, children, onClick }: { className?: string; children: ReactNode; onClick?: () => void }) {
    return (
        <tr
            onClick={onClick}
            className={cn('border-b border-border last:border-0', onClick && 'cursor-pointer', 'hover:bg-surface-2/50', className)}
        >
            {children}
        </tr>
    );
}

/** A grey block standing in for content that is on its way. */
export function Skeleton({ className }: { className?: string }) {
    return <div className={cn('animate-pulse rounded-lg bg-surface-2', className)} aria-hidden />;
}

/**
 * Rows of skeleton cells, sized like the table they replace — so the page does not jump when the
 * real rows arrive.
 */
export function TableSkeleton({ rows = 5, cols = 4 }: { rows?: number; cols?: number }) {
    return (
        <div className="space-y-2 px-5 py-4" aria-busy="true" aria-live="polite">
            <span className="sr-only">Loading…</span>
            {Array.from({ length: rows }).map((_, r) => (
                <div key={r} className="flex gap-4">
                    {Array.from({ length: cols }).map((_, c) => (
                        <Skeleton key={c} className={cn('h-5 flex-1', c === 0 && 'max-w-[38%]')} />
                    ))}
                </div>
            ))}
        </div>
    );
}

/**
 * What a panel shows when there is genuinely nothing.
 *
 * Distinct from a loading state on purpose: "no students yet" and "still fetching students" are
 * different facts, and the dashboard's checked-in sample data existed partly because nobody wanted
 * to look at an unexplained blank.
 */
export function EmptyState({
    icon, title, description, action,
}: {
    icon?: ReactNode;
    title: string;
    description?: string;
    action?: { label: string; onClick: () => void };
}) {
    return (
        <div className="grid place-items-center px-6 py-14 text-center">
            {icon && (
                <div className="mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint">
                    {icon}
                </div>
            )}
            <h3 className="text-[15px] font-semibold text-fg">{title}</h3>
            {description && <p className="mt-1 max-w-sm text-[13px] text-muted">{description}</p>}
            {action && (
                <Button className="mt-4" onClick={action.onClick}>{action.label}</Button>
            )}
        </div>
    );
}

/**
 * Page N of M, with the total spelled out.
 *
 * Stacks on a phone rather than squeezing the controls: this sits under every list, which is the
 * part of the app most likely to be opened away from a desk.
 */
export function Pagination({
    page, lastPage, total, perPage, onPage,
}: {
    page: number;
    lastPage: number;
    total: number;
    perPage: number;
    onPage: (page: number) => void;
}) {
    if (total === 0) return null;

    const from = (page - 1) * perPage + 1;
    const to = Math.min(page * perPage, total);

    return (
        <nav
            aria-label="Pagination"
            className="flex flex-col items-center justify-between gap-3 border-t border-border px-5 py-3 sm:flex-row"
        >
            <p className="text-[12.5px] text-muted">
                Showing <span className="font-semibold text-fg">{from}</span>–<span className="font-semibold text-fg">{to}</span> of{' '}
                <span className="font-semibold text-fg">{total}</span>
            </p>
            <div className="flex items-center gap-2">
                <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
                    Previous
                </Button>
                <span className="text-[12.5px] text-muted">Page {page} of {lastPage}</span>
                <Button variant="outline" size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>
                    Next
                </Button>
            </div>
        </nav>
    );
}
