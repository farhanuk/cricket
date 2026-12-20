import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

export type ScorecardFixture = {
    id: number;
    match_label: string;
    played_at: string | null;
    venue: string | null;
    home_team: { id: number | null; name: string };
    away_team: { id: number | null; name: string };
};

export type ScorecardBattingRow = {
    player: string;
    runs: number;
    balls: number;
    fours: number;
    fives: number;
    sixes: number;
    dismissals: number;
};

export type ScorecardBowlingRow = {
    name: string;
    overs: string;
    runs: number;
    wickets: number;
    economy: number;
    wides: number;
    no_balls: number;
};

export type ScorecardInnings = {
    sequence: number;
    batting_side_name: string;
    bowling_side_name: string;
    batting_side_using_guests: boolean;
    bowling_side_using_guests: boolean;
    total_runs: number;
    wickets: number;
    is_complete: boolean;
    batting_individual_recorded: boolean;
    batting: ScorecardBattingRow[];
    bowling: ScorecardBowlingRow[];
};

export type ScorecardResult = {
    status: 'home_win' | 'away_win' | 'tie';
    margin: number;
    home_total: number;
    away_total: number;
    home_name: string;
    away_name: string;
    winner_name: string | null;
};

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

export function resultHeadline(result: ScorecardResult): string {
    if (result.status === 'tie') {
        return 'Match tied';
    }

    return `${result.winner_name} won by ${result.margin} runs`;
}

function BattingTable({
    rows,
    individualRecorded,
    totalRuns,
}: {
    rows: ScorecardBattingRow[];
    individualRecorded: boolean;
    totalRuns: number;
}) {
    if (!individualRecorded) {
        return (
            <div className="space-y-1">
                <p className="text-sm font-medium">Team total: {totalRuns}</p>
                <p className="text-muted-foreground text-sm">
                    Individual batting not recorded
                </p>
            </div>
        );
    }

    if (rows.length === 0) {
        return <p className="text-muted-foreground text-sm">No batters yet</p>;
    }

    return (
        <div className="overflow-x-auto rounded-xl border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="min-w-[5rem]">Player</TableHead>
                        <TableHead className="w-8 px-1 text-right">R</TableHead>
                        <TableHead className="w-8 px-1 text-right">B</TableHead>
                        <TableHead className="w-8 px-1 text-right">4</TableHead>
                        <TableHead className="w-8 px-1 text-right">5</TableHead>
                        <TableHead className="w-8 px-1 text-right">6</TableHead>
                        <TableHead className="w-8 px-1 text-right">W</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => (
                        <TableRow key={row.player}>
                            <TableCell className="px-2 py-2 text-xs font-medium">
                                {row.player}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.runs}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.balls}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.fours}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.fives}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.sixes}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.dismissals}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

function BowlingTable({ rows }: { rows: ScorecardBowlingRow[] }) {
    if (rows.length === 0) {
        return <p className="text-muted-foreground text-sm">No bowlers yet</p>;
    }

    return (
        <div className="overflow-x-auto rounded-xl border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="min-w-[5rem]">Player</TableHead>
                        <TableHead className="w-8 px-1 text-right">O</TableHead>
                        <TableHead className="w-8 px-1 text-right">R</TableHead>
                        <TableHead className="w-8 px-1 text-right">W</TableHead>
                        <TableHead className="w-8 px-1 text-right">
                            ECON
                        </TableHead>
                        <TableHead className="w-8 px-1 text-right">
                            WD
                        </TableHead>
                        <TableHead className="w-8 px-1 text-right">
                            NB
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => (
                        <TableRow key={row.name}>
                            <TableCell className="px-2 py-2 text-xs font-medium">
                                {row.name}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.overs}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.runs}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.wickets}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.economy.toFixed(1)}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.wides}
                            </TableCell>
                            <TableCell className="px-1 py-2 text-right text-xs">
                                {row.no_balls}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

type MatchScorecardContentProps = {
    fixture: ScorecardFixture;
    innings: ScorecardInnings[];
    result: ScorecardResult | null;
    matchComplete: boolean;
    className?: string;
};

export function MatchScorecardContent({
    fixture,
    innings,
    result,
    matchComplete,
    className,
}: MatchScorecardContentProps) {
    return (
        <div className={className}>
            <div>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {fixture.match_label}
                </h1>
                <p className="text-muted-foreground mt-1 text-sm">
                    {formatDate(fixture.played_at)}
                    {fixture.venue ? ` · ${fixture.venue}` : ''}
                </p>
            </div>

            {matchComplete && result ? (
                <div className="mt-4 rounded-xl border border-green-500/30 bg-green-500/10 px-4 py-4 text-center">
                    <p className="text-lg font-semibold text-green-700 dark:text-green-300">
                        {resultHeadline(result)}
                    </p>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {result.home_name} {result.home_total} —{' '}
                        {result.away_name} {result.away_total}
                    </p>
                </div>
            ) : (
                <Badge variant="secondary" className="mt-4 w-fit">
                    In progress
                </Badge>
            )}

            {innings.length === 0 ? (
                <p className="text-muted-foreground mt-4 text-sm">
                    No innings started yet.
                </p>
            ) : (
                <div className="mt-6 space-y-6">
                    {innings.map((entry) => (
                        <Card key={entry.sequence}>
                            <CardHeader>
                                <CardTitle className="flex flex-wrap items-center gap-2">
                                    <span>
                                        {entry.sequence === 1
                                            ? '1st innings'
                                            : '2nd innings'}
                                        : {entry.batting_side_name}{' '}
                                        {entry.total_runs}/{entry.wickets}
                                    </span>
                                    {!entry.is_complete && (
                                        <Badge variant="outline">
                                            In progress
                                        </Badge>
                                    )}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {!entry.batting_side_using_guests && (
                                    <div>
                                        <h3 className="mb-2 text-sm font-semibold">
                                            Batting — {entry.batting_side_name}
                                        </h3>
                                        <BattingTable
                                            rows={entry.batting}
                                            individualRecorded={
                                                entry.batting_individual_recorded
                                            }
                                            totalRuns={entry.total_runs}
                                        />
                                    </div>
                                )}
                                {!entry.bowling_side_using_guests && (
                                    <div>
                                        <h3 className="mb-2 text-sm font-semibold">
                                            Bowling — {entry.bowling_side_name}
                                        </h3>
                                        <BowlingTable rows={entry.bowling} />
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}
        </div>
    );
}
