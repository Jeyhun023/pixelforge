export type SpendAmounts = {
    charged: string;
    provider_cost: string;
    profit: string;
};

export type UserSpend = SpendAmounts & {
    id: number;
    name: string;
    email: string;
    generations: number;
};

export type DaySpend = SpendAmounts & {
    date: string;
    generations: number;
    pixelforge: { generations: number; cost: string } | null;
    matches: boolean | null;
    users: UserSpend[];
};

export type SpendReport = {
    days: DaySpend[];
    totals: SpendAmounts & {
        generations: number;
        pixelforge_cost: string | null;
        matches: boolean | null;
    };
    reconciliation: {
        available: boolean;
        error: string | null;
        mismatched_days: string[];
    };
};
