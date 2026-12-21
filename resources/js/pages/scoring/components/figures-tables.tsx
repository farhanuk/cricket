import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BattingFigure, BowlingFigure } from '@/scoring/clientFigures';

export function BattingFiguresTable({ figures }: { figures: BattingFigure[] }) {
    return (
        <div>
            <h2 className="mb-2 text-sm font-semibold">Batting figures</h2>
            {figures.length === 0 ? (
                <p className="text-muted-foreground text-sm">No batters yet</p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="min-w-[5rem]">
                                    Player
                                </TableHead>
                                <TableHead className="w-8 px-1 text-right">
                                    R
                                </TableHead>
                                <TableHead className="w-8 px-1 text-right">
                                    B
                                </TableHead>
                                <TableHead className="w-8 px-1 text-right">
                                    4
                                </TableHead>
                                <TableHead className="w-8 px-1 text-right">
                                    5
                                </TableHead>
                                <TableHead className="w-8 px-1 text-right">
                                    6
                                </TableHead>
                                <TableHead className="w-8 px-1 text-right">
                                    W
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {figures.map((figure) => (
                                <TableRow key={figure.playerId}>
                                    <TableCell className="px-2 py-2 text-xs font-medium">
                                        {figure.player}
                                    </TableCell>
                                    <TableCell className="px-1 py-2 text-right text-xs">
                                        {figure.runs}
                                    </TableCell>
                                    <TableCell className="px-1 py-2 text-right text-xs">
                                        {figure.balls}
                                    </TableCell>
                                    <TableCell className="px-1 py-2 text-right text-xs">
                                        {figure.fours}
                                    </TableCell>
                                    <TableCell className="px-1 py-2 text-right text-xs">
                                        {figure.fives}
                                    </TableCell>
                                    <TableCell className="px-1 py-2 text-right text-xs">
                                        {figure.sixes}
                                    </TableCell>
                                    <TableCell className="px-1 py-2 text-right text-xs">
                                        {figure.dismissals}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </div>
    );
}

export function BowlingFiguresTable({ figures }: { figures: BowlingFigure[] }) {
    return (
        <div>
            <h2 className="mb-2 text-sm font-semibold">Bowling figures</h2>
            {figures.length === 0 ? (
                <p className="text-muted-foreground text-sm">No bowlers yet</p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Player</TableHead>
                                <TableHead className="text-right">O</TableHead>
                                <TableHead className="text-right">R</TableHead>
                                <TableHead className="text-right">W</TableHead>
                                <TableHead className="text-right">
                                    ECON
                                </TableHead>
                                <TableHead className="text-right">WD</TableHead>
                                <TableHead className="text-right">NB</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {figures.map((figure) => (
                                <TableRow key={figure.playerId}>
                                    <TableCell className="font-medium">
                                        {figure.name}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {figure.overs}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {figure.runs}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {figure.wickets}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {figure.economy.toFixed(1)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {figure.wides}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {figure.no_balls}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </div>
    );
}
