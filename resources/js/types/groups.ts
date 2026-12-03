/** Money as the API and pages send it: integer cents plus the server's formatting (SPEC §5). */
export type Money = {
    minor: number;
    currency: 'KES';
    formatted: string;
};

export type GroupRole = 'member' | 'treasurer' | 'secretary' | 'chairperson';

export type MembershipStatus = 'invited' | 'active' | 'suspended' | 'exited';

/** One entry in the group switcher. */
export type GroupSummaryItem = {
    id: string;
    name: string;
    role: GroupRole;
};

export type CurrentGroup = GroupSummaryItem & {
    is_official: boolean;
};

export type Group = {
    id: string;
    name: string;
    slug: string;
    type: 'chama' | 'welfare' | 'sacco';
    locale: 'en' | 'sw';
    timezone: string;
};

export type Member = {
    id: string;
    member_no: string;
    name: string;
    role: GroupRole;
    status: MembershipStatus;
    joined_at: string | null;
    phone?: string | null;
};

export type Contribution = {
    id: string;
    schedule: { id: string; name: string };
    member: { id: string; member_no: string; name: string };
    amount: Money;
    method: 'cash' | 'mpesa';
    received_on: string;
    voided: boolean;
    void_reason: string | null;
    recorded_at: string | null;
};

export type Standing = {
    expected: Money;
    paid: Money;
    arrears: Money;
    advance: Money;
};

/** One period of one member in the contributions grid (SPEC §16): payments cover periods oldest first. */
export type GridCell = {
    status: 'paid' | 'part' | 'unpaid' | 'none';
    expected: Money;
    covered: Money;
};
