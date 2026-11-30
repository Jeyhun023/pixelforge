export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type TokenCounts = {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
};

export type Generation = {
    id: string;
    status: GenerationStatus;
    status_label: string;
    is_final: boolean;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimated_charge: string;
    estimated_charge_exact: string;
    max_charge: string;
    charge: string | null;
    charge_exact: string | null;
    tokens: TokenCounts | null;
    error: { code: string; message: string | null } | null;
    image_url: string | null;
    image_expired: boolean;
    created_at: string;
    completed_at: string | null;
};

export type EstimateScenario = {
    charge: string;
    charge_exact: string;
    tokens: TokenCounts;
};

export type CostEstimate = {
    typical: EstimateScenario;
    maximum: EstimateScenario & { charge_nanos: number };
    rates: Record<keyof TokenCounts, string>;
};

export type Option = {
    value: string;
    label: string;
    hint?: string;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        links: PaginationLink[];
    };
};
