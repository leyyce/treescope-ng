import { LucideIcon } from 'lucide-react';
import type { Config } from 'ziggy-js';

export interface Paginator<T> {
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
    current_page_url: string;
    first_page_url: string;
    last_page_url: string;
    next_page_url: string;
    prev_page_url: string;
    path: string;
    from: number;
    to: number;
    links: {
        url: string | undefined;
        label: string;
        active: boolean;
    }[];
    data: T[];
}

export interface Auth {
    user: User;
    roles: string[];
    permissions: string[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    // Optional permissions required to access this item
    requiredPermissions?: string | string[];
    // Optional roles required to access this item
    requiredRoles?: string | string[];
    // Optional mix of permissions and roles required to access this item
    requiredMixed?: string | string[];
}

export type ValidationStatus = 'unsubmitted' | 'pending_review' | 'approved' | 'rejected' | 'voided';

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    ziggy: Config & { location: string };
    flash?: FlashMessages;
    sidebarOpen: boolean;

    [key: string]: unknown;
}

interface Permission {
    id: string;
    name: string;
    created_at: string;
    updated_at: string;

    [key: string]: unknown;
}

interface Role {
    id: string;
    name: string;
    created_at: string;
    updated_at: string;

    permissions?: Permission[];

    [key: string]: unknown;
}

export interface User {
    id: number;
    username: string;
    first_name: string;
    last_name: string;
    step_length: number;
    trust_level?: number;
    email: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;

    avatar?: string;
    roles?: Role[];

    [key: string]: unknown;
}

export interface Tree {
    id: string;
    user_id: string;
    tree_species_id: string;
    tree_condition_id: string;
    location: {
        type: string;
        coordinates: [number, number]; // [longitude, latitude]
    };
    created_at: string;
    updated_at: string;

    user?: User;
    tree_species?: TreeSpecies;
    tree_condition?: TreeCondition;
    tree_measurements?: TreeMeasurement[];
    tree_photos?: TreePhoto[];

    [key: string]: unknown;
}

export interface TreeSpecies {
    id: string;
    name: string;
    scientific_name: string | null;
    description: string;
    a: number | null;
    b: number | null;
    c: number | null;
    d: number | null;
    e: number | null;
    f: number | null;
    g: number | null;
    created_at: string;
    updated_at: string;

    [key: string]: unknown;
}

export interface TreeCondition {
    id: string;
    name: string;
    description: string;

    [key: string]: unknown;
}

export interface TreeMeasurement {
    id: string;
    tree_id: string;
    user_id: string;
    height: number | string;
    inclination: number;
    trunk_diameter: number;
    step_length_measured: boolean;
    winnow_submission_id: string | null;
    validation_status: ValidationStatus;
    confidence_score: number | null;
    winnow_status_updated_at: string | null;
    note: string | null;
    can_withdraw?: boolean;
    can_override?: boolean;
    created_at: string;
    updated_at: string;

    tree?: Tree;
    user?: User;
    tree_photos?: TreePhoto[];

    [key: string]: unknown;
}

export interface TreePhoto {
    id: string;
    tree_measurement_id: string;
    user_id: string;
    path: string;
    url: string;
    note: string | null;
    created_at: string;
    updated_at: string;

    [key: string]: unknown;
}

export interface ReviewTier {
    review_tier: string;
    threshold_score: number;
    blocked_roles: string[];
}

export interface ActiveVote {
    user_id: string;
    user_role: string;
    vote: string;
    is_override: boolean;
    note: string | null;
    created_at: string;
}

export interface ReviewTask {
    submission_id: string;
    entity_id: string;
    measurement_id: string;
    confidence_score: number;
    submitted_at: string;
    review_tiers: ReviewTier[];
    votes: ActiveVote[];
    current_user_vote: ActiveVote | null;
    measurement: TreeMeasurement;
}

export interface ReviewPagination {
    total: number;
    page: number;
    per_page: number;
    last_page: number;
}

export interface ReviewerContext {
    trust_level: number;
    trust_tier: string;
    winnow_role: string;
}
