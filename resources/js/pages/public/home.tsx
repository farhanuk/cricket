import { Head } from '@inertiajs/react';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type SeasonOption = {
    id: number;
    name: string;
};

type StandingRow = {
    team: string;
    played: number;
    won: number;
    lost: number;
    tied: number;
};

type BattingRow = {
    player: string;
    runs: number;
    innings: number;
    strike_rate: number;
    best: number;
};

type BowlingRow = {
    player: string;
    wickets: number;
    overs: string;
    economy: number;
};

type PageProps = {
    seasons: SeasonOption[];
    selectedSeasonId: number | null;
    standings: StandingRow[];
    batting: BattingRow[];
    bowling: BowlingRow[];
};

export default function PublicHome({ standings, batting, bowling }: PageProps) {
    return (
        <>
            <Head title="Stats" />

            <div className="space-y-8">
                <section className="space-y-3">
                    <h1 className="text-lg font-semibold">Standings</h1>
                    {standings.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            No standings yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Team</TableHead>
                                        <TableHead className="text-right">
                                            P
                                        </TableHead>
                                        <TableHead className="text-right">
                                            W
                                        </TableHead>
                                        <TableHead className="text-right">
                                            L
                                        </TableHead>
                                        <TableHead className="text-right">
                                            T
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {standings.map((row) => (
                                        <TableRow key={row.team}>
                                            <TableCell className="font-medium">
                                                {row.team}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.played}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.won}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.lost}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.tied}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        Batting leaderboard
                    </h2>
                    {batting.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            No batting stats yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Player</TableHead>
                                        <TableHead className="text-right">
                                            R
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Inns
                                        </TableHead>
                                        <TableHead className="text-right">
                                            SR
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Best
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {batting.map((row) => (
                                        <TableRow key={row.player}>
                                            <TableCell className="font-medium">
                                                {row.player}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.runs}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.innings}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.strike_rate.toFixed(1)}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.best}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        Bowling leaderboard
                    </h2>
                    {bowling.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            No bowling stats yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Player</TableHead>
                                        <TableHead className="text-right">
                                            W
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Overs
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Econ
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {bowling.map((row) => (
                                        <TableRow key={row.player}>
                                            <TableCell className="font-medium">
                                                {row.player}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.wickets}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.overs}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.economy.toFixed(1)}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
