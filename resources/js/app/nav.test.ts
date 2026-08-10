import { describe, it, expect } from 'vitest';
import { nav, visibleNav } from './nav';

/**
 * The sidebar used to render every item to everyone, so an accountant saw Users & Roles, CMS,
 * Question Bank and Audit Log, opened them, and collected a 403 from every request the screen
 * made. These assertions are what stop that coming back.
 */
describe('visibleNav', () => {
    const labels = (groups: ReturnType<typeof visibleNav>) => groups.flatMap((g) => g.items.map((i) => i.label));

    it('shows an accountant finance and nothing it cannot open', () => {
        // `can()` reflects what the server answers, and the server implies `<module>.view` from
        // `<module>.manage` — so an accountant's real capability set includes the `.view` twins.
        const can = (p: string) => [
            'fees.manage', 'fees.view',
            'accounting.manage', 'accounting.view',
            'payroll.manage', 'payroll.view',
            'reports.view',
        ].includes(p);
        const shown = labels(visibleNav(nav, can));

        expect(shown).toEqual(expect.arrayContaining(['Fees', 'Accounting', 'Payroll']));
        expect(shown).not.toContain('CMS');
        expect(shown).not.toContain('Question Bank');
        expect(shown).not.toContain('Audit Log');
        expect(shown).not.toContain('Students');
    });

    it('drops a group once every item in it is hidden', () => {
        const headings = visibleNav(nav, () => false).map((g) => g.heading);

        expect(headings).not.toContain('Finance');
        expect(headings).not.toContain('Engagement');
        expect(headings).not.toContain('Assessment');
    });

    it('always keeps the screens that carry no permission', () => {
        const shown = labels(visibleNav(nav, () => false));

        // Dashboard, Users & Roles and Settings are staff-wide on the API side too — and a forced
        // password reset lands on /users, so hiding it would trap the user it exists to help.
        // My Work is ungated by the same logic: holding an employment record is the qualification,
        // and `me/*` returns only what the session's own employee row points at.
        expect(shown).toEqual(['Dashboard', 'My Work', 'Users & Roles', 'Settings']);
    });

    it('shows everything to a super admin', () => {
        const shown = labels(visibleNav(nav, () => true));

        expect(shown).toHaveLength(nav.flatMap((g) => g.items).length);
        expect(shown).toContain('Audit Log');
    });

    it('gates every item that has a permission on exactly that permission', () => {
        for (const item of nav.flatMap((g) => g.items)) {
            if (!item.permission) continue;

            const only = (p: string) => p === item.permission;
            expect(labels(visibleNav(nav, only))).toContain(item.label);
        }
    });
});
