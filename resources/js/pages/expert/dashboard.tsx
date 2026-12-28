import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ValidationStatusBadge } from '@/components/validation-status-badge';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, TreeMeasurement } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, CheckCircle2, ClipboardCheck, Clock, Gauge, Trees } from 'lucide-react';

interface ExpertDashboardProps {
    stats: {
        total_trees: number;
        total_species: number;
        total_measurements: number;
        pending_review: number;
        approved: number;
        rejected: number;
        unsubmitted: number;
    };
    pendingMeasurements: TreeMeasurement[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Expert Dashboard',
        href: '/expert/dashboard',
    },
];

export default function Dashboard({ stats, pendingMeasurements }: ExpertDashboardProps) {
    const { hasPermissions } = usePermissions();
    const canValidateMeasurements = hasPermissions('validate measurement');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Expert Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
                <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Expert Quality Assurance</h1>
                        <p className="text-sm text-muted-foreground">
                            Monitor system-wide measurement validation, inspect pending outliers, and curate the species catalog.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href="/expert/tree-map">
                                <Trees className="mr-1.5 h-4 w-4" />
                                QA Tree Map
                            </Link>
                        </Button>
                        {canValidateMeasurements && (
                            <Button asChild size="sm">
                                <Link href="/reviews">
                                    <ClipboardCheck className="mr-1.5 h-4 w-4" />
                                    Open Review Queue
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* KPI Cards */}
                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Awaiting Review</CardTitle>
                            <Clock className="h-4 w-4 text-amber-600" />
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="text-3xl font-bold">{stats.pending_review}</div>
                            <p className="text-xs text-muted-foreground">
                                Pending submissions across community &amp; expert review tiers.
                            </p>
                            {canValidateMeasurements && (
                                <Button asChild size="sm" variant="outline" className="w-full justify-between">
                                    <Link href="/reviews">
                                        <span>Start Reviewing</span>
                                        <ArrowRight className="h-3.5 w-3.5" />
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">System-wide Measurements</CardTitle>
                            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-baseline justify-between gap-2">
                                <div className="flex items-baseline gap-1.5">
                                    <span className="text-3xl font-bold">{stats.total_measurements}</span>
                                    <span className="text-xs text-muted-foreground">total</span>
                                </div>
                                <span className="text-xs text-muted-foreground">{stats.total_trees} mapped trees</span>
                            </div>
                            <div className="flex flex-wrap gap-1.5 text-xs">
                                <Badge variant="outline" className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300">
                                    {stats.approved} Approved
                                </Badge>
                                <Badge variant="outline" className="border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300">
                                    {stats.pending_review} Pending
                                </Badge>
                                <Badge variant="outline" className="border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300">
                                    {stats.rejected} Rejected
                                </Badge>
                                {stats.unsubmitted > 0 && (
                                    <Badge variant="outline">{stats.unsubmitted} Unsubmitted</Badge>
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Across all contributors. Approved measurements feed live species μ / σ plausibility statistics.
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Species Catalog</CardTitle>
                            <BookOpen className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="text-3xl font-bold">{stats.total_species}</div>
                            <p className="text-xs text-muted-foreground">
                                Registered tree species and allometric definitions.
                            </p>
                            <Button asChild size="sm" variant="secondary" className="w-full justify-between">
                                <Link href="/expert/tree-species">
                                    <span>Manage Tree Species</span>
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>

                {/* Pending Review Priority Table */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle>Lowest-Confidence Pending Measurements</CardTitle>
                            <CardDescription>
                                Pending submissions prioritized by confidence score for quick inspection.
                            </CardDescription>
                        </div>
                        {canValidateMeasurements && (
                            <Button asChild variant="outline" size="sm">
                                <Link href="/reviews">Review All</Link>
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent>
                        {pendingMeasurements.length === 0 ? (
                            <div className="rounded-lg border border-dashed py-10 text-center text-sm text-muted-foreground">
                                All measurements have been reviewed — no pending items right now.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Species</TableHead>
                                        <TableHead>Submitter</TableHead>
                                        <TableHead>Metrics</TableHead>
                                        <TableHead>Confidence</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Date</TableHead>
                                        <TableHead className="text-right">Action</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pendingMeasurements.map((measurement) => (
                                        <TableRow key={measurement.id}>
                                            <TableCell className="font-medium">
                                                {measurement.tree?.tree_species?.name || 'Unknown Species'}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {measurement.user?.username || 'Unknown'}
                                                {measurement.user?.trust_level !== undefined && (
                                                    <span className="ml-1 text-muted-foreground">
                                                        (TL {measurement.user.trust_level})
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {measurement.height} m · {measurement.trunk_diameter} cm · {measurement.inclination}°
                                            </TableCell>
                                            <TableCell>
                                                {measurement.confidence_score !== null && measurement.confidence_score !== undefined ? (
                                                    <Badge variant="secondary" className="gap-1 font-mono text-xs">
                                                        <Gauge className="h-3 w-3" />
                                                        {Number(measurement.confidence_score).toFixed(1)}%
                                                    </Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <ValidationStatusBadge status={measurement.validation_status} />
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {new Date(measurement.created_at).toLocaleDateString()}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/trees/${measurement.tree_id}?view=qa`}>Inspect Tree</Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
