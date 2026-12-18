import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, ReviewerContext, ReviewPagination, ReviewTask } from '@/types';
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
    tasks: ReviewTask[];
    pagination: ReviewPagination;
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

function ReviewTaskCard({ task }: { task: ReviewTask }) {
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
                        href={`/trees/${task.entity_id}`}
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

export default function ReviewQueue({ tasks, pagination, reviewerContext, serviceUnavailable }: ReviewQueueProps) {
    const goToPage = (targetPage: number) => {
        router.get(
            '/reviews',
            { page: targetPage, per_page: pagination.per_page },
            { preserveScroll: false },
        );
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
                        <Badge variant="secondary" className="px-2.5 py-1 text-xs capitalize">
                            Role: {reviewerContext.winnow_role}
                        </Badge>
                    </div>
                </div>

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
                ) : tasks.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">No eligible review tasks right now</CardTitle>
                            <CardDescription>
                                Winnow currently has no pending submissions eligible for your account (Trust Level:{' '}
                                <strong>{reviewerContext.trust_level}</strong>, mapped role: <strong>{reviewerContext.winnow_role}</strong>).
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            {reviewerContext.winnow_role === 'guest' ? (
                                <p>
                                    Accounts mapped to the <strong>guest</strong> role cannot participate in regular community voting.
                                    Administrators can override individual submissions directly on a tree&apos;s detail page.
                                </p>
                            ) : (
                                <p>
                                    Your own submissions are automatically excluded to prevent self-review. As more measurements are
                                    submitted — or as your trust level grows through approved contributions — new review tasks will
                                    appear here.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {tasks.map((task) => (
                                <ReviewTaskCard key={task.submission_id} task={task} />
                            ))}
                        </div>

                        {pagination.last_page > 1 && (
                            <div className="flex items-center justify-between border-t pt-4">
                                <p className="text-sm text-muted-foreground">
                                    Page {pagination.page} of {pagination.last_page} ({pagination.total} total tasks)
                                </p>
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={pagination.page <= 1}
                                        onClick={() => goToPage(pagination.page - 1)}
                                    >
                                        <ChevronLeft className="mr-1 h-4 w-4" />
                                        Previous
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={pagination.page >= pagination.last_page}
                                        onClick={() => goToPage(pagination.page + 1)}
                                    >
                                        Next
                                        <ChevronRight className="ml-1 h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
