import { InertiaPaginator } from '@/components/inertia_paginator';
import LocationDisplay from '@/components/location-display';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { ValidationStatusBadge } from '@/components/validation-status-badge';
import { PanelViewProvider, usePanelView } from '@/contexts/panel-view-context';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type {
    BreadcrumbItem,
    MeasurementAuditResult,
    Paginator as PaginationType,
    Tree,
    TreeMeasurement,
    TreePhoto,
} from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Icon } from 'leaflet';
import {
    CheckCircle2,
    ClipboardCheck,
    Eye,
    FileSearch,
    Gauge,
    Loader2,
    Ruler,
    ShieldAlert,
    ThumbsDown,
    ThumbsUp,
    Undo2,
    XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import treeMarker from '../../../img/tree_marker.svg';

interface ShowTreeProps {
    tree: Tree;
    measurements: PaginationType<TreeMeasurement>;
    isQaView?: boolean;
    canAccessQaView?: boolean;
    statusFilter?: string;
    citizenFilter?: string;
}

interface MeasurementCardProps {
    treeId: string;
    measurement: TreeMeasurement;
}

function formatTierLabel(tier: string): string {
    return tier
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

const treeIcon = new Icon({
    iconUrl: treeMarker,
    iconRetinaUrl: treeMarker,
    iconSize: [40, 40],
    iconAnchor: [20, 40],
    popupAnchor: [0, -40],
});

function MeasurementCard({ treeId, measurement }: MeasurementCardProps) {
    const [currentPhotoIndex, setCurrentPhotoIndex] = useState(0);
    const [isTransitioning, setIsTransitioning] = useState(false);
    const [photos, setPhotos] = useState<TreePhoto[]>([]);
    const [withdrawing, setWithdrawing] = useState(false);
    const [overrideOpen, setOverrideOpen] = useState(false);
    const [overrideVote, setOverrideVote] = useState<'approve' | 'reject' | 'voided'>('approve');
    const [overrideNote, setOverrideNote] = useState('');
    const [overriding, setOverriding] = useState(false);
    const [voteOpen, setVoteOpen] = useState(false);
    const [voteNote, setVoteNote] = useState(measurement.review_task?.current_user_vote?.note ?? '');
    const [submittingVote, setSubmittingVote] = useState<'approve' | 'reject' | null>(null);
    const [auditOpen, setAuditOpen] = useState(false);
    const [auditLoading, setAuditLoading] = useState(false);
    const [auditError, setAuditError] = useState<string | null>(null);
    const [auditData, setAuditData] = useState<MeasurementAuditResult | null>(null);

    const reviewTask = measurement.review_task ?? null;
    const inlineApproveCount = reviewTask ? reviewTask.votes.filter((v) => v.vote === 'approve').length : 0;
    const inlineRejectCount = reviewTask ? reviewTask.votes.filter((v) => v.vote === 'reject').length : 0;

    const handleInlineVote = (vote: 'approve' | 'reject') => {
        if (!reviewTask) {
            return;
        }
        setSubmittingVote(vote);
        router.post(
            `/reviews/${reviewTask.submission_id}/votes`,
            {
                vote,
                note: voteNote.trim() !== '' ? voteNote.trim() : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setVoteOpen(false);
                },
                onFinish: () => setSubmittingVote(null),
            },
        );
    };

    const handleAuditOpenChange = async (open: boolean) => {
        setAuditOpen(open);
        if (!open) {
            return;
        }
        setAuditLoading(true);
        setAuditError(null);
        try {
            const response = await fetch(`/trees/${treeId}/measurements/${measurement.id}/audit`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const payload = await response.json();
            if (!response.ok) {
                setAuditError(payload.message || 'Unable to load validation audit details.');
                setAuditData(null);
            } else {
                setAuditData(payload as MeasurementAuditResult);
            }
        } catch {
            setAuditError('Network error while loading validation audit details.');
            setAuditData(null);
        } finally {
            setAuditLoading(false);
        }
    };

    const handleWithdraw = () => {
        setWithdrawing(true);
        router.patch(
            `/trees/${treeId}/measurements/${measurement.id}/withdraw`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setWithdrawing(false),
            },
        );
    };

    const handleOverride = () => {
        setOverriding(true);
        router.patch(
            `/trees/${treeId}/measurements/${measurement.id}/override`,
            {
                vote: overrideVote,
                note: overrideNote.trim() !== '' ? overrideNote.trim() : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOverrideOpen(false);
                    setOverrideNote('');
                },
                onFinish: () => setOverriding(false),
            },
        );
    };

    useEffect(() => {
        // Filter out measurements without photos
        if (measurement.tree_photos && measurement.tree_photos.length > 0) {
            setPhotos(measurement.tree_photos);
        }
    }, [measurement]);

    const navigatePhoto = (direction: 'prev' | 'next') => {
        setIsTransitioning(true);
        setTimeout(() => {
            setCurrentPhotoIndex((prevIndex) => {
                if (direction === 'next') {
                    return (prevIndex + 1) % photos.length;
                } else {
                    return (prevIndex - 1 + photos.length) % photos.length;
                }
            });
            setIsTransitioning(false);
        }, 300); // Transition duration
    };

    const formatDate = (dateString: string) => {
        return new Date(dateString).toLocaleDateString();
    };

    return (
        <div className="rounded-md border bg-card p-4 shadow-sm">
            <div className="mb-4 flex flex-col space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2 pb-1">
                    <ValidationStatusBadge status={measurement.validation_status} />
                    {measurement.confidence_score !== null && measurement.confidence_score !== undefined && (
                        <Badge variant="secondary" className="gap-1 font-mono text-xs">
                            <Gauge className="h-3 w-3" />
                            <span>Score: {Number(measurement.confidence_score).toFixed(1)}%</span>
                        </Badge>
                    )}
                </div>
                <div className="flex justify-between">
                    <span>
                        <p className="text-sm">Measured by</p>
                        <h4 className="font-medium">{measurement.user?.username}</h4>
                    </span>
                    <span className="text-sm text-muted-foreground">{formatDate(measurement.created_at)}</span>
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <h4 className="text-sm font-medium">Height</h4>
                        <p className="text-sm">{measurement.height} m</p>
                    </div>
                    <div>
                        <h4 className="text-sm font-medium">Inclination</h4>
                        <p className="text-sm">{measurement.inclination}°</p>
                    </div>
                    <div>
                        <h4 className="text-sm font-medium">Trunk Diameter</h4>
                        <p className="text-sm">{measurement.trunk_diameter} cm</p>
                    </div>
                </div>
                <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <Ruler className="h-3.5 w-3.5" />
                    <span>Distance: {measurement.step_length_measured ? 'Physically measured' : 'Estimated'}</span>
                </div>
                <div>
                    <h4 className="text-sm font-medium">Notes</h4>
                    <p className="text-sm text-muted-foreground h-16 overflow-y-auto">
                        {measurement.note || <span className="text-muted-foreground/50">No notes available</span>}
                    </p>
                </div>
            </div>

            {photos.length > 0 && (
                <div className="relative mt-4 overflow-hidden rounded-md">
                    <div
                        className={`relative aspect-video w-full overflow-hidden rounded-md bg-muted transition-opacity duration-500 ${
                            isTransitioning ? 'opacity-0' : 'opacity-100'
                        }`}
                    >
                        <img
                            src={photos[currentPhotoIndex].url}
                            alt={`Tree photo ${currentPhotoIndex + 1}`}
                            className="h-full w-full object-cover"
                        />

                        {/* Navigation buttons */}
                        {photos.length > 1 && (
                            <>
                                {/* Left button - hide if at first photo */}
                                {currentPhotoIndex > 0 && (
                                    <button
                                        onClick={() => navigatePhoto('prev')}
                                        className="absolute left-2 top-1/2 -translate-y-1/2 flex h-8 w-8 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/70"
                                        aria-label="Previous photo"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M15 18l-6-6 6-6" />
                                        </svg>
                                    </button>
                                )}

                                {/* Right button - hide if at last photo */}
                                {currentPhotoIndex < photos.length - 1 && (
                                    <button
                                        onClick={() => navigatePhoto('next')}
                                        className="absolute right-2 top-1/2 -translate-y-1/2 flex h-8 w-8 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/70"
                                        aria-label="Next photo"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M9 18l6-6-6-6" />
                                        </svg>
                                    </button>
                                )}
                            </>
                        )}
                    </div>
                    {photos.length > 1 && (
                        <div className="absolute bottom-2 left-0 right-0 flex justify-center space-x-1">
                            {photos.map((_, index) => (
                                <button
                                    key={index}
                                    className={`h-1.5 w-1.5 rounded-full ${
                                        index === currentPhotoIndex ? 'bg-primary' : 'bg-muted-foreground/30'
                                    }`}
                                    onClick={() => setCurrentPhotoIndex(index)}
                                />
                            ))}
                        </div>
                    )}
                </div>
            )}

            {(measurement.can_withdraw || measurement.can_override || measurement.can_view_audit || reviewTask !== null) && (
                <div className="mt-4 flex flex-wrap items-center justify-end gap-2 border-t pt-3">
                    {reviewTask !== null && (
                        <Dialog open={voteOpen} onOpenChange={setVoteOpen}>
                            <DialogTrigger asChild>
                                <Button type="button" size="sm" variant={reviewTask.current_user_vote ? 'secondary' : 'default'}>
                                    <ClipboardCheck className="mr-1.5 h-3.5 w-3.5" />
                                    {reviewTask.current_user_vote
                                        ? `Voted (${reviewTask.current_user_vote.vote})`
                                        : 'Review & Vote'}
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Review Measurement</DialogTitle>
                                    <DialogDescription>
                                        Cast your governance vote directly on this pending submission via Winnow.
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="space-y-4 py-2">
                                    <div className="flex flex-wrap gap-1.5">
                                        {reviewTask.review_tiers.map((tier) => (
                                            <Badge key={tier.review_tier} variant="outline" className="text-xs">
                                                {formatTierLabel(tier.review_tier)} (threshold {tier.threshold_score})
                                            </Badge>
                                        ))}
                                    </div>

                                    <div className="rounded-md border bg-muted/50 p-3 text-xs">
                                        <p className="font-medium">
                                            Active Votes: {inlineApproveCount} approve · {inlineRejectCount} reject
                                        </p>
                                        {reviewTask.current_user_vote && (
                                            <p className="mt-1 text-blue-700 dark:text-blue-300">
                                                You previously voted <strong className="capitalize">{reviewTask.current_user_vote.vote}</strong>.
                                                Submitting again replaces your previous vote (latest-wins).
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`inline-vote-note-${measurement.id}`}>Review Note (optional)</Label>
                                        <Textarea
                                            id={`inline-vote-note-${measurement.id}`}
                                            placeholder="Optional note (e.g., photo clarity, measurement plausibility)..."
                                            value={voteNote}
                                            onChange={(e) => setVoteNote(e.target.value.substring(0, 1000))}
                                            className="h-24"
                                            disabled={submittingVote !== null}
                                        />
                                    </div>
                                </div>

                                <DialogFooter className="gap-2 sm:gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="border-red-500/40 text-red-700 hover:bg-red-500/10 hover:text-red-800 dark:text-red-300"
                                        disabled={submittingVote !== null}
                                        onClick={() => handleInlineVote('reject')}
                                    >
                                        <ThumbsDown className="mr-1.5 h-4 w-4" />
                                        {submittingVote === 'reject' ? 'Submitting...' : 'Reject'}
                                    </Button>
                                    <Button
                                        type="button"
                                        className="bg-emerald-600 text-white hover:bg-emerald-700"
                                        disabled={submittingVote !== null}
                                        onClick={() => handleInlineVote('approve')}
                                    >
                                        <ThumbsUp className="mr-1.5 h-4 w-4" />
                                        {submittingVote === 'approve' ? 'Submitting...' : 'Approve'}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    )}

                    {measurement.can_view_audit && (
                        <Dialog open={auditOpen} onOpenChange={(open) => void handleAuditOpenChange(open)}>
                            <DialogTrigger asChild>
                                <Button type="button" variant="outline" size="sm">
                                    <FileSearch className="mr-1.5 h-3.5 w-3.5" />
                                    Score &amp; Audit
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
                                <DialogHeader>
                                    <DialogTitle>Validation Score &amp; Audit Trail</DialogTitle>
                                    <DialogDescription>
                                        Live rule breakdown and review/override vote history retrieved from Winnow.
                                    </DialogDescription>
                                </DialogHeader>

                                {auditLoading ? (
                                    <div className="flex items-center justify-center gap-2 py-8 text-sm text-muted-foreground">
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                        Loading validation details...
                                    </div>
                                ) : auditError ? (
                                    <div className="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
                                        {auditError}
                                    </div>
                                ) : auditData ? (
                                    <div className="space-y-4 py-1 text-sm">
                                        <div className="grid grid-cols-2 gap-3 rounded-md border bg-muted/40 p-3 text-xs sm:grid-cols-4">
                                            <div>
                                                <p className="text-muted-foreground">Status</p>
                                                <div className="mt-1">
                                                    <ValidationStatusBadge status={auditData.status} />
                                                </div>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground">Confidence Score</p>
                                                <p className="mt-1 font-mono text-sm font-semibold">
                                                    {Number(auditData.confidence_score).toFixed(1)}%
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground">Trust Delta</p>
                                                <p className="mt-1 font-mono text-sm font-semibold">
                                                    {auditData.trust_delta > 0 ? `+${auditData.trust_delta}` : auditData.trust_delta}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground">Thresholds</p>
                                                <p className="mt-1 font-mono text-xs">
                                                    Review ≥ {auditData.thresholds.manual_review_min} · Auto ≥{' '}
                                                    {auditData.thresholds.auto_approve_min}
                                                </p>
                                            </div>
                                        </div>

                                        {auditData.supersede_reason && (
                                            <p className="text-xs text-muted-foreground">
                                                Latest transition reason:{' '}
                                                <span className="font-mono font-medium text-foreground">
                                                    {auditData.supersede_reason}
                                                </span>
                                            </p>
                                        )}

                                        {/* Per-rule Score Breakdown */}
                                        <div className="space-y-2">
                                            <h4 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                Score Breakdown ({auditData.breakdown.length} rules)
                                            </h4>
                                            {auditData.breakdown.length > 0 ? (
                                                <div className="divide-y rounded-md border">
                                                    {auditData.breakdown.map((rule) => (
                                                        <div key={rule.rule} className="space-y-1 p-2.5 text-xs">
                                                            <div className="flex items-center justify-between gap-2">
                                                                <span className="font-medium">{formatTierLabel(rule.rule)}</span>
                                                                <span className="font-mono text-muted-foreground">
                                                                    +{Number(rule.weighted_score).toFixed(1)} pts (score{' '}
                                                                    {Number(rule.score).toFixed(2)} × weight {Number(rule.weight).toFixed(2)})
                                                                </span>
                                                            </div>
                                                            {rule.details && (
                                                                <p className="text-muted-foreground">{rule.details}</p>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            ) : (
                                                <p className="text-xs text-muted-foreground">No per-rule breakdown available.</p>
                                            )}
                                        </div>

                                        {/* Votes & Overrides */}
                                        <div className="space-y-2">
                                            <h4 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                Review Votes &amp; Overrides ({auditData.votes.length})
                                            </h4>
                                            {auditData.votes.length > 0 ? (
                                                <div className="divide-y rounded-md border">
                                                    {auditData.votes.map((vote) => (
                                                        <div
                                                            key={`${vote.user_id}-${vote.created_at}`}
                                                            className="space-y-1 p-2.5 text-xs"
                                                        >
                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                <div className="flex items-center gap-1.5">
                                                                    {vote.vote === 'approve' ? (
                                                                        <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                                                                    ) : (
                                                                        <XCircle className="h-3.5 w-3.5 text-red-600" />
                                                                    )}
                                                                    <span className="font-medium">
                                                                        {vote.username || vote.user_id.slice(0, 8)}
                                                                    </span>
                                                                    <Badge variant="outline" className="text-[10px] capitalize">
                                                                        {vote.user_role}
                                                                    </Badge>
                                                                    {vote.is_override && (
                                                                        <Badge variant="destructive" className="text-[10px]">
                                                                            Admin Override
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                                <span className="capitalize text-muted-foreground">
                                                                    {vote.vote} · {new Date(vote.created_at).toLocaleString()}
                                                                </span>
                                                            </div>
                                                            {vote.note && (
                                                                <p className="text-muted-foreground">Note: {vote.note}</p>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            ) : (
                                                <p className="text-xs text-muted-foreground">
                                                    No manual votes or admin overrides recorded for this submission.
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                ) : null}

                                <DialogFooter>
                                    <Button type="button" variant="outline" onClick={() => setAuditOpen(false)}>
                                        Close
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    )}

                    {measurement.can_withdraw && (
                        <AlertDialog>
                            <AlertDialogTrigger asChild>
                                <Button type="button" variant="outline" size="sm" disabled={withdrawing}>
                                    <Undo2 className="mr-1.5 h-3.5 w-3.5" />
                                    {withdrawing ? 'Withdrawing...' : 'Withdraw'}
                                </Button>
                            </AlertDialogTrigger>
                            <AlertDialogContent>
                                <AlertDialogHeader>
                                    <AlertDialogTitle>Withdraw pending measurement?</AlertDialogTitle>
                                    <AlertDialogDescription>
                                        This will withdraw your pending submission from the review queue and mark it as voided. This
                                        action cannot be undone.
                                    </AlertDialogDescription>
                                </AlertDialogHeader>
                                <AlertDialogFooter>
                                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                                    <AlertDialogAction onClick={handleWithdraw} disabled={withdrawing}>
                                        Confirm Withdraw
                                    </AlertDialogAction>
                                </AlertDialogFooter>
                            </AlertDialogContent>
                        </AlertDialog>
                    )}

                    {measurement.can_override && (
                        <Dialog open={overrideOpen} onOpenChange={setOverrideOpen}>
                            <DialogTrigger asChild>
                                <Button type="button" variant="secondary" size="sm">
                                    <ShieldAlert className="mr-1.5 h-3.5 w-3.5" />
                                    Admin Override
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Admin Override</DialogTitle>
                                    <DialogDescription>
                                        Force this submission into a terminal state. Overriding a finalized measurement may trigger an
                                        automatic trust-level adjustment via Winnow.
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="space-y-4 py-2">
                                    <div className="rounded-md border bg-muted/50 p-3 text-xs">
                                        <p>
                                            <span className="font-medium">Submitter:</span> {measurement.user?.username || 'Unknown'}
                                            {measurement.user?.trust_level !== undefined && (
                                                <span> (Current Trust Level: {measurement.user.trust_level})</span>
                                            )}
                                        </p>
                                        <p className="mt-1">
                                            <span className="font-medium">Current Status:</span> {measurement.validation_status}
                                        </p>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`override-vote-${measurement.id}`}>Decision</Label>
                                        <Select
                                            value={overrideVote}
                                            onValueChange={(value) => setOverrideVote(value as 'approve' | 'reject' | 'voided')}
                                        >
                                            <SelectTrigger id={`override-vote-${measurement.id}`}>
                                                <SelectValue placeholder="Select decision" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="approve">Approve</SelectItem>
                                                <SelectItem value="reject">Reject</SelectItem>
                                                <SelectItem value="voided">Void</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`override-note-${measurement.id}`}>Reason (optional)</Label>
                                        <Textarea
                                            id={`override-note-${measurement.id}`}
                                            placeholder="Audit note explaining this override..."
                                            value={overrideNote}
                                            onChange={(e) => setOverrideNote(e.target.value.substring(0, 1000))}
                                            className="h-24"
                                        />
                                    </div>
                                </div>

                                <DialogFooter>
                                    <Button type="button" variant="outline" onClick={() => setOverrideOpen(false)} disabled={overriding}>
                                        Cancel
                                    </Button>
                                    <Button type="button" onClick={handleOverride} disabled={overriding}>
                                        {overriding ? 'Applying...' : 'Apply Override'}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    )}
                </div>
            )}
        </div>
    );
}

const STATUS_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'approved', label: 'Approved' },
    { value: 'pending_review', label: 'Pending Review' },
    { value: 'rejected', label: 'Rejected' },
    { value: 'voided', label: 'Voided' },
    { value: 'unsubmitted', label: 'Unsubmitted' },
] as const;

const CITIZEN_FILTERS = [
    { value: 'all', label: 'All Visible' },
    { value: 'approved', label: 'Approved' },
    { value: 'pending_review', label: 'Pending Review' },
    { value: 'mine', label: 'My Submissions' },
] as const;

function ShowTreeContent({
    tree,
    measurements,
    isQaView = false,
    canAccessQaView = false,
    statusFilter = 'all',
    citizenFilter = 'all',
}: ShowTreeProps) {
    const { hasPermissions } = usePermissions();
    const { currentView } = usePanelView();

    const mapBreadcrumb =
        currentView.id === 'expert'
            ? { title: 'QA Tree Map', href: '/expert/tree-map' }
            : currentView.id === 'admin'
              ? { title: 'QA Tree Map', href: '/tree-map?mode=qa' }
              : { title: 'Tree Map', href: '/tree-map' };

    const breadcrumbs: BreadcrumbItem[] = [
        mapBreadcrumb,
        {
            title: 'Tree Details',
            href: isQaView ? `/trees/${tree.id}?view=qa` : `/trees/${tree.id}`,
        },
    ];

    const handleStatusFilterChange = (status: string) => {
        router.get(
            `/trees/${tree.id}`,
            status === 'all' ? { view: 'qa' } : { view: 'qa', status },
            { preserveScroll: true, preserveState: true, only: ['measurements', 'statusFilter', 'isQaView'] },
        );
    };

    const handleCitizenFilterChange = (filter: string) => {
        router.get(
            `/trees/${tree.id}`,
            filter === 'all' ? {} : { filter },
            { preserveScroll: true, preserveState: true, only: ['measurements', 'citizenFilter', 'isQaView'] },
        );
    };

    const handleViewModeToggle = (targetQaView: boolean) => {
        router.get(
            `/trees/${tree.id}`,
            targetQaView ? { view: 'qa' } : {},
            { preserveScroll: true, preserveState: true, only: ['measurements', 'statusFilter', 'citizenFilter', 'isQaView'] },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tree Details" />
            <div className="flex h-full w-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card className="w-full">
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle>Tree Details</CardTitle>
                            <CardDescription>View details about this tree.</CardDescription>
                        </div>
                        {hasPermissions('create measurement') && (
                            <Button asChild className="ml-auto">
                                <Link href={`/trees/${tree.id}/measurements/create`}>Add a measurement</Link>
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-6">
                            {/* Tree Species */}
                            <div className="space-y-2">
                                <h3 className="text-lg font-medium">Tree Species</h3>
                                <div className="rounded-md border bg-muted/50 p-4">
                                    <div className="text-sm font-medium">{tree.tree_species?.name || 'Unknown'}</div>
                                    {tree.tree_species?.scientific_name && (
                                        <div className="text-sm text-muted-foreground italic">{tree.tree_species.scientific_name}</div>
                                    )}
                                    {tree.tree_species?.description && (
                                        <div className="mt-2 text-sm text-muted-foreground">{tree.tree_species.description}</div>
                                    )}
                                </div>
                            </div>

                            {/* Tree Condition */}
                            <div className="space-y-2">
                                <h3 className="text-lg font-medium">Tree Condition</h3>
                                <div className="rounded-md border bg-muted/50 p-4">
                                    <div className="text-sm font-medium">{tree.tree_condition?.name || 'Unknown'}</div>
                                    {tree.tree_condition?.description && (
                                        <div className="mt-2 text-sm text-muted-foreground">{tree.tree_condition.description}</div>
                                    )}
                                </div>
                            </div>

                            {/* Location */}
                            <div className="space-y-2">
                                <h3 className="text-lg font-medium">Location</h3>
                                <div className="rounded-md border bg-muted/50 p-4" style={{ height: '400px' }}>
                                    <LocationDisplay
                                        lat={tree.location.coordinates[1]}
                                        lng={tree.location.coordinates[0]}
                                        customMarkerIcon={treeIcon}
                                    />
                                </div>
                            </div>

                            {/* Added By */}
                            <div className="space-y-2">
                                <h3 className="text-lg font-medium">Added Information</h3>
                                <div className="rounded-md border bg-muted/50 p-4">
                                    <div className="text-sm">Added by: {tree.user?.username || 'Unknown'}</div>
                                    <div className="text-sm text-muted-foreground">{new Date(tree.created_at).toLocaleDateString()}</div>
                                </div>
                            </div>

                            {/* Measurements */}
                            <div id="measurements-section" className="space-y-3">
                                <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h3 className="text-lg font-medium">Measurements</h3>
                                            {isQaView && (
                                                <Badge variant="secondary" className="text-xs">
                                                    QA Inspector View
                                                </Badge>
                                            )}
                                        </div>
                                        {!isQaView && (
                                            <p className="text-xs text-muted-foreground">
                                                Showing verified community measurements, your own submissions, and any pending items eligible
                                                for your review.
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {canAccessQaView && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="h-7 px-2.5 text-xs"
                                                onClick={() => handleViewModeToggle(!isQaView)}
                                            >
                                                <Eye className="mr-1.5 h-3.5 w-3.5" />
                                                {isQaView ? 'Switch to Citizen View' : 'Switch to QA View'}
                                            </Button>
                                        )}
                                        {isQaView ? (
                                            <div className="flex flex-wrap gap-1.5">
                                                {STATUS_FILTERS.map((filter) => (
                                                    <Button
                                                        key={filter.value}
                                                        type="button"
                                                        size="sm"
                                                        variant={statusFilter === filter.value ? 'default' : 'outline'}
                                                        className="h-7 px-2.5 text-xs"
                                                        onClick={() => handleStatusFilterChange(filter.value)}
                                                    >
                                                        {filter.label}
                                                    </Button>
                                                ))}
                                            </div>
                                        ) : (
                                            <div className="flex flex-wrap gap-1.5">
                                                {CITIZEN_FILTERS.map((filter) => (
                                                    <Button
                                                        key={filter.value}
                                                        type="button"
                                                        size="sm"
                                                        variant={citizenFilter === filter.value ? 'default' : 'outline'}
                                                        className="h-7 px-2.5 text-xs"
                                                        onClick={() => handleCitizenFilterChange(filter.value)}
                                                    >
                                                        {filter.label}
                                                    </Button>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </div>
                                {measurements.total > 0 ? (
                                    <div className="space-y-4">
                                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                                            {measurements.data.map((measurement: TreeMeasurement) => (
                                                <MeasurementCard key={measurement.id} treeId={tree.id} measurement={measurement} />
                                            ))}
                                        </div>

                                        {measurements.total > 1 && (
                                            <InertiaPaginator
                                                paginator={measurements}
                                                only={['measurements']}
                                                scrollTarget="measurements-section"
                                            />
                                        )}
                                    </div>
                                ) : (
                                    <div className="rounded-md border bg-muted/50 p-4">
                                        <div className="text-sm text-muted-foreground">No measurements available for this tree.</div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

export default function ShowTree(props: ShowTreeProps) {
    return (
        <PanelViewProvider>
            <ShowTreeContent {...props} />
        </PanelViewProvider>
    );
}
