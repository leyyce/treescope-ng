import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ValidationStatusBadge } from '@/components/validation-status-badge';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, TreeMeasurement } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, ClipboardCheck, Compass, Gauge, ShieldCheck, Trees } from 'lucide-react';

interface UserDashboardProps {
    trust: {
        score: number;
        tier: string;
        peer_review_min: number;
        trusted_min: number;
        winnow_role: string;
        is_admin_override_only: boolean;
    };
    stats: {
        trees_created: number;
        measurements_total: number;
        approved: number;
        pending_review: number;
        rejected: number;
        unsubmitted: number;
    };
    recentMeasurements: TreeMeasurement[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard({ trust, stats, recentMeasurements }: UserDashboardProps) {
    const { hasPermissions } = usePermissions();
    const canValidateMeasurements = hasPermissions('validate measurement');
    const progressPercent = Math.min(100, Math.max(0, trust.score));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
                <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Citizen Science Dashboard</h1>
                        <p className="text-sm text-muted-foreground">
                            Track your trust reputation, submitted tree measurements, and community review activity.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href="/tree-map">
                                <Trees className="mr-1.5 h-4 w-4" />
                                Tree Map
                            </Link>
                        </Button>
                        {canValidateMeasurements && (
                            <Button asChild size="sm">
                                <Link href="/reviews">
                                    <ClipboardCheck className="mr-1.5 h-4 w-4" />
                                    Review Queue
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* Top KPI Cards */}
                <div className="grid gap-4 md:grid-cols-3">
                    {/* Trust & Reputation */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Trust &amp; Reputation</CardTitle>
                            <ShieldCheck className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-baseline justify-between">
                                <div className="text-3xl font-bold">
                                    {trust.score}
                                    <span className="text-sm font-normal text-muted-foreground"> / 100</span>
                                </div>
                                <Badge variant="secondary">{trust.tier}</Badge>
                            </div>
                            <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                <div className="h-full bg-emerald-600 transition-all" style={{ width: `${progressPercent}%` }} />
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {trust.is_admin_override_only ? (
                                    <>Pure admin accounts use Admin Override on tree detail pages instead of peer voting.</>
                                ) : trust.score < trust.peer_review_min ? (
                                    <>
                                        Reach <strong>{trust.peer_review_min}</strong> trust by submitting verified measurements to unlock
                                        community peer reviews.
                                    </>
                                ) : trust.score < trust.trusted_min ? (
                                    <>
                                        Community peer reviews unlocked! Reach <strong>{trust.trusted_min}</strong> for Trusted status.
                                    </>
                                ) : (
                                    <>Trusted contributor — eligible for high-trust community review tiers.</>
                                )}
                            </p>
                        </CardContent>
                    </Card>

                    {/* Measurement Summary */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Your Measurements</CardTitle>
                            <Trees className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-baseline justify-between gap-2">
                                <div className="flex items-baseline gap-1.5">
                                    <span className="text-3xl font-bold">{stats.measurements_total}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {stats.measurements_total === 1 ? 'measurement' : 'measurements'}
                                    </span>
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    {stats.trees_created} {stats.trees_created === 1 ? 'tree' : 'trees'} created by you
                                </span>
                            </div>
                            <div className="flex flex-wrap gap-1.5 text-xs">
                                <Badge variant="outline" className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300">
                                    {stats.approved} Approved
                                </Badge>
                                <Badge variant="outline" className="border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300">
                                    {stats.pending_review} Pending
                                </Badge>
                                {stats.rejected > 0 && (
                                    <Badge variant="outline" className="border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300">
                                        {stats.rejected} Rejected
                                    </Badge>
                                )}
                                {stats.unsubmitted > 0 && (
                                    <Badge variant="outline">{stats.unsubmitted} Unsubmitted</Badge>
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Personal submissions only. Approved measurements automatically increase your trust score via Winnow.
                            </p>
                        </CardContent>
                    </Card>

                    {/* Quick Next Step */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Next Steps</CardTitle>
                            <Compass className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent className="flex flex-col justify-between gap-2.5">
                            <p className="text-xs text-muted-foreground">
                                Map a new tree, record height &amp; diameter measurements with at least 2 photos, or review pending
                                submissions from other contributors.
                            </p>
                            <div className="flex flex-col gap-2 pt-1">
                                <Button asChild variant="outline" size="sm" className="justify-between">
                                    <Link href="/tree-map">
                                        <span>Explore &amp; Measure Trees</span>
                                        <ArrowRight className="h-3.5 w-3.5" />
                                    </Link>
                                </Button>
                                {canValidateMeasurements && (
                                    <Button asChild variant="secondary" size="sm" className="justify-between">
                                        <Link href="/reviews">
                                            <span>Check Eligible Review Tasks</span>
                                            <ArrowRight className="h-3.5 w-3.5" />
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Recent User Measurements */}
                <Card>
                    <CardHeader>
                        <CardTitle>Your Recent Measurements</CardTitle>
                        <CardDescription>Latest measurements you submitted and their current Winnow validation status.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {recentMeasurements.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed py-10 text-center">
                                <Trees className="h-8 w-8 text-muted-foreground/60" />
                                <div className="space-y-1">
                                    <p className="text-sm font-medium">No measurements submitted yet</p>
                                    <p className="text-xs text-muted-foreground">
                                        Open the Tree Map to pick an existing tree or map a new one and submit your first measurement.
                                    </p>
                                </div>
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/tree-map">Go to Tree Map</Link>
                                </Button>
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Species</TableHead>
                                        <TableHead>Metrics</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Confidence</TableHead>
                                        <TableHead>Date</TableHead>
                                        <TableHead className="text-right">Action</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recentMeasurements.map((measurement) => (
                                        <TableRow key={measurement.id}>
                                            <TableCell className="font-medium">
                                                {measurement.tree?.tree_species?.name || 'Unknown Species'}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {measurement.height} m · {measurement.trunk_diameter} cm · {measurement.inclination}°
                                            </TableCell>
                                            <TableCell>
                                                <ValidationStatusBadge status={measurement.validation_status} />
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
                                            <TableCell className="text-xs text-muted-foreground">
                                                {new Date(measurement.created_at).toLocaleDateString()}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/trees/${measurement.tree_id}`}>View Tree</Link>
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
