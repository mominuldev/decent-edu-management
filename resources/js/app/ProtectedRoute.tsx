import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { GraduationCap } from 'lucide-react';
import { useAuth } from '@/features/auth/AuthProvider';

function Splash() {
    return (
        <div className="grid min-h-screen place-items-center bg-bg">
            <div className="flex flex-col items-center gap-3">
                <div className="grid h-12 w-12 animate-pulse place-items-center rounded-2xl bg-brand-600 text-white">
                    <GraduationCap size={24} />
                </div>
                <div className="text-[13px] text-muted">Loading DecentEdu…</div>
            </div>
        </div>
    );
}

/** Gate for authenticated staff screens. */
export function ProtectedRoute({ children }: { children: ReactNode }) {
    const { status, session } = useAuth();
    const location = useLocation();
    if (status === 'loading') return <Splash />;
    if (status === 'guest') return <Navigate to="/login" replace />;
    // A guardian login has no business on an admin screen, and every one of them would 403
    // anyway — send them where their session actually works.
    if (session?.portal) return <Navigate to="/portal" replace />;
    if (session?.user.must_reset_password && location.pathname !== '/users') {
        return <Navigate to="/users" replace />;
    }
    // A teacher's landing screen is their own work, not branch-wide totals. Keyed on the role name
    // — the same explicit special case `AuthPayload` already makes for 'Super Admin' — and only on
    // the root path, so every other route still resolves normally.
    if (location.pathname === '/' && session?.user.role === 'Teacher') {
        return <Navigate to="/my" replace />;
    }
    return <>{children}</>;
}

/** Gate for the guardian/student portal. */
export function PortalRoute({ children }: { children: ReactNode }) {
    const { status, session } = useAuth();
    if (status === 'loading') return <Splash />;
    if (status === 'guest') return <Navigate to="/login" replace />;
    if (!session?.portal) return <Navigate to="/" replace />;
    return <>{children}</>;
}

/** Keep authenticated users away from the login screen. */
export function GuestRoute({ children }: { children: ReactNode }) {
    const { status, session } = useAuth();
    if (status === 'loading') return <Splash />;
    if (status === 'authed') return <Navigate to={session?.portal ? '/portal' : '/'} replace />;
    return <>{children}</>;
}
