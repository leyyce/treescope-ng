import { Badge } from '@/components/ui/badge';
import type { ValidationStatus } from '@/types';
import { Ban, CheckCircle2, Clock, CloudOff, XCircle } from 'lucide-react';
import type { ComponentType } from 'react';

interface ValidationStatusBadgeProps {
    status?: ValidationStatus | string | null;
}

const STATUS_CONFIG: Record<
    ValidationStatus,
    {
        label: string;
        className: string;
        Icon: ComponentType<{ className?: string }>;
    }
> = {
    approved: {
        label: 'Approved',
        className: 'border-emerald-500/30 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
        Icon: CheckCircle2,
    },
    pending_review: {
        label: 'Pending Review',
        className: 'border-amber-500/30 bg-amber-500/15 text-amber-700 dark:text-amber-300',
        Icon: Clock,
    },
    rejected: {
        label: 'Rejected',
        className: 'border-red-500/30 bg-red-500/15 text-red-700 dark:text-red-300',
        Icon: XCircle,
    },
    voided: {
        label: 'Voided',
        className: 'border-muted-foreground/30 bg-muted text-muted-foreground',
        Icon: Ban,
    },
    unsubmitted: {
        label: 'Unsubmitted',
        className: 'border-slate-400/40 bg-slate-500/10 text-slate-700 dark:text-slate-300',
        Icon: CloudOff,
    },
};

export function ValidationStatusBadge({ status }: ValidationStatusBadgeProps) {
    const key = (status && status in STATUS_CONFIG ? status : 'unsubmitted') as ValidationStatus;
    const { label, className, Icon } = STATUS_CONFIG[key];

    return (
        <Badge variant="outline" className={className}>
            <Icon className="h-3 w-3" />
            <span>{label}</span>
        </Badge>
    );
}
