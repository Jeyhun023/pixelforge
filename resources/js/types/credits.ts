export type Credits = {
    balance: string;
    reserved: string;
    available: string;
    available_exact: string;
    available_nanos: number;
};

export type CreditTransaction = {
    id: number;
    type: 'purchase' | 'generation_charge';
    description: string | null;
    amount: string;
    amount_exact: string;
    is_credit: boolean;
    generation_prompt: string | null;
    created_at: string;
};
