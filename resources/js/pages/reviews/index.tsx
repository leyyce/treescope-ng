import { InertiaPaginator } from '@/components/inertia_paginator';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { PanelViewProvider, usePanelView } from '@/contexts/panel-view-context';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Paginator, ReviewerContext, ReviewTask } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    ExternalLink,
    Gauge,
    RefreshCw,
    Ruler,
    ShieldCheck,
    ThumbsDown,
    ThumbsUp,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface ReviewQueueProps {
    tasks: Paginator<ReviewTask>;
    availableTiers: string[];
    selectedTier: string | null;
    reviewerContext: ReviewerContext;
    serviceUnavailable: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Review Queue',
        href: '/reviews',
    },
];

function formatTierLabel(tier: string): string {
    return tier
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

function ReviewTaskCard({ task, openInQaView = false }: { task: ReviewTask; openInQaView?: boolean }) {
    const [photoIndex, setPhotoIndex] = useState(0);
    const [note, setNote] = useState(task.current_user_vote?.note ?? '');
    const [submittingVote, setSubmittingVote] = useState<'approve' | 'reject' | null>(null);

    const { measurement } = task;
    const photos = measurement.tree_photos ?? [];
    const currentPhoto = photos[photoIndex];

    const approveCount = task.votes.filter((v) => v.vote === 'approve').length;
    const rejectCount = task.votes.filter((v) => v.vote === 'reject').length;

    const handleVote = (vote: 'approve' | 'reject') => {
        setSubmittingVote(vote);
        router.post(
            `/reviews/${task.submission_id}/votes`,
            {
                vote,
                note: note.trim() !== '' ? note.trim() : null,
            },
            {
                preserveScroll: true,
                onFinish: () => setSubmittingVote(null),
            },
        );
    };

    return (
        <Card className="flex flex-col">
            <CardHeader className="space-y-2 pb-3">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <CardTitle className="text-base">{measurement.tree?.tree_species?.name || 'Unknown Species'}</CardTitle>
                        {measurement.tree?.tree_species?.scientific_name && (
                            <CardDescription className="italic">{measurement.tree.tree_species.scientific_name}</CardDescription>
                        )}
                    </div>
                    <Badge variant="secondary" className="gap-1 font-mono text-xs">
                        <Gauge className="h-3 w-3" />
                        <span>Score: {Number(task.confidence_score).toFixed(1)}%</span>
                    </Badge>
                </div>

                <div className="flex flex-wrap items-center gap-1.5">
                    {task.review_tiers.map((tier) => (
                        <Badge key={tier.review_tier} variant="outline" className="text-xs">
                            {formatTierLabel(tier.review_tier)} (threshold {tier.threshold_score})
                        </Badge>
                    ))}
                </div>

                <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span>Submitted by {measurement.user?.username || 'Unknown'}</span>
                    <span>{new Date(task.submitted_at).toLocaleDateString()}</span>
                </div>
            </CardHeader>

            <CardContent className="flex-1 space-y-4">
                {/* Photos */}
                {photos.length > 0 && currentPhoto && (
                    <div className="space-y-1.5">
                        <div className="relative aspect-video w-full overflow-hidden rounded-md bg-muted">
                            <img
                                src={currentPhoto.url}
                                alt={`Measurement photo ${photoIndex + 1}`}
                                className="h-full w-full object-cover"
                            />
                            {photos.length > 1 && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => setPhotoIndex((i) => (i - 1 + photos.length) % photos.length)}
                                        className="absolute top-1/2 left-2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/70"
                                        aria-label="Previous photo"
                                    >
                                        <ChevronLeft className="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setPhotoIndex((i) => (i + 1) % photos.length)}
                                        className="absolute top-1/2 right-2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/70"
                                        aria-label="Next photo"
                                    >
                                        <ChevronRight className="h-4 w-4" />
                                    </button>
                                    <span className="absolute right-2 bottom-2 rounded bg-black/60 px-1.5 py-0.5 text-xs text-white">
                                        {photoIndex + 1} / {photos.length}
                                    </span>
                                </>
                            )}
                        </div>
                        {currentPhoto.note && <p className="text-xs text-muted-foreground">{currentPhoto.note}</p>}
                    </div>
                )}

                {/* Measurement Metrics */}
                <div className="grid grid-cols-3 gap-2 rounded-md border bg-muted/40 p-3 text-center">
                    <div>
                        <p className="text-xs text-muted-foreground">Height</p>
                        <p className="text-sm font-semibold">{measurement.height} m</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">Inclination</p>
                        <p className="text-sm font-semibold">{measurement.inclination}°</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">DBH</p>
                        <p className="text-sm font-semibold">{measurement.trunk_diameter} cm</p>
                    </div>
                </div>

                <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span className="inline-flex items-center gap-1">
                        <Ruler className="h-3.5 w-3.5" />
                        Distance: {measurement.step_length_measured ? 'Physically measured' : 'Estimated'}
                    </span>
                    <Link
                        href={openInQaView ? `/trees/${task.entity_id}?view=qa` : `/trees/${task.entity_id}`}
                        className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                    >
                        View Tree
                        <ExternalLink className="h-3 w-3" />
                    </Link>
                </div>

                {measurement.note && (
                    <div className="rounded-md bg-muted/50 p-2.5 text-xs text-muted-foreground">
                        <span className="font-medium text-foreground">Submitter note: </span>
                        {measurement.note}
                    </div>
                )}

                {/* Current Votes */}
                <div className="space-y-1.5 rounded-md border p-2.5">
                    <div className="flex items-center justify-between text-xs">
                        <span className="font-medium">Active Votes ({task.votes.length})</span>
                        <span className="text-muted-foreground">
                            {approveCount} approve · {rejectCount} reject
                        </span>
                    </div>
                    {task.votes.length > 0 ? (
                        <ul className="space-y-1">
                            {task.votes.map((vote) => (
                                <li key={`${vote.user_id}-${vote.created_at}`} className="flex items-center justify-between text-xs">
                                    <span className="inline-flex items-center gap-1">
                                        {vote.vote === 'approve' ? (
                                            <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                                        ) : (
                                            <XCircle className="h-3.5 w-3.5 text-red-600" />
                                        )}
                                        <span className="capitalize">{vote.user_role}</span>
                                        {vote.note && <span className="truncate text-muted-foreground">— {vote.note}</span>}
                                    </span>
                                    <span className="capitalize text-muted-foreground">{vote.vote}</span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-xs text-muted-foreground">No votes cast yet.</p>
                    )}
                </div>

                {task.current_user_vote && (
                    <div className="rounded-md border border-blue-500/30 bg-blue-500/10 px-3 py-2 text-xs text-blue-800 dark:text-blue-200">
                        You already voted <strong className="capitalize">{task.current_user_vote.vote}</strong>. Casting a new vote will
                        replace your previous decision (latest-wins).
                    </div>
                )}

                {/* Vote Note Input */}
                <Textarea
                    placeholder="Optional review note (e.g., photo clarity, plausibility check)..."
                    value={note}
                    onChange={(e) => setNote(e.target.value.substring(0, 1000))}
                    className="h-16 resize-none text-xs"
                    disabled={submittingVote !== null}
                />
            </CardContent>

            <CardFooter className="grid grid-cols-2 gap-2 pt-0">
                <Button
                    type="button"
                    variant="outline"
                    className="border-red-500/40 text-red-700 hover:bg-red-500/10 hover:text-red-800 dark:text-red-300"
                    disabled={submittingVote !== null}
                    onClick={() => handleVote('reject')}
                >
                    <ThumbsDown className="mr-1.5 h-4 w-4" />
                    {submittingVote === 'reject' ? 'Submitting...' : 'Reject'}
                </Button>
                <Button
                    type="button"
                    className="bg-emerald-600 text-white hover:bg-emerald-700"
                    disabled={submittingVote !== null}
                    onClick={() => handleVote('approve')}
                >
                    <ThumbsUp className="mr-1.5 h-4 w-4" />
                    {submittingVote === 'approve' ? 'Submitting...' : 'Approve'}
                </Button>
            </CardFooter>
        </Card>
    );
}

function ReviewQueueContent({ tasks, availableTiers, selectedTier, reviewerContext, serviceUnavailable }: ReviewQueueProps) {
    const { currentView } = usePanelView();
    const openTreesInQaView = (reviewerContext.can_access_qa_view ?? false) && currentView.id !== 'user';

    const handleTierChange = (tier: string | null) => {
        const params: Record<string, string | number> = {
            per_page: tasks.per_page,
        };
        if (tier !== null) {
            params.review_tier = tier;
        }

        router.get('/reviews', params, {
            preserveState: true,
            preserveScroll: true,
            only: ['tasks', 'availableTiers', 'selectedTier'],
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Review Queue" />
            <div className="flex h-full w-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold">
                            <ClipboardCheck className="h-6 w-6" />
                            Review Queue
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Review pending tree measurements that match your current role and trust level.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline" className="gap-1.5 px-2.5 py-1 text-xs">
                            <ShieldCheck className="h-3.5 w-3.5" />
                            <span>
                                Trust: {reviewerContext.trust_level} ({reviewerContext.trust_tier})
                            </span>
                        </Badge>
                        {reviewerContext.is_admin_override_only ? (
                            <Badge variant="secondary" className="px-2.5 py-1 text-xs">
                                {reviewerContext.display_role || 'Admin'} · Override-only
                            </Badge>
                        ) : (
                            <Badge variant="secondary" className="px-2.5 py-1 text-xs capitalize">
                                Role: {reviewerContext.display_role || reviewerContext.winnow_role}
                            </Badge>
                        )}
                    </div>
                </div>

                {!serviceUnavailable && availableTiers.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-xs font-medium text-muted-foreground">Filter by review tier:</span>
                        <Button
                            type="button"
                            size="sm"
                            variant={selectedTier === null ? 'default' : 'outline'}
                            className="h-7 px-2.5 text-xs"
                            onClick={() => handleTierChange(null)}
                        >
                            All Eligible
                        </Button>
                        {availableTiers.map((tier) => (
                            <Button
                                key={tier}
                                type="button"
                                size="sm"
                                variant={selectedTier === tier ? 'default' : 'outline'}
                                className="h-7 px-2.5 text-xs"
                                onClick={() => handleTierChange(tier)}
                            >
                                {formatTierLabel(tier)}
                            </Button>
                        ))}
                    </div>
                )}

                {serviceUnavailable ? (
                    <Alert variant="destructive">
                        <AlertTriangle className="h-4 w-4" />
                        <AlertTitle>Review service temporarily unavailable</AlertTitle>
                        <AlertDescription className="mt-2 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <span>
                                Could not load pending review tasks from the validation engine right now. Please try again in a moment.
                            </span>
                            <Button type="button" variant="outline" size="sm" onClick={() => router.reload()}>
                                <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                Retry
                            </Button>
                        </AlertDescription>
                    </Alert>
                ) : tasks.data.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                {selectedTier !== null
                                    ? `No eligible tasks in ${formatTierLabel(selectedTier)}`
                                    : reviewerContext.is_admin_override_only
                                      ? 'Community voting is disabled for pure Admin accounts'
                                      : 'No eligible review tasks right now'}
                            </CardTitle>
                            <CardDescription>
                                {reviewerContext.is_admin_override_only ? (
                                    <>
                                        Your account (<strong>{reviewerContext.display_role || 'Admin'}</strong>) uses administrative
                                        overrides rather than regular peer voting.
                                    </>
                                ) : (
                                    <>
                                        Winnow currently has no pending submissions eligible for your account (Trust Level:{' '}
                                        <strong>{reviewerContext.trust_level}</strong> · {reviewerContext.trust_tier}, Role:{' '}
                                        <strong>{reviewerContext.display_role || reviewerContext.winnow_role}</strong>).
                                    </>
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm text-muted-foreground">
                            {reviewerContext.is_admin_override_only ? (
                                <p>
                                    To approve, reject, or void any measurement — including already finalized submissions — open a tree
                                    from the <strong>Tree Map</strong> and use the <strong>Admin Override</strong> action. If you also
                                    want to participate in regular community voting, assign the <strong>Expert</strong> or{' '}
                                    <strong>User</strong> role to your account.
                                </p>
                            ) : reviewerContext.can_validate_measurements === false ? (
                                <p>
                                    Your current role does not include the <strong>validate measurement</strong> permission required to
                                    cast community or expert review votes. Contact an administrator if you should be granted review
                                    permissions.
                                </p>
                            ) : reviewerContext.winnow_role === 'guest' ? (
                                <p>
                                    Your current role does not participate in community voting. Contact an administrator if you should be
                                    granted the <strong>User</strong> or <strong>Expert</strong> role.
                                </p>
                            ) : reviewerContext.trust_level < (reviewerContext.peer_review_min_trust ?? 30) ? (
                                <div className="space-y-2">
                                    <p>
                                        New contributors build reputation before reviewing others. Submit accurate tree measurements on the
                                        Tree Map — once your measurements are approved and your trust level reaches{' '}
                                        <strong>{reviewerContext.peer_review_min_trust ?? 30}</strong> (Partially Trusted), eligible
                                        community review tasks will automatically appear here.
                                    </p>
                                    <div className="h-2 w-full max-w-md overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full bg-emerald-600 transition-all"
                                            style={{
                                                width: `${Math.min(
                                                    100,
                                                    Math.round(
                                                        (reviewerContext.trust_level / (reviewerContext.peer_review_min_trust ?? 30)) * 100,
                                                    ),
                                                )}%`,
                                            }}
                                        />
                                    </div>
                                </div>
                            ) : (
                                <p>
                                    All eligible pending measurements have been reviewed, or the remaining open items were submitted by
                                    you (self-review is automatically excluded).
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {selectedTier !== null && (
                                    <Button type="button" size="sm" onClick={() => handleTierChange(null)}>
                                        Show All Eligible Tiers
                                    </Button>
                                )}
                                <Button asChild variant="outline" size="sm">
                                    <Link href={reviewerContext.is_admin_override_only ? '/tree-map?mode=qa' : '/tree-map'}>
                                        Open Tree Map
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div id="review-queue-list" className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {tasks.data.map((task) => (
                                <ReviewTaskCard
                                    key={task.submission_id}
                                    task={task}
                                    openInQaView={openTreesInQaView}
                                />
                            ))}
                        </div>

                        {tasks.total > 0 && (
                            <InertiaPaginator
                                paginator={tasks}
                                only={['tasks', 'availableTiers', 'selectedTier']}
                                scrollTarget="review-queue-list"
                            />
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

export default function ReviewQueue(props: ReviewQueueProps) {
    return (
        <PanelViewProvider>
            <ReviewQueueContent {...props} />
        </PanelViewProvider>
    );
}
