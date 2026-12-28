import TreeMap from '@/components/tree-map';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Tree } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

type MapVisibilityFilter = 'all' | 'verified' | 'unverified';

interface TreemapProps {
    trees: Tree[];
    isQaMode?: boolean;
    defaultFilter?: MapVisibilityFilter;
}

export default function MapView({ trees, isQaMode = false, defaultFilter = 'all' }: TreemapProps) {
    const { hasPermissions } = usePermissions();
    const [visibilityFilter, setVisibilityFilter] = useState<MapVisibilityFilter>(defaultFilter);
    const [location, setLocation] = useState<
        | {
              lat: number;
              lng: number;
              accuracy: number | null;
          }
        | undefined
    >(undefined);

    useEffect(() => {
        setVisibilityFilter(defaultFilter);
    }, [defaultFilter]);

    const verifiedCount = useMemo(
        () => trees.filter((tree) => (tree.approved_measurements_count ?? 0) > 0).length,
        [trees],
    );
    const unverifiedCount = trees.length - verifiedCount;

    const visibleTrees = useMemo(() => {
        if (visibilityFilter === 'verified') {
            return trees.filter((tree) => (tree.approved_measurements_count ?? 0) > 0);
        }
        if (visibilityFilter === 'unverified') {
            return trees.filter((tree) => (tree.approved_measurements_count ?? 0) === 0);
        }
        return trees;
    }, [trees, visibilityFilter]);

    const handleLocationChange = (newLocation: { lat: number; lng: number; accuracy: number | null }) => {
        setLocation(newLocation);
    };

    const pageTitle = isQaMode ? 'QA Tree Map' : 'Tree Map';
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: pageTitle,
            href: isQaMode ? '/expert/tree-map' : '/tree-map',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={pageTitle} />
            <div className="flex h-full w-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card className="flex w-full flex-1 flex-col overflow-hidden">
                    <CardHeader className="flex-shrink-0 pb-4">
                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <div>
                                <CardTitle>{pageTitle}</CardTitle>
                                <CardDescription>
                                    {isQaMode
                                        ? 'Inspect unverified and pending trees, review full validation breakdowns, or click on the map to add a tree.'
                                        : 'Explore mapped trees, inspect verified community measurements, or click on the map to add a new tree.'}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-emerald-500" />
                                        Verified ({verifiedCount})
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-amber-500" />
                                        Unverified ({unverifiedCount})
                                    </span>
                                </div>
                                <ToggleGroup
                                    type="single"
                                    variant="outline"
                                    size="sm"
                                    value={visibilityFilter}
                                    onValueChange={(value) => {
                                        if (value === 'all' || value === 'verified' || value === 'unverified') {
                                            setVisibilityFilter(value);
                                        }
                                    }}
                                >
                                    <ToggleGroupItem value="all">All ({trees.length})</ToggleGroupItem>
                                    <ToggleGroupItem value="verified">Verified ({verifiedCount})</ToggleGroupItem>
                                    <ToggleGroupItem value="unverified">Unverified ({unverifiedCount})</ToggleGroupItem>
                                </ToggleGroup>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="flex flex-1 flex-col overflow-hidden p-6 pt-0">
                        <div className="flex min-h-0 flex-1 flex-col space-y-2">
                            <TreeMap
                                value={location}
                                onChange={handleLocationChange}
                                trees={visibleTrees}
                                isQaMode={isQaMode}
                                className="mt-1 min-h-0 flex-1"
                            />
                            {hasPermissions('create tree') && (
                                <div className="mt-4 flex justify-end">
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <div>
                                                    {location ? (
                                                        <Button asChild>
                                                            <Link
                                                                href={route('trees.create', {
                                                                    lat: location.lat,
                                                                    lng: location.lng,
                                                                })}
                                                            >
                                                                Create a Tree
                                                            </Link>
                                                        </Button>
                                                    ) : (
                                                        <Button disabled className="cursor-not-allowed opacity-50">
                                                            Create a Tree
                                                        </Button>
                                                    )}
                                                </div>
                                            </TooltipTrigger>
                                            {!location && (
                                                <TooltipContent>
                                                    <p>Click on the map to select a location first</p>
                                                </TooltipContent>
                                            )}
                                        </Tooltip>
                                    </TooltipProvider>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
