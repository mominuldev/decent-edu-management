import { useQuery } from '@tanstack/react-query';
import { Inbox, Loader2 } from 'lucide-react';
import { Badge, Card } from '@/components/ui';
import { formatDate } from '@/lib/format';
import { listNotices } from './api';
import { useActiveStudent } from './useActiveStudent';

export default function PortalNoticesPage() {
    const [studentId] = useActiveStudent();

    const { data: notices = [], isLoading } = useQuery({
        queryKey: ['portal-notices', studentId],
        queryFn: () => listNotices(studentId),
    });

    if (isLoading) {
        return (
            <div className="flex items-center justify-center gap-2 py-24 text-muted">
                <Loader2 size={18} className="animate-spin" /> Loading…
            </div>
        );
    }

    if (notices.length === 0) {
        return (
            <Card>
                <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                    <div className="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-faint"><Inbox size={22} /></div>
                    <p className="text-[14px] font-medium text-fg">No notices</p>
                    <p className="text-[13px] text-muted">Anything the school publishes will appear here.</p>
                </div>
            </Card>
        );
    }

    return (
        <div className="space-y-4">
            {notices.map((n) => (
                <Card key={n.id}>
                    <article className="p-5">
                        <div className="flex flex-wrap items-center gap-2">
                            {n.is_important && <Badge tone="danger" size="sm">Important</Badge>}
                            <span className="text-[12px] text-faint">{formatDate(n.notice_date ?? n.published_at)}</span>
                        </div>
                        <h2 className="mt-1.5 text-[16px] font-semibold text-fg">{n.title}</h2>
                        {n.body && (
                            // Notice bodies are authored in the CMS, which sanitises on write
                            // (App\Support\HtmlSanitizer) — this renders what the office published.
                            <div
                                className="prose prose-sm mt-2 max-w-none text-[13.5px] text-muted dark:prose-invert"
                                dangerouslySetInnerHTML={{ __html: n.body }}
                            />
                        )}
                    </article>
                </Card>
            ))}
        </div>
    );
}
