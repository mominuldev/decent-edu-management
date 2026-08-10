import { Link } from 'react-router-dom';
import { Lock } from 'lucide-react';
import { Card, Button } from '@/components/ui';

/**
 * What a user sees when they reach a screen their role cannot open.
 *
 * The navigation filters itself now, so arriving here means a bookmark, a shared link, or a role
 * that changed underneath an open tab. Saying so plainly beats rendering the page chrome and
 * letting the API answer with a 403 that the UI has nowhere to put.
 */
export default function NoAccess({ permission }: { permission?: string }) {
    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-[26px] font-bold tracking-tight text-fg">No access</h1>
                <p className="mt-1 text-[14px] text-muted">This screen is not part of your role.</p>
            </div>
            <Card className="grid place-items-center px-6 py-20 text-center">
                <div className="grid h-14 w-14 place-items-center rounded-2xl bg-surface-2 text-faint">
                    <Lock size={26} />
                </div>
                <h2 className="mt-4 text-[18px] font-semibold text-fg">You don’t have permission to view this</h2>
                <p className="mt-1 max-w-sm text-[13.5px] text-muted">
                    Ask an administrator to grant it if you need it
                    {permission && <> — the permission is <code className="rounded bg-surface-2 px-1.5 py-0.5 text-[12.5px]">{permission}</code></>}.
                </p>
                <Link to="/" className="mt-5">
                    <Button variant="outline">Back to dashboard</Button>
                </Link>
            </Card>
        </div>
    );
}
