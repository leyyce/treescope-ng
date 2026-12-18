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

export interface TrustLevel {
    id: string;
    name: string;
    description: string;
}

export interface User {
    id: string;
    username: string;
    first_name: string;
    last_name: string;
    step_length: number;
    trust_level?: number;
    trust_level_id?: string;
    trust_level_relation?: TrustLevel;
    trust_level_name?: string;
    trustLevel?: TrustLevel;
    trust_level_tier?: string;
    email: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;

    avatar?: string;
    roles?: Role[];
    trust_level_model?: TrustLevel;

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
    total_measurements_count?: number;
    approved_measurements_count?: number;
    pending_measurements_count?: number;
    rejected_measurements_count?: number;
    own_pending_measurements_count?: number;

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
    can_view_audit?: boolean;
    review_task?: MeasurementReviewTask | null;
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
    username?: string | null;
    user_role: string;
    vote: string;
    is_override: boolean;
    note: string | null;
    created_at: string;
}

export interface MeasurementReviewTask {
    submission_id: string;
    review_tiers: ReviewTier[];
    votes: ActiveVote[];
    current_user_vote: ActiveVote | null;
}

export interface RuleBreakdown {
    rule: string;
    weight: number;
    score: number;
    weighted_score: number;
    details: string | null;
}

export interface MeasurementAuditResult {
    submission_id: string;
    status: ValidationStatus;
    confidence_score: number;
    trust_delta: number;
    supersede_reason: string | null;
    created_at: string;
    thresholds: {
        auto_approve_min: number;
        manual_review_min: number;
    };
    breakdown: RuleBreakdown[];
    required_validations: ReviewTier[];
    votes: ActiveVote[];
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
    display_role?: string;
    is_admin_override_only?: boolean;
    can_access_qa_view?: boolean;
    can_validate_measurements?: boolean;
    peer_review_min_trust?: number;
}
