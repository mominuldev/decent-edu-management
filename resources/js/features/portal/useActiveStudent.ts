import { useCallback } from 'react';
import { useSearchParams } from 'react-router-dom';

/**
 * Which child a guardian is currently looking at, kept in the URL so a refresh, a bookmark or a
 * back button all land on the same student. Undefined means "the default one", which is what the
 * server picks when no id is sent.
 */
export function useActiveStudent(): [number | undefined, (studentId: number) => void] {
    const [params, setParams] = useSearchParams();

    const raw = params.get('student');
    const studentId = raw && /^\d+$/.test(raw) ? Number(raw) : undefined;

    const setStudent = useCallback((id: number) => {
        const next = new URLSearchParams(params);
        next.set('student', String(id));
        setParams(next, { replace: true });
    }, [params, setParams]);

    return [studentId, setStudent];
}
