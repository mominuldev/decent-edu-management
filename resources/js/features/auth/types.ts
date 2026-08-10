export interface BranchLite {
    id: number;
    name: string;
    name_bn: string | null;
    code: string | null;
    is_default: boolean;
}

export interface AuthUser {
    id: number;
    name: string;
    /** Portal logins sign in with this; staff sign in with their email and have none. */
    username: string | null;
    email: string | null;
    phone: string | null;
    avatar_path: string | null;
    /** Which table this session authenticated against. */
    type: 'staff' | 'student' | 'guardian';
    role: string | null;
    is_super_admin: boolean;
    must_reset_password: boolean;
}

export interface PortalStudentLink {
    student_id: number;
    name: string | null;
    student_uid: string | null;
    photo_path: string | null;
    relation: string;
}

export interface Session {
    user: AuthUser;
    organization: { id: number; name: string } | null;
    active_branch: BranchLite | null;
    branches: BranchLite[];
    permissions: string[];
    /**
     * Present only for guardian/student logins. Its presence — not a role name — is what routes
     * this session to the portal instead of the admin dashboard.
     */
    portal: { students: PortalStudentLink[] } | null;
}
