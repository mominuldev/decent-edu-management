import { api } from '@/lib/api';

/**
 * "My own work" — the signed-in member of staff's timetable, classes and outstanding duties.
 *
 * None of these take an employee id: the server resolves the employee from the session, the same
 * shape the guardian portal uses. There is deliberately no way to ask for someone else's.
 */
export interface MyProfile {
    employee: {
        id: number;
        employee_uid: string;
        name: string;
        employee_type: 'teacher' | 'staff';
        designation: string | null;
        photo_path: string | null;
    };
    counts: { classes: number; subjects: number; periods_today: number };
}

export interface MyRoutineRow {
    id: number;
    day_of_week: number;
    period: string | null;
    start_time: string | null;
    end_time: string | null;
    subject: string | null;
    class: string | null;
    class_config_id: number;
    room_no: string | null;
}

export interface MyClass {
    class_config_id: number;
    class: string | null;
    is_class_teacher: boolean;
    subjects: Array<{ id: number; name: string | null }>;
    student_count: number;
}

export interface PendingAttendance {
    class_config_id: number;
    enrolled: number;
    marked: number;
    remaining: number;
}

export interface MarkEntryRow {
    exam_id: number;
    exam: string | null;
    class_config_id: number;
    class: string | null;
    subject_id: number;
    subject: string | null;
    components: number;
}

/** `class_routines.day_of_week` is 0=Sunday..6=Saturday, matching PHP's date('w'). */
export const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

const base = '/api/v1/me';

export async function myProfile(): Promise<MyProfile> {
    const { data } = await api.get(`${base}/profile`);
    return data.data as MyProfile;
}

export async function myRoutine(): Promise<MyRoutineRow[]> {
    const { data } = await api.get(`${base}/routine`);
    return data.data as MyRoutineRow[];
}

export async function myClasses(): Promise<MyClass[]> {
    const { data } = await api.get(`${base}/classes`);
    return data.data as MyClass[];
}

export async function myPendingAttendance(): Promise<PendingAttendance[]> {
    const { data } = await api.get(`${base}/attendance/pending`);
    return data.data as PendingAttendance[];
}

export async function myMarkEntry(): Promise<MarkEntryRow[]> {
    const { data } = await api.get(`${base}/mark-entry`);
    return data.data as MarkEntryRow[];
}
