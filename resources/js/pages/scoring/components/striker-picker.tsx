import { Pencil } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { displayPlayerName } from '@/scoring/displayPlayerName';
import type { Player } from '@/scoring/types';
import { CricketBatIcon } from './cricket-icons';

export function StrikerPicker({
    showEditBatsmenControl,
    strikerPickRequired,
    currentBlockPlayers,
    strikerId,
    inputsLocked,
    onEditBatsmen,
    onSelectStriker,
}: {
    showEditBatsmenControl: boolean;
    strikerPickRequired: boolean;
    currentBlockPlayers: Player[];
    strikerId: number | null;
    inputsLocked: boolean;
    onEditBatsmen: () => void;
    onSelectStriker: (playerId: number) => void;
}) {
    return (
        <div className="space-y-1.5">
            {showEditBatsmenControl && (
                <div className="flex justify-end">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="text-muted-foreground hover:text-foreground size-8"
                        onClick={onEditBatsmen}
                        aria-label="Edit batsmen"
                    >
                        <Pencil className="size-4" />
                    </Button>
                </div>
            )}
            <div
                className={cn(
                    'space-y-2 rounded-xl border p-3',
                    strikerPickRequired
                        ? 'border-primary/50 bg-primary/5'
                        : 'border-transparent p-0',
                )}
            >
                {strikerPickRequired && (
                    <p className="text-center text-sm font-semibold">
                        Select the striker for this ball
                    </p>
                )}
                <div className="grid grid-cols-2 gap-2">
                    {currentBlockPlayers.map((player) => {
                        const isStriker = strikerId === player.id;

                        return (
                            <button
                                key={player.id}
                                type="button"
                                disabled={inputsLocked}
                                onClick={() => onSelectStriker(player.id)}
                                className={cn(
                                    'min-h-12 rounded-xl border-2 px-3 py-2.5 text-left transition-colors',
                                    isStriker
                                        ? 'text-foreground border-green-600/50 bg-green-500/10 dark:border-green-500/40 dark:bg-green-500/15'
                                        : 'border-input bg-background hover:bg-muted',
                                    strikerPickRequired &&
                                        !isStriker &&
                                        'border-muted-foreground/20',
                                    inputsLocked &&
                                        'cursor-not-allowed opacity-50',
                                )}
                            >
                                <span className="flex items-center gap-1.5 text-base font-semibold">
                                    {isStriker && (
                                        <CricketBatIcon className="size-3.5 shrink-0" />
                                    )}
                                    {displayPlayerName(player)}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
