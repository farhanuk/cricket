import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import SeasonFilter from '@/components/season-filter';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/fixtures';

type Fixture = {
    id: number;
    match_label: string;
    played_at: string | null;
    season?: { id: number; name: string } | null;
};

type SeasonOption = {
    id: number;
    name: string;
};

type PageProps = {
    fixtures: Fixture[];
    seasons: SeasonOption[];
    selectedSeasonId: number | null;
    allowAllSeasons: boolean;
};

function startOfToday(): Date {
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return today;
}

function isPastFixture(playedAt: string | null): boolean {
    if (!playedAt) {
        return false;
    }

    const date = new Date(playedAt);
    date.setHours(0, 0, 0, 0);

    return date < startOfToday();
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function FixtureStatusBadge({ playedAt }: { playedAt: string | null }) {
    const past = isPastFixture(playedAt);

    if (past) {
        return <Badge variant="secondary">Played</Badge>;
    }

    return (
        <Badge className="border-green-500/30 bg-green-600 text-white hover:bg-green-600/90">
            Upcoming
        </Badge>
    );
}

function FixtureDate({
    playedAt,
    className,
}: {
    playedAt: string | null;
    className?: string;
}) {
    return (
        <span
            className={cn(
                isPastFixture(playedAt)
                    ? 'text-muted-foreground'
                    : 'text-foreground',
                className,
            )}
        >
            {formatDate(playedAt)}
        </span>
    );
}

export default function FixturesIndex({
    fixtures,
    seasons,
    selectedSeasonId,
    allowAllSeasons,
}: PageProps) {
    return (
        <>
            <Head title="Fixtures" />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading title="Fixtures" />
                    <div className="flex flex-wrap items-center gap-3">
                        <SeasonFilter
                            seasons={seasons}
                            selectedSeasonId={selectedSeasonId}
                            allowAll={allowAllSeasons}
                            url="/fixtures"
                        />
                        <Button asChild>
                            <Link href={create()}>New fixture</Link>
                        </Button>
                    </div>
                </div>

                {fixtures.length === 0 ? (
                    <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col items-center justify-center gap-2 rounded-xl border px-6 py-16 text-center">
                        <p className="text-lg font-medium">No fixtures yet</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            Create your first fixture to start scheduling
                            matches for the season.
                        </p>
                        <Button asChild className="mt-2">
                            <Link href={create()}>New fixture</Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <div className="border-sidebar-border/70 dark:border-sidebar-border hidden rounded-xl border sm:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Date</TableHead>
                                        <TableHead>Match</TableHead>
                                        <TableHead>Season</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {fixtures.map((fixture) => (
                                        <TableRow
                                            key={fixture.id}
                                            className="hover:bg-muted/50 cursor-pointer"
                                            onClick={() =>
                                                router.visit(
                                                    `/fixtures/${fixture.id}/match`,
                                                )
                                            }
                                        >
                                            <TableCell>
                                                <FixtureDate
                                                    playedAt={fixture.played_at}
                                                />
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {fixture.match_label}
                                            </TableCell>
                                            <TableCell>
                                                {fixture.season?.name ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <FixtureStatusBadge
                                                    playedAt={fixture.played_at}
                                                />
                                            </TableCell>
                                            <TableCell className="space-x-2 text-right">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                    onClick={(event) =>
                                                        event.stopPropagation()
                                                    }
                                                >
                                                    <Link
                                                        href={`/fixtures/${fixture.id}/scorecard`}
                                                    >
                                                        Scorecard
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                    onClick={(event) =>
                                                        event.stopPropagation()
                                                    }
                                                >
                                                    <Link
                                                        href={`/fixtures/${fixture.id}/edit`}
                                                    >
                                                        Edit
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="space-y-3 sm:hidden">
                            {fixtures.map((fixture) => (
                                <div
                                    key={fixture.id}
                                    className="border-sidebar-border/70 dark:border-sidebar-border overflow-hidden rounded-xl border"
                                >
                                    <Link
                                        href={`/fixtures/${fixture.id}/match`}
                                        className="hover:bg-muted/50 block p-4 transition-colors"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-base font-semibold">
                                                    {fixture.match_label}
                                                </p>
                                                <FixtureDate
                                                    playedAt={fixture.played_at}
                                                    className="mt-1 block text-sm"
                                                />
                                                {fixture.season?.name && (
                                                    <p className="text-muted-foreground mt-1 text-sm">
                                                        {fixture.season.name}
                                                    </p>
                                                )}
                                            </div>
                                            <FixtureStatusBadge
                                                playedAt={fixture.played_at}
                                            />
                                        </div>
                                    </Link>
                                    <div className="flex gap-2 border-t px-4 py-3">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="min-w-0 flex-1"
                                            asChild
                                        >
                                            <Link
                                                href={`/fixtures/${fixture.id}/scorecard`}
                                            >
                                                Scorecard
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="min-w-0 flex-1"
                                            asChild
                                        >
                                            <Link
                                                href={`/fixtures/${fixture.id}/edit`}
                                            >
                                                Edit
                                            </Link>
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

FixturesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Fixtures',
            href: index(),
        },
    ],
};
