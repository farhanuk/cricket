import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import {
    Card,
    CardContent,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type SideTeam = {
    id: number | null;
    name: string;
};

type Fixture = {
    id: number;
    match_label: string;
    overs: number;
    balls_per_over: number;
    first_innings_team_id: number | null;
    home_team_id: number | null;
    away_team_id: number | null;
    home_team: SideTeam;
    away_team: SideTeam;
};

type InningsSummary = {
    id: number;
    sequence: number;
    batting_team_id: number | null;
    batting_side_name: string;
    total_runs: number;
    wickets: number;
    is_complete: boolean;
    has_deliveries: boolean;
};

type MatchResult = {
    status: 'home_win' | 'away_win' | 'tie';
    margin: number;
    home_total: number;
    away_total: number;
    home_name: string;
    away_name: string;
    winner_name: string | null;
};

type PageProps = {
    fixture: Fixture;
    innings: InningsSummary[];
    result: MatchResult | null;
    match_started: boolean;
};

function inningsActionLabel(innings: InningsSummary): string {
    if (innings.is_complete) {
        return 'View';
    }

    if (innings.has_deliveries) {
        return 'Resume';
    }

    return 'Score';
}

function resultHeadline(result: MatchResult): string {
    if (result.status === 'tie') {
        return 'Match tied';
    }

    return `${result.winner_name} won by ${result.margin} runs`;
}

export default function MatchIndex({
    fixture,
    innings,
    result,
    match_started,
}: PageProps) {
    const { auth } = usePage().props;
    const isSuperAdmin = auth.user?.role === 'super_admin';
    const hasLockedInnings = innings.some((entry) => entry.is_complete);
    const showLockedBanner = hasLockedInnings && !isSuperAdmin;

    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const startMatch = (batsFirstTeamId: number | null) => {
        if (batsFirstTeamId === null) {
            return;
        }

        router.post(`/fixtures/${fixture.id}/score`, {
            bats_first_team_id: batsFirstTeamId,
        });
    };

    const confirmDelete = () => {
        setDeleting(true);

        router.delete(`/fixtures/${fixture.id}`, {
            onFinish: () => {
                setDeleting(false);
                setDeleteOpen(false);
            },
        });
    };

    const bothComplete =
        innings.length === 2 && innings.every((entry) => entry.is_complete);

    const canStart =
        fixture.home_team.id !== null &&
        (fixture.away_team.id !== null || fixture.away_team_id === null);

    return (
        <>
            <Head title={fixture.match_label} />

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {fixture.match_label}?</DialogTitle>
                        <DialogDescription>
                            This deletes the match and its scorecard (pairs and
                            all recorded balls). Your players are not affected.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeleteOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={deleting}
                            onClick={confirmDelete}
                        >
                            {deleting && <Spinner />}
                            Delete match
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading title={fixture.match_label} />
                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        onClick={() => setDeleteOpen(true)}
                    >
                        Delete
                    </Button>
                </div>

                <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-wrap gap-2 rounded-xl border p-3">
                    <Button variant="secondary" size="sm" asChild>
                        <Link href={`/fixtures/${fixture.id}/scorecard`}>
                            View scorecard
                        </Link>
                    </Button>
                </div>

                {!match_started && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Start match</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-muted-foreground text-sm">
                                Who bats first?
                            </p>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Button
                                    type="button"
                                    className="min-h-12 w-full"
                                    disabled={fixture.home_team.id === null}
                                    onClick={() =>
                                        startMatch(fixture.home_team.id)
                                    }
                                >
                                    {fixture.home_team.name}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-12"
                                    disabled={
                                        fixture.away_team.id === null &&
                                        fixture.away_team_id !== null
                                    }
                                    onClick={() =>
                                        startMatch(fixture.away_team.id)
                                    }
                                >
                                    {fixture.away_team.name}
                                </Button>
                            </div>
                            {!canStart && (
                                <p className="text-muted-foreground text-sm">
                                    Set home and away teams on the fixture
                                    before starting a match.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                {match_started && (
                    <>
                        {bothComplete && result && (
                            <div className="rounded-xl border border-green-500/30 bg-green-500/10 px-4 py-4 text-center">
                                <p className="text-lg font-semibold text-green-700 dark:text-green-300">
                                    {resultHeadline(result)}
                                </p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    {result.home_name} {result.home_total} —{' '}
                                    {result.away_name} {result.away_total}
                                </p>
                            </div>
                        )}

                        {showLockedBanner && (
                            <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-center">
                                <p className="font-semibold text-amber-800 dark:text-amber-200">
                                    Match locked — only an admin can reopen
                                </p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Completed innings are view-only. Open an
                                    innings to see the scorecard and figures.
                                </p>
                            </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                            {innings.map((entry) => (
                                <Card key={entry.id}>
                                    <CardHeader className="flex-row items-start justify-between gap-2 space-y-0">
                                        <div>
                                            <CardTitle>
                                                {entry.sequence === 1
                                                    ? '1st innings'
                                                    : '2nd innings'}
                                            </CardTitle>
                                            <p className="text-muted-foreground mt-1 text-sm">
                                                {entry.batting_side_name}
                                            </p>
                                        </div>
                                        <Badge
                                            variant={
                                                entry.is_complete
                                                    ? 'secondary'
                                                    : 'default'
                                            }
                                        >
                                            {entry.is_complete
                                                ? 'Complete'
                                                : 'In progress'}
                                        </Badge>
                                    </CardHeader>
                                    <CardContent>
                                        <p className="text-3xl font-bold tracking-tight">
                                            {entry.total_runs}/{entry.wickets}
                                        </p>
                                    </CardContent>
                                    <CardFooter>
                                        <Button asChild className="w-full">
                                            <Link
                                                href={`/innings/${entry.id}/score`}
                                            >
                                                {inningsActionLabel(entry)}
                                            </Link>
                                        </Button>
                                    </CardFooter>
                                </Card>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

MatchIndex.layout = {
    breadcrumbs: [
        {
            title: 'Fixtures',
            href: '/fixtures',
        },
        {
            title: 'Match',
            href: '/fixtures',
        },
    ],
};
