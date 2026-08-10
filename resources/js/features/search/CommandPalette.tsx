import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Search, GraduationCap, Users, ReceiptText, Loader2, CornerDownLeft } from 'lucide-react';
import { cn } from '@/lib/cn';
import { search, type SearchResult, type SearchResultType } from './api';

const icons: Record<SearchResultType, typeof Search> = {
    student: GraduationCap,
    teacher: Users,
    staff: Users,
    receipt: ReceiptText,
};

const labels: Record<SearchResultType, string> = {
    student: 'Student',
    teacher: 'Teacher',
    staff: 'Staff',
    receipt: 'Receipt',
};

/** Wait for a pause in typing before asking the server. */
function useDebounced<T>(value: T, ms: number): T {
    const [debounced, setDebounced] = useState(value);

    useEffect(() => {
        const t = setTimeout(() => setDebounced(value), ms);
        return () => clearTimeout(t);
    }, [value, ms]);

    return debounced;
}

/**
 * Jump-to search, opened with ⌘K / Ctrl-K or from the header.
 *
 * Looking up one student by name or roll is the most common task in a school office, and the box
 * that promised it was inert. Keyboard-first because the people who use it most are on a counter
 * with a queue in front of them.
 */
export function CommandPalette({ open, onClose }: { open: boolean; onClose: () => void }) {
    const [term, setTerm] = useState('');
    const [active, setActive] = useState(0);
    const inputRef = useRef<HTMLInputElement>(null);
    const navigate = useNavigate();

    const debounced = useDebounced(term.trim(), 200);

    const { data: results = [], isFetching } = useQuery({
        queryKey: ['search', debounced],
        queryFn: () => search(debounced),
        enabled: open && debounced.length >= 2,
        staleTime: 30_000,
    });

    // Reopening should not show the last person's search.
    useEffect(() => {
        if (open) {
            setTerm('');
            setActive(0);
            inputRef.current?.focus();
        }
    }, [open]);

    useEffect(() => setActive(0), [debounced]);

    const grouped = useMemo(() => {
        const order: SearchResultType[] = ['student', 'teacher', 'staff', 'receipt'];
        return order
            .map((type) => ({ type, rows: results.filter((r) => r.type === type) }))
            .filter((g) => g.rows.length > 0);
    }, [results]);

    // Flattened in display order, so ↑/↓ walk the list the way it looks.
    const flat = useMemo(() => grouped.flatMap((g) => g.rows), [grouped]);

    function go(result: SearchResult) {
        onClose();
        navigate(result.url);
    }

    function onKeyDown(e: React.KeyboardEvent) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((i) => Math.min(i + 1, flat.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((i) => Math.max(i - 1, 0));
        } else if (e.key === 'Enter' && flat[active]) {
            e.preventDefault();
            go(flat[active]);
        } else if (e.key === 'Escape') {
            onClose();
        }
    }

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Search">
            <div className="absolute inset-0 bg-slate-950/50 backdrop-blur-sm" onClick={onClose} />

            <div className="absolute inset-x-4 top-[12vh] mx-auto max-w-xl overflow-hidden rounded-2xl border border-border bg-surface shadow-[var(--shadow-pop)]">
                <div className="flex items-center gap-2.5 border-b border-border px-4">
                    <Search size={17} className="shrink-0 text-faint" />
                    <input
                        ref={inputRef}
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                        onKeyDown={onKeyDown}
                        placeholder="Search students, staff, receipts…"
                        aria-label="Search students, staff and receipts"
                        className="w-full bg-transparent py-3.5 text-[14.5px] text-fg outline-none placeholder:text-faint"
                    />
                    {isFetching && <Loader2 size={15} className="shrink-0 animate-spin text-faint" />}
                </div>

                <div className="max-h-[52vh] overflow-y-auto p-2">
                    {debounced.length < 2 ? (
                        <p className="px-3 py-6 text-center text-[13px] text-faint">
                            Type at least two characters — a name, a roll, an ID or a receipt number.
                        </p>
                    ) : flat.length === 0 && !isFetching ? (
                        <p className="px-3 py-6 text-center text-[13px] text-faint">
                            Nothing matched “{debounced}”.
                        </p>
                    ) : (
                        grouped.map((group) => (
                            <div key={group.type} className="mb-1">
                                <div className="px-3 pb-1 pt-2 text-[10.5px] font-semibold uppercase tracking-[0.1em] text-faint">
                                    {labels[group.type]}
                                </div>
                                {group.rows.map((r) => {
                                    const Icon = icons[r.type];
                                    const index = flat.indexOf(r);
                                    return (
                                        <button
                                            key={`${r.type}-${r.id}`}
                                            onClick={() => go(r)}
                                            onMouseEnter={() => setActive(index)}
                                            className={cn(
                                                'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left',
                                                index === active ? 'bg-brand-600 text-white' : 'hover:bg-surface-2',
                                            )}
                                        >
                                            <Icon size={16} className={cn('shrink-0', index === active ? 'text-white' : 'text-faint')} />
                                            <span className="min-w-0 flex-1">
                                                <span className={cn('block truncate text-[13.5px] font-medium', index !== active && 'text-fg')}>
                                                    {r.title}
                                                </span>
                                                <span className={cn('block truncate text-[12px]', index === active ? 'text-white/75' : 'text-faint')}>
                                                    {r.subtitle}
                                                </span>
                                            </span>
                                            {index === active && <CornerDownLeft size={14} className="shrink-0 text-white/80" />}
                                        </button>
                                    );
                                })}
                            </div>
                        ))
                    )}
                </div>
            </div>
        </div>
    );
}

/** ⌘K / Ctrl-K anywhere in the app. Returns the open state and its setter. */
export function useCommandPalette() {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        function onKey(e: KeyboardEvent) {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setOpen((o) => !o);
            }
        }

        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    return { open, setOpen };
}
