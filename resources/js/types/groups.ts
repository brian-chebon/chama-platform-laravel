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
    /** Whether the group has AI on: shows Ask in the sidebar. */
    ai: boolean;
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

export type LoanStatus =
    | 'draft'
    | 'submitted'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'active'
    | 'repaid'
    | 'defaulted'
    | 'written_off';

/** A loan product (SPEC §7). Rates are per month in basis points: 100 = 1%. */
export type LoanProduct = {
    id: string;
    name: string;
    interest_method: 'flat' | 'reducing';
    rate_bp: number;
    term_months: number;
    savings_multiple_bp: number;
    fee: { amount: Money | null; rate_bp: number | null };
    penalty_bp: number;
    grace_days: number;
    guarantors_required: number;
    min_membership_months: number;
    active: boolean;
};

type Person = { id: string; member_no: string; name: string };

export type LoanInstallment = {
    number: number;
    due_on: string;
    principal: Money;
    interest: Money;
    penalty: Money;
    paid: { principal: Money; interest: Money; penalty: Money };
    owed: Money;
    paid_on: string | null;
};

export type Loan = {
    id: string;
    status: LoanStatus;
    product: { id: string; name: string };
    member: Person;
    principal: Money;
    fee: Money;
    net_disbursement: Money;
    interest_method: 'flat' | 'reducing';
    rate_bp: number;
    term_months: number;
    penalty_bp: number;
    grace_days: number;
    purpose: string | null;
    guarantors: {
        id: string;
        member: Person;
        amount: Money;
        status: 'pending' | 'accepted' | 'declined';
        responded_at: string | null;
    }[];
    outstanding?: Money;
    installments?: LoanInstallment[];
    repayments?: {
        id: string;
        amount: Money;
        penalty: Money;
        interest: Money;
        principal: Money;
        method: 'cash' | 'mpesa';
        received_on: string;
    }[];
    approval?: {
        id: string;
        status: 'pending' | 'approved' | 'rejected';
        maker: { id: string; name: string };
        reason: string;
        checker: { id: string; name: string } | null;
        decision_note: string | null;
        decided_at: string | null;
    } | null;
    submitted_at: string | null;
    decided_at: string | null;
    disbursed_on: string | null;
    disbursement_method: 'cash' | 'mpesa' | null;
    repaid_at: string | null;
    cancelled_at: string | null;
    created_at: string | null;
};

/** A merry-go-round cycle (SPEC §8), as `GET groups/{g}/merry-go-round` and the page send it. */
export type MgrCycle = {
    id: string;
    name: string;
    status: 'active' | 'completed';
    order_method: 'random' | 'fixed';
    schedule: { id: string; name: string; amount: Money };
    slots: {
        id: string;
        position: number;
        member: { id: string; member_no: string; name: string };
        payout_on: string;
        amount: Money;
        status: 'pending' | 'paid_out' | 'skipped';
        swapped: boolean;
        paid_out_on: string | null;
    }[];
    swaps: {
        id: string;
        from_slot_id: string;
        to_slot_id: string;
        status: 'pending' | 'accepted';
    }[];
};
