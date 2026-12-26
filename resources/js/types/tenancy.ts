export type TenantRole =
    | 'owner'
    | 'admin'
    | 'branch_admin'
    | 'computer_operator'
    | 'accountant'
    | 'member'
    | 'staff'
    | 'student'
    | 'parent';

export type TenantSummary = {
    id: number;
    name: string;
    role: TenantRole;
    logo_url?: string;
    /** Set only when this person should know that the trial or plan is ending. */
    access?: {
        state: 'active' | 'grace' | 'read_only';
        trial: boolean;
        cancelled: boolean;
        ends_on: string;
        days_left: number;
        read_only_from: string;
    } | null;
};

export type Tenancy = {
    tenants: TenantSummary[];
    current: TenantSummary | null;
};
